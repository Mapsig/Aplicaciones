<?php
declare(strict_types=1);

namespace App;

use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private PDO $pdo;

    /**
     * @param array<string, string> $config
     */
    public function __construct(array $config)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? '3306',
            $config['name'] ?? '',
            $config['charset'] ?? 'utf8mb4'
        );

        try {
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];

            if (defined('PDO::MYSQL_ATTR_MAX_BUFFER_SIZE')) {
                // Avoid JSON truncation on large payloads (libmysql default can be 1MB).
                $options[PDO::MYSQL_ATTR_MAX_BUFFER_SIZE] = 16 * 1024 * 1024;
            }

            $this->pdo = new PDO(
                $dsn,
                $config['user'] ?? '',
                $config['password'] ?? '',
                $options
            );
        } catch (PDOException $exception) {
            throw new RuntimeException(
                'No fue posible conectar con MySQL. Revisa .env y permisos de base de datos.',
                0,
                $exception
            );
        }
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }
}
