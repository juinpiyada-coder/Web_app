<?php
declare(strict_types=1);

final class Database
{
    public function getConnection(): PDO
    {
        $values = [];
        foreach (is_file(__DIR__.'/../.env') ? file(__DIR__.'/../.env', FILE_IGNORE_NEW_LINES) : [] as $line) {
            if (!str_contains($line, '=') || str_starts_with(trim($line), '#')) continue;
            [$k, $v] = explode('=', $line, 2);
            $values[trim($k)] = trim(trim($v), "\"'");
        }
        $env = static fn($k, $default = '') => getenv($k) !== false ? getenv($k) : ($values[$k] ?? $default);
        $host = $env('DB_HOST', '127.0.0.1');
        $port = (int)$env('DB_PORT', '3306');
        $name = $env('DB_NAME');
        if (!$name || !$env('DB_USER')) throw new RuntimeException('Missing database configuration');
        $_ENV['PUBLIC_API_URL'] = $env('PUBLIC_API_URL', 'https://sktvikas.com/api.app');
        return new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $env('DB_USER'), $env('DB_PASS'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
    }
}
