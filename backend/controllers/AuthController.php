<?php
declare(strict_types=1);

class AuthController
{
    public function __construct(
        private mysqli $db,
        private AuthMiddleware $auth
    ) {}

    public function register(Request $request): void
    {
        $body     = $request->json();
        $name     = trim((string) ($body['name'] ?? ''));
        $email    = strtolower(trim((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');

        $errors = [];
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Name must be at least 2 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (strlen($password) < 6) {
            $errors['password'] = 'Password must be at least 6 characters.';
        }
        if ($errors) {
            Response::json(422, ['error' => 'Validation failed', 'fields' => $errors]);
        }

        $check = $this->db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->bind_param('s', $email);
        $check->execute();
        if ($check->get_result()->fetch_assoc()) {
            $check->close();
            Response::json(409, ['error' => 'Email is already registered']);
        }
        $check->close();

        $roleId = 1;
        $hash   = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $this->db->prepare('INSERT INTO users (role_id, name, email, password_hash) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('isss', $roleId, $name, $email, $hash);
        $stmt->execute();
        $userId = (int) $stmt->insert_id;
        $stmt->close();

        $user = ['id' => $userId, 'name' => $name, 'email' => $email, 'role' => 'user'];
        $this->auth->issueToken($user);

        Response::json(201, ['message' => 'Account created', 'user' => $user]);
    }

    public function login(Request $request): void
    {
        $body     = $request->json();
        $email    = strtolower(trim((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            Response::json(422, ['error' => 'Email and password are required']);
        }

        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email, u.password_hash, r.name AS role
             FROM users u
             INNER JOIN roles r ON u.role_id = r.id
             WHERE u.email = ? LIMIT 1'
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($password, $row['password_hash'])) {
            Response::json(401, ['error' => 'Invalid email or password']);
        }

        $user = [
            'id'    => (int) $row['id'],
            'name'  => $row['name'],
            'email' => $row['email'],
            'role'  => $row['role'],
        ];
        $this->auth->issueToken($user);

        Response::json(200, ['message' => 'Logged in', 'user' => $user]);
    }

    public function logout(): void
    {
        Response::clearAuthCookie();
        Response::json(200, ['message' => 'Logged out']);
    }

    public function me(): void
    {
        $user = $this->auth->authenticate();
        Response::json(200, ['user' => $user]);
    }
}