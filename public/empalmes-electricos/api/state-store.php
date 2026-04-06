<?php
declare(strict_types=1);

use PDO;
use Throwable;

function empalmes_cases_key(): string
{
    return 'cases';
}

function empalmes_workflow_key(): string
{
    return 'workflowRules';
}

function empalmes_minutes_key(): string
{
    return 'minuteMeetings';
}

/**
 * @return array{cases:int,workflowRules:int,minuteMeetings:int}
 */
function empalmes_payload_counts(array $payload): array
{
    $cases = $payload['cases'] ?? null;
    $workflow = $payload['workflowRules'] ?? null;
    $minuteMeetings = $payload['minuteMeetings'] ?? null;

    return [
        'cases' => is_array($cases) ? count($cases) : 0,
        'workflowRules' => is_array($workflow) ? count($workflow) : 0,
        'minuteMeetings' => is_array($minuteMeetings) ? count($minuteMeetings) : 0,
    ];
}

function empalmes_has_business_data(?array $payload): bool
{
    if (!is_array($payload)) {
        return false;
    }

    $counts = empalmes_payload_counts($payload);
    return $counts['cases'] > 0;
}

/**
 * @param array<int|string, mixed> $value
 */
function empalmes_is_list_array(array $value): bool
{
    $expectedKey = 0;
    foreach ($value as $key => $_item) {
        if ($key !== $expectedKey) {
            return false;
        }
        $expectedKey++;
    }
    return true;
}

function empalmes_canonicalize_value(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }

    if (empalmes_is_list_array($value)) {
        foreach ($value as $index => $item) {
            $value[$index] = empalmes_canonicalize_value($item);
        }
        return $value;
    }

    ksort($value);
    foreach ($value as $key => $item) {
        $value[$key] = empalmes_canonicalize_value($item);
    }

    return $value;
}

/**
 * @param array{cases: array<int, mixed>, workflowRules: array<int, mixed>, minuteMeetings: array<int, mixed>} $state
 */
function empalmes_state_version(array $state): string
{
    $canonical = empalmes_canonicalize_value($state);
    $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return sha1('{}');
    }
    return sha1($json);
}

function empalmes_history_keep_rows(): int
{
    return 120;
}

function empalmes_prune_state_history(PDO $pdo, int $keepRows = 120): void
{
    $keepRows = max(0, $keepRows);

    if ($keepRows === 0) {
        $pdo->exec('DELETE FROM empalmes_state_history');
        return;
    }

    $offset = $keepRows - 1;
    $cutoffQuery = 'SELECT id FROM empalmes_state_history ORDER BY id DESC LIMIT 1 OFFSET ' . $offset;
    $cutoffId = $pdo->query($cutoffQuery)->fetchColumn();
    if (!is_scalar($cutoffId) || (int) $cutoffId <= 0) {
        return;
    }

    $delete = $pdo->prepare('DELETE FROM empalmes_state_history WHERE id < :cutoff_id');
    $delete->execute(['cutoff_id' => (int) $cutoffId]);
}

function empalmes_ensure_storage_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS empalmes_state (
            state_key VARCHAR(80) NOT NULL PRIMARY KEY,
            data JSON NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS empalmes_state_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            source VARCHAR(40) NOT NULL,
            payload JSON NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_empalmes_state_history_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/**
 * @return array<int, mixed>
 */
function empalmes_get_array_state(PDO $pdo, string $key): array
{
    $statement = $pdo->prepare('SELECT data FROM empalmes_state WHERE state_key = :state_key LIMIT 1');
    $statement->execute(['state_key' => $key]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return [];
    }

    $raw = $row['data'] ?? null;
    if (is_array($raw)) {
        return array_values($raw);
    }

    if (!is_string($raw)) {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? array_values($decoded) : [];
}

/**
 * @param array<int, mixed> $value
 */
function empalmes_set_array_state(PDO $pdo, string $key, array $value): void
{
    $statement = $pdo->prepare(
        'INSERT INTO empalmes_state (state_key, data, updated_at)
         VALUES (:state_key, :data, NOW())
         ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()'
    );
    $statement->execute([
        'state_key' => $key,
        'data' => json_encode(array_values($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

/**
 * @return array{cases: array<int, mixed>, workflowRules: array<int, mixed>, minuteMeetings: array<int, mixed>}
 */
function empalmes_read_state(PDO $pdo): array
{
    return [
        'cases' => empalmes_get_array_state($pdo, empalmes_cases_key()),
        'workflowRules' => empalmes_get_array_state($pdo, empalmes_workflow_key()),
        'minuteMeetings' => empalmes_get_array_state($pdo, empalmes_minutes_key()),
    ];
}

/**
 * @param array{cases: array<int, mixed>, workflowRules: array<int, mixed>, minuteMeetings: array<int, mixed>} $payload
 */
function empalmes_append_history(PDO $pdo, string $source, array $payload): void
{
    $statement = $pdo->prepare(
        'INSERT INTO empalmes_state_history (source, payload) VALUES (:source, :payload)'
    );
    $statement->execute([
        'source' => $source,
        'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

/**
 * @param array<int, mixed> $cases
 */
function empalmes_write_cases(PDO $pdo, array $cases, string $source): void
{
    $nextCases = array_values($cases);

    $pdo->beginTransaction();
    try {
        $before = empalmes_read_state($pdo);
        $after = [
            'cases' => $nextCases,
            'workflowRules' => $before['workflowRules'],
            'minuteMeetings' => $before['minuteMeetings'],
        ];

        if (hash_equals(empalmes_state_version($before), empalmes_state_version($after))) {
            $pdo->commit();
            return;
        }

        empalmes_set_array_state($pdo, empalmes_cases_key(), $nextCases);
        empalmes_append_history($pdo, 'before_' . $source, $before);
        empalmes_append_history($pdo, $source, $after);
        empalmes_prune_state_history($pdo, empalmes_history_keep_rows());
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/**
 * @param array<int, mixed> $workflowRules
 */
function empalmes_write_workflow(PDO $pdo, array $workflowRules, string $source): void
{
    $nextWorkflowRules = array_values($workflowRules);

    $pdo->beginTransaction();
    try {
        $before = empalmes_read_state($pdo);
        $after = [
            'cases' => $before['cases'],
            'workflowRules' => $nextWorkflowRules,
            'minuteMeetings' => $before['minuteMeetings'],
        ];

        if (hash_equals(empalmes_state_version($before), empalmes_state_version($after))) {
            $pdo->commit();
            return;
        }

        empalmes_set_array_state($pdo, empalmes_workflow_key(), $nextWorkflowRules);
        empalmes_append_history($pdo, 'before_' . $source, $before);
        empalmes_append_history($pdo, $source, $after);
        empalmes_prune_state_history($pdo, empalmes_history_keep_rows());
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/**
 * @param array<string, mixed> $minutePayload
 */
function empalmes_write_case_minute(PDO $pdo, string $caseId, array $minutePayload, string $source): bool
{
    $caseId = trim($caseId);
    if ($caseId === '') {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $before = empalmes_read_state($pdo);
        $cases = array_values($before['cases']);
        $updated = false;
        $nowIso = gmdate('c');

        foreach ($cases as $index => $caseRow) {
            if (!is_array($caseRow)) {
                continue;
            }
            $rowId = trim((string) ($caseRow['id'] ?? ''));
            if ($rowId !== $caseId) {
                continue;
            }

            $cases[$index]['minutaFechaReunion'] = trim((string) ($minutePayload['minutaFechaReunion'] ?? ($caseRow['minutaFechaReunion'] ?? '')));
            $cases[$index]['minutaEstadoInformado'] = trim((string) ($minutePayload['minutaEstadoInformado'] ?? ($caseRow['minutaEstadoInformado'] ?? '')));
            $cases[$index]['minutaAccion'] = trim((string) ($minutePayload['minutaAccion'] ?? ($caseRow['minutaAccion'] ?? '')));
            $cases[$index]['minutaComentario'] = trim((string) ($minutePayload['minutaComentario'] ?? ($caseRow['minutaComentario'] ?? '')));
            $cases[$index]['minutaFechaCompromiso'] = trim((string) ($minutePayload['minutaFechaCompromiso'] ?? ($caseRow['minutaFechaCompromiso'] ?? '')));
            $cases[$index]['minutaResponsable'] = trim((string) ($minutePayload['minutaResponsable'] ?? ($caseRow['minutaResponsable'] ?? '')));
            $cases[$index]['updatedAt'] = $nowIso;
            $updated = true;
            break;
        }

        if (!$updated) {
            $pdo->rollBack();
            return false;
        }

        $after = [
            'cases' => $cases,
            'workflowRules' => $before['workflowRules'],
            'minuteMeetings' => $before['minuteMeetings'],
        ];

        if (hash_equals(empalmes_state_version($before), empalmes_state_version($after))) {
            $pdo->commit();
            return true;
        }

        empalmes_set_array_state($pdo, empalmes_cases_key(), $cases);
        empalmes_append_history($pdo, 'before_' . $source, $before);
        empalmes_append_history($pdo, $source, $after);
        empalmes_prune_state_history($pdo, empalmes_history_keep_rows());
        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function empalmes_truthy(mixed $value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value)) {
        return $value !== 0;
    }
    $text = strtolower(trim((string) $value));
    return !in_array($text, ['', '0', 'false', 'no', 'off'], true);
}

/**
 * @return array<int, string>
 */
function empalmes_normalize_attendees(mixed $value): array
{
    $items = [];
    if (is_array($value)) {
        $items = $value;
    } else {
        $raw = trim((string) $value);
        if ($raw !== '') {
            $items = preg_split('/[\r\n,;]+/', $raw) ?: [];
        }
    }

    $normalized = [];
    foreach ($items as $item) {
        $text = trim((string) $item);
        if ($text !== '') {
            $normalized[] = $text;
        }
    }

    return array_values(array_unique($normalized));
}

/**
 * @param array<string, mixed> $meetingPayload
 * @return array{
 *   meeting: array<string, mixed>,
 *   updatedCases: int,
 *   cases: array<int, mixed>,
 *   minuteMeetings: array<int, mixed>
 * }
 */
function empalmes_write_minute_meeting(PDO $pdo, array $meetingPayload, string $source): array
{
    $meetingId = trim((string) ($meetingPayload['id'] ?? ''));
    if ($meetingId === '') {
        $meetingId = 'MIN-' . date('YmdHis') . '-' . substr(sha1((string) microtime(true)), 0, 6);
    }

    $meetingDate = trim((string) ($meetingPayload['meetingDate'] ?? ''));
    if ($meetingDate === '') {
        $meetingDate = date('Y-m-d');
    }

    $meetingTitle = trim((string) ($meetingPayload['meetingTitle'] ?? 'Reunion de seguimiento con cliente'));
    $meetingClient = trim((string) ($meetingPayload['meetingClient'] ?? ''));
    $summary = trim((string) ($meetingPayload['summary'] ?? ''));
    $otherAgreements = trim((string) ($meetingPayload['otherAgreements'] ?? ''));
    $generalCommitments = trim((string) ($meetingPayload['generalCommitments'] ?? ($meetingPayload['commitments'] ?? '')));
    $attendees = empalmes_normalize_attendees($meetingPayload['attendees'] ?? []);

    $rawActions = $meetingPayload['actions'] ?? [];
    if (!is_array($rawActions)) {
        $rawActions = [];
    }

    $pdo->beginTransaction();
    try {
        $before = empalmes_read_state($pdo);
        $cases = array_values($before['cases']);
        $minuteMeetings = array_values($before['minuteMeetings']);
        $nowIso = gmdate('c');

        $caseIndexById = [];
        foreach ($cases as $idx => $caseRow) {
            if (!is_array($caseRow)) {
                continue;
            }
            $rowId = trim((string) ($caseRow['id'] ?? ''));
            if ($rowId === '') {
                continue;
            }
            $caseIndexById[$rowId] = $idx;
        }

        $normalizedActions = [];
        $updatedCases = 0;
        foreach ($rawActions as $actionRow) {
            if (!is_array($actionRow)) {
                continue;
            }

            $caseId = trim((string) ($actionRow['caseId'] ?? ''));
            $include = empalmes_truthy($actionRow['include'] ?? true);
            $caseIndex = $caseId !== '' && array_key_exists($caseId, $caseIndexById)
                ? (int) $caseIndexById[$caseId]
                : -1;
            $caseData = $caseIndex >= 0 && is_array($cases[$caseIndex]) ? $cases[$caseIndex] : [];

            $reportedStatus = trim((string) ($actionRow['reportedStatus'] ?? ($caseData['estado'] ?? '')));
            $actionText = trim((string) ($actionRow['action'] ?? ''));
            $commitmentDate = trim((string) ($actionRow['commitmentDate'] ?? ''));
            $owner = trim((string) ($actionRow['owner'] ?? ($caseData['responsable'] ?? '')));
            $comment = trim((string) ($actionRow['comment'] ?? ''));

            $normalizedActions[] = [
                'caseId' => $caseId,
                'codigo' => trim((string) ($caseData['codigo'] ?? ($actionRow['codigo'] ?? ''))),
                'numeroSolicitud' => trim((string) ($caseData['numeroSolicitud'] ?? ($actionRow['numeroSolicitud'] ?? ''))),
                'cliente' => trim((string) ($caseData['cliente'] ?? ($actionRow['cliente'] ?? ''))),
                'estadoActual' => trim((string) ($caseData['estado'] ?? ($actionRow['estadoActual'] ?? ''))),
                'reportedStatus' => $reportedStatus,
                'action' => $actionText,
                'commitmentDate' => $commitmentDate,
                'owner' => $owner,
                'comment' => $comment,
                'include' => $include,
            ];

            if (!$include || $caseIndex < 0) {
                continue;
            }

            $cases[$caseIndex]['minutaFechaReunion'] = $meetingDate;
            $cases[$caseIndex]['minutaEstadoInformado'] = $reportedStatus;
            $cases[$caseIndex]['minutaAccion'] = $actionText;
            $cases[$caseIndex]['minutaComentario'] = $comment;
            $cases[$caseIndex]['minutaFechaCompromiso'] = $commitmentDate;
            $cases[$caseIndex]['minutaResponsable'] = $owner;
            $cases[$caseIndex]['minutaMeetingId'] = $meetingId;
            $cases[$caseIndex]['updatedAt'] = $nowIso;
            $updatedCases++;
        }

        $existingMeetingIndex = -1;
        $createdAt = $nowIso;
        foreach ($minuteMeetings as $idx => $meetingRow) {
            if (!is_array($meetingRow)) {
                continue;
            }
            if (trim((string) ($meetingRow['id'] ?? '')) !== $meetingId) {
                continue;
            }
            $existingMeetingIndex = $idx;
            $createdAt = trim((string) ($meetingRow['createdAt'] ?? '')) ?: $nowIso;
            break;
        }

        $meeting = [
            'id' => $meetingId,
            'meetingDate' => $meetingDate,
            'meetingTitle' => $meetingTitle,
            'meetingClient' => $meetingClient,
            'attendees' => $attendees,
            'summary' => $summary,
            'otherAgreements' => $otherAgreements,
            'generalCommitments' => $generalCommitments,
            'actions' => array_values($normalizedActions),
            'openCasesCount' => (int) ($meetingPayload['openCasesCount'] ?? 0),
            'actionCount' => count(array_filter(
                $normalizedActions,
                static fn (array $row): bool => empalmes_truthy($row['include'] ?? false)
            )),
            'createdAt' => $createdAt,
            'updatedAt' => $nowIso,
        ];

        if ($existingMeetingIndex >= 0) {
            $minuteMeetings[$existingMeetingIndex] = $meeting;
        } else {
            $minuteMeetings[] = $meeting;
        }

        usort($minuteMeetings, static function (mixed $a, mixed $b): int {
            $dateA = is_array($a) ? trim((string) ($a['meetingDate'] ?? '')) : '';
            $dateB = is_array($b) ? trim((string) ($b['meetingDate'] ?? '')) : '';
            if ($dateA !== $dateB) {
                return strcmp($dateB, $dateA);
            }
            $updatedA = is_array($a) ? trim((string) ($a['updatedAt'] ?? '')) : '';
            $updatedB = is_array($b) ? trim((string) ($b['updatedAt'] ?? '')) : '';
            return strcmp($updatedB, $updatedA);
        });

        $after = [
            'cases' => array_values($cases),
            'workflowRules' => $before['workflowRules'],
            'minuteMeetings' => array_values($minuteMeetings),
        ];

        if (hash_equals(empalmes_state_version($before), empalmes_state_version($after))) {
            $pdo->commit();
            return [
                'meeting' => $meeting,
                'updatedCases' => $updatedCases,
                'cases' => array_values($cases),
                'minuteMeetings' => array_values($minuteMeetings),
            ];
        }

        empalmes_set_array_state($pdo, empalmes_cases_key(), array_values($cases));
        empalmes_set_array_state($pdo, empalmes_minutes_key(), array_values($minuteMeetings));
        empalmes_append_history($pdo, 'before_' . $source, $before);
        empalmes_append_history($pdo, $source, $after);
        empalmes_prune_state_history($pdo, empalmes_history_keep_rows());
        $pdo->commit();

        return [
            'meeting' => $meeting,
            'updatedCases' => $updatedCases,
            'cases' => array_values($cases),
            'minuteMeetings' => array_values($minuteMeetings),
        ];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function empalmes_reset_state(PDO $pdo, string $source): void
{
    $pdo->beginTransaction();
    try {
        $before = empalmes_read_state($pdo);
        $after = ['cases' => [], 'workflowRules' => [], 'minuteMeetings' => []];

        if (hash_equals(empalmes_state_version($before), empalmes_state_version($after))) {
            $pdo->commit();
            return;
        }

        empalmes_set_array_state($pdo, empalmes_cases_key(), []);
        empalmes_set_array_state($pdo, empalmes_workflow_key(), []);
        empalmes_set_array_state($pdo, empalmes_minutes_key(), []);
        empalmes_append_history($pdo, 'before_' . $source, $before);
        empalmes_append_history($pdo, $source, $after);
        empalmes_prune_state_history($pdo, empalmes_history_keep_rows());
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/**
 * Carga semilla exportada desde PostgreSQL solo cuando la tabla esta vacia.
 */
function empalmes_seed_if_empty(PDO $pdo): bool
{
    $current = empalmes_read_state($pdo);
    if ($current['cases'] !== [] || $current['workflowRules'] !== [] || $current['minuteMeetings'] !== []) {
        return false;
    }

    $seedPath = __DIR__ . '/seed-state.json';
    if (!is_file($seedPath)) {
        return false;
    }

    $raw = file_get_contents($seedPath);
    if ($raw === false) {
        return false;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return false;
    }

    $seedCases = $decoded['cases'] ?? null;
    $seedWorkflow = $decoded['workflowRules'] ?? null;
    $seedMinuteMeetings = $decoded['minuteMeetings'] ?? [];
    if (!is_array($seedCases) || !is_array($seedWorkflow)) {
        return false;
    }
    if (!is_array($seedMinuteMeetings)) {
        $seedMinuteMeetings = [];
    }

    if ($seedCases === [] && $seedWorkflow === [] && $seedMinuteMeetings === []) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        empalmes_set_array_state($pdo, empalmes_cases_key(), array_values($seedCases));
        empalmes_set_array_state($pdo, empalmes_workflow_key(), array_values($seedWorkflow));
        empalmes_set_array_state($pdo, empalmes_minutes_key(), array_values($seedMinuteMeetings));
        empalmes_append_history($pdo, 'seed', [
            'cases' => array_values($seedCases),
            'workflowRules' => array_values($seedWorkflow),
            'minuteMeetings' => array_values($seedMinuteMeetings),
        ]);
        empalmes_prune_state_history($pdo, empalmes_history_keep_rows());
        $pdo->commit();
        return true;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return false;
    }
}

function empalmes_state_updated_at(PDO $pdo): ?string
{
    $statement = $pdo->query('SELECT MAX(updated_at) AS updated_at FROM empalmes_state');
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    $updatedAt = $row['updated_at'] ?? null;
    return is_string($updatedAt) ? $updatedAt : null;
}
