<?php
declare(strict_types=1);

use App\Database;
use App\ApiAccessControl;
use PDO;
use RuntimeException;
use Throwable;

/**
 * @param array<int, string> $candidates
 */
function zener_ftth_require_first_existing(array $candidates): void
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
function zener_ftth_load_app_config(): array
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

function zener_ftth_require_autoload(): void
{
    zener_ftth_require_first_existing([
        __DIR__ . '/../../../src/autoload.php',
        __DIR__ . '/../../src/autoload.php',
    ]);
}

function zener_ftth_build_pdo(array $config): PDO
{
    zener_ftth_require_autoload();
    $database = new Database($config['db']);
    return $database->pdo();
}

/**
 * @param array<string, mixed> $storage
 * @return array<string, mixed>
 */
function zener_ftth_policy(array $storage): array
{
    static $cachedPolicy = null;

    if (is_array($cachedPolicy)) {
        return $cachedPolicy;
    }

    $pdo = $storage['pdo'] ?? null;
    if (!($pdo instanceof PDO)) {
        throw new RuntimeException('No se pudo validar permisos porque la base de datos no esta disponible.');
    }

    $cachedPolicy = ApiAccessControl::requireModulePolicy($pdo, 'zener-ftth-pmo');
    return $cachedPolicy;
}

/**
 * @param array<string, mixed> $storage
 */
function zener_ftth_require_scope(array $storage, string $scopeKey, string $ability): void
{
    $policy = zener_ftth_policy($storage);
    ApiAccessControl::requireScope($policy, $scopeKey, $ability);
}

/**
 * @param array<string, mixed> $storage
 * @param array<int, string> $scopeKeys
 */
function zener_ftth_require_any_scope(array $storage, array $scopeKeys, string $ability): void
{
    $policy = zener_ftth_policy($storage);
    ApiAccessControl::requireAnyScope($policy, $scopeKeys, $ability);
}

/**
 * @param array<string, mixed> $storage
 * @return array<string, mixed>
 */
function zener_ftth_policy_payload(array $storage): array
{
    return ApiAccessControl::publicPolicyPayload(zener_ftth_policy($storage));
}

function zener_ftth_request_method(): string
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

function zener_ftth_send_cors_headers(): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-User, X-App-Scope');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('CDN-Cache-Control: no-store');
    header('Surrogate-Control: no-store');
}

/**
 * @param array<string, mixed> $payload
 */
function zener_ftth_send_json(array $payload, int $statusCode = 200): never
{
    zener_ftth_send_cors_headers();
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function zener_ftth_send_error(string $message, int $statusCode = 400): never
{
    zener_ftth_send_json([
        'ok' => false,
        'error' => $message,
    ], $statusCode);
}

/**
 * @return array<string, mixed>
 */
function zener_ftth_read_json_input(): array
{
    $rawBody = file_get_contents('php://input');
    if (!is_string($rawBody) || trim($rawBody) === '') {
        return [];
    }

    $decoded = json_decode($rawBody, true);
    if (!is_array($decoded)) {
        zener_ftth_send_error('Payload invalido.', 400);
    }

    return $decoded;
}

function zener_ftth_resolve_request_path(): string
{
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path = parse_url($requestUri, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return '/';
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseDir = str_replace('\\', '/', dirname($scriptName));
    if ($baseDir !== '/' && $baseDir !== '.' && $baseDir !== '' && str_starts_with($path, $baseDir)) {
        $path = (string) substr($path, strlen($baseDir));
    }

    if (str_starts_with($path, '/index.php')) {
        $path = (string) substr($path, strlen('/index.php'));
    }

    $normalized = '/' . ltrim($path, '/');
    return $normalized === '//' ? '/' : $normalized;
}

function zener_ftth_send_binary(
    string $contentType,
    string $filename,
    string $data,
    int $statusCode = 200
): never {
    zener_ftth_send_cors_headers();
    http_response_code($statusCode);
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($data));
    echo $data;
    exit;
}

function zener_ftth_safe_string(mixed $value): string
{
    return trim((string) ($value ?? ''));
}

function zener_ftth_safe_int(mixed $value): int
{
    return (int) round((float) ($value ?? 0));
}

function zener_ftth_safe_float(mixed $value): float
{
    if (is_string($value)) {
        $value = str_replace(',', '.', trim($value));
    }

    return (float) ($value ?? 0);
}

function zener_ftth_now_iso(): string
{
    return date('Y-m-d\TH:i:s');
}

function zener_ftth_lower(string $value): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($value, 'UTF-8');
    }

    return strtolower($value);
}

function zener_ftth_upper(string $value): string
{
    if (function_exists('mb_strtoupper')) {
        return mb_strtoupper($value, 'UTF-8');
    }

    return strtoupper($value);
}

function zener_ftth_handle_options(): void
{
    if (zener_ftth_request_method() !== 'OPTIONS') {
        return;
    }

    zener_ftth_send_cors_headers();
    http_response_code(204);
    exit;
}

/**
 * @param callable():mixed $callback
 */
function zener_ftth_run_guarded(callable $callback): never
{
    try {
        $callback();
    } catch (RuntimeException $exception) {
        $message = $exception->getMessage();
        $lowerMessage = zener_ftth_lower($message);
        $isForbidden = str_contains($lowerMessage, 'permiso')
            || str_contains($lowerMessage, 'sesion')
            || str_contains($lowerMessage, 'iniciar sesion')
            || str_contains($lowerMessage, 'usuario');
        $statusCode = $isForbidden ? 403 : 400;
        zener_ftth_send_error($message, $statusCode);
    } catch (Throwable $exception) {
        zener_ftth_send_error($exception->getMessage() !== '' ? $exception->getMessage() : 'Error interno.', 500);
    }

    exit;
}
