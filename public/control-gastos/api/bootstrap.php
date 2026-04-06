<?php
declare(strict_types=1);

use App\Database;
use App\ApiAccessControl;
use PDO;
use RuntimeException;

/**
 * @param array<int, string> $candidates
 */
function require_first_existing(array $candidates): void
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
function load_app_config(): array
{
    $candidateConfigs = [
        __DIR__ . '/../../../config/config.php', // repo structure: public/control-gastos/api
        __DIR__ . '/../../config/config.php',    // deployed structure: control-gastos/api
    ];

    foreach ($candidateConfigs as $configPath) {
        if (is_file($configPath)) {
            $config = require $configPath;
            if (is_array($config)) {
                return $config;
            }
        }
    }

    throw new RuntimeException('No se pudo cargar la configuracion de base de datos.');
}

function control_gastos_pdo(): PDO
{
    require_first_existing([
        __DIR__ . '/../../../src/autoload.php', // repo structure
        __DIR__ . '/../../src/autoload.php',    // deployed structure
    ]);

    $config = load_app_config();
    $database = new Database($config['db']);
    $pdo = $database->pdo();

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS control_gastos_state (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            payload JSON NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    return $pdo;
}

/**
 * @return array<string, mixed>
 */
function control_gastos_policy(PDO $pdo): array
{
    static $cachedPolicy = null;

    if (is_array($cachedPolicy)) {
        return $cachedPolicy;
    }

    $cachedPolicy = ApiAccessControl::requireModulePolicy($pdo, 'control-gastos');
    return $cachedPolicy;
}

function control_gastos_scope_key(): string
{
    $scope = trim((string) ($_SERVER['HTTP_X_APP_SCOPE'] ?? ''));
    if ($scope === '') {
        $scope = trim((string) ($_GET['scope'] ?? ''));
    }

    if ($scope === '') {
        $scope = trim((string) ($_SERVER['HTTP_X_CONTROL_GASTOS_SCOPE'] ?? ''));
    }

    if ($scope === '') {
        $scope = 'operaciones';
    }

    return strtolower($scope);
}

function control_gastos_require_scope(PDO $pdo, string $scopeKey, string $ability): void
{
    $policy = control_gastos_policy($pdo);
    ApiAccessControl::requireScope($policy, $scopeKey, $ability);
}

function control_gastos_require_any_scope(PDO $pdo, array $scopeKeys, string $ability): void
{
    $policy = control_gastos_policy($pdo);
    ApiAccessControl::requireAnyScope($policy, $scopeKeys, $ability);
}

/**
 * @return array<string, mixed>
 */
function control_gastos_policy_payload(PDO $pdo): array
{
    return ApiAccessControl::publicPolicyPayload(control_gastos_policy($pdo));
}

/**
 * @param array<string, mixed> $payload
 */
function send_json(array $payload, int $statusCode = 200): never
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, PUT, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, If-Match, X-App-Scope, X-Control-Gastos-Scope, X-Control-Gastos-Version');
    header('Access-Control-Expose-Headers: ETag');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('CDN-Cache-Control: no-store');
    header('Surrogate-Control: no-store');
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
