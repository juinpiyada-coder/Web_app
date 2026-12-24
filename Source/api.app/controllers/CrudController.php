<?php
declare(strict_types=1);

final class CrudController
{
    // Table, primary key, parent filter and editable columns. All identifiers are fixed here.
    public const TABLES = [
        'roles'=>['master_role','role_id',null,'role_code role_name is_active'],
        'constituencies'=>['master_constituency','constituency_id',null,'name_en name_hi district_name is_active'],
        'tehsils'=>['master_tehsil','tehsil_id','constituency_id','name_en name_hi constituency_id is_active'],
        'panchayats'=>['master_panchayat','panchayat_id','tehsil_id','name_en name_hi tehsil_id is_active'],
        'villages'=>['master_village','village_id','panchayat_id','name_en name_hi panchayat_id is_active'],
        'agent-permissions'=>['agent_permissions','permission_id','agent_id','agent_id can_add_people can_edit_people can_upload_message can_upload_video can_export_data'],
        'agent-assignments'=>['agent_assignments','assignment_id','agent_id','agent_id constituency_id tehsil_id panchayat_id village_id'],
        'posts'=>['content_posts','post_id','status','agent_id post_type title message_body video_path thumbnail_path target_constituency_id status rejection_reason'],
        'slogans'=>['campaign_slogans','slogan_id','is_active','text_en text_hi display_order is_active'],
    ];

    public function __construct(private PDO $db, private Access $access) {}

    public function handle(string $name,string $method,?int $id): never
    {
        if (!isset(self::TABLES[$name])) fail(404,'Resource not found');
        [$table,$pk,$parent,$fields]=self::TABLES[$name];
        $a=$this->access;
        if ($method==='GET') $this->read($name,$table,$pk,$parent,$id);
        if ($method==='POST' && $name==='posts') $a->requireRole(1,2);
        else $a->requireRole(1);
        if (!in_array($method,['POST','PATCH','PUT','DELETE'],true)) fail(405,'Method not allowed');
        $existing=$id?$a->one("SELECT * FROM $table WHERE $pk=?",[$id]):[];
        if ($id && !$existing) fail(404,'Record not found');
        if ($name==='roles' && $id && $id<=3) fail(403,'Core roles cannot be changed');
        if ($method==='DELETE') {
            $this->db->prepare("DELETE FROM $table WHERE $pk=?")->execute([$id]);
            Response::json(true,null,'Deleted successfully');
        }
        $body=Response::getJsonBody();
        if ($name==='posts') {
            foreach (['video','thumbnail'] as $type) {
                if (array_key_exists($type.'_url',$body)) {
                    $body[$type.'_path']=$body[$type.'_url'];
                    unset($body[$type.'_url']);
                }
            }
        }
        unset($body[$pk],$body['approved_at'],$body['approved_by'],$body['assigned_by'],$body['updated_by'],$body['updated_at']);
        if (!$body || array_diff(array_keys($body),explode(' ',$fields))) fail(422,'Invalid fields');
        foreach ($body as $key=>$value) {
            if (!is_scalar($value) && $value!==null) fail(422,'Invalid value');
            if ((str_starts_with($key,'can_') || $key==='is_active') && !in_array($value,[0,1,'0','1'],true)) fail(422,'Invalid flag');
        }
        if ($name==='agent-permissions' || $name==='agent-assignments') {
            $merged=$body+$existing;
            if (!$a->one('SELECT user_id FROM users WHERE role_id=2 AND user_id=?',[$merged['agent_id']??0])) fail(422,'Select an agent');
            if ($name==='agent-assignments') {
                $a->checkArea($merged);
                $body['assigned_by']=$a->id;
            } else $body['updated_by']=$a->id;
        }
        if ($name==='posts') $body=$this->postData($body,$existing);
        if ($id) {
            $set=implode(',',array_map(fn($k)=>"$k=?",array_keys($body)));
            $this->db->prepare("UPDATE $table SET $set WHERE $pk=?")->execute([...array_values($body),$id]);
            Response::json(true,[$pk=>$id],'Updated successfully');
        }
        $sql="INSERT INTO $table (".implode(',',array_keys($body)).') VALUES ('.implode(',',array_fill(0,count($body),'?')).')';
        $this->db->prepare($sql)->execute(array_values($body));
        Response::json(true,[$pk=>(int)$this->db->lastInsertId()],'Created successfully',201);
    }

    private function postData(array $body,array $old): array
    {
        $a=$this->access;
        $type=$body['post_type']??$old['post_type']??'';
        if (!in_array($type,['VIDEO','MESSAGE'],true) || !trim((string)($body['title']??$old['title']??''))) fail(422,'Title and post type required');
        if (!$old) {
            $a->permission($type==='VIDEO'?'can_upload_video':'can_upload_message');
            $body['agent_id']=$a->id;
            $body['status']='PENDING';
            $body['rejection_reason']=null;
            if ($a->role===2) {
                $assigned=$a->one('SELECT constituency_id FROM agent_assignments WHERE agent_id=? ORDER BY assignment_id DESC LIMIT 1',[$a->id]);
                $body['target_constituency_id']=$assigned['constituency_id']??$a->user['constituency_id'];
                if (!$body['target_constituency_id']) fail(403,'No assigned area');
            }
        } else {
            unset($body['agent_id']);
            if (isset($body['status'])) {
                if (!in_array($body['status'],['PENDING','APPROVED','REJECTED'],true)) fail(422,'Invalid status');
                $reviewed=$body['status']!=='PENDING';
                $body['approved_by']=$reviewed?$a->id:null;
                $body['approved_at']=$reviewed?gmdate('Y-m-d H:i:s'):null;
                if ($body['status']!=='REJECTED') $body['rejection_reason']=null;
            }
        }
        foreach (['video'=>'videos','thumbnail'=>'images'] as $key=>$folder) {
            $field=$key.'_path';
            if (array_key_exists($field,$body)) {
                $value=$body[$field];
                UploadController::validatePath($value,$folder);
                unset($body[$field]);
                $body[$a->media($key)]=$value;
            }
        }
        if ($type==='VIDEO' && empty(($body+$old)[$a->media('video')])) fail(422,'Upload a video');
        if (!$body) fail(422,'No changes');
        return $body;
    }

    private function read(string $name,string $table,string $pk,?string $parent,?int $id): never
    {
        $a=$this->access;
        $filters=[]; $args=[];
        $sql="SELECT x.* FROM $table x";
        if ($id) { $filters[]="x.$pk=?"; $args[]=$id; }
        if ($parent && isset($_GET[$parent])) { $filters[]="x.$parent=?"; $args[]=$_GET[$parent]; }
        if ($name==='posts') {
            $a->requireRole(1,2,3);
            $video=$a->media('video'); $thumb=$a->media('thumbnail');
            $sql="SELECT x.*,x.$video AS video_path,x.$thumb AS thumbnail_path,u.full_name AS agent_name,c.name_en AS constituency_name
                FROM content_posts x JOIN users u ON x.agent_id=u.user_id
                LEFT JOIN master_constituency c ON x.target_constituency_id=c.constituency_id";
            if (isset($_GET['agent_id'])) { $filters[]='x.agent_id=?'; $args[]=(int)$_GET['agent_id']; }
            if ($a->role===3) {
                $filters[]="x.status='APPROVED' AND (x.target_constituency_id IS NULL OR x.target_constituency_id=?)";
                $args[]=$a->user['constituency_id'];
                if ($a->user['collected_by_agent_id']) {
                    $filters[]='x.agent_id=?'; $args[]=$a->user['collected_by_agent_id'];
                }
            }
        } elseif ($name==='agent-permissions' || $name==='agent-assignments') {
            $a->requireRole(1,2);
            if ($name==='agent-assignments') $sql='SELECT x.*, c.name_en AS constituency_name FROM agent_assignments x JOIN master_constituency c ON x.constituency_id=c.constituency_id';
        }
        elseif ($name==='roles') $a->requireRole(1);
        elseif ($a->role!==1) $filters[]='x.is_active=1';
        if ($a->role===2 && in_array($name,['posts','agent-permissions','agent-assignments'],true)) {
            $filters[]='x.agent_id=?'; $args[]=$a->id;
        }
        if ($filters) $sql.=' WHERE '.implode(' AND ',$filters);
        $sql.=$name==='slogans'?' ORDER BY x.display_order,x.slogan_id':" ORDER BY x.$pk DESC";
        $stmt=$this->db->prepare($sql);
        $stmt->execute($args);
        $result=$id?$stmt->fetch():$stmt->fetchAll();
        if ($id && !$result) fail(404,'Record not found');
        Response::json(true,$result);
    }
}
