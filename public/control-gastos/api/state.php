<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/state-store.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

try {
    $pdo = control_gastos_pdo();
    control_gastos_ensure_storage_schema($pdo);
} catch (Throwable $exception) {
    send_json([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 500);
}

if ($method === 'GET') {
    try {
        $scopeKey = control_gastos_scope_key();
        control_gastos_require_scope($pdo, $scopeKey, 'view');

        $blob = control_gastos_read_blob_state($pdo);
        $normalized = control_gastos_read_normalized_state($pdo);

        $blobState = is_array($blob['state'] ?? null) ? $blob['state'] : null;
        $normalizedState = is_array($normalized) ? $normalized : null;
        $payload = $blobState;

        if (!control_gastos_has_business_data($payload) && control_gastos_has_business_data($normalizedState)) {
            $payload = $normalizedState;
            control_gastos_write_blob_state($pdo, $normalizedState);
        } elseif (control_gastos_has_business_data($payload) && !control_gastos_has_business_data($normalizedState)) {
            control_gastos_write_normalized_state($pdo, $payload);
        } elseif ($payload === null && $normalizedState !== null) {
            $payload = $normalizedState;
        }

        $stateVersion = control_gastos_state_version(is_array($payload) ? $payload : []);
        header('ETag: "' . $stateVersion . '"');

        send_json([
            'ok' => true,
            'state' => $payload,
            'updatedAt' => $blob['updatedAt'] ?? null,
            'version' => $stateVersion,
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
}

if ($method === 'PUT') {
    $rawBody = file_get_contents('php://input');
    $decoded = json_decode((string) $rawBody, true);

    if (!is_array($decoded)) {
        send_json([
            'ok' => false,
            'error' => 'Payload invalido.',
        ], 400);
    }

    try {
        $scopeKey = control_gastos_scope_key();
        control_gastos_require_scope($pdo, $scopeKey, 'edit');

        $forceEmpty = (string) ($_GET['force_empty'] ?? '') === '1'
            || (string) ($_SERVER['HTTP_X_CONTROL_GASTOS_FORCE_EMPTY'] ?? '') === '1';

        $blob = control_gastos_read_blob_state($pdo);
        $normalized = control_gastos_read_normalized_state($pdo);
        $existingState = is_array($blob['state'] ?? null) ? $blob['state'] : null;
        if (!control_gastos_has_business_data($existingState) && is_array($normalized)) {
            $existingState = $normalized;
        }
        $existingVersion = control_gastos_state_version(is_array($existingState) ? $existingState : []);

        $ifMatchRaw = (string) ($_SERVER['HTTP_IF_MATCH'] ?? $_SERVER['HTTP_X_CONTROL_GASTOS_VERSION'] ?? '');
        $ifMatch = trim($ifMatchRaw);
        if ($ifMatch !== '') {
            $ifMatch = trim($ifMatch, "\"' \t\n\r\0\x0B");
        }

        if ($ifMatch !== '' && $existingVersion !== '' && !hash_equals($existingVersion, $ifMatch)) {
            send_json([
                'ok' => false,
                'error' => 'Conflicto de version: el estado fue actualizado por otro usuario. Recarga y reintenta.',
                'details' => [
                    'serverVersion' => $existingVersion,
                ],
            ], 409);
        }

        $incomingVersion = control_gastos_state_version($decoded);
        if (hash_equals($existingVersion, $incomingVersion)) {
            header('ETag: "' . $existingVersion . '"');
            send_json([
                'ok' => true,
                'version' => $existingVersion,
                'noChanges' => true,
            ]);
        }

        if (
            !$forceEmpty
            && control_gastos_is_empty_write_payload($decoded)
            && control_gastos_has_business_data($existingState)
        ) {
            send_json([
                'ok' => false,
                'error' => 'Bloqueado para evitar perdida de datos: intento de escritura vacia sobre base con datos.',
                'details' => [
                    'incomingCounts' => control_gastos_payload_counts($decoded),
                    'existingCounts' => control_gastos_payload_counts($existingState),
                    'serverVersion' => $existingVersion,
                    'hint' => 'Si realmente deseas vaciar todo, reintenta con ?force_empty=1',
                ],
            ], 409);
        }

        control_gastos_write_all($pdo, $decoded, 'put', $existingState);
        $newVersion = $incomingVersion;
        header('ETag: "' . $newVersion . '"');
        send_json([
            'ok' => true,
            'version' => $newVersion,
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
}

send_json([
    'ok' => false,
    'error' => 'Metodo no permitido.',
], 405);
