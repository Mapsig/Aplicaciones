<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/state-store.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

try {
    $pdo = empalmes_pdo();
    empalmes_require_any_scope(
        $pdo,
        ['module', 'dashboard', 'seguimiento', 'calendario', 'ingreso', 'workflow', 'reportes'],
        'view'
    );
    empalmes_ensure_storage_schema($pdo);
    empalmes_seed_if_empty($pdo);
    $state = empalmes_read_state($pdo);
    $counts = empalmes_payload_counts($state);
    $now = $pdo->query('SELECT NOW() AS ts')->fetch(PDO::FETCH_ASSOC);

    send_json([
        'ok' => true,
        'database' => 'connected',
        'timestamp' => is_array($now) ? ($now['ts'] ?? null) : null,
        'counts' => $counts,
        'api' => 'ready',
    ]);
} catch (Throwable $exception) {
    $errorMessage = $exception->getMessage();
    $errorLower = strtolower($errorMessage);
    $statusCode = (
        str_contains($errorLower, 'permiso')
        || str_contains($errorLower, 'sesion')
        || str_contains($errorLower, 'iniciar sesion')
        || str_contains($errorLower, 'usuario')
    ) ? 403 : 500;
    send_json([
        'ok' => false,
        'database' => 'error',
        'error' => $errorMessage,
    ], $statusCode);
}
