<?php
declare(strict_types=1);

final class AuthController
{
    public function __construct(private PDO $db, private Access $access) {}

    private function throttle(string $scope, int $limit): void
    {
        $bucket=hash('sha256',$scope.'|'.($_SERVER['REMOTE_ADDR']??'unknown').'|'.intdiv(time(),600));
        $this->db->prepare('INSERT INTO api_rate_limits(bucket,hits,expires_at)
            VALUES(?,1,UTC_TIMESTAMP()+INTERVAL 20 MINUTE) ON DUPLICATE KEY UPDATE hits=hits+1')->execute([$bucket]);
        if (random_int(1,50)===1) $this->db->exec('DELETE FROM api_rate_limits WHERE expires_at < UTC_TIMESTAMP()');
        if ((int)$this->access->one('SELECT hits FROM api_rate_limits WHERE bucket=?',[$bucket])['hits']>$limit)
            fail(429,'Please try again later');
    }

    public function login(): never
    {
        $this->throttle('login',80);
        $b=Response::getJsonBody();
        if (!is_string($b['phone']??'') || !is_string($b['email']??'') || !is_string($b['password']??null)) {
            fail(422,'Enter a phone or email and password');
        }
        $phone=trim($b['phone']??'');
        $email=trim($b['email']??'');
        $pass=$b['password'];
        if (($phone==='' && $email==='') || $pass==='') fail(422,'Enter phone or email and password');
        if (($phone!=='' && !preg_match('/^[0-9]{10}$/D',$phone)) ||
            ($phone==='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) ||
            strlen($pass)>72 || str_contains($pass,chr(0))) fail(422,'Enter a valid phone or email and password');
        $key=$phone!==''?'phone':'email';
        $this->throttle('login:'.strtolower($phone!==''?$phone:$email),12);
        $row=$this->access->one("SELECT user_id,password_hash FROM users WHERE $key=? LIMIT 1",[$phone!==''?$phone:$email]);
        $old=$row['password_hash']??'';
        if (!$row || (!password_verify($pass,$old) && !hash_equals($old,hash('sha256',$pass)))) fail(401,'Invalid credentials');
        $id=(int)$row['user_id'];
        $this->db->exec('DELETE FROM api_sessions WHERE expires_at<=UTC_TIMESTAMP()');
        // Keep the password upgrade and token insertion atomic with account changes.
        $this->db->beginTransaction();
        $current=$this->access->one("SELECT password_hash FROM users WHERE user_id=? AND $key=? FOR UPDATE",[$id,$phone!==''?$phone:$email]);
        if (!$current || !hash_equals($old,$current['password_hash'])) {
            $this->db->rollBack();
            fail(401,'Please sign in again');
        }
        $user=(new UserController($this->db,$this->access))->find($id);
        if (!$user || !$user['is_active'] || !$user['role_active'] || !in_array((int)$user['role_id'],[1,2,3],true)) {
            $this->db->rollBack();
            fail(403,'Account is inactive');
        }
        if (password_needs_rehash($old,PASSWORD_DEFAULT)) {
            $this->db->prepare('UPDATE users SET password_hash=? WHERE user_id=?')->execute([password_hash($pass,PASSWORD_DEFAULT),$id]);
        }
        $token=bin2hex(random_bytes(32));
        $this->db->prepare('INSERT INTO api_sessions(token_hash,user_id,expires_at) VALUES(?,?,UTC_TIMESTAMP()+INTERVAL 12 HOUR)')
            ->execute([hash('sha256',$token),$id]);
        $this->db->commit();
        $user['token']=$token;
        $user['expires_in']=43200;
        Response::json(true,$user,'Login successful');
    }

    public function register(): never
    {
        $b=Response::getJsonBody();
        $a=$this->access;
        $role=(int)($b['role_id']??3);
        if (!in_array($role,[2,3],true) || ($role===2 && $a->role!==1)) fail(403,'Only an administrator can create agents');
        if ($a->role===2) $a->permission('can_add_people');
        if ($a->role===3) fail(403,'Sign out to register');
        $name=trim((string)($b['full_name']??''));
        $phone=trim((string)($b['phone']??''));
        $email=trim((string)($b['email']??'')) ?: null;
        $pass=(string)($b['password']??'');
        if (!$name || !preg_match('/^\d{10}$/D',$phone) || strlen($pass)<6 || strlen($pass)>72) fail(422,'Name, 10-digit phone and a 6–72 byte password are required');
        if ($email && !filter_var($email,FILTER_VALIDATE_EMAIL)) fail(422,'Invalid email');
        if ($role===3 && (int)($b['terms_accepted']??0)!==1) fail(422,'Please accept the terms');
        $area=[];
        foreach (['constituency_id','tehsil_id','panchayat_id','village_id'] as $key) $area[$key]=empty($b[$key])?null:(int)$b[$key];
        if (!$area['constituency_id']) fail(422,'Choose a constituency');
        $a->checkArea($area,true);
        $photo=$b['profile_image_path']??$b['profile_image_url']??'';
        UploadController::validatePath($photo,'images');
        $collector=$a->role===2 ? $a->id : null;
        $data=['role_id'=>$role,'full_name'=>$name,'email'=>$email,'phone'=>$phone,'country_code'=>'+91',
            'password_hash'=>password_hash($pass,PASSWORD_DEFAULT),'terms_accepted'=>(int)($role===3),
            'terms_accepted_at'=>$role===3?date('Y-m-d H:i:s'):null,'collected_by_agent_id'=>$collector]+$area;
        foreach (['father_name','ward_number'] as $k) {
            if (isset($b[$k]) && $a->has('users',$k)) $data[$k]=trim($b[$k]);
        }
        $photoKey=$a->media('profile_image');
        $saved=isset($_FILES['file'])?UploadController::save(true):null;
        $data[$photoKey]=$saved['url']??$photo;
        if (!$a->id && !$data[$photoKey]) fail(422,'Select a profile photo');
        try {
            $this->db->beginTransaction();
            $this->db->prepare('INSERT INTO users ('.implode(',',array_keys($data)).') VALUES ('.implode(',',array_fill(0,count($data),'?')).')')->execute(array_values($data));
            $id=(int)$this->db->lastInsertId();
            if ($role===2) {
                $this->db->prepare('INSERT INTO agent_permissions(agent_id,updated_by) VALUES (?,?)')->execute([$id,$a->id]);
                $this->db->prepare('INSERT INTO agent_assignments(agent_id,constituency_id,tehsil_id,panchayat_id,village_id,assigned_by) VALUES (?,?,?,?,?,?)')
                    ->execute([$id,...array_values($area),$a->id]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($saved) @unlink(__DIR__.'/../'.$saved['path']);
            throw $e;
        }
        Response::json(true,['user_id'=>$id],'Account created',201);
    }
}
