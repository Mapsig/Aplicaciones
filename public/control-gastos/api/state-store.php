<?php
declare(strict_types=1);

use PDO;
use Throwable;

/**
 * @return array<string, int>
 */
function control_gastos_payload_counts(array $payload): array
{
    $count = static function (string $key) use ($payload): int {
        $value = $payload[$key] ?? null;
        return is_array($value) ? count($value) : 0;
    };

    return [
        'clients' => $count('clients'),
        'projects' => $count('projects'),
        'expenses' => $count('expenses'),
        'incomes' => $count('incomes'),
        'incomePlans' => $count('incomePlans'),
        'expensePlans' => $count('expensePlans'),
    ];
}

function control_gastos_has_business_data(?array $payload): bool
{
    if (!is_array($payload)) {
        return false;
    }

    $counts = control_gastos_payload_counts($payload);
    return ($counts['projects'] + $counts['expenses'] + $counts['incomes'] + $counts['incomePlans']) > 0;
}

function control_gastos_is_empty_write_payload(array $payload): bool
{
    $counts = control_gastos_payload_counts($payload);
    return ($counts['clients'] + $counts['projects'] + $counts['expenses'] + $counts['incomes'] + $counts['incomePlans'] + $counts['expensePlans']) === 0;
}

/**
 * @param array<int|string, mixed> $value
 */
function control_gastos_is_list_array(array $value): bool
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

function control_gastos_canonicalize_value(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }

    if (control_gastos_is_list_array($value)) {
        foreach ($value as $index => $item) {
            $value[$index] = control_gastos_canonicalize_value($item);
        }
        return $value;
    }

    ksort($value);
    foreach ($value as $key => $item) {
        $value[$key] = control_gastos_canonicalize_value($item);
    }

    return $value;
}

/**
 * @param array<string, mixed>|null $state
 */
function control_gastos_state_version(?array $state): string
{
    $safeState = is_array($state) ? $state : [];
    $canonical = control_gastos_canonicalize_value($safeState);
    $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return sha1('{}');
    }
    return sha1($json);
}

function control_gastos_history_keep_rows(): int
{
    return 120;
}

function control_gastos_prune_state_history(PDO $pdo, int $keepRows = 120): void
{
    $keepRows = max(0, $keepRows);

    if ($keepRows === 0) {
        $pdo->exec('DELETE FROM control_gastos_state_history');
        return;
    }

    $offset = $keepRows - 1;
    $cutoffQuery = 'SELECT id FROM control_gastos_state_history ORDER BY id DESC LIMIT 1 OFFSET ' . $offset;
    $cutoffId = $pdo->query($cutoffQuery)->fetchColumn();

    if (!is_scalar($cutoffId) || (int) $cutoffId <= 0) {
        return;
    }

    $delete = $pdo->prepare('DELETE FROM control_gastos_state_history WHERE id < :cutoff_id');
    $delete->execute(['cutoff_id' => (int) $cutoffId]);
}

function control_gastos_ensure_storage_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS control_gastos_state (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            payload JSON NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS control_gastos_entities (
            entity_type VARCHAR(60) NOT NULL,
            entity_id VARCHAR(191) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            data JSON NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (entity_type, entity_id),
            KEY idx_control_gastos_entities_type_order (entity_type, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS control_gastos_meta (
            meta_key VARCHAR(120) NOT NULL PRIMARY KEY,
            meta_value JSON NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS control_gastos_state_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            source VARCHAR(40) NOT NULL,
            payload JSON NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_control_gastos_state_history_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/**
 * @return array{state:?array, updatedAt:?string}
 */
function control_gastos_read_blob_state(PDO $pdo): array
{
    $statement = $pdo->query('SELECT payload, updated_at FROM control_gastos_state WHERE id = 1 LIMIT 1');
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return ['state' => null, 'updatedAt' => null];
    }

    $rawPayload = $row['payload'] ?? null;
    $payload = null;
    if (is_string($rawPayload)) {
        $decoded = json_decode($rawPayload, true);
        $payload = is_array($decoded) ? $decoded : null;
    } elseif (is_array($rawPayload)) {
        $payload = $rawPayload;
    }

    return [
        'state' => $payload,
        'updatedAt' => is_string($row['updated_at'] ?? null) ? $row['updated_at'] : null,
    ];
}

/**
 * @return array<string, mixed>|null
 */
function control_gastos_read_normalized_state(PDO $pdo): ?array
{
    $entityRows = $pdo
        ->query('SELECT entity_type, entity_id, data FROM control_gastos_entities ORDER BY entity_type, sort_order, entity_id')
        ->fetchAll(PDO::FETCH_ASSOC);
    $metaRows = $pdo->query('SELECT meta_key, meta_value FROM control_gastos_meta')->fetchAll(PDO::FETCH_ASSOC);

    if ($entityRows === [] && $metaRows === []) {
        return null;
    }

    $entityMap = [
        'clients' => ['isScalar' => false],
        'projects' => ['isScalar' => false],
        'expenses' => ['isScalar' => false],
        'incomes' => ['isScalar' => false],
        'incomePlans' => ['isScalar' => false],
        'expensePlans' => ['isScalar' => false],
        'categories' => ['isScalar' => true],
        'projectTypeCatalog' => ['isScalar' => true],
    ];

    $state = [];
    foreach ($entityMap as $key => $_cfg) {
        $state[$key] = [];
    }

    foreach ($entityRows as $row) {
        $type = (string) ($row['entity_type'] ?? '');
        if ($type === '' || !array_key_exists($type, $entityMap)) {
            continue;
        }

        $raw = $row['data'] ?? null;
        $decoded = null;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
        } elseif (is_array($raw)) {
            $decoded = $raw;
        }

        if ($entityMap[$type]['isScalar']) {
            if (is_array($decoded) && array_key_exists('value', $decoded)) {
                $state[$type][] = $decoded['value'];
            } else {
                $state[$type][] = (string) ($row['entity_id'] ?? '');
            }
            continue;
        }

        if (is_array($decoded)) {
            $state[$type][] = $decoded;
        }
    }

    foreach ($metaRows as $row) {
        $key = (string) ($row['meta_key'] ?? '');
        if ($key === '') {
            continue;
        }

        $raw = $row['meta_value'] ?? null;
        $decoded = null;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
        } elseif (is_array($raw)) {
            $decoded = $raw;
        }

        $state[$key] = $decoded;
    }

    return $state;
}

/**
 * @param array<string, mixed>|null $state
 */
function control_gastos_append_history(PDO $pdo, string $source, ?array $state): void
{
    if (!is_array($state)) {
        return;
    }
    if ($state === []) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO control_gastos_state_history (source, payload) VALUES (:source, :payload)'
    );
    $statement->execute([
        'source' => $source,
        'payload' => json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

/**
 * @param array<string, mixed> $payload
 */
function control_gastos_write_blob_state(PDO $pdo, array $payload): void
{
    $statement = $pdo->prepare(
        'INSERT INTO control_gastos_state (id, payload, updated_at)
         VALUES (1, :payload, NOW())
         ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = NOW()'
    );
    $statement->execute([
        'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

/**
 * @param array<string, mixed> $payload
 */
function control_gastos_write_normalized_state(PDO $pdo, array $payload): void
{
    $entityMap = [
        'clients' => ['isScalar' => false],
        'projects' => ['isScalar' => false],
        'expenses' => ['isScalar' => false],
        'incomes' => ['isScalar' => false],
        'incomePlans' => ['isScalar' => false],
        'expensePlans' => ['isScalar' => false],
        'categories' => ['isScalar' => true],
        'projectTypeCatalog' => ['isScalar' => true],
    ];

    foreach (array_keys($entityMap) as $type) {
        $delete = $pdo->prepare('DELETE FROM control_gastos_entities WHERE entity_type = :entity_type');
        $delete->execute(['entity_type' => $type]);
    }

    $insertEntity = $pdo->prepare(
        'INSERT INTO control_gastos_entities (entity_type, entity_id, sort_order, data)
         VALUES (:entity_type, :entity_id, :sort_order, :data)'
    );

    foreach ($entityMap as $type => $cfg) {
        $items = $payload[$type] ?? [];
        if (!is_array($items)) {
            continue;
        }

        $index = 0;
        foreach ($items as $item) {
            if ($cfg['isScalar']) {
                $value = is_scalar($item) ? (string) $item : '';
                if ($value === '') {
                    continue;
                }
                $insertEntity->execute([
                    'entity_type' => $type,
                    'entity_id' => $value,
                    'sort_order' => $index++,
                    'data' => json_encode(['value' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
                continue;
            }

            if (!is_array($item)) {
                continue;
            }

            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '') {
                $id = sha1(json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '|' . (string) $index);
            }

            $insertEntity->execute([
                'entity_type' => $type,
                'entity_id' => $id,
                'sort_order' => $index++,
                'data' => json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }
    }

    $metaPayload = $payload;
    foreach (array_keys($entityMap) as $type) {
        unset($metaPayload[$type]);
    }

    $pdo->exec('DELETE FROM control_gastos_meta');
    $insertMeta = $pdo->prepare(
        'INSERT INTO control_gastos_meta (meta_key, meta_value) VALUES (:meta_key, :meta_value)'
    );

    foreach ($metaPayload as $key => $value) {
        $metaKey = trim((string) $key);
        if ($metaKey === '') {
            continue;
        }
        $insertMeta->execute([
            'meta_key' => $metaKey,
            'meta_value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
}

/**
 * @param array<string, mixed> $payload
 */
function control_gastos_write_all(PDO $pdo, array $payload, string $source, ?array $previousState = null): void
{
    $previousVersion = control_gastos_state_version($previousState);
    $incomingVersion = control_gastos_state_version($payload);

    if (hash_equals($previousVersion, $incomingVersion)) {
        return;
    }

    $pdo->beginTransaction();
    try {
        control_gastos_append_history($pdo, 'before_' . $source, $previousState);
        control_gastos_write_blob_state($pdo, $payload);
        control_gastos_write_normalized_state($pdo, $payload);
        control_gastos_append_history($pdo, $source, $payload);
        control_gastos_prune_state_history($pdo, control_gastos_history_keep_rows());
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
