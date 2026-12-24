<?php
declare(strict_types=1);

class Response
{
    public static function json(bool $status, mixed $data = null, string $message = '', int $code = 200, mixed $errors = null): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('Vary: Authorization');
        header('X-Content-Type-Options: nosniff');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');

        $payload = ['status' => $status];
        if ($data !== null) {
            $payload['data'] = $data;
        }
        if ($message !== '') {
            $payload['message'] = $message;
        }
        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function getJsonBody(): array
    {
        if (isset($_POST['payload'])) {
            $json = json_decode((string)$_POST['payload'], true);
            if (!is_array($json)) self::json(false, null, 'Invalid payload', 422);
            return $json;
        }
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
