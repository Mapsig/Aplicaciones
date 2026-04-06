<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

ims_labels_handle_options();

if (ims_labels_method() !== 'GET') {
    ims_labels_send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
}

try {
    $pdo = ims_labels_pdo();
    ims_labels_send_json(ims_labels_policy_payload($pdo));
} catch (Throwable $exception) {
    ims_labels_send_json([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], 403);
}
