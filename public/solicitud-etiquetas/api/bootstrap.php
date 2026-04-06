<?php
declare(strict_types=1);

use App\ApiAccessControl;
use App\Database;
use PDO;
use RuntimeException;

/**
 * @param array<int, string> $candidates
 */
function ims_labels_require_first_existing(array $candidates): void
{
    foreach ($candidates as $path) {
        if (is_file($path)) {
            require_once $path;
            return;
        }
    }

    throw new RuntimeException('No se encontro bootstrap de la aplicacion.');
}

/**
 * @return array<string, mixed>
 */
function ims_labels_load_config(): array
{
    $candidateConfigs = [
        __DIR__ . '/../../../config/config.php',
        __DIR__ . '/../../config/config.php',
    ];

    foreach ($candidateConfigs as $configPath) {
        if (!is_file($configPath)) {
            continue;
        }

        $config = require $configPath;
        if (is_array($config)) {
            return $config;
        }
    }

    throw new RuntimeException('No se pudo cargar la configuracion de base de datos.');
}

function ims_labels_require_autoload(): void
{
    ims_labels_require_first_existing([
        __DIR__ . '/../../../src/autoload.php',
        __DIR__ . '/../../src/autoload.php',
    ]);
}

function ims_labels_pdo(): PDO
{
    ims_labels_require_autoload();
    $config = ims_labels_load_config();

    $database = new Database($config['db']);
    $pdo = $database->pdo();

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ims_label_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_number VARCHAR(120) NOT NULL,
            request_period VARCHAR(80) NOT NULL,
            client_name VARCHAR(120) NOT NULL,
            manufacturer_name VARCHAR(120) NULL,
            contractor_name VARCHAR(120) NOT NULL,
            default_color VARCHAR(40) NOT NULL DEFAULT 'AZUL',
            default_observation VARCHAR(255) NULL,
            source_sheet VARCHAR(120) NULL,
            created_by_user_id INT UNSIGNED NULL,
            created_by_name VARCHAR(120) NULL,
            created_by_email VARCHAR(160) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_ilr_order_created (order_number, created_at),
            KEY idx_ilr_created (created_at),
            KEY idx_ilr_created_by (created_by_user_id),
            CONSTRAINT fk_ilr_created_by FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS ims_label_request_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            request_id BIGINT UNSIGNED NOT NULL,
            line_1 VARCHAR(180) NOT NULL,
            line_2 VARCHAR(180) NOT NULL,
            line_3 VARCHAR(180) NULL,
            quantity INT UNSIGNED NOT NULL DEFAULT 1,
            color VARCHAR(40) NOT NULL DEFAULT 'AZUL',
            observation VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_ilri_request_sort (request_id, sort_order, id),
            CONSTRAINT fk_ilri_request FOREIGN KEY (request_id) REFERENCES ims_label_requests(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    return $pdo;
}

/**
 * @return array<string, mixed>
 */
function ims_labels_policy(PDO $pdo): array
{
    static $cachedPolicy = null;

    if (is_array($cachedPolicy)) {
        return $cachedPolicy;
    }

    $cachedPolicy = ApiAccessControl::requireModulePolicy($pdo, 'solicitud-etiquetas');
    return $cachedPolicy;
}

/**
 * @return array<string, mixed>
 */
function ims_labels_policy_payload(PDO $pdo): array
{
    return ApiAccessControl::publicPolicyPayload(ims_labels_policy($pdo));
}

function ims_labels_require_scope(PDO $pdo, string $scopeKey, string $ability): void
{
    ApiAccessControl::requireScope(ims_labels_policy($pdo), $scopeKey, $ability);
}

/**
 * @param array<int, string> $scopeKeys
 */
function ims_labels_require_any_scope(PDO $pdo, array $scopeKeys, string $ability): void
{
    ApiAccessControl::requireAnyScope(ims_labels_policy($pdo), $scopeKeys, $ability);
}

function ims_labels_method(): string
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

function ims_labels_send_cors_headers(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('CDN-Cache-Control: no-store');
    header('Surrogate-Control: no-store');
}

/**
 * @param array<string, mixed> $payload
 */
function ims_labels_send_json(array $payload, int $statusCode = 200): never
{
    ims_labels_send_cors_headers();
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ims_labels_handle_options(): void
{
    if (ims_labels_method() !== 'OPTIONS') {
        return;
    }

    ims_labels_send_cors_headers();
    http_response_code(204);
    exit;
}

/**
 * @return array<string, mixed>
 */
function ims_labels_read_json(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Payload JSON invalido.');
    }

    return $decoded;
}

function ims_labels_upper(mixed $value): string
{
    $raw = trim((string) ($value ?? ''));
    if ($raw === '') {
        return '';
    }

    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($raw, 'UTF-8');
    }

    return strtoupper($raw);
}

function ims_labels_strlen(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }

    return strlen($value);
}

function ims_labels_limit(mixed $value, int $default = 80, int $max = 300): int
{
    $limit = (int) ($value ?? $default);
    if ($limit <= 0) {
        $limit = $default;
    }
    if ($limit > $max) {
        $limit = $max;
    }

    return $limit;
}

/**
 * @return array{id:int,name:string,email:string}
 */
function ims_labels_session_user(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $sessionUser = $_SESSION['auth_user'] ?? null;
    if (!is_array($sessionUser)) {
        throw new RuntimeException('Debes iniciar sesion para continuar.');
    }

    $id = (int) ($sessionUser['id'] ?? 0);
    if ($id <= 0) {
        throw new RuntimeException('Sesion de usuario invalida.');
    }

    return [
        'id' => $id,
        'name' => trim((string) ($sessionUser['name'] ?? '')),
        'email' => trim((string) ($sessionUser['email'] ?? '')),
    ];
}
