<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

/**
 * @param array<string, mixed> $requestRow
 * @return array<string, mixed>
 */
function ims_labels_public_request(array $requestRow): array
{
    return [
        'id' => (int) ($requestRow['id'] ?? 0),
        'order_number' => (string) ($requestRow['order_number'] ?? ''),
        'request_period' => (string) ($requestRow['request_period'] ?? ''),
        'client_name' => (string) ($requestRow['client_name'] ?? ''),
        'manufacturer_name' => (string) ($requestRow['manufacturer_name'] ?? ''),
        'contractor_name' => (string) ($requestRow['contractor_name'] ?? ''),
        'default_color' => (string) ($requestRow['default_color'] ?? ''),
        'default_observation' => (string) ($requestRow['default_observation'] ?? ''),
        'source_sheet' => (string) ($requestRow['source_sheet'] ?? ''),
        'created_by_user_id' => (int) ($requestRow['created_by_user_id'] ?? 0),
        'created_by_name' => (string) ($requestRow['created_by_name'] ?? ''),
        'created_by_email' => (string) ($requestRow['created_by_email'] ?? ''),
        'created_at' => (string) ($requestRow['created_at'] ?? ''),
        'updated_at' => (string) ($requestRow['updated_at'] ?? ''),
        'line_count' => (int) ($requestRow['line_count'] ?? 0),
        'label_total' => (int) ($requestRow['label_total'] ?? 0),
    ];
}

/**
 * @param array<string, mixed> $itemRow
 * @return array<string, mixed>
 */
function ims_labels_public_item(array $itemRow): array
{
    return [
        'id' => (int) ($itemRow['id'] ?? 0),
        'request_id' => (int) ($itemRow['request_id'] ?? 0),
        'line_1' => (string) ($itemRow['line_1'] ?? ''),
        'line_2' => (string) ($itemRow['line_2'] ?? ''),
        'line_3' => (string) ($itemRow['line_3'] ?? ''),
        'quantity' => (int) ($itemRow['quantity'] ?? 0),
        'color' => (string) ($itemRow['color'] ?? ''),
        'observation' => (string) ($itemRow['observation'] ?? ''),
        'sort_order' => (int) ($itemRow['sort_order'] ?? 0),
        'created_at' => (string) ($itemRow['created_at'] ?? ''),
    ];
}

function ims_labels_error(Throwable $exception): never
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

ims_labels_handle_options();

$method = ims_labels_method();

try {
    $pdo = ims_labels_pdo();

    if ($method === 'GET') {
        ims_labels_require_scope($pdo, 'history', 'view');

        $requestId = (int) ($_GET['request_id'] ?? 0);
        if ($requestId > 0) {
            $requestStatement = $pdo->prepare(
                'SELECT
                    r.id,
                    r.order_number,
                    r.request_period,
                    r.client_name,
                    r.manufacturer_name,
                    r.contractor_name,
                    r.default_color,
                    r.default_observation,
                    r.source_sheet,
                    r.created_by_user_id,
                    r.created_by_name,
                    r.created_by_email,
                    r.created_at,
                    r.updated_at,
                    COUNT(i.id) AS line_count,
                    COALESCE(SUM(i.quantity), 0) AS label_total
                 FROM ims_label_requests r
                 LEFT JOIN ims_label_request_items i ON i.request_id = r.id
                 WHERE r.id = :request_id
                 GROUP BY
                    r.id,
                    r.order_number,
                    r.request_period,
                    r.client_name,
                    r.manufacturer_name,
                    r.contractor_name,
                    r.default_color,
                    r.default_observation,
                    r.source_sheet,
                    r.created_by_user_id,
                    r.created_by_name,
                    r.created_by_email,
                    r.created_at,
                    r.updated_at
                 LIMIT 1'
            );
            $requestStatement->execute(['request_id' => $requestId]);
            $requestRow = $requestStatement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($requestRow)) {
                throw new RuntimeException('Solicitud no encontrada.');
            }

            $itemStatement = $pdo->prepare(
                'SELECT
                    id,
                    request_id,
                    line_1,
                    line_2,
                    line_3,
                    quantity,
                    color,
                    observation,
                    sort_order,
                    created_at
                 FROM ims_label_request_items
                 WHERE request_id = :request_id
                 ORDER BY sort_order ASC, id ASC'
            );
            $itemStatement->execute(['request_id' => $requestId]);
            $itemRows = $itemStatement->fetchAll(PDO::FETCH_ASSOC);
            $items = [];
            if (is_array($itemRows)) {
                foreach ($itemRows as $itemRow) {
                    if (!is_array($itemRow)) {
                        continue;
                    }
                    $items[] = ims_labels_public_item($itemRow);
                }
            }

            ims_labels_send_json([
                'ok' => true,
                'request' => ims_labels_public_request($requestRow),
                'items' => $items,
            ]);
        }

        $limit = ims_labels_limit($_GET['limit'] ?? 80, 80, 300);

        $sql =
            'SELECT
                r.id,
                r.order_number,
                r.request_period,
                r.client_name,
                r.manufacturer_name,
                r.contractor_name,
                r.default_color,
                r.default_observation,
                r.source_sheet,
                r.created_by_user_id,
                r.created_by_name,
                r.created_by_email,
                r.created_at,
                r.updated_at,
                COUNT(i.id) AS line_count,
                COALESCE(SUM(i.quantity), 0) AS label_total
             FROM ims_label_requests r
             LEFT JOIN ims_label_request_items i ON i.request_id = r.id
             GROUP BY
                r.id,
                r.order_number,
                r.request_period,
                r.client_name,
                r.manufacturer_name,
                r.contractor_name,
                r.default_color,
                r.default_observation,
                r.source_sheet,
                r.created_by_user_id,
                r.created_by_name,
                r.created_by_email,
                r.created_at,
                r.updated_at
             ORDER BY r.id DESC
             LIMIT ' . $limit;

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $requests = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $requests[] = ims_labels_public_request($row);
            }
        }

        ims_labels_send_json([
            'ok' => true,
            'limit' => $limit,
            'requests' => $requests,
        ]);
    }

    if ($method === 'POST') {
        ims_labels_require_scope($pdo, 'create', 'edit');
        $sessionUser = ims_labels_session_user();

        $payload = ims_labels_read_json();

        $orderNumber = ims_labels_upper($payload['order_number'] ?? '');
        $requestPeriod = ims_labels_upper($payload['request_period'] ?? '');
        $clientName = ims_labels_upper($payload['client_name'] ?? '');
        $manufacturerName = ims_labels_upper($payload['manufacturer_name'] ?? '');
        $contractorName = ims_labels_upper($payload['contractor_name'] ?? '');
        $defaultColor = ims_labels_upper($payload['default_color'] ?? 'AZUL');
        $defaultObservation = ims_labels_upper($payload['default_observation'] ?? '');
        $sourceSheet = ims_labels_upper($payload['source_sheet'] ?? '');

        if ($defaultColor === '') {
            $defaultColor = 'AZUL';
        }

        $errors = [];
        if ($orderNumber === '') {
            $errors[] = 'El numero de orden es obligatorio.';
        }
        if ($requestPeriod === '') {
            $errors[] = 'La fecha/periodo es obligatoria.';
        }
        if ($clientName === '') {
            $errors[] = 'El cliente es obligatorio.';
        }
        if ($contractorName === '') {
            $errors[] = 'El contratista es obligatorio.';
        }
        if (ims_labels_strlen($orderNumber) > 120) {
            $errors[] = 'El numero de orden supera el largo permitido.';
        }
        if (ims_labels_strlen($requestPeriod) > 80) {
            $errors[] = 'La fecha/periodo supera el largo permitido.';
        }
        if (ims_labels_strlen($clientName) > 120) {
            $errors[] = 'El cliente supera el largo permitido.';
        }
        if (ims_labels_strlen($manufacturerName) > 120) {
            $errors[] = 'El fabricante supera el largo permitido.';
        }
        if (ims_labels_strlen($contractorName) > 120) {
            $errors[] = 'El contratista supera el largo permitido.';
        }
        if (ims_labels_strlen($defaultColor) > 40) {
            $errors[] = 'El color por defecto supera el largo permitido.';
        }
        if (ims_labels_strlen($defaultObservation) > 255) {
            $errors[] = 'La observacion por defecto supera el largo permitido.';
        }
        if (ims_labels_strlen($sourceSheet) > 120) {
            $errors[] = 'La referencia de planilla supera el largo permitido.';
        }

        $rawItems = $payload['items'] ?? [];
        if (!is_array($rawItems) || $rawItems === []) {
            $errors[] = 'Debes ingresar al menos una linea de etiquetas.';
        }

        $normalizedItems = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $index => $rawItem) {
                if (!is_array($rawItem)) {
                    $errors[] = 'La linea ' . ((int) $index + 1) . ' es invalida.';
                    continue;
                }

                $line1 = ims_labels_upper($rawItem['line_1'] ?? '');
                $line2 = ims_labels_upper($rawItem['line_2'] ?? '');
                $line3 = ims_labels_upper($rawItem['line_3'] ?? '');
                $color = ims_labels_upper($rawItem['color'] ?? '');
                $observation = ims_labels_upper($rawItem['observation'] ?? '');
                if ($color === '') {
                    $color = $defaultColor;
                }
                if ($observation === '') {
                    $observation = $defaultObservation;
                }

                $quantityRaw = (string) ($rawItem['quantity'] ?? '');
                $quantityRaw = trim($quantityRaw);
                $quantity = (int) $quantityRaw;

                if ($line1 === '') {
                    $errors[] = 'La linea ' . ((int) $index + 1) . ' requiere LINEA 1.';
                }
                if ($line2 === '') {
                    $errors[] = 'La linea ' . ((int) $index + 1) . ' requiere LINEA 2.';
                }
                if ($quantity <= 0) {
                    $errors[] = 'La linea ' . ((int) $index + 1) . ' requiere cantidad mayor a 0.';
                }
                if (ims_labels_strlen($line1) > 180 || ims_labels_strlen($line2) > 180 || ims_labels_strlen($line3) > 180) {
                    $errors[] = 'La linea ' . ((int) $index + 1) . ' supera largo permitido en LINEA 1/2/3.';
                }
                if (ims_labels_strlen($color) > 40) {
                    $errors[] = 'La linea ' . ((int) $index + 1) . ' supera largo permitido en COLOR.';
                }
                if (ims_labels_strlen($observation) > 255) {
                    $errors[] = 'La linea ' . ((int) $index + 1) . ' supera largo permitido en OBSERVACION.';
                }

                $normalizedItems[] = [
                    'line_1' => $line1,
                    'line_2' => $line2,
                    'line_3' => $line3,
                    'quantity' => $quantity,
                    'color' => $color,
                    'observation' => $observation,
                    'sort_order' => (int) $index,
                ];
            }
        }

        if ($errors !== []) {
            ims_labels_send_json([
                'ok' => false,
                'error' => 'No se pudo guardar la solicitud.',
                'errors' => $errors,
            ], 422);
        }

        $pdo->beginTransaction();
        try {
            $insertRequest = $pdo->prepare(
                'INSERT INTO ims_label_requests (
                    order_number,
                    request_period,
                    client_name,
                    manufacturer_name,
                    contractor_name,
                    default_color,
                    default_observation,
                    source_sheet,
                    created_by_user_id,
                    created_by_name,
                    created_by_email
                 ) VALUES (
                    :order_number,
                    :request_period,
                    :client_name,
                    :manufacturer_name,
                    :contractor_name,
                    :default_color,
                    :default_observation,
                    :source_sheet,
                    :created_by_user_id,
                    :created_by_name,
                    :created_by_email
                 )'
            );

            $insertRequest->execute([
                'order_number' => $orderNumber,
                'request_period' => $requestPeriod,
                'client_name' => $clientName,
                'manufacturer_name' => $manufacturerName !== '' ? $manufacturerName : null,
                'contractor_name' => $contractorName,
                'default_color' => $defaultColor,
                'default_observation' => $defaultObservation !== '' ? $defaultObservation : null,
                'source_sheet' => $sourceSheet !== '' ? $sourceSheet : null,
                'created_by_user_id' => $sessionUser['id'],
                'created_by_name' => $sessionUser['name'] !== '' ? $sessionUser['name'] : null,
                'created_by_email' => $sessionUser['email'] !== '' ? $sessionUser['email'] : null,
            ]);

            $requestId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO ims_label_request_items (
                    request_id,
                    line_1,
                    line_2,
                    line_3,
                    quantity,
                    color,
                    observation,
                    sort_order
                 ) VALUES (
                    :request_id,
                    :line_1,
                    :line_2,
                    :line_3,
                    :quantity,
                    :color,
                    :observation,
                    :sort_order
                 )'
            );

            foreach ($normalizedItems as $item) {
                $insertItem->execute([
                    'request_id' => $requestId,
                    'line_1' => (string) ($item['line_1'] ?? ''),
                    'line_2' => (string) ($item['line_2'] ?? ''),
                    'line_3' => (string) ($item['line_3'] ?? ''),
                    'quantity' => (int) ($item['quantity'] ?? 1),
                    'color' => (string) ($item['color'] ?? $defaultColor),
                    'observation' => (string) ($item['observation'] ?? ''),
                    'sort_order' => (int) ($item['sort_order'] ?? 0),
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        ims_labels_send_json([
            'ok' => true,
            'request_id' => $requestId,
            'line_count' => count($normalizedItems),
            'message' => 'Solicitud guardada correctamente.',
        ], 201);
    }

    ims_labels_send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
} catch (Throwable $exception) {
    ims_labels_error($exception);
}
