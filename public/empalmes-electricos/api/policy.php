<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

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
    send_json(empalmes_policy_payload($pdo));
} catch (Throwable $exception) {
    send_json([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 403);
}

