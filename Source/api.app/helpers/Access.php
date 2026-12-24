<?php
declare(strict_types=1);

function fail(int $code, string $message): never
{
    Response::json(false, null, $message, $code);
}

final class Access
{
    public const ADMIN = 1, AGENT = 2, CITIZEN = 3;
    public readonly int $id;
    public readonly int $role;
    public readonly array $user;
    private string $hash = '';
    private array $columns = [];

    public function __construct(private PDO $db)
    {
        $header = trim($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if ($header === '') $header = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($header === '' && function_exists('getallheaders')) {
            $headers = array_change_key_case(getallheaders() ?: [], CASE_LOWER);
            $header = trim($headers['authorization'] ?? '');
        }
        $row = [];
        if ($header !== '') {
            if (!preg_match('/^Bearer ([a-f0-9]{64})$/iD', $header, $m)) fail(401,'Invalid session');
            $this->hash = hash('sha256', $m[1]);
            $row = $this->one('SELECT u.user_id,u.role_id,u.constituency_id,u.tehsil_id,u.panchayat_id,u.village_id,u.collected_by_agent_id
                FROM api_sessions s JOIN users u ON u.user_id=s.user_id JOIN master_role r ON r.role_id=u.role_id
                WHERE s.token_hash=? AND s.expires_at>UTC_TIMESTAMP() AND u.is_active=1 AND r.is_active=1
                AND u.role_id IN (1,2,3)', [$this->hash]);
            if (!$row) fail(401,'Session expired. Sign in again.');
        }
        $this->user = $row;
        $this->id = (int)($row['user_id'] ?? 0);
        $this->role = (int)($row['role_id'] ?? 0);
    }

    public function one(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: [];
    }

    public function requireRole(int ...$roles): void
    {
        if (!$this->id) fail(401,'Please sign in');
        if (!in_array($this->role, $roles, true)) fail(403,'Permission denied');
    }

    public function permission(string $key): void
    {
        if ($this->role === self::ADMIN) return;
        $this->requireRole(self::AGENT);
        $permissions = $this->one('SELECT * FROM agent_permissions WHERE agent_id=?', [$this->id]);
        if (empty($permissions[$key])) fail(403,'Permission denied');
    }

    public function logout(): never
    {
        $this->requireRole(self::ADMIN, self::AGENT, self::CITIZEN);
        $this->db->prepare('DELETE FROM api_sessions WHERE token_hash=?')->execute([$this->hash]);
        Response::json(true, null, 'Signed out');
    }

    // Existing installations use either *_url or *_path. Never take a SQL identifier from JSON.
    public function has(string $table, string $column): bool
    {
        $this->columns[$table] ??= $this->db->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
        return in_array($column, $this->columns[$table], true);
    }

    public function media(string $key): string
    {
        return $key.($this->has($key === 'profile_image' ? 'users' : 'content_posts', $key.'_path') ? '_path' : '_url');
    }

    public function checkArea(array $area, bool $assigned=false): void
    {
        $parent = null;
        $keys = ['constituency','tehsil','panchayat','village'];
        foreach ($keys as $name) {
            $key = $name.'_id';
            if (!empty($area[$key])) {
                $record = $this->one("SELECT * FROM master_$name WHERE $key=? AND is_active=1", [$area[$key]]);
                if (!$record || ($parent && (int)$record[$parent] !== (int)($area[$parent] ?? 0))) {
                    fail(422,'Please select a valid location');
                }
            }
            $parent = $key;
        }
        if (!$assigned || $this->role !== self::AGENT) return;
        $stmt = $this->db->prepare('SELECT * FROM agent_assignments WHERE agent_id=?');
        $stmt->execute([$this->id]);
        $areas = $stmt->fetchAll();
        if (!$areas && !empty($this->user['constituency_id'])) $areas = [$this->user];
        foreach ($areas as $a) {
            foreach ($keys as $k) {
                $id = $k.'_id';
                if ($a[$id] !== null && (int)$a[$id] !== (int)($area[$id] ?? 0)) continue 2;
            }
            return;
        }
        fail(403,'Outside your assigned area');
    }
}
