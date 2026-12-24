<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__.'/config/Database.php';
require_once __DIR__.'/helpers/Response.php';
require_once __DIR__.'/helpers/Access.php';
foreach (['Auth','User','Crud','Upload'] as $name) require_once __DIR__."/controllers/{$name}Controller.php";

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') Response::json(true, null, 'OK');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$dir = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($dir && str_starts_with($path, $dir.'/')) $path = substr($path,strlen($dir));
$segments = explode('/',trim($path,'/'));
while (in_array($segments[0] ?? '', ['php_api','api','api.app','index.php'], true)) array_shift($segments);
$resource = $segments[0] ?? '';
$sub = $segments[1] ?? null;
if (count($segments)>2) fail(404,'Not found');
if ($resource === '') {
    $endpoints = ['POST /auth/login','POST /auth/register','POST /auth/logout','POST /upload','GET /app-version.json'];
    foreach (array_merge(['users'],array_keys(CrudController::TABLES)) as $name) {
        $endpoints[] = "GET|POST /$name";
        $endpoints[] = "GET|PUT|PATCH|DELETE /$name/{id}";
    }
    try {
        $db=(new Database())->getConnection();
        $db->query('SELECT token_hash,user_id,expires_at FROM api_sessions LIMIT 0');
        $db->query('SELECT bucket,hits,expires_at FROM api_rate_limits LIMIT 0');
        $db->query('SELECT user_id,password_hash,role_id,father_name,ward_number,collected_by_agent_id FROM users LIMIT 0');
        $db->query('SELECT agent_id,can_add_people,can_edit_people,can_upload_message,can_upload_video,can_export_data FROM agent_permissions LIMIT 0');
        $db->query('SELECT agent_id,constituency_id FROM agent_assignments LIMIT 0');
        $db->query('SELECT agent_id,post_type,status,target_constituency_id FROM content_posts LIMIT 0');
        $db->query('SELECT slogan_id,text_en,text_hi,display_order,is_active FROM campaign_slogans LIMIT 0');
        $db->query('SELECT role_code,role_name,is_active FROM master_role LIMIT 0');
        $db->query('SELECT phone,email,full_name,country_code,is_active,terms_accepted,terms_accepted_at,created_at,updated_at,
            constituency_id,tehsil_id,panchayat_id,village_id FROM users LIMIT 0');
        foreach (['constituency','tehsil','panchayat','village'] as $area) {
            $db->query("SELECT {$area}_id,name_en FROM master_{$area} LIMIT 0");
        }
        $media=$db->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
        if (!array_intersect(['profile_image_path','profile_image_url'],$media)) fail(503,'App database upgrade pending');
        $roles=$db->query('SELECT role_code FROM master_role WHERE role_id IN (1,2,3) ORDER BY role_id')->fetchAll(PDO::FETCH_COLUMN);
        if ($roles!==['SUPER_ADMIN','AGENT','PEOPLE']) fail(503,'Role configuration incomplete');
    } catch (Throwable $e) { fail(503,'App database upgrade pending'); }
    Response::json(true, ['endpoints'=>$endpoints, 'session'=>'bearer-v1', 'portal'=>'skt-v1', 'release'=>'skt-session-2'], 'HP Constituency API is running');
}
if ($resource !== 'auth' && $sub !== null && !preg_match('/^[1-9][0-9]*$/D',$sub)) fail(404,'Invalid ID');
$id = $sub === null ? null : (int)$sub;
if (($method === 'POST' && $resource !== 'auth' && $id) ||
    (in_array($method,['PUT','PATCH','DELETE'],true) && !$id)) fail(405,'Invalid method for route');
try {
    $db = (new Database())->getConnection();
    $access = new Access($db);
    if ($resource === 'auth') {
        if ($method !== 'POST') fail(405,'Method not allowed');
        $controller = new AuthController($db,$access);
        match ($sub) {
            'login' => $controller->login(),
            'register' => $controller->register(),
            'logout' => $access->logout(),
            default => fail(404,'Not found'),
        };
    }
    if ($resource === 'upload') {
        if ($method !== 'POST') fail(405,'Method not allowed');
        $image = ($_POST['type'] ?? 'video') === 'image';
        $access->permission($image ? 'can_add_people' : 'can_upload_video');
        Response::json(true,UploadController::save($image),'Uploaded',201);
    }
    if ($resource === 'users') (new UserController($db,$access))->handle($method,$id);
    (new CrudController($db,$access))->handle($resource,$method,$id);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('Ahitan API '.$resource.' '.get_class($e).' '.$e->getCode().' at '.basename($e->getFile()).':'.$e->getLine());
    if ($e instanceof PDOException && $e->getCode() === '23000') fail(409,'Duplicate record or invalid reference. Check your details.');
    if ($e instanceof PDOException && str_starts_with((string)$e->getCode(),'22')) fail(422,'Invalid field value');
    fail(500,$e->getMessage());
}
