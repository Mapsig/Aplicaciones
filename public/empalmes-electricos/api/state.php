<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/state-store.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

if ($method !== 'GET') {
    send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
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

    send_json([
        'ok' => true,
        'cases' => $state['cases'],
        'workflowRules' => $state['workflowRules'],
        'minuteMeetings' => $state['minuteMeetings'],
        'updatedAt' => empalmes_state_updated_at($pdo),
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
        'error' => $errorMessage,
    ], $statusCode);
}
