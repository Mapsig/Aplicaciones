<?php
declare(strict_types=1);

use PDO;
use RuntimeException;
use Throwable;

/**
 * @return array<int, string>
 */
function zener_ftth_known_tables(): array
{
    return [
        'activity_catalog',
        'audit_log',
        'crews',
        'crew_stage_planning',
        'daily_activities',
        'daily_activity_labor',
        'daily_activity_materials',
        'material_catalog',
        'material_movements',
        'material_receptions',
        'mo_catalog',
        'monday_layout_overrides',
        'project_addresses',
        'project_counter',
        'project_final_work_mo',
        'project_planned_activities',
        'project_planned_stages',
        'projects',
        'stage_catalog',
        'stage_labor_defaults',
        'stage_material_defaults',
        'work_tariff_catalog',
    ];
}

function zener_ftth_seed_state_path(): string
{
    return __DIR__ . '/seed-state.json';
}

function zener_ftth_local_state_path(): string
{
    return __DIR__ . '/state-local.json';
}

function zener_ftth_bool_flag(mixed $value, bool $default = false): bool
{
    if (is_bool($value)) {
        return $value;
    }

    if ($value === null) {
        return $default;
    }

    $raw = strtolower(trim((string) $value));
    if ($raw === '') {
        return $default;
    }

    return in_array($raw, ['1', 'true', 'yes', 'on', 'si'], true);
}

/**
 * @param array<string, mixed> $config
 */
function zener_ftth_allow_file_fallback(array $config): bool
{
    $zenerConfig = $config['zener'] ?? null;
    if (is_array($zenerConfig) && array_key_exists('allow_file_fallback', $zenerConfig)) {
        return zener_ftth_bool_flag($zenerConfig['allow_file_fallback'] ?? null, false);
    }

    return false;
}

/**
 * @return array<string, mixed>|null
 */
function zener_ftth_decode_json_payload(mixed $rawPayload): ?array
{
    if (is_array($rawPayload)) {
        return $rawPayload;
    }

    if (is_object($rawPayload)) {
        $encodedObject = json_encode($rawPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($encodedObject) && trim($encodedObject) !== '') {
            $rawPayload = $encodedObject;
        } else {
            return null;
        }
    }

    if (is_resource($rawPayload)) {
        $streamValue = stream_get_contents($rawPayload);
        if (is_string($streamValue)) {
            $rawPayload = $streamValue;
        }
    }

    if (!is_string($rawPayload)) {
        if (is_scalar($rawPayload)) {
            $rawPayload = (string) $rawPayload;
        } else {
            return null;
        }
    }

    $json = trim($rawPayload);
    if ($json === '' || $json === 'null') {
        return null;
    }

    $decoded = json_decode($json, true, 512, JSON_INVALID_UTF8_IGNORE);
    return is_array($decoded) ? $decoded : null;
}

/**
 * @param array<int|string, mixed> $value
 */
function zener_ftth_is_list_array(array $value): bool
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

function zener_ftth_canonicalize_value(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }

    if (zener_ftth_is_list_array($value)) {
        foreach ($value as $index => $item) {
            $value[$index] = zener_ftth_canonicalize_value($item);
        }
        return $value;
    }

    ksort($value);
    foreach ($value as $key => $item) {
        $value[$key] = zener_ftth_canonicalize_value($item);
    }

    return $value;
}

/**
 * @param array<string, mixed> $state
 */
function zener_ftth_state_signature(array $state): string
{
    $canonical = zener_ftth_canonicalize_value($state);
    $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return sha1('{}');
    }

    return sha1($json);
}

/**
 * @param array<string, mixed> $storage
 */
function zener_ftth_history_keep_rows(array $storage = []): int
{
    $configured = zener_ftth_safe_int($storage['history_keep_rows'] ?? 25);
    return max(20, min($configured, 5000));
}

/**
 * @param array<string, mixed> $storage
 */
function zener_ftth_history_min_interval_seconds(array $storage = []): int
{
    $configured = zener_ftth_safe_int($storage['history_min_interval_seconds'] ?? 180);
    return max(0, min($configured, 86400));
}

/**
 * @param array<string, mixed> $storage
 * @return array<string, bool>
 */
function zener_ftth_history_source_key(string $value): string
{
    $normalized = zener_ftth_lower(trim($value));
    $normalized = preg_replace('/[^a-z0-9_]+/', '_', $normalized) ?? '';
    return trim($normalized, '_');
}

/**
 * @param array<string, mixed> $storage
 * @return array<string, bool>
 */
function zener_ftth_history_force_sources(array $storage = []): array
{
    $configured = zener_ftth_safe_string($storage['history_force_sources'] ?? '');
    if ($configured !== '') {
        $map = [];
        foreach (explode(',', $configured) as $rawToken) {
            $token = zener_ftth_history_source_key($rawToken);
            if ($token !== '') {
                $map[$token] = true;
            }
        }
        if ($map !== []) {
            return $map;
        }
    }

    return [
        'project_create' => true,
        'project_update' => true,
        'project_address_upsert' => true,
        'project_address_delete' => true,
        'final_work_rows' => true,
        'final_work_row_update' => true,
        'final_work_row_delete' => true,
        'stage_create' => true,
        'stage_update' => true,
        'stage_delete' => true,
        'activity_create' => true,
        'activity_update' => true,
        'activity_delete' => true,
    ];
}

/**
 * @param array<string, mixed> $storage
 */
function zener_ftth_should_snapshot_history(PDO $pdo, array $storage, string $sourceKey): bool
{
    $sourceToken = zener_ftth_history_source_key($sourceKey);
    $forceSources = zener_ftth_history_force_sources($storage);
    if ($sourceToken !== '' && array_key_exists($sourceToken, $forceSources)) {
        return true;
    }

    $minIntervalSeconds = zener_ftth_history_min_interval_seconds($storage);
    if ($minIntervalSeconds <= 0) {
        return true;
    }

    $statement = $pdo->query(
        'SELECT UNIX_TIMESTAMP(created_at) AS ts
         FROM zener_ftth_state_history
         ORDER BY id DESC
         LIMIT 1'
    );
    $lastTimestamp = (int) ($statement->fetchColumn() ?: 0);
    if ($lastTimestamp <= 0) {
        return true;
    }

    return (time() - $lastTimestamp) >= $minIntervalSeconds;
}

function zener_ftth_prune_state_history(PDO $pdo, int $keepRows = 120): void
{
    $safeKeepRows = max(20, min($keepRows, 5000));
    $offset = $safeKeepRows - 1;

    $cutoffQuery = 'SELECT id FROM zener_ftth_state_history ORDER BY id DESC LIMIT 1 OFFSET ' . $offset;
    $cutoffStatement = $pdo->query($cutoffQuery);
    $cutoffId = (int) ($cutoffStatement->fetchColumn() ?: 0);
    if ($cutoffId <= 0) {
        return;
    }

    $delete = $pdo->prepare('DELETE FROM zener_ftth_state_history WHERE id < :cutoff_id');
    $delete->execute([
        'cutoff_id' => $cutoffId,
    ]);
}

/**
 * @return array<string, mixed>
 */
function zener_ftth_structure_conflicts(): array
{
    $moduleRoot = dirname(__DIR__);
    $apiDir = __DIR__;

    $unexpectedRootFiles = [];
    foreach (['helpers.php', 'bootstrap.php', 'state-store.php', 'xlsx.php'] as $fileName) {
        $path = $moduleRoot . '/' . $fileName;
        if (is_file($path)) {
            $unexpectedRootFiles[] = $path;
        }
    }

    $missingApiFiles = [];
    foreach (['index.php', 'helpers.php', 'bootstrap.php', 'state-store.php', 'xlsx.php'] as $fileName) {
        $path = $apiDir . '/' . $fileName;
        if (!is_file($path)) {
            $missingApiFiles[] = $path;
        }
    }

    return [
        'has_conflicts' => $unexpectedRootFiles !== [] || $missingApiFiles !== [],
        'unexpected_root_php_files' => $unexpectedRootFiles,
        'missing_api_files' => $missingApiFiles,
    ];
}

/**
 * @return array<string, mixed>
 */
function zener_ftth_state_history_stats(PDO $pdo): array
{
    $stats = [
        'rows' => 0,
        'payload_mb' => 0.0,
        'oldest_at' => '',
        'newest_at' => '',
        'data_mb' => 0.0,
        'index_mb' => 0.0,
        'data_free_mb' => 0.0,
        'approx_table_mb' => 0.0,
    ];

    $summary = $pdo->query(
        'SELECT
            COUNT(*) AS rows_count,
            ROUND(COALESCE(SUM(OCTET_LENGTH(payload)), 0) / 1024 / 1024, 2) AS payload_mb,
            MIN(created_at) AS oldest_at,
            MAX(created_at) AS newest_at
         FROM zener_ftth_state_history'
    )->fetch(PDO::FETCH_ASSOC);

    if (is_array($summary)) {
        $stats['rows'] = zener_ftth_safe_int($summary['rows_count'] ?? 0);
        $stats['payload_mb'] = zener_ftth_safe_float($summary['payload_mb'] ?? 0);
        $stats['oldest_at'] = zener_ftth_safe_string($summary['oldest_at'] ?? '');
        $stats['newest_at'] = zener_ftth_safe_string($summary['newest_at'] ?? '');
    }

    $tableInfo = $pdo->query(
        'SELECT
            COALESCE(DATA_LENGTH, 0) AS data_length,
            COALESCE(INDEX_LENGTH, 0) AS index_length,
            COALESCE(DATA_FREE, 0) AS data_free
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = \'zener_ftth_state_history\'
         LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);

    if (is_array($tableInfo)) {
        $dataLength = zener_ftth_safe_float($tableInfo['data_length'] ?? 0);
        $indexLength = zener_ftth_safe_float($tableInfo['index_length'] ?? 0);
        $dataFree = zener_ftth_safe_float($tableInfo['data_free'] ?? 0);
        $stats['data_mb'] = round($dataLength / 1024 / 1024, 2);
        $stats['index_mb'] = round($indexLength / 1024 / 1024, 2);
        $stats['data_free_mb'] = round($dataFree / 1024 / 1024, 2);
        $stats['approx_table_mb'] = round(($dataLength + $indexLength) / 1024 / 1024, 2);
    }

    return $stats;
}

/**
 * @param array<string, mixed> $storage
 * @return array<string, mixed>
 */
function zener_ftth_run_state_maintenance(array $storage, bool $optimize = false): array
{
    $provider = zener_ftth_safe_string($storage['provider'] ?? '');
    if ($provider !== 'mysql' || !($storage['pdo'] ?? null) instanceof PDO) {
        throw new RuntimeException('Mantenimiento disponible solo con almacenamiento MySQL.');
    }

    /** @var PDO $pdo */
    $pdo = $storage['pdo'];
    $keepRows = zener_ftth_history_keep_rows($storage);
    $before = zener_ftth_state_history_stats($pdo);

    zener_ftth_prune_state_history($pdo, $keepRows);

    $optimized = false;
    if ($optimize) {
        $pdo->exec('OPTIMIZE TABLE zener_ftth_state_history');
        $optimized = true;
    }

    $after = zener_ftth_state_history_stats($pdo);

    return [
        'ok' => true,
        'provider' => $provider,
        'database' => zener_ftth_safe_string($storage['database'] ?? ''),
        'keep_rows' => $keepRows,
        'history_min_interval_seconds' => zener_ftth_history_min_interval_seconds($storage),
        'optimized' => $optimized,
        'before' => $before,
        'after' => $after,
    ];
}

function zener_ftth_ensure_storage_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS zener_ftth_state (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            payload JSON NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS zener_ftth_state_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            source VARCHAR(40) NOT NULL,
            payload JSON NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_zener_ftth_state_history_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/**
 * @return array<string, mixed>
 */
function zener_ftth_default_state(): array
{
    $seedPath = zener_ftth_seed_state_path();
    if (!is_file($seedPath)) {
        throw new RuntimeException('No se encontro seed-state.json para inicializar Zener FTTH.');
    }

    $raw = file_get_contents($seedPath);
    if (!is_string($raw) || trim($raw) === '') {
        throw new RuntimeException('El seed-state.json de Zener FTTH esta vacio.');
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('El seed-state.json de Zener FTTH es invalido.');
    }

    return zener_ftth_ensure_state_shape($decoded);
}

/**
 * @param array<string, mixed> $state
 * @return array<string, mixed>
 */
function zener_ftth_ensure_state_shape(array $state): array
{
    $tables = $state['tables'] ?? null;
    if (!is_array($tables)) {
        $tables = [];
    }

    foreach (zener_ftth_known_tables() as $tableName) {
        if (!isset($tables[$tableName]) || !is_array($tables[$tableName])) {
            $tables[$tableName] = [];
        }
    }
    // Limpieza legado: MO de proyecto ahora se gestiona solo en Obra Final.
    unset($tables['project_mo_items']);

    $state['source'] = zener_ftth_safe_string($state['source'] ?? 'json');
    $state['database'] = zener_ftth_safe_string($state['database'] ?? 'zener_ftth');
    $state['exported_at'] = zener_ftth_safe_string($state['exported_at'] ?? zener_ftth_now_iso());
    $state['tables'] = $tables;

    return $state;
}

/**
 * @return array<string, mixed>
 */
function zener_ftth_open_storage(): array
{
    $config = zener_ftth_load_app_config();
    $allowFileFallback = zener_ftth_allow_file_fallback($config);
    $zenerConfig = is_array($config['zener'] ?? null) ? $config['zener'] : [];
    $historyKeepRows = zener_ftth_safe_int($zenerConfig['history_keep_rows'] ?? 25);
    $historyMinIntervalSeconds = zener_ftth_safe_int($zenerConfig['history_min_interval_seconds'] ?? 180);
    $historyForceSources = zener_ftth_safe_string($zenerConfig['history_force_sources'] ?? '');

    try {
        $pdo = zener_ftth_build_pdo($config);
        zener_ftth_ensure_storage_schema($pdo);

        return [
            'ok' => true,
            'provider' => 'mysql',
            'requested_provider' => 'mysql',
            'fallback_reason' => '',
            'message' => 'Conectado a MySQL',
            'database' => zener_ftth_safe_string($config['db']['name'] ?? ''),
            'pdo' => $pdo,
            'history_keep_rows' => $historyKeepRows,
            'history_min_interval_seconds' => $historyMinIntervalSeconds,
            'history_force_sources' => $historyForceSources,
        ];
    } catch (Throwable $exception) {
        if (!$allowFileFallback) {
            return [
                'ok' => false,
                'provider' => 'mysql',
                'requested_provider' => 'mysql',
                'fallback_reason' => $exception->getMessage(),
                'message' => 'No se pudo conectar a MySQL y el fallback local esta deshabilitado.',
                'database' => zener_ftth_safe_string($config['db']['name'] ?? ''),
                'pdo' => null,
                'history_keep_rows' => $historyKeepRows,
                'history_min_interval_seconds' => $historyMinIntervalSeconds,
                'history_force_sources' => $historyForceSources,
            ];
        }

        $seedPath = zener_ftth_seed_state_path();
        $fallbackOk = is_file($seedPath);

        return [
            'ok' => $fallbackOk,
            'provider' => 'file',
            'requested_provider' => 'mysql',
            'fallback_reason' => $exception->getMessage(),
            'message' => $fallbackOk
                ? 'MySQL no disponible; usando fallback local de archivos'
                : 'No se pudo abrir MySQL ni fallback local',
            'database' => basename($seedPath),
            'pdo' => null,
            'history_keep_rows' => $historyKeepRows,
            'history_min_interval_seconds' => $historyMinIntervalSeconds,
            'history_force_sources' => $historyForceSources,
        ];
    }
}

/**
 * @param array<string, mixed> $storage
 * @return array<string, mixed>
 */
function zener_ftth_read_state(array $storage): array
{
    $provider = zener_ftth_safe_string($storage['provider'] ?? '');
    if ($provider === 'mysql' && ($storage['pdo'] ?? null) instanceof PDO) {
        /** @var PDO $pdo */
        $pdo = $storage['pdo'];
        $statement = $pdo->query('SELECT payload FROM zener_ftth_state WHERE id = 1 LIMIT 1');
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            $decodedPayload = zener_ftth_decode_json_payload($row['payload'] ?? null);
            if (is_array($decodedPayload)) {
                $state = zener_ftth_ensure_state_shape($decodedPayload);
                zener_ftth_sync_shared_projects_best_effort($pdo, $state);
                return $state;
            }

            // Recover from most recent history snapshot if the current row cannot be decoded.
            $historyStatement = $pdo->query(
                'SELECT payload
                 FROM zener_ftth_state_history
                 ORDER BY id DESC
                 LIMIT 1'
            );
            $historyRow = $historyStatement->fetch(PDO::FETCH_ASSOC);
            if (is_array($historyRow)) {
                $historyPayload = zener_ftth_decode_json_payload($historyRow['payload'] ?? null);
                if (is_array($historyPayload)) {
                    $restoredState = zener_ftth_ensure_state_shape($historyPayload);
                    zener_ftth_sync_shared_projects_best_effort($pdo, $restoredState);
                    zener_ftth_write_state($storage, $restoredState, 'restore_from_history');
                    return $restoredState;
                }
            }

            throw new RuntimeException('No se pudo leer el estado de Zener FTTH desde MySQL.');
        }

        // Only seed the table when the state row does not exist yet.
        $seed = zener_ftth_default_state();
        zener_ftth_write_state($storage, $seed, 'seed_mysql');
        return $seed;
    }

    $localPath = zener_ftth_local_state_path();
    if (is_file($localPath)) {
        $raw = file_get_contents($localPath);
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return zener_ftth_ensure_state_shape($decoded);
            }
        }
    }

    return zener_ftth_default_state();
}

/**
 * @param array<string, mixed> $storage
 * @param array<string, mixed> $state
 */
function zener_ftth_write_state(array $storage, array $state, string $source = 'api'): void
{
    $state = zener_ftth_ensure_state_shape($state);
    $provider = zener_ftth_safe_string($storage['provider'] ?? '');

    if ($provider === 'mysql' && ($storage['pdo'] ?? null) instanceof PDO) {
        /** @var PDO $pdo */
        $pdo = $storage['pdo'];
        $payloadJson = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payloadJson)) {
            throw new RuntimeException('No se pudo serializar el estado de Zener FTTH.');
        }

        $pdo->beginTransaction();
        try {
            $currentStateStatement = $pdo->query(
                'SELECT payload
                 FROM zener_ftth_state
                 WHERE id = 1
                 FOR UPDATE'
            );
            $currentRow = $currentStateStatement->fetch(PDO::FETCH_ASSOC);
            if (is_array($currentRow)) {
                $currentPayloadValue = $currentRow['payload'] ?? null;
                $currentPayloadJson = '';
                if (is_string($currentPayloadValue)) {
                    $currentPayloadJson = trim($currentPayloadValue);
                } elseif (is_scalar($currentPayloadValue)) {
                    $currentPayloadJson = trim((string) $currentPayloadValue);
                }

                // Fast path: identical serialized payload, avoid JSON decode/hashing work.
                if ($currentPayloadJson !== '' && $currentPayloadJson === $payloadJson) {
                    $pdo->commit();
                    return;
                }

                // Safety path: payload may differ only in serialization details.
                $currentState = zener_ftth_decode_json_payload($currentPayloadValue);
                if (is_array($currentState)) {
                    $currentSignature = zener_ftth_state_signature(zener_ftth_ensure_state_shape($currentState));
                    $incomingSignature = zener_ftth_state_signature($state);
                    if (hash_equals($currentSignature, $incomingSignature)) {
                        $pdo->commit();
                        return;
                    }
                }
            }

            $statement = $pdo->prepare(
                'INSERT INTO zener_ftth_state (id, payload, updated_at)
                 VALUES (1, :payload, NOW())
                 ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = NOW()'
            );
            $statement->execute(['payload' => $payloadJson]);

            $sourceKey = substr($source !== '' ? $source : 'api', 0, 40);
            if ($sourceKey !== 'seed_mysql' && $sourceKey !== 'restore_from_history') {
                if (zener_ftth_should_snapshot_history($pdo, $storage, $sourceKey)) {
                    $history = $pdo->prepare(
                        'INSERT INTO zener_ftth_state_history (source, payload) VALUES (:source, :payload)'
                    );
                    $history->execute([
                        'source' => $sourceKey,
                        'payload' => $payloadJson,
                    ]);
                }
                zener_ftth_prune_state_history($pdo, zener_ftth_history_keep_rows($storage));
            }

            zener_ftth_sync_shared_projects($pdo, $state);
            $pdo->commit();
            return;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    $targetPath = zener_ftth_local_state_path();
    $payloadJson = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payloadJson)) {
        throw new RuntimeException('No se pudo serializar el estado local de Zener FTTH.');
    }

    $written = @file_put_contents($targetPath, $payloadJson . PHP_EOL, LOCK_EX);
    if ($written === false) {
        throw new RuntimeException('No se pudo guardar el fallback local de Zener FTTH.');
    }
}

/**
 * @param array<string, mixed> $state
 */
function zener_ftth_tables(array $state): array
{
    $tables = $state['tables'] ?? [];
    return is_array($tables) ? $tables : [];
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_table(array $state, string $tableName): array
{
    $tables = zener_ftth_tables($state);
    $rows = $tables[$tableName] ?? [];
    if (!is_array($rows)) {
        return [];
    }

    $normalized = [];
    foreach ($rows as $row) {
        if (is_array($row)) {
            $normalized[] = $row;
        }
    }

    return array_values($normalized);
}

/**
 * @param array<string, mixed> $state
 * @param array<int, array<string, mixed>> $rows
 * @return array<string, mixed>
 */
function zener_ftth_set_table(array $state, string $tableName, array $rows): array
{
    $state = zener_ftth_ensure_state_shape($state);
    $state['tables'][$tableName] = array_values($rows);
    $state['exported_at'] = zener_ftth_now_iso();
    return $state;
}

/**
 * @param array<int, array<string, mixed>> $rows
 */
function zener_ftth_next_id(array $rows): int
{
    $maxId = 0;
    foreach ($rows as $row) {
        $maxId = max($maxId, zener_ftth_safe_int($row['id'] ?? 0));
    }

    return $maxId + 1;
}

/**
 * @param array<string, mixed> $storage
 * @param callable(array<string, mixed>):array<string, mixed> $mutator
 * @return array<string, mixed>
 */
function zener_ftth_mutate_state(array $storage, callable $mutator, string $source): array
{
    $state = zener_ftth_read_state($storage);
    $updatedState = $mutator($state);
    $updatedState = zener_ftth_ensure_state_shape($updatedState);
    zener_ftth_write_state($storage, $updatedState, $source);
    return $updatedState;
}

/**
 * @param array<string, mixed> $state
 */
function zener_ftth_sync_shared_projects(PDO $pdo, array $state): void
{
    $repository = new \App\SharedProjectRepository($pdo);
    $repository->syncZenerStatePayload($state);
}

/**
 * @param array<string, mixed> $state
 */
function zener_ftth_sync_shared_projects_best_effort(PDO $pdo, array $state): void
{
    static $syncedInCurrentRequest = false;
    if ($syncedInCurrentRequest) {
        return;
    }

    try {
        zener_ftth_sync_shared_projects($pdo, $state);
    } catch (Throwable $exception) {
        unset($exception);
    }

    $syncedInCurrentRequest = true;
}
