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

if (!is_array($decoded)) {
    send_json([
        'ok' => false,
        'error' => 'Payload invalido.',
    ], 400);
}

$caseId = trim((string) ($decoded['caseId'] ?? ''));
$meetingInput = is_array($decoded['meeting'] ?? null) ? $decoded['meeting'] : [];
$hasMeetingPayload = (
    $meetingInput !== []
    || array_key_exists('actions', $decoded)
    || array_key_exists('meetingDate', $decoded)
    || array_key_exists('attendees', $decoded)
);

if ($caseId === '' && !$hasMeetingPayload) {
    send_json([
        'ok' => false,
        'error' => "Debes enviar 'caseId' o payload de reunion.",
    ], 400);
}

try {
    $pdo = empalmes_pdo();
    empalmes_require_scope($pdo, 'reportes', 'edit');
    empalmes_ensure_storage_schema($pdo);
    empalmes_seed_if_empty($pdo);

    if ($hasMeetingPayload) {
        $meetingPayload = [
            'id' => trim((string) ($meetingInput['id'] ?? ($decoded['id'] ?? ''))),
            'meetingDate' => trim((string) ($meetingInput['meetingDate'] ?? ($decoded['meetingDate'] ?? ''))),
            'meetingTitle' => trim((string) ($meetingInput['meetingTitle'] ?? ($decoded['meetingTitle'] ?? ''))),
            'meetingClient' => trim((string) ($meetingInput['meetingClient'] ?? ($decoded['meetingClient'] ?? ''))),
            'attendees' => $meetingInput['attendees'] ?? ($decoded['attendees'] ?? []),
            'summary' => trim((string) ($meetingInput['summary'] ?? ($decoded['summary'] ?? ''))),
            'otherAgreements' => trim((string) ($meetingInput['otherAgreements'] ?? ($decoded['otherAgreements'] ?? ''))),
            'generalCommitments' => trim((string) ($meetingInput['generalCommitments'] ?? ($decoded['generalCommitments'] ?? ''))),
            'actions' => is_array($decoded['actions'] ?? null) ? $decoded['actions'] : ($meetingInput['actions'] ?? []),
            'openCasesCount' => (int) ($meetingInput['openCasesCount'] ?? ($decoded['openCasesCount'] ?? 0)),
        ];

        $result = empalmes_write_minute_meeting($pdo, $meetingPayload, 'put_minute_meeting');
        send_json([
            'ok' => true,
            'mode' => 'meeting',
            'meetingId' => $result['meeting']['id'] ?? '',
            'updatedCases' => (int) ($result['updatedCases'] ?? 0),
            'meeting' => $result['meeting'] ?? [],
            'cases' => $result['cases'] ?? [],
            'minuteMeetings' => $result['minuteMeetings'] ?? [],
        ]);
    }

    $minutePayload = [
        'minutaFechaReunion' => trim((string) ($decoded['minutaFechaReunion'] ?? '')),
        'minutaEstadoInformado' => trim((string) ($decoded['minutaEstadoInformado'] ?? '')),
        'minutaAccion' => trim((string) ($decoded['minutaAccion'] ?? '')),
        'minutaComentario' => trim((string) ($decoded['minutaComentario'] ?? '')),
        'minutaFechaCompromiso' => trim((string) ($decoded['minutaFechaCompromiso'] ?? '')),
        'minutaResponsable' => trim((string) ($decoded['minutaResponsable'] ?? '')),
    ];

    $updated = empalmes_write_case_minute($pdo, $caseId, $minutePayload, 'put_minute');
    if (!$updated) {
        send_json([
            'ok' => false,
            'error' => 'Caso no encontrado para registrar minuta.',
        ], 404);
    }

    send_json([
        'ok' => true,
        'mode' => 'case',
        'caseId' => $caseId,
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
