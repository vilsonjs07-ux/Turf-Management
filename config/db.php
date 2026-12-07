<?php
/**
 * Database Connection Factory (PDO - MySQL 8+ / MariaDB).
 *
 * Guarantees:
 * - UTF-8mb4 encoding
 * - Real prepared statements (ATTR_EMULATE_PREPARES = false)
 * - Exceptions on SQL errors
 * - UTC session timezone (+00:00) for all timestamps
 * - Strict SQL mode
 */

declare(strict_types=1);

require_once __DIR__ . '/constants.php';

if (!function_exists('getDB')) {
    /**
     * Returns a shared PDO instance for the current request/CLI run.
     *
     * @throws RuntimeException When the database connection fails.
     */
    function getDB(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $host = (string) env('DB_HOST', '127.0.0.1');
        $port = (string) env('DB_PORT', '3306');
        $dbName = (string) env('DB_NAME', 'mahix_turf');
        $user = (string) env('DB_USER', 'root');
        $pass = (string) env('DB_PASS', '');
        $charset = (string) env('DB_CHARSET', 'utf8mb4');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $host,
            $port,
            $dbName,
            $charset
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        try {
            $pdo = new PDO($dsn, $user, $pass, $options);
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec(
                "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'"
            );
        } catch (PDOException $e) {
            error_log('[DB Connection Error] ' . $e->getMessage());
            if (APP_DEBUG && APP_ENV !== 'production') {
                throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
            }
            throw new RuntimeException('Database service is temporarily unavailable.', 0, $e);
        }

        return $pdo;
    }
}
