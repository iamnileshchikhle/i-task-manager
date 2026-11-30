<?php
declare(strict_types=1);

class Database
{
    private static ?mysqli $connection = null;

    public static function getConnection(): mysqli
    {
        if (self::$connection instanceof mysqli) {
            return self::$connection;
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $host = getenv('DB_HOST') ?: 'db';
        $port = (int) (getenv('DB_PORT') ?: 3306);
        $name = getenv('DB_NAME') ?: 'i_task_manager';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: 'rootpassword';

        try {
            $mysqli = new mysqli($host, $user, $pass, $name, $port);
            $mysqli->set_charset('utf8mb4');
            self::$connection = $mysqli;
            return self::$connection;
        } catch (mysqli_sql_exception $e) {
            Response::json(500, ['error' => 'Database connection failed']);
        }
    }
}