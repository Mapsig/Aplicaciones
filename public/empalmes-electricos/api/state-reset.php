<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/state-store.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

if ($method !== 'POST') {
    send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
}

try {
    $pdo = empalmes_pdo();
    empalmes_require_scope($pdo, 'workflow', 'edit');
    empalmes_ensure_storage_schema($pdo);
    empalmes_reset_state($pdo, 'reset');

    send_json([
        'ok' => true,
        'message' => 'Datos reiniciados en cero.',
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
