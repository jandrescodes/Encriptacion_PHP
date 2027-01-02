<?php

declare(strict_types=1);

namespace App\Config;

class Database
{
    private static ?\mysqli $instance = null;

    public static function getConnection(): \mysqli
    {
        if (self::$instance === null) {
            try {
                $conn = new \mysqli(
                    env('DB_HOST', 'localhost'),
                    env('DB_USERNAME', 'root'),
                    env('DB_PASSWORD', ''),
                    env('DB_DATABASE')
                );
                $conn->set_charset('utf8mb4');
            } catch (\mysqli_sql_exception $e) {
                error_log("DB connection failed: " . $e->getMessage());
                http_response_code(503);
                require __DIR__ . '/../../views/errors/500.php';
                exit;
            }

            self::$instance = $conn;
        }

        return self::$instance;
    }
}

$connection = Database::getConnection();
