<?php
declare(strict_types=1);

class TaskController
{
    public function __construct(
        private mysqli $db,
        private AuthMiddleware $auth
    ) {}

    public function summary(): void
    {
        $user    = $this->auth->authenticate();
        $isAdmin = $user['role'] === 'admin';
        $counts  = ['total' => 0, 'todo' => 0, 'in-progress' => 0, 'done' => 0];

        if ($isAdmin) {
            $res = $this->db->query('SELECT status, COUNT(*) AS cnt FROM tasks GROUP BY status');
        } else {
            $stmt = $this->db->prepare('SELECT status, COUNT(*) AS cnt FROM tasks WHERE user_id = ? GROUP BY status');
            $stmt->bind_param('i', $user['id']);
            $stmt->execute();
            $res = $stmt->get_result();
        }

        while ($row = $res->fetch_assoc()) {
            $status = $row['status'];
            $cnt    = (int) $row['cnt'];
            if (isset($counts[$status])) {
                $counts[$status] = $cnt;
            }
            $counts['total'] += $cnt;
        }

        if (isset($stmt)) {
            $stmt->close();
        }

        Response::json(200, ['summary' => $counts]);
    }

    public function index(Request $request): void
    {
        $user    = $this->auth->authenticate();
        $isAdmin = $user['role'] === 'admin';
        $status  = trim((string) $request->query('status', ''));

        if ($status !== '' && !in_array($status, ['todo', 'in-progress', 'done'], true)) {
            Response::json(422, ['error' => 'Invalid status filter']);
        }

        $page   = max(1, (int) $request->query('page', 1));
        $limit  = min(50, max(1, (int) $request->query('limit', 5)));
        $offset = ($page - 1) * $limit;

        $where  = [];
        $types  = '';
        $params = [];

        if (!$isAdmin) {
            $where[]  = 't.user_id = ?';
            $types   .= 'i';
            $params[] = $user['id'];
        }
        if ($status !== '') {
            $where[]  = 't.status = ?';
            $types   .= 's';
            $params[] = $status;
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $this->db->prepare("SELECT COUNT(*) AS total FROM tasks t $whereSql");
        if ($types !== '') {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $totalItems = (int) $countStmt->get_result()->fetch_assoc()['total'];
        $countStmt->close();

        $sql = "SELECT t.id, t.user_id, u.name AS owner_name, u.email AS owner_email,
                       t.title, t.description, t.status, t.priority, t.due_date,
                       t.created_at, t.updated_at
                FROM tasks t
                INNER JOIN users u ON t.user_id = u.id
                $whereSql
                ORDER BY t.created_at DESC, t.id DESC
                LIMIT ? OFFSET ?";

        $dataTypes  = $types . 'ii';
        $dataParams = [...$params, $limit, $offset];

        $stmt = $this->db->prepare($sql);
        $stmt->bind_param($dataTypes, ...$dataParams);
        $stmt->execute();
        $res = $stmt->get_result();

        $tasks = [];
        while ($row = $res->fetch_assoc()) {
            $row['id']      = (int) $row['id'];
            $row['user_id'] = (int) $row['user_id'];
            $tasks[]        = $row;
        }
        $stmt->close();

        Response::json(200, [
            'tasks'      => $tasks,
            'pagination' => [
                'page'        => $page,
                'limit'       => $limit,
                'total_items' => $totalItems,
                'total_pages' => max(1, (int) ceil($totalItems / $limit)),
            ],
        ]);
    }

    public function store(Request $request): void
    {
        $user = $this->auth->authenticate();
        $body = $request->json();

        $title       = trim((string) ($body['title'] ?? ''));
        $description = isset($body['description']) ? trim((string) $body['description']) : null;
        $status      = trim((string) ($body['status'] ?? 'todo'));
        $priority    = trim((string) ($body['priority'] ?? 'medium'));
        $dueDate     = isset($body['due_date']) && trim((string) $body['due_date']) !== ''
            ? trim((string) $body['due_date'])
            : null;

        $errors = $this->validate($title, $status, $priority, $dueDate);
        if ($errors) {
            Response::json(422, ['error' => 'Validation failed', 'fields' => $errors]);
        }

        $stmt = $this->db->prepare(
            'INSERT INTO tasks (user_id, title, description, status, priority, due_date) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('isssss', $user['id'], $title, $description, $status, $priority, $dueDate);
        $stmt->execute();
        $newId = (int) $stmt->insert_id;
        $stmt->close();

        Response::json(201, [
            'message' => 'Task created',
            'task'    => $this->fetchById($newId),
        ]);
    }

    public function update(Request $request, int $taskId): void
    {
        $user     = $this->auth->authenticate();
        $existing = $this->findOrFail($taskId);
        $isAdmin  = $user['role'] === 'admin';
        $isOwner  = (int) $existing['user_id'] === $user['id'];

        if (!$isAdmin && !$isOwner) {
            Response::json(403, ['error' => 'Forbidden: Cannot edit another user\'s task']);
        }

        $body        = $request->json();
        $title       = array_key_exists('title', $body) ? trim((string) $body['title']) : $existing['title'];
        $description = array_key_exists('description', $body)
            ? ($body['description'] !== null ? trim((string) $body['description']) : null)
            : $existing['description'];
        $status      = array_key_exists('status', $body) ? trim((string) $body['status']) : $existing['status'];
        $priority    = array_key_exists('priority', $body) ? trim((string) $body['priority']) : $existing['priority'];
        $dueDate     = array_key_exists('due_date', $body)
            ? (trim((string) $body['due_date']) !== '' ? trim((string) $body['due_date']) : null)
            : $existing['due_date'];

        $errors = $this->validate($title, $status, $priority, $dueDate);
        if ($errors) {
            Response::json(422, ['error' => 'Validation failed', 'fields' => $errors]);
        }

        $stmt = $this->db->prepare(
            'UPDATE tasks SET title = ?, description = ?, status = ?, priority = ?, due_date = ? WHERE id = ?'
        );
        $stmt->bind_param('sssssi', $title, $description, $status, $priority, $dueDate, $taskId);
        $stmt->execute();
        $stmt->close();

        if ($isAdmin && !$isOwner) {
            $this->logAudit($user['id'], 'ADMIN_UPDATE_TASK', $taskId, [
                'target_owner_id' => (int) $existing['user_id'],
                'old_status'      => $existing['status'],
                'new_status'      => $status,
            ]);
        }

        Response::json(200, [
            'message' => 'Task updated',
            'task'    => $this->fetchById($taskId),
        ]);
    }

    public function destroy(Request $request, int $taskId): void
    {
        $user     = $this->auth->authenticate();
        $existing = $this->findOrFail($taskId);
        $isAdmin  = $user['role'] === 'admin';
        $isOwner  = (int) $existing['user_id'] === $user['id'];

        if (!$isAdmin && !$isOwner) {
            Response::json(403, ['error' => 'Forbidden: Cannot delete another user\'s task']);
        }

        $stmt = $this->db->prepare('DELETE FROM tasks WHERE id = ?');
        $stmt->bind_param('i', $taskId);
        $stmt->execute();
        $stmt->close();

        if ($isAdmin && !$isOwner) {
            $this->logAudit($user['id'], 'ADMIN_DELETE_TASK', $taskId, [
                'target_owner_id' => (int) $existing['user_id'],
                'deleted_title'   => $existing['title'],
            ]);
        }

        Response::json(200, ['message' => 'Task deleted', 'id' => $taskId]);
    }

    public function auditLogs(): void
    {
        $user = $this->auth->authenticate();
        if ($user['role'] !== 'admin') {
            Response::json(403, ['error' => 'Admin access required']);
        }

        $res = $this->db->query(
            'SELECT a.id, a.actor_user_id, u.name AS actor_name, a.action, a.target_task_id, a.details, a.created_at
             FROM audit_logs a
             INNER JOIN users u ON a.actor_user_id = u.id
             ORDER BY a.created_at DESC LIMIT 50'
        );

        $logs = [];
        while ($row = $res->fetch_assoc()) {
            $row['id']             = (int) $row['id'];
            $row['actor_user_id']  = (int) $row['actor_user_id'];
            $row['target_task_id'] = (int) $row['target_task_id'];
            $row['details']        = $row['details'] ? json_decode($row['details'], true) : null;
            $logs[]                = $row;
        }

        Response::json(200, ['audit_logs' => $logs]);
    }

    private function findOrFail(int $taskId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM tasks WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $taskId);
        $stmt->execute();
        $task = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$task) {
            Response::json(404, ['error' => 'Task not found']);
        }
        return $task;
    }

    private function fetchById(int $taskId): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id, t.user_id, u.name AS owner_name, u.email AS owner_email,
                    t.title, t.description, t.status, t.priority, t.due_date,
                    t.created_at, t.updated_at
             FROM tasks t
             INNER JOIN users u ON t.user_id = u.id
             WHERE t.id = ?'
        );
        $stmt->bind_param('i', $taskId);
        $stmt->execute();
        $task = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $task['id']      = (int) $task['id'];
        $task['user_id'] = (int) $task['user_id'];
        return $task;
    }

    private function validate(string $title, string $status, string $priority, ?string $dueDate): array
    {
        $errors = [];
        if ($title === '' || mb_strlen($title) > 255) {
            $errors['title'] = 'Title is required (max 255 characters).';
        }
        if (!in_array($status, ['todo', 'in-progress', 'done'], true)) {
            $errors['status'] = 'Invalid status.';
        }
        if (!in_array($priority, ['low', 'medium', 'high'], true)) {
            $errors['priority'] = 'Invalid priority.';
        }
        if ($dueDate !== null) {
            $dt = DateTime::createFromFormat('Y-m-d', $dueDate);
            if (!$dt || $dt->format('Y-m-d') !== $dueDate) {
                $errors['due_date'] = 'Due date must be YYYY-MM-DD.';
            }
        }
        return $errors;
    }

    private function logAudit(mysqli $db, int $actorId, string $action, int $taskId, array $details): void
    {
        $json = json_encode($details, JSON_UNESCAPED_UNICODE);
        $stmt = $db->prepare('INSERT INTO audit_logs (actor_user_id, action, target_task_id, details) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('isis', $actorId, $action, $taskId, $json);
        $stmt->execute();
        $stmt->close();
    }
}