<?php
declare(strict_types=1);

class Response
{
    public static function json(int $statusCode, array $payload): never
    {
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function setAuthCookie(string $token, int $expiresAt): void
    {
        setcookie('auth_token', $token, [
            'expires'  => $expiresAt,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => false,
        ]);
    }

    public static function clearAuthCookie(): void
    {
        setcookie('auth_token', '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => false,
        ]);
    }
}