<?php
declare(strict_types=1);

final class UserController
{
    public function __construct(private PDO $db, private Access $access) {}

    private function select(): string
    {
        $photo=$this->access->media('profile_image');
        $extra='';
        foreach (['father_name','ward_number'] as $col) {
            if ($this->access->has('users',$col)) $extra.=",u.$col";
        }
        return "SELECT u.user_id,u.role_id,u.full_name,u.phone,u.email,u.country_code,u.constituency_id,u.tehsil_id,
            u.panchayat_id,u.village_id,u.$photo AS profile_image_path,u.terms_accepted,u.terms_accepted_at,
            u.is_active,u.created_at,u.updated_at,u.collected_by_agent_id,a.full_name AS collected_by_agent_name,
            c.name_en AS constituency_name,t.name_en AS tehsil_name,p.name_en AS panchayat_name,v.name_en AS village_name,
            r.role_code,r.role_name,r.is_active AS role_active $extra
            FROM users u JOIN master_role r ON u.role_id=r.role_id
            LEFT JOIN users a ON u.collected_by_agent_id=a.user_id
            LEFT JOIN master_constituency c ON c.constituency_id=u.constituency_id
            LEFT JOIN master_tehsil t ON t.tehsil_id=u.tehsil_id
            LEFT JOIN master_panchayat p ON p.panchayat_id=u.panchayat_id
            LEFT JOIN master_village v ON v.village_id=u.village_id";
    }

    public function find(int $id): array
    {
        return $this->access->one($this->select().' WHERE u.user_id=?',[$id]);
    }

    public function handle(string $method, ?int $id): never
    {
        $a=$this->access;
        $a->requireRole(1,2,3);
        if ($method==='POST') {
            $a->requireRole(1,2);
            (new AuthController($this->db,$a))->register();
        }
        if (isset($_GET['export'])) $a->permission('can_export_data');
        $filter=[]; $args=[];
        if ($a->role===2) {
            $filter[]='u.collected_by_agent_id=? AND u.role_id=3';
            $args[]=$a->id;
        } elseif ($a->role===3) {
            $filter[]='u.user_id=?';
            $args[]=$a->id;
        }
        if ($id) {
            $filter[]='u.user_id=?';
            $args[]=$id;
        } elseif (isset($_GET['role_id'])) {
            $filter[]='u.role_id=?';
            $args[]=(int)$_GET['role_id'];
        }
        $stmt=$this->db->prepare($this->select().($filter?' WHERE '.implode(' AND ',$filter):'').' ORDER BY u.user_id DESC');
        $stmt->execute($args);
        $result=$id?$stmt->fetch():$stmt->fetchAll();
        if ($id && !$result) fail(404,'User not found');
        if ($method==='GET') Response::json(true,$result);
        if (!$id) fail(400,'Missing ID');
        if ($method==='DELETE') {
            $a->requireRole(1);
            if ((int)$result['role_id']===1) fail(403,'Administrator accounts cannot be removed here');
            $this->db->beginTransaction();
            $this->db->prepare('DELETE FROM api_sessions WHERE user_id=?')->execute([$id]);
            $this->db->prepare('DELETE FROM users WHERE user_id=?')->execute([$id]);
            $this->db->commit();
            Response::json(true,null,'User deleted');
        }
        if (!in_array($method,['PUT','PATCH'],true)) fail(405,'Method not allowed');
        $a->permission('can_edit_people');
        $body=Response::getJsonBody();
        $allowed=['full_name','email'];
        if ($a->role===1) {
            $allowed=array_merge($allowed,['phone','country_code','constituency_id','tehsil_id','panchayat_id','village_id','profile_image_path','is_active','password']);
            foreach (['father_name','ward_number'] as $col) if ($a->has('users',$col)) $allowed[]=$col;
        }
        if (!$body || array_diff(array_keys($body),$allowed)) fail(422,'Invalid update fields');
        if (isset($body['full_name']) && trim($body['full_name'])==='') fail(422,'Name is required');
        if (!empty($body['email']) && !filter_var($body['email'],FILTER_VALIDATE_EMAIL)) fail(422,'Invalid email');
        if (isset($body['phone']) && !preg_match('/^\d{10}$/D',$body['phone'])) fail(422,'Invalid phone');
        if (array_key_exists('is_active',$body) && ((int)$result['role_id']===1 || !in_array($body['is_active'],[0,1],true))) fail(422,'Invalid account change');
        if (isset($body['profile_image_path'])) {
            $photo=$body['profile_image_path'];
            UploadController::validatePath($photo,'images');
            unset($body['profile_image_path']);
            $body[$a->media('profile_image')]=$photo;
        }
        if (array_intersect(['constituency_id','tehsil_id','panchayat_id','village_id'],array_keys($body))) $a->checkArea($body+$result);
        if (array_key_exists('password',$body)) {
            if (strlen((string)$body['password'])<6 || strlen((string)$body['password'])>72) fail(422,'Invalid password length');
            $body['password_hash']=password_hash($body['password'],PASSWORD_DEFAULT);
            unset($body['password']);
        }
        $this->db->beginTransaction();
        $set=implode(',',array_map(fn($k)=>"$k=?",array_keys($body)));
        $this->db->prepare("UPDATE users SET $set,updated_at=CURRENT_TIMESTAMP WHERE user_id=?")->execute([...array_values($body),$id]);
        if (isset($body['password_hash']) || (isset($body['is_active']) && (int)$result['is_active'] !== $body['is_active'])) {
            $this->db->prepare('DELETE FROM api_sessions WHERE user_id=?')->execute([$id]);
        }
        $this->db->commit();
        Response::json(true,['user_id'=>$id],'User updated');
    }
}
