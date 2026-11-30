<?php
declare(strict_types=1);

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class AuthMiddleware
{
    private string $secret;
    private int $ttl;

    public function __construct()
    {
        $this->secret = getenv('JWT_SECRET') ?: 'goqii_super_secret_jwt_key_2026';
        $this->ttl    = 86400; // 24 hours
    }

    public function issueToken(array $user): void
    {
        $now     = time();
        $expires = $now + $this->ttl;

        $token = JWT::encode([
            'sub'   => $user['id'],
            'email' => $user['email'],
            'name'  => $user['name'],
            'role'  => $user['role'],
            'iat'   => $now,
            'exp'   => $expires,
        ], $this->secret, 'HS256');

        Response::setAuthCookie($token, $expires);
    }

    public function authenticate(): array
    {
        $token = $_COOKIE['auth_token'] ?? null;

        if (!$token && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            if (preg_match('/Bearer\s+(\S+)/i', $_SERVER['HTTP_AUTHORIZATION'], $matches)) {
                $token = $matches[1];
            }
        }

        if (!$token) {
            Response::json(401, ['error' => 'Authentication required']);
        }

        try {
            $decoded = JWT::decode($token, new Key($this->secret, 'HS256'));
            return [
                'id'    => (int) $decoded->sub,
                'email' => (string) $decoded->email,
                'name'  => (string) $decoded->name,
                'role'  => (string) $decoded->role,
            ];
        } catch (Throwable $e) {
            Response::clearAuthCookie();
            Response::json(401, ['error' => 'Session expired or invalid token']);
        }
    }
}