<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/xlsx.php';

function ims_labels_export_error(Throwable $exception): never
{
    $message = trim($exception->getMessage()) !== '' ? $exception->getMessage() : 'Error interno.';
    $status = 500;

    if ($exception instanceof RuntimeException) {
        $status = 400;
        $lower = strtolower($message);
        if (
            str_contains($lower, 'permiso')
            || str_contains($lower, 'sesion')
            || str_contains($lower, 'iniciar sesion')
            || str_contains($lower, 'usuario')
        ) {
            $status = 403;
        }
        if (str_contains($lower, 'no encontrada')) {
            $status = 404;
        }
    }

    ims_labels_send_json([
        'ok' => false,
        'error' => $message,
    ], $status);
}

function ims_labels_export_filename(string $orderNumber): string
{
    $base = strtolower(trim($orderNumber));
    if ($base === '') {
        $base = 'solicitud';
    }

    $base = preg_replace('/[^a-z0-9_-]+/', '-', $base) ?? 'solicitud';
    $base = trim($base, '-_');
    if ($base === '') {
        $base = 'solicitud';
    }

    return 'ims-etiquetas-' . $base . '-' . date('Ymd-His');
}

ims_labels_handle_options();

if (ims_labels_method() !== 'GET') {
    ims_labels_send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
}

try {
    $pdo = ims_labels_pdo();
    ims_labels_require_scope($pdo, 'history', 'view');

    $requestId = (int) ($_GET['request_id'] ?? 0);
    if ($requestId <= 0) {
        throw new RuntimeException('Debes indicar una solicitud valida para exportar.');
    }

    $requestStatement = $pdo->prepare(
        'SELECT
            id,
            order_number,
            request_period,
            client_name,
            manufacturer_name,
            contractor_name,
            default_color,
            default_observation,
            source_sheet,
            created_by_name,
            created_by_email,
            created_at,
            updated_at
         FROM ims_label_requests
         WHERE id = :request_id
         LIMIT 1'
    );
    $requestStatement->execute(['request_id' => $requestId]);
    $request = $requestStatement->fetch(PDO::FETCH_ASSOC);

    if (!is_array($request)) {
        throw new RuntimeException('Solicitud no encontrada.');
    }

    $itemStatement = $pdo->prepare(
        'SELECT
            line_1,
            line_2,
            line_3,
            quantity,
            color,
            observation,
            sort_order
         FROM ims_label_request_items
         WHERE request_id = :request_id
         ORDER BY sort_order ASC, id ASC'
    );
    $itemStatement->execute(['request_id' => $requestId]);
    $items = $itemStatement->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($items)) {
        $items = [];
    }

    $rows = [
        ['SOLICITUD ETIQUETAS IMS'],
        [],
        ['Nº ORDEN DE EJECUCION', (string) ($request['order_number'] ?? '')],
        ['FECHA / PERIODO', (string) ($request['request_period'] ?? '')],
        ['CLIENTE', (string) ($request['client_name'] ?? '')],
        ['FABRICANTE', (string) ($request['manufacturer_name'] ?? '')],
        ['CONTRATISTA', (string) ($request['contractor_name'] ?? '')],
        ['COLOR POR DEFECTO', (string) ($request['default_color'] ?? '')],
        ['OBSERVACION POR DEFECTO', (string) ($request['default_observation'] ?? '')],
        ['HOJA / ORIGEN', (string) ($request['source_sheet'] ?? '')],
        ['CREADO POR', trim((string) ($request['created_by_name'] ?? '')) !== '' ? (string) $request['created_by_name'] : (string) ($request['created_by_email'] ?? '')],
        ['CREADO EN', (string) ($request['created_at'] ?? '')],
        [],
        ['CLIENTE', 'LINEA 1', 'LINEA 2', 'LINEA 3', 'FABRICANTE', 'CONTRATISTA', 'Nº ORDEN DE EJECUCION', 'FECHA', 'CANTIDAD', 'COLOR', 'OBSERVACION'],
    ];

    $totalEtiquetas = 0;
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $quantity = (int) ($item['quantity'] ?? 0);
        if ($quantity < 0) {
            $quantity = 0;
        }
        $totalEtiquetas += $quantity;

        $rows[] = [
            (string) ($request['client_name'] ?? ''),
            (string) ($item['line_1'] ?? ''),
            (string) ($item['line_2'] ?? ''),
            (string) ($item['line_3'] ?? ''),
            (string) ($request['manufacturer_name'] ?? ''),
            (string) ($request['contractor_name'] ?? ''),
            (string) ($request['order_number'] ?? ''),
            (string) ($request['request_period'] ?? ''),
            $quantity,
            (string) ($item['color'] ?? ''),
            (string) ($item['observation'] ?? ''),
        ];
    }

    $rows[] = [];
    $rows[] = ['TOTAL LINEAS', count($items)];
    $rows[] = ['TOTAL ETIQUETAS', $totalEtiquetas];

    $summaryRows = [
        ['Campo', 'Valor'],
        ['ID solicitud', (int) ($request['id'] ?? 0)],
        ['Nº orden', (string) ($request['order_number'] ?? '')],
        ['Fecha/Periodo', (string) ($request['request_period'] ?? '')],
        ['Cliente', (string) ($request['client_name'] ?? '')],
        ['Fabricante', (string) ($request['manufacturer_name'] ?? '')],
        ['Contratista', (string) ($request['contractor_name'] ?? '')],
        ['Lineas', count($items)],
        ['Etiquetas', $totalEtiquetas],
        ['Generado en', date('Y-m-d H:i:s')],
    ];

    $spreadsheet = ims_labels_build_spreadsheet([
        [
            'name' => 'SOLICITUD',
            'rows' => $rows,
        ],
        [
            'name' => 'RESUMEN',
            'rows' => $summaryRows,
        ],
    ]);

    $filenameBase = ims_labels_export_filename((string) ($request['order_number'] ?? 'solicitud'));

    ims_labels_send_cors_headers();
    http_response_code(200);
    header('Content-Type: ' . (string) ($spreadsheet['content_type'] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.' . (string) ($spreadsheet['extension'] ?? 'xlsx') . '"');
    header('Content-Length: ' . strlen((string) ($spreadsheet['data'] ?? '')));
    echo (string) ($spreadsheet['data'] ?? '');
    exit;
} catch (Throwable $exception) {
    ims_labels_export_error($exception);
}
