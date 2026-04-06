<?php
declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

final class SharedProjectRepository
{
    private static bool $schemaEnsured = false;

    public function __construct(private PDO $pdo)
    {
    }

    public function ensureSchema(): void
    {
        if (self::$schemaEnsured) {
            return;
        }

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS shared_projects (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                source VARCHAR(40) NOT NULL,
                external_id BIGINT UNSIGNED NOT NULL,
                project_code VARCHAR(80) NULL,
                custom_id VARCHAR(120) NULL,
                project_name VARCHAR(255) NOT NULL,
                status_name VARCHAR(80) NULL,
                region_name VARCHAR(120) NULL,
                commune_name VARCHAR(120) NULL,
                city_name VARCHAR(120) NULL,
                payload JSON NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_shared_projects_source_external (source, external_id),
                KEY idx_shared_projects_source_active (source, is_active),
                KEY idx_shared_projects_project_code (project_code),
                KEY idx_shared_projects_project_name (project_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        self::$schemaEnsured = true;
    }

    /**
     * @param array<int, array<string, mixed>> $projects
     */
    public function syncZenerProjects(array $projects): int
    {
        $this->ensureSchema();

        $normalizedRows = [];
        foreach ($projects as $project) {
            if (!is_array($project)) {
                continue;
            }

            $externalId = (int) ($project['id'] ?? $project['project_id'] ?? 0);
            if ($externalId <= 0) {
                continue;
            }

            $projectName = trim((string) ($project['project_name'] ?? ''));
            if ($projectName === '') {
                $projectName = 'Proyecto ' . $externalId;
            }

            $normalizedRows[$externalId] = [
                'external_id' => $externalId,
                'project_code' => $this->cut((string) ($project['project_code'] ?? ''), 80),
                'custom_id' => $this->cut((string) ($project['custom_id'] ?? $project['id_propio'] ?? ''), 120),
                'project_name' => $this->cut($projectName, 255),
                'status_name' => $this->cut((string) ($project['status'] ?? ''), 80),
                'region_name' => $this->cut((string) ($project['region'] ?? ''), 120),
                'commune_name' => $this->cut((string) ($project['commune'] ?? ''), 120),
                'city_name' => $this->cut((string) ($project['city'] ?? ''), 120),
                'payload' => $project,
            ];
        }

        $manageTransaction = !$this->pdo->inTransaction();
        if ($manageTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            if ($normalizedRows === []) {
                $deactivateAll = $this->pdo->prepare(
                    "UPDATE shared_projects
                     SET is_active = 0, updated_at = CURRENT_TIMESTAMP
                     WHERE source = 'zener'"
                );
                $deactivateAll->execute();

                if ($manageTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->commit();
                }

                return 0;
            }

            $ids = array_keys($normalizedRows);
            $idPlaceholders = implode(',', array_fill(0, count($ids), '?'));
            if ($idPlaceholders !== '') {
                $deactivate = $this->pdo->prepare(
                    "UPDATE shared_projects
                     SET is_active = 0, updated_at = CURRENT_TIMESTAMP
                     WHERE source = 'zener'
                       AND external_id NOT IN ($idPlaceholders)"
                );
                $deactivate->execute($ids);
            }

            $upsert = $this->pdo->prepare(
                'INSERT INTO shared_projects (
                    source,
                    external_id,
                    project_code,
                    custom_id,
                    project_name,
                    status_name,
                    region_name,
                    commune_name,
                    city_name,
                    payload,
                    is_active
                ) VALUES (
                    :source,
                    :external_id,
                    :project_code,
                    :custom_id,
                    :project_name,
                    :status_name,
                    :region_name,
                    :commune_name,
                    :city_name,
                    :payload,
                    1
                )
                ON DUPLICATE KEY UPDATE
                    project_code = VALUES(project_code),
                    custom_id = VALUES(custom_id),
                    project_name = VALUES(project_name),
                    status_name = VALUES(status_name),
                    region_name = VALUES(region_name),
                    commune_name = VALUES(commune_name),
                    city_name = VALUES(city_name),
                    payload = VALUES(payload),
                    is_active = 1,
                    updated_at = CURRENT_TIMESTAMP'
            );

            foreach ($normalizedRows as $row) {
                $payloadJson = json_encode($row['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (!is_string($payloadJson)) {
                    $payloadJson = null;
                }

                $upsert->execute([
                    'source' => 'zener',
                    'external_id' => (int) $row['external_id'],
                    'project_code' => $row['project_code'] !== '' ? (string) $row['project_code'] : null,
                    'custom_id' => $row['custom_id'] !== '' ? (string) $row['custom_id'] : null,
                    'project_name' => (string) $row['project_name'],
                    'status_name' => $row['status_name'] !== '' ? (string) $row['status_name'] : null,
                    'region_name' => $row['region_name'] !== '' ? (string) $row['region_name'] : null,
                    'commune_name' => $row['commune_name'] !== '' ? (string) $row['commune_name'] : null,
                    'city_name' => $row['city_name'] !== '' ? (string) $row['city_name'] : null,
                    'payload' => $payloadJson,
                ]);
            }

            if ($manageTransaction && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
            return count($normalizedRows);
        } catch (Throwable $exception) {
            if ($manageTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeZenerProjects(): array
    {
        $this->ensureSchema();

        $statement = $this->pdo->query(
            "SELECT external_id AS id,
                    custom_id AS id_propio,
                    project_code,
                    project_name,
                    status_name AS status,
                    region_name AS region,
                    commune_name AS commune,
                    city_name AS city,
                    updated_at
             FROM shared_projects
             WHERE source = 'zener'
               AND is_active = 1
             ORDER BY external_id DESC"
        );
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<string, mixed> $state
     */
    public function syncZenerStatePayload(array $state): int
    {
        $tables = $state['tables'] ?? null;
        if (!is_array($tables)) {
            return 0;
        }

        $projects = $tables['projects'] ?? null;
        if (!is_array($projects)) {
            return 0;
        }

        return $this->syncZenerProjects($projects);
    }

    private function cut(string $value, int $maxLength): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($trimmed, 0, $maxLength, 'UTF-8');
        }

        return substr($trimmed, 0, $maxLength);
    }
}
