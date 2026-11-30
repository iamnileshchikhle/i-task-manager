<?php
declare(strict_types=1);

$autoloadPaths = [
    '/var/www/vendor/autoload.php',
    __DIR__ . '/vendor/autoload.php',
];

$autoloadLoaded = false;
foreach ($autoloadPaths as $path) {
    if (is_file($path)) {
        require_once $path;
        $autoloadLoaded = true;
        break;
    }
}

if (!$autoloadLoaded) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'error' => 'Missing Composer autoloader. Run `composer install` in backend/ or start via Docker Compose.'
    ]);
    exit;
}

\Dotenv\Dotenv::createUnsafeImmutable(__DIR__)->safeLoad();

require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/core/Response.php';
require_once __DIR__ . '/core/Request.php';
require_once __DIR__ . '/core/Router.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/TaskController.php';

// CORS & Security Headers
$allowedOrigins = ['http://localhost:5173', 'http://127.0.0.1:5173'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
header('Access-Control-Allow-Origin: ' . (in_array($origin, $allowedOrigins, true) ? $origin : 'http://localhost:5173'));
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Bootstrap Dependencies
$db             = Database::getConnection();
$authMiddleware = new AuthMiddleware();
$authController = new AuthController($db, $authMiddleware);
$taskController = new TaskController($db, $authMiddleware);

$router = new Router();

// Health Check
$router->get('/api/health', fn() => Response::json(200, ['status' => 'ok', 'timestamp' => gmdate('c')]));

// Auth Routes
$router->post('/api/register', fn(Request $req) => $authController->register($req));
$router->post('/api/login',    fn(Request $req) => $authController->login($req));
$router->post('/api/logout',   fn()             => $authController->logout());
$router->get('/api/me',        fn()             => $authController->me());

// Task & Audit Routes
$router->get('/api/tasks/summary',  fn()                          => $taskController->summary());
$router->get('/api/tasks',          fn(Request $req)              => $taskController->index($req));
$router->post('/api/tasks',         fn(Request $req)              => $taskController->store($req));
$router->put('/api/tasks/{id}',     fn(Request $req, int $id)     => $taskController->update($req, $id));
$router->delete('/api/tasks/{id}',  fn(Request $req, int $id)     => $taskController->destroy($req, $id));
$router->get('/api/audit-logs',     fn()                          => $taskController->auditLogs());

$router->dispatch(new Request());