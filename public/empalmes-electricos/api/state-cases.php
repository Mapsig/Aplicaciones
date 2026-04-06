<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/state-store.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

if ($method !== 'PUT') {
    send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
}

$rawBody = file_get_contents('php://input');
$decoded = json_decode((string) $rawBody, true);
if (!is_array($decoded) || !array_key_exists('cases', $decoded) || !is_array($decoded['cases'])) {
    send_json([
        'ok' => false,
        'error' => "El campo 'cases' debe ser un arreglo.",
    ], 400);
}

try {
    $pdo = empalmes_pdo();
    empalmes_require_scope($pdo, 'ingreso', 'edit');
    empalmes_ensure_storage_schema($pdo);
    empalmes_seed_if_empty($pdo);
    $existing = empalmes_read_state($pdo);
    $incomingCases = array_values($decoded['cases']);

    $forceEmpty = (string) ($_GET['force_empty'] ?? '') === '1'
        || (string) ($_SERVER['HTTP_X_EMPALMES_FORCE_EMPTY'] ?? '') === '1';

    if (!$forceEmpty && $incomingCases === [] && $existing['cases'] !== []) {
        send_json([
            'ok' => false,
            'error' => 'Bloqueado para evitar perdida de datos: intento de escritura vacia sobre base con datos.',
            'details' => [
                'incomingCount' => count($incomingCases),
                'existingCount' => count($existing['cases']),
                'hint' => 'Si realmente deseas vaciar casos, reintenta con ?force_empty=1',
            ],
        ], 409);
    }

    empalmes_write_cases($pdo, $incomingCases, 'put_cases');
    send_json([
        'ok' => true,
        'count' => count($incomingCases),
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
