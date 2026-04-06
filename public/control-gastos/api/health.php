<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

try {
    $pdo = control_gastos_pdo();
    control_gastos_require_any_scope(
        $pdo,
        ['module', 'dashboard', 'operaciones', 'gastos', 'plan_ingresos', 'seguimiento', 'calendario'],
        'view'
    );
    $pdo->query('SELECT 1');
    send_json([
        'ok' => true,
        'database' => 'connected',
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
