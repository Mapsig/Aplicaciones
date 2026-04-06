<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use Throwable;

final class ConstructionDailyRepository
{
    private bool $schemaEnsured = false;
    private ?string $schemaName = null;

    public function __construct(private PDO $pdo)
    {
    }

    public function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_daily_reports (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                project_id INT UNSIGNED NOT NULL,
                project_code VARCHAR(60) NULL,
                project_name VARCHAR(220) NULL,
                section_name VARCHAR(120) NOT NULL,
                work_date DATE NOT NULL,
                tasks_text TEXT NOT NULL,
                technician_user_id INT UNSIGNED NULL,
                technician_name VARCHAR(120) NOT NULL,
                location_lat DECIMAL(10,7) NULL,
                location_lng DECIMAL(10,7) NULL,
                location_accuracy_m DECIMAL(10,2) NULL,
                location_source VARCHAR(40) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_cdr_project_date (project_id, work_date),
                KEY idx_cdr_user_date (technician_user_id, work_date),
                KEY idx_cdr_work_date (work_date),
                CONSTRAINT fk_cdr_user
                    FOREIGN KEY (technician_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_daily_photos (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                report_id BIGINT UNSIGNED NOT NULL,
                drive_url VARCHAR(1024) NOT NULL,
                caption VARCHAR(255) NULL,
                location_lat DECIMAL(10,7) NULL,
                location_lng DECIMAL(10,7) NULL,
                location_accuracy_m DECIMAL(10,2) NULL,
                location_source VARCHAR(40) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_cdph_report (report_id),
                CONSTRAINT fk_cdph_report
                    FOREIGN KEY (report_id) REFERENCES construction_daily_reports(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_activity_groups (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                group_name VARCHAR(120) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by_user_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_cag_group_name (group_name),
                KEY idx_cag_active_name (is_active, group_name),
                CONSTRAINT fk_cag_user
                    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_activity_catalog (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NULL,
                group_name VARCHAR(120) NOT NULL,
                activity_name VARCHAR(180) NOT NULL,
                unit_label VARCHAR(20) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by_user_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_cac_group_activity (group_name, activity_name),
                KEY idx_cac_group_name (group_name, is_active),
                KEY idx_cac_group_id (group_id),
                CONSTRAINT fk_cac_user
                    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_material_catalog (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                group_id BIGINT UNSIGNED NULL,
                group_name VARCHAR(120) NOT NULL,
                material_name VARCHAR(180) NOT NULL,
                unit_label VARCHAR(20) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by_user_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_cmc_group_material (group_name, material_name),
                KEY idx_cmc_group_name (group_name, is_active),
                KEY idx_cmc_group_id (group_id),
                CONSTRAINT fk_cmc_user
                    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_daily_report_activities (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                report_id BIGINT UNSIGNED NOT NULL,
                catalog_activity_id BIGINT UNSIGNED NULL,
                group_name VARCHAR(120) NOT NULL,
                activity_name VARCHAR(180) NOT NULL,
                quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
                unit_label VARCHAR(20) NULL,
                notes VARCHAR(255) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_cdr_activity_report (report_id),
                KEY idx_cdr_activity_group (group_name),
                CONSTRAINT fk_cdr_activity_report
                    FOREIGN KEY (report_id) REFERENCES construction_daily_reports(id) ON DELETE CASCADE,
                CONSTRAINT fk_cdr_activity_catalog
                    FOREIGN KEY (catalog_activity_id) REFERENCES construction_activity_catalog(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_daily_activity_materials (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                report_activity_id BIGINT UNSIGNED NOT NULL,
                material_name VARCHAR(180) NOT NULL,
                quantity DECIMAL(12,2) NOT NULL DEFAULT 0,
                unit_label VARCHAR(20) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_cdam_activity (report_activity_id),
                CONSTRAINT fk_cdam_activity
                    FOREIGN KEY (report_activity_id) REFERENCES construction_daily_report_activities(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_project_drive_folders (
                project_id INT UNSIGNED NOT NULL PRIMARY KEY,
                project_code VARCHAR(60) NULL,
                project_name VARCHAR(220) NULL,
                folder_name VARCHAR(220) NOT NULL,
                drive_folder_id VARCHAR(120) NOT NULL,
                drive_folder_web_view_link VARCHAR(1024) NULL,
                created_by_user_id INT UNSIGNED NULL,
                last_verified_at TIMESTAMP NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_cpdf_drive_folder_id (drive_folder_id),
                KEY idx_cpdf_project_code (project_code),
                CONSTRAINT fk_cpdf_user
                    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_project_assignments (
                project_id INT UNSIGNED NOT NULL,
                technician_user_id INT UNSIGNED NOT NULL,
                assigned_by_user_id INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (project_id, technician_user_id),
                KEY idx_cpa_technician_project (technician_user_id, project_id),
                KEY idx_cpa_assigned_by (assigned_by_user_id),
                CONSTRAINT fk_cpa_technician
                    FOREIGN KEY (technician_user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_cpa_assigned_by
                    FOREIGN KEY (assigned_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->ensureReportGeoColumns();
        $this->ensurePhotoGeoColumns();
        $this->ensureCatalogGroupColumn();
        $this->ensureMaterialGroupColumn();
        $this->syncCatalogGroups();
        $this->schemaEnsured = true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activityGroups(bool $onlyActive = true): array
    {
        $this->ensureSchema();

        $sql = 'SELECT id, group_name, is_active, created_at, updated_at
                FROM construction_activity_groups';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY group_name ASC, id ASC LIMIT 800';

        $statement = $this->pdo->query($sql);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createActivityGroup(array $data): int
    {
        $this->ensureSchema();

        $groupName = trim((string) ($data['group_name'] ?? ''));
        $createdByUserId = (int) ($data['created_by_user_id'] ?? 0);
        $isActive = (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0;

        if ($groupName === '') {
            throw new RuntimeException('El nombre del grupo es obligatorio.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO construction_activity_groups
                (group_name, is_active, created_by_user_id)
             VALUES
                (:group_name, :is_active, :created_by_user_id)
             ON DUPLICATE KEY UPDATE
                is_active = VALUES(is_active),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'group_name' => substr($groupName, 0, 120),
            'is_active' => $isActive,
            'created_by_user_id' => $createdByUserId > 0 ? $createdByUserId : null,
        ]);

        $lastInsert = (int) $this->pdo->lastInsertId();
        if ($lastInsert > 0) {
            return $lastInsert;
        }

        $find = $this->pdo->prepare(
            'SELECT id
             FROM construction_activity_groups
             WHERE group_name = :group_name
             LIMIT 1'
        );
        $find->execute([
            'group_name' => substr($groupName, 0, 120),
        ]);
        return (int) ($find->fetchColumn() ?: 0);
    }

    public function ensurePhotoGeoColumns(): void
    {
        $this->ensureColumn(
            'construction_daily_photos',
            'location_lat',
            'ADD COLUMN location_lat DECIMAL(10,7) NULL AFTER caption'
        );
        $this->ensureColumn(
            'construction_daily_photos',
            'location_lng',
            'ADD COLUMN location_lng DECIMAL(10,7) NULL AFTER location_lat'
        );
        $this->ensureColumn(
            'construction_daily_photos',
            'location_accuracy_m',
            'ADD COLUMN location_accuracy_m DECIMAL(10,2) NULL AFTER location_lng'
        );
        $this->ensureColumn(
            'construction_daily_photos',
            'location_source',
            "ADD COLUMN location_source VARCHAR(40) NULL AFTER location_accuracy_m"
        );
    }

    public function ensureReportGeoColumns(): void
    {
        $this->ensureColumn(
            'construction_daily_reports',
            'location_lat',
            'ADD COLUMN location_lat DECIMAL(10,7) NULL AFTER technician_name'
        );
        $this->ensureColumn(
            'construction_daily_reports',
            'location_lng',
            'ADD COLUMN location_lng DECIMAL(10,7) NULL AFTER location_lat'
        );
        $this->ensureColumn(
            'construction_daily_reports',
            'location_accuracy_m',
            'ADD COLUMN location_accuracy_m DECIMAL(10,2) NULL AFTER location_lng'
        );
        $this->ensureColumn(
            'construction_daily_reports',
            'location_source',
            "ADD COLUMN location_source VARCHAR(40) NULL AFTER location_accuracy_m"
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function zenerProjects(): array
    {
        try {
            $sharedProjectRepository = new SharedProjectRepository($this->pdo);
            $sharedProjects = $sharedProjectRepository->activeZenerProjects();
            if ($sharedProjects !== []) {
                return $this->normalizeProjects($sharedProjects);
            }
        } catch (Throwable $exception) {
            unset($exception);
        }

        $projectRows = $this->projectsFromJsonPath();
        if ($projectRows === []) {
            $projectRows = $this->projectsFromWholePayload();
        }

        if ($projectRows === []) {
            return [];
        }

        try {
            $sharedProjectRepository = new SharedProjectRepository($this->pdo);
            $sharedProjectRepository->syncZenerProjects($projectRows);
            $sharedProjects = $sharedProjectRepository->activeZenerProjects();
            if ($sharedProjects !== []) {
                return $this->normalizeProjects($sharedProjects);
            }
        } catch (Throwable $exception) {
            unset($exception);
        }

        return $this->normalizeProjects($projectRows);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activityCatalog(bool $onlyActive = true): array
    {
        $this->ensureSchema();

        $sql = 'SELECT id, group_id, group_name, activity_name, unit_label, is_active, created_at, updated_at
                FROM construction_activity_catalog';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY group_name ASC, activity_name ASC, id ASC LIMIT 1200';

        $statement = $this->pdo->query($sql);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function materialCatalog(bool $onlyActive = true): array
    {
        $this->ensureSchema();

        $sql = 'SELECT id, group_id, group_name, material_name, unit_label, is_active, created_at, updated_at
                FROM construction_material_catalog';
        if ($onlyActive) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY group_name ASC, material_name ASC, id ASC LIMIT 1200';

        $statement = $this->pdo->query($sql);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function zenerStageActivityMaterialCatalog(bool $onlyActive = true): array
    {
        $stageRows = $this->zenerStateTableRows('stage_catalog');
        $materialRows = $this->zenerStateTableRows('material_catalog');
        $defaultsRows = $this->zenerStateTableRows('stage_material_defaults');

        $activitiesByKey = [];
        foreach ($stageRows as $row) {
            if (!is_array($row)) {
                continue;
            }

            if ($onlyActive && !$this->isCatalogRowActive($row)) {
                continue;
            }

            $activityName = trim((string) ($row['stage_name'] ?? $row['stage'] ?? ''));
            if ($activityName === '') {
                continue;
            }

            $activityKey = $this->catalogTextKey($activityName);
            if ($activityKey === '') {
                continue;
            }

            $sortOrder = (int) ($row['sort_order'] ?? 9999);
            $unitLabel = trim((string) ($row['unit_label'] ?? $row['unit'] ?? ''));

            $current = $activitiesByKey[$activityKey] ?? null;
            if (!is_array($current) || $sortOrder < (int) ($current['sort_order'] ?? 9999)) {
                $activitiesByKey[$activityKey] = [
                    'activity_name' => $activityName,
                    'sort_order' => $sortOrder,
                    'unit_label' => $unitLabel,
                ];
                continue;
            }

            if (trim((string) ($current['unit_label'] ?? '')) === '' && $unitLabel !== '') {
                $current['unit_label'] = $unitLabel;
                $activitiesByKey[$activityKey] = $current;
            }
        }

        $materialsByCode = [];
        foreach ($materialRows as $row) {
            if (!is_array($row)) {
                continue;
            }

            if ($onlyActive && !$this->isCatalogRowActive($row)) {
                continue;
            }

            $materialCode = trim((string) ($row['material_code'] ?? $row['cod'] ?? ''));
            if ($materialCode === '') {
                continue;
            }

            $materialKey = $this->catalogCodeKey($materialCode);
            if ($materialKey === '') {
                continue;
            }

            $description = trim((string) ($row['description'] ?? $row['uo'] ?? ''));
            $unitLabel = trim((string) ($row['unit'] ?? $row['um'] ?? ''));
            $label = $materialCode;
            if ($description !== '') {
                $label .= ' - ' . $description;
            }

            $materialsByCode[$materialKey] = [
                'material_code' => $materialCode,
                'material_name' => $materialCode,
                'material_label' => $label,
                'material_description' => $description,
                'unit_label' => $unitLabel,
            ];
        }

        $materialsByActivity = [];
        foreach ($defaultsRows as $row) {
            if (!is_array($row)) {
                continue;
            }

            if ($onlyActive && !$this->isCatalogRowActive($row)) {
                continue;
            }

            $activityName = trim((string) ($row['stage_name'] ?? ''));
            $materialCode = trim((string) ($row['material_code'] ?? $row['cod'] ?? ''));
            if ($activityName === '' || $materialCode === '') {
                continue;
            }

            $activityKey = $this->catalogTextKey($activityName);
            if ($activityKey === '') {
                continue;
            }

            if (!isset($activitiesByKey[$activityKey])) {
                if ($onlyActive) {
                    continue;
                }
                $activitiesByKey[$activityKey] = [
                    'activity_name' => $activityName,
                    'sort_order' => 9999,
                    'unit_label' => '',
                ];
            }

            $canonicalActivity = (string) ($activitiesByKey[$activityKey]['activity_name'] ?? $activityName);
            $materialKey = $this->catalogCodeKey($materialCode);
            $materialMeta = $materialsByCode[$materialKey] ?? [
                'material_code' => $materialCode,
                'material_name' => $materialCode,
                'material_label' => $materialCode,
                'material_description' => '',
                'unit_label' => '',
            ];

            $defaultUnit = trim((string) ($row['unit_label'] ?? $row['unit'] ?? ''));
            if ($defaultUnit !== '' && trim((string) ($materialMeta['unit_label'] ?? '')) === '') {
                $materialMeta['unit_label'] = $defaultUnit;
            }

            if (!isset($materialsByActivity[$canonicalActivity])) {
                $materialsByActivity[$canonicalActivity] = [];
            }

            $materialDedupKey = $this->catalogCodeKey((string) ($materialMeta['material_code'] ?? ''));
            if ($materialDedupKey === '') {
                $materialDedupKey = $this->catalogTextKey((string) ($materialMeta['material_name'] ?? ''));
            }
            if ($materialDedupKey === '') {
                continue;
            }

            $materialsByActivity[$canonicalActivity][$materialDedupKey] = $materialMeta;
        }

        $activityRows = array_values($activitiesByKey);
        usort($activityRows, static function (array $left, array $right): int {
            $orderCompare = (int) ($left['sort_order'] ?? 9999) <=> (int) ($right['sort_order'] ?? 9999);
            if ($orderCompare !== 0) {
                return $orderCompare;
            }

            return strcasecmp((string) ($left['activity_name'] ?? ''), (string) ($right['activity_name'] ?? ''));
        });

        $activities = [];
        $activityUnits = [];
        foreach ($activityRows as $activityRow) {
            $activityName = trim((string) ($activityRow['activity_name'] ?? ''));
            if ($activityName === '') {
                continue;
            }
            $activities[] = $activityName;
            $activityUnits[$activityName] = trim((string) ($activityRow['unit_label'] ?? ''));
            if (!isset($materialsByActivity[$activityName])) {
                $materialsByActivity[$activityName] = [];
            }
        }

        $materialsByActivityList = [];
        foreach ($materialsByActivity as $activityName => $materials) {
            if (!is_array($materials)) {
                $materialsByActivityList[$activityName] = [];
                continue;
            }

            $items = array_values($materials);
            usort($items, static function (array $left, array $right): int {
                $leftCode = trim((string) ($left['material_code'] ?? $left['material_name'] ?? ''));
                $rightCode = trim((string) ($right['material_code'] ?? $right['material_name'] ?? ''));
                $codeCompare = strcasecmp($leftCode, $rightCode);
                if ($codeCompare !== 0) {
                    return $codeCompare;
                }

                $leftLabel = trim((string) ($left['material_label'] ?? ''));
                $rightLabel = trim((string) ($right['material_label'] ?? ''));
                return strcasecmp($leftLabel, $rightLabel);
            });

            $materialsByActivityList[(string) $activityName] = $items;
        }

        if ($onlyActive && $activities === [] && ($stageRows !== [] || $defaultsRows !== [])) {
            return $this->zenerStageActivityMaterialCatalog(false);
        }

        return [
            'activities' => $activities,
            'activity_units' => $activityUnits,
            'materials_by_activity' => $materialsByActivityList,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createCatalogActivity(array $data): int
    {
        $this->ensureSchema();

        $groupId = (int) ($data['group_id'] ?? 0);
        $groupName = trim((string) ($data['group_name'] ?? ''));
        $activityName = trim((string) ($data['activity_name'] ?? ''));
        $unitLabel = trim((string) ($data['unit_label'] ?? ''));
        $createdByUserId = (int) ($data['created_by_user_id'] ?? 0);
        $isActive = (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0;

        if ($groupId > 0) {
            $groupName = $this->groupNameById($groupId);
        } elseif ($groupName !== '') {
            $groupId = $this->createActivityGroup([
                'group_name' => $groupName,
                'created_by_user_id' => $createdByUserId,
                'is_active' => 1,
            ]);
            $groupName = $this->groupNameById($groupId);
        }

        if ($groupName === '' || $activityName === '') {
            throw new RuntimeException('Debes seleccionar grupo y actividad para el catalogo.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO construction_activity_catalog
                (group_id, group_name, activity_name, unit_label, is_active, created_by_user_id)
             VALUES
                (:group_id, :group_name, :activity_name, :unit_label, :is_active, :created_by_user_id)
             ON DUPLICATE KEY UPDATE
                group_id = VALUES(group_id),
                unit_label = VALUES(unit_label),
                is_active = VALUES(is_active),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'group_id' => $groupId > 0 ? $groupId : null,
            'group_name' => substr($groupName, 0, 120),
            'activity_name' => substr($activityName, 0, 180),
            'unit_label' => $unitLabel !== '' ? substr($unitLabel, 0, 20) : null,
            'is_active' => $isActive,
            'created_by_user_id' => $createdByUserId > 0 ? $createdByUserId : null,
        ]);

        $lastInsert = (int) $this->pdo->lastInsertId();
        if ($lastInsert > 0) {
            return $lastInsert;
        }

        $find = $this->pdo->prepare(
            'SELECT id
             FROM construction_activity_catalog
             WHERE group_name = :group_name
               AND activity_name = :activity_name
             LIMIT 1'
        );
        $find->execute([
            'group_name' => substr($groupName, 0, 120),
            'activity_name' => substr($activityName, 0, 180),
        ]);
        return (int) ($find->fetchColumn() ?: 0);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createCatalogMaterial(array $data): int
    {
        $this->ensureSchema();

        $groupId = (int) ($data['group_id'] ?? 0);
        $groupName = trim((string) ($data['group_name'] ?? ''));
        $materialName = trim((string) ($data['material_name'] ?? ''));
        $unitLabel = trim((string) ($data['unit_label'] ?? ''));
        $createdByUserId = (int) ($data['created_by_user_id'] ?? 0);
        $isActive = (int) ($data['is_active'] ?? 1) === 1 ? 1 : 0;

        if ($groupId > 0) {
            $groupName = $this->groupNameById($groupId);
        } elseif ($groupName !== '') {
            $groupId = $this->createActivityGroup([
                'group_name' => $groupName,
                'created_by_user_id' => $createdByUserId,
                'is_active' => 1,
            ]);
            $groupName = $this->groupNameById($groupId);
        }

        if ($groupName === '' || $materialName === '') {
            throw new RuntimeException('Debes seleccionar grupo y material para el catalogo.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO construction_material_catalog
                (group_id, group_name, material_name, unit_label, is_active, created_by_user_id)
             VALUES
                (:group_id, :group_name, :material_name, :unit_label, :is_active, :created_by_user_id)
             ON DUPLICATE KEY UPDATE
                group_id = VALUES(group_id),
                unit_label = VALUES(unit_label),
                is_active = VALUES(is_active),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'group_id' => $groupId > 0 ? $groupId : null,
            'group_name' => substr($groupName, 0, 120),
            'material_name' => substr($materialName, 0, 180),
            'unit_label' => $unitLabel !== '' ? substr($unitLabel, 0, 20) : null,
            'is_active' => $isActive,
            'created_by_user_id' => $createdByUserId > 0 ? $createdByUserId : null,
        ]);

        $lastInsert = (int) $this->pdo->lastInsertId();
        if ($lastInsert > 0) {
            return $lastInsert;
        }

        $find = $this->pdo->prepare(
            'SELECT id
             FROM construction_material_catalog
             WHERE group_name = :group_name
               AND material_name = :material_name
             LIMIT 1'
        );
        $find->execute([
            'group_name' => substr($groupName, 0, 120),
            'material_name' => substr($materialName, 0, 180),
        ]);
        return (int) ($find->fetchColumn() ?: 0);
    }

    /**
     * @return array<int, int>
     */
    public function assignedProjectIdsForTechnician(int $technicianUserId): array
    {
        $this->ensureSchema();
        if ($technicianUserId <= 0) {
            return [];
        }

        $statement = $this->pdo->prepare(
            'SELECT project_id
             FROM construction_project_assignments
             WHERE technician_user_id = :technician_user_id
             ORDER BY project_id ASC'
        );
        $statement->execute([
            'technician_user_id' => $technicianUserId,
        ]);
        $rows = $statement->fetchAll(PDO::FETCH_COLUMN);
        if (!is_array($rows)) {
            return [];
        }

        $projectIds = array_map('intval', $rows);
        $projectIds = array_values(array_unique(array_filter($projectIds, static fn (int $id): bool => $id > 0)));
        sort($projectIds);
        return $projectIds;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function projectAssignments(int $projectId = 0): array
    {
        $this->ensureSchema();

        $sql = 'SELECT a.project_id,
                       a.technician_user_id,
                       a.assigned_by_user_id,
                       a.created_at,
                       a.updated_at,
                       t.name AS technician_name,
                       t.email AS technician_email,
                       s.name AS assigned_by_name,
                       s.email AS assigned_by_email
                FROM construction_project_assignments a
                INNER JOIN users t ON t.id = a.technician_user_id
                LEFT JOIN users s ON s.id = a.assigned_by_user_id';
        $params = [];
        if ($projectId > 0) {
            $sql .= ' WHERE a.project_id = :project_id';
            $params['project_id'] = $projectId;
        }
        $sql .= ' ORDER BY a.project_id ASC, t.name ASC, t.email ASC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    public function assignProjectToTechnician(int $projectId, int $technicianUserId, int $assignedByUserId = 0): void
    {
        $this->ensureSchema();
        if ($projectId <= 0 || $technicianUserId <= 0) {
            throw new RuntimeException('Proyecto y tecnico son obligatorios para asignar.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO construction_project_assignments
                (project_id, technician_user_id, assigned_by_user_id)
             VALUES
                (:project_id, :technician_user_id, :assigned_by_user_id)
             ON DUPLICATE KEY UPDATE
                assigned_by_user_id = VALUES(assigned_by_user_id),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'project_id' => $projectId,
            'technician_user_id' => $technicianUserId,
            'assigned_by_user_id' => $assignedByUserId > 0 ? $assignedByUserId : null,
        ]);
    }

    public function removeProjectAssignment(int $projectId, int $technicianUserId): void
    {
        $this->ensureSchema();
        if ($projectId <= 0 || $technicianUserId <= 0) {
            return;
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM construction_project_assignments
             WHERE project_id = :project_id
               AND technician_user_id = :technician_user_id'
        );
        $statement->execute([
            'project_id' => $projectId,
            'technician_user_id' => $technicianUserId,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function projectDriveFolderByProjectId(int $projectId): ?array
    {
        $this->ensureSchema();
        if ($projectId <= 0) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT project_id,
                    project_code,
                    project_name,
                    folder_name,
                    drive_folder_id,
                    drive_folder_web_view_link,
                    created_by_user_id,
                    last_verified_at,
                    created_at,
                    updated_at
             FROM construction_project_drive_folders
             WHERE project_id = :project_id
             LIMIT 1'
        );
        $statement->execute(['project_id' => $projectId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function upsertProjectDriveFolder(array $data): void
    {
        $this->ensureSchema();

        $projectId = (int) ($data['project_id'] ?? 0);
        $driveFolderId = trim((string) ($data['drive_folder_id'] ?? ''));
        $folderName = trim((string) ($data['folder_name'] ?? ''));
        if ($projectId <= 0 || $driveFolderId === '' || $folderName === '') {
            throw new RuntimeException('No se pudo guardar la carpeta de Drive del proyecto.');
        }

        $projectCodeRaw = trim((string) ($data['project_code'] ?? ''));
        $projectCode = $projectCodeRaw !== '' ? substr($projectCodeRaw, 0, 60) : null;
        $projectNameRaw = trim((string) ($data['project_name'] ?? ''));
        $projectName = $projectNameRaw !== '' ? substr($projectNameRaw, 0, 220) : null;
        $folderWebViewLinkRaw = trim((string) ($data['drive_folder_web_view_link'] ?? ''));
        $folderWebViewLink = $folderWebViewLinkRaw !== '' ? substr($folderWebViewLinkRaw, 0, 1024) : null;
        $createdByUserId = (int) ($data['created_by_user_id'] ?? 0);
        $lastVerifiedAt = trim((string) ($data['last_verified_at'] ?? ''));

        $statement = $this->pdo->prepare(
            'INSERT INTO construction_project_drive_folders
                (project_id, project_code, project_name, folder_name, drive_folder_id, drive_folder_web_view_link, created_by_user_id, last_verified_at)
             VALUES
                (:project_id, :project_code, :project_name, :folder_name, :drive_folder_id, :drive_folder_web_view_link, :created_by_user_id, :last_verified_at)
             ON DUPLICATE KEY UPDATE
                project_code = VALUES(project_code),
                project_name = VALUES(project_name),
                folder_name = VALUES(folder_name),
                drive_folder_id = VALUES(drive_folder_id),
                drive_folder_web_view_link = VALUES(drive_folder_web_view_link),
                last_verified_at = VALUES(last_verified_at),
                updated_at = CURRENT_TIMESTAMP'
        );
        $statement->execute([
            'project_id' => $projectId,
            'project_code' => $projectCode,
            'project_name' => $projectName,
            'folder_name' => substr($folderName, 0, 220),
            'drive_folder_id' => substr($driveFolderId, 0, 120),
            'drive_folder_web_view_link' => $folderWebViewLink,
            'created_by_user_id' => $createdByUserId > 0 ? $createdByUserId : null,
            'last_verified_at' => $lastVerifiedAt !== '' ? $lastVerifiedAt : null,
        ]);
    }

    /**
     * @param array<string, mixed> $report
     * @param array<int, string|array<string, mixed>> $photoLinks
     * @param array<int, array<string, mixed>> $activities
     * @param array<string, mixed> $geoMeta
     */
    public function createReport(array $report, array $photoLinks, array $activities = [], array $geoMeta = []): int
    {
        $this->ensureSchema();

        $projectId = (int) ($report['project_id'] ?? 0);
        $projectCode = trim((string) ($report['project_code'] ?? ''));
        $projectName = trim((string) ($report['project_name'] ?? ''));
        $sectionName = trim((string) ($report['section_name'] ?? ''));
        $workDate = trim((string) ($report['work_date'] ?? ''));
        $tasksText = trim((string) ($report['tasks_text'] ?? ''));
        $technicianUserId = (int) ($report['technician_user_id'] ?? 0);
        $technicianName = trim((string) ($report['technician_name'] ?? ''));

        $geoLat = $this->sanitizeCoordinate($geoMeta['lat'] ?? null, -90.0, 90.0);
        $geoLng = $this->sanitizeCoordinate($geoMeta['lng'] ?? null, -180.0, 180.0);
        $geoAccuracy = $this->sanitizeDecimal($geoMeta['accuracy'] ?? null, 0.0, 99999.0, 2);
        $geoSourceRaw = trim((string) ($geoMeta['source'] ?? ''));
        $geoSource = $geoSourceRaw !== '' ? substr($geoSourceRaw, 0, 40) : null;

        $this->pdo->beginTransaction();
        try {
            $insertReport = $this->pdo->prepare(
                'INSERT INTO construction_daily_reports
                    (project_id, project_code, project_name, section_name, work_date, tasks_text, technician_user_id, technician_name, location_lat, location_lng, location_accuracy_m, location_source)
                 VALUES
                    (:project_id, :project_code, :project_name, :section_name, :work_date, :tasks_text, :technician_user_id, :technician_name, :location_lat, :location_lng, :location_accuracy_m, :location_source)'
            );
            $insertReport->execute([
                'project_id' => $projectId,
                'project_code' => $projectCode !== '' ? substr($projectCode, 0, 60) : null,
                'project_name' => $projectName !== '' ? substr($projectName, 0, 220) : null,
                'section_name' => substr($sectionName, 0, 120),
                'work_date' => $workDate,
                'tasks_text' => $tasksText,
                'technician_user_id' => $technicianUserId > 0 ? $technicianUserId : null,
                'technician_name' => $technicianName !== '' ? substr($technicianName, 0, 120) : 'Tecnico',
                'location_lat' => $geoLat,
                'location_lng' => $geoLng,
                'location_accuracy_m' => $geoAccuracy,
                'location_source' => $geoSource,
            ]);

            $reportId = (int) $this->pdo->lastInsertId();

            if ($photoLinks !== []) {
                $insertPhoto = $this->pdo->prepare(
                    'INSERT INTO construction_daily_photos
                        (report_id, drive_url, caption, location_lat, location_lng, location_accuracy_m, location_source)
                     VALUES
                        (:report_id, :drive_url, :caption, :location_lat, :location_lng, :location_accuracy_m, :location_source)'
                );
                foreach ($photoLinks as $photoLink) {
                    $photoItem = is_array($photoLink) ? $photoLink : ['drive_url' => $photoLink];
                    $url = trim((string) ($photoItem['drive_url'] ?? ''));
                    if ($url === '') {
                        continue;
                    }

                    $captionRaw = trim((string) ($photoItem['caption'] ?? ''));
                    $photoLat = $this->sanitizeCoordinate($photoItem['location_lat'] ?? null, -90.0, 90.0) ?? $geoLat;
                    $photoLng = $this->sanitizeCoordinate($photoItem['location_lng'] ?? null, -180.0, 180.0) ?? $geoLng;
                    $photoAccuracy = $this->sanitizeDecimal($photoItem['location_accuracy_m'] ?? null, 0.0, 99999.0, 2) ?? $geoAccuracy;
                    $photoSourceRaw = trim((string) ($photoItem['location_source'] ?? ''));
                    $photoSource = $photoSourceRaw !== '' ? substr($photoSourceRaw, 0, 40) : $geoSource;

                    $insertPhoto->execute([
                        'report_id' => $reportId,
                        'drive_url' => substr($url, 0, 1024),
                        'caption' => $captionRaw !== '' ? substr($captionRaw, 0, 255) : null,
                        'location_lat' => $photoLat,
                        'location_lng' => $photoLng,
                        'location_accuracy_m' => $photoAccuracy,
                        'location_source' => $photoSource,
                    ]);
                }
            }

            if ($activities !== []) {
                $insertActivity = $this->pdo->prepare(
                    'INSERT INTO construction_daily_report_activities
                        (report_id, catalog_activity_id, group_name, activity_name, quantity, unit_label, notes)
                     VALUES
                        (:report_id, :catalog_activity_id, :group_name, :activity_name, :quantity, :unit_label, :notes)'
                );
                $insertMaterial = $this->pdo->prepare(
                    'INSERT INTO construction_daily_activity_materials
                        (report_activity_id, material_name, quantity, unit_label)
                     VALUES
                        (:report_activity_id, :material_name, :quantity, :unit_label)'
                );

                foreach ($activities as $activityRow) {
                    if (!is_array($activityRow)) {
                        continue;
                    }

                    $groupName = substr(trim((string) ($activityRow['group_name'] ?? '')), 0, 120);
                    $activityName = substr(trim((string) ($activityRow['activity_name'] ?? '')), 0, 180);
                    $quantity = $this->sanitizeDecimal($activityRow['quantity'] ?? null, 0.0, 99999999.99, 2);
                    $unitLabelRaw = trim((string) ($activityRow['unit_label'] ?? ''));
                    $unitLabel = $unitLabelRaw !== '' ? substr($unitLabelRaw, 0, 20) : null;
                    $notesRaw = trim((string) ($activityRow['notes'] ?? ''));
                    $notes = $notesRaw !== '' ? substr($notesRaw, 0, 255) : null;

                    if ($groupName === '' || $activityName === '' || $quantity === null) {
                        continue;
                    }

                    $catalogId = $this->catalogActivityId($groupName, $activityName);
                    $insertActivity->execute([
                        'report_id' => $reportId,
                        'catalog_activity_id' => $catalogId > 0 ? $catalogId : null,
                        'group_name' => $groupName,
                        'activity_name' => $activityName,
                        'quantity' => $quantity,
                        'unit_label' => $unitLabel,
                        'notes' => $notes,
                    ]);

                    $reportActivityId = (int) $this->pdo->lastInsertId();
                    if ($reportActivityId <= 0) {
                        continue;
                    }

                    $materials = $activityRow['materials'] ?? [];
                    if (!is_array($materials)) {
                        continue;
                    }

                    foreach ($materials as $materialRow) {
                        if (!is_array($materialRow)) {
                            continue;
                        }

                        $materialName = substr(trim((string) ($materialRow['material_name'] ?? '')), 0, 180);
                        $materialQty = $this->sanitizeDecimal($materialRow['quantity'] ?? null, 0.0, 99999999.99, 2);
                        $materialUnitRaw = trim((string) ($materialRow['unit_label'] ?? ''));
                        $materialUnit = $materialUnitRaw !== '' ? substr($materialUnitRaw, 0, 20) : null;

                        if ($materialName === '' || $materialQty === null) {
                            continue;
                        }

                        $insertMaterial->execute([
                            'report_activity_id' => $reportActivityId,
                            'material_name' => $materialName,
                            'quantity' => $materialQty,
                            'unit_label' => $materialUnit,
                        ]);
                    }
                }
            }

            $this->pdo->commit();
            return $reportId;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function recentReports(int $limit = 150, int $projectId = 0): array
    {
        $this->ensureSchema();

        $safeLimit = max(1, min($limit, 500));
        $sql = 'SELECT r.id,
                       r.project_id,
                       r.project_code,
                       r.project_name,
                       r.section_name,
                       r.work_date,
                       r.tasks_text,
                       r.technician_user_id,
                       r.technician_name,
                       r.location_lat,
                       r.location_lng,
                       r.location_accuracy_m,
                       r.location_source,
                       r.created_at,
                       r.updated_at,
                       u.email AS technician_email
                FROM construction_daily_reports r
                LEFT JOIN users u ON u.id = r.technician_user_id';
        $params = [];
        if ($projectId > 0) {
            $sql .= ' WHERE r.project_id = :project_id';
            $params['project_id'] = $projectId;
        }
        $sql .= ' ORDER BY r.work_date DESC, r.id DESC LIMIT ' . $safeLimit;

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === []) {
            return [];
        }

        $reportIds = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $reportIds[] = (int) ($row['id'] ?? 0);
        }

        $photosByReport = $this->photosByReportIds($reportIds);
        $activitiesByReport = $this->activitiesByReportIds($reportIds);

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = (int) ($row['id'] ?? 0);
            $row['photos'] = $photosByReport[$id] ?? [];
            $row['activities'] = $activitiesByReport[$id] ?? [];
            $result[] = $row;
        }

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function projectsFromJsonPath(): array
    {
        try {
            $jsonPaths = [
                '$.tables.projects',
                '$.projects',
                '$.state.tables.projects',
                '$.data.tables.projects',
            ];

            foreach ($jsonPaths as $jsonPath) {
                $statement = $this->pdo->prepare(
                    'SELECT JSON_EXTRACT(payload, :json_path) AS projects_json
                     FROM zener_ftth_state
                     WHERE id = 1
                     LIMIT 1'
                );
                $statement->execute(['json_path' => $jsonPath]);
                $row = $statement->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    continue;
                }

                $decoded = $this->decodeJsonValue($row['projects_json'] ?? null);
                if ($decoded !== []) {
                    return $decoded;
                }
            }
        } catch (Throwable $exception) {
            return [];
        }

        return [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function projectsFromWholePayload(): array
    {
        try {
            $statement = $this->pdo->query('SELECT payload FROM zener_ftth_state WHERE id = 1 LIMIT 1');
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return [];
            }

            $decodedPayload = $this->decodeJsonValue($row['payload'] ?? null);
            if ($decodedPayload === []) {
                return [];
            }

            $pathCandidates = [
                ['tables', 'projects'],
                ['projects'],
                ['state', 'tables', 'projects'],
                ['data', 'tables', 'projects'],
            ];

            foreach ($pathCandidates as $path) {
                $value = $this->valueByPath($decodedPayload, $path);
                if (is_array($value) && $value !== []) {
                    return $value;
                }
            }
        } catch (Throwable $exception) {
            return [];
        }

        return [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function zenerStateTableRows(string $tableName): array
    {
        $tableName = trim($tableName);
        if ($tableName === '') {
            return [];
        }

        try {
            $jsonPaths = [
                '$.tables.' . $tableName,
                '$.' . $tableName,
                '$.state.tables.' . $tableName,
                '$.data.tables.' . $tableName,
            ];

            foreach ($jsonPaths as $jsonPath) {
                $statement = $this->pdo->prepare(
                    'SELECT JSON_EXTRACT(payload, :json_path) AS table_json
                     FROM zener_ftth_state
                     WHERE id = 1
                     LIMIT 1'
                );
                $statement->execute(['json_path' => $jsonPath]);
                $row = $statement->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row)) {
                    continue;
                }

                $decoded = $this->decodeJsonValue($row['table_json'] ?? null);
                if ($decoded !== []) {
                    return $decoded;
                }
            }
        } catch (Throwable $exception) {
            return [];
        }

        $tables = $this->zenerStateTablesFromPayload();
        $rows = $tables[$tableName] ?? [];
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function zenerStateTablesFromPayload(): array
    {
        try {
            $statement = $this->pdo->query('SELECT payload FROM zener_ftth_state WHERE id = 1 LIMIT 1');
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return [];
            }

            $decodedPayload = $this->decodeJsonValue($row['payload'] ?? null);
            if ($decodedPayload === []) {
                return [];
            }

            $pathCandidates = [
                ['tables'],
                ['state', 'tables'],
                ['data', 'tables'],
            ];

            foreach ($pathCandidates as $path) {
                $value = $this->valueByPath($decodedPayload, $path);
                if (is_array($value)) {
                    return $value;
                }
            }
        } catch (Throwable $exception) {
            return [];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function isCatalogRowActive(array $row): bool
    {
        if (array_key_exists('active', $row)) {
            return (int) ($row['active'] ?? 0) === 1;
        }
        if (array_key_exists('is_active', $row)) {
            return (int) ($row['is_active'] ?? 0) === 1;
        }

        return true;
    }

    private function catalogTextKey(string $value): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }

        return strtolower($value);
    }

    private function catalogCodeKey(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($value, 'UTF-8');
        }

        return strtoupper($value);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeJsonValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_resource($value)) {
            $resourceValue = stream_get_contents($value);
            if (is_string($resourceValue)) {
                $value = $resourceValue;
            }
        }

        if (!is_string($value)) {
            if (is_scalar($value)) {
                $value = (string) $value;
            } else {
                return [];
            }
        }

        $raw = trim($value);
        if ($raw === '' || $raw === 'null') {
            return [];
        }

        $decoded = json_decode($raw, true, 512, JSON_INVALID_UTF8_IGNORE);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed>|array<int, mixed> $data
     * @param array<int, string> $path
     */
    private function valueByPath(array $data, array $path): mixed
    {
        $current = $data;
        foreach ($path as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * @param array<int, array<string, mixed>> $projects
     * @return array<int, array<string, mixed>>
     */
    private function normalizeProjects(array $projects): array
    {
        $result = [];
        foreach ($projects as $project) {
            if (!is_array($project)) {
                continue;
            }

            $projectId = (int) ($project['id'] ?? $project['project_id'] ?? 0);
            if ($projectId <= 0) {
                continue;
            }

            $result[] = [
                'id' => $projectId,
                'id_propio' => trim((string) ($project['custom_id'] ?? $project['id_propio'] ?? '')),
                'project_code' => trim((string) ($project['project_code'] ?? '')),
                'project_name' => trim((string) ($project['project_name'] ?? '')),
                'status' => trim((string) ($project['status'] ?? '')),
                'city' => trim((string) ($project['city'] ?? '')),
                'commune' => trim((string) ($project['commune'] ?? '')),
            ];
        }

        usort($result, static function (array $left, array $right): int {
            return ((int) ($right['id'] ?? 0)) <=> ((int) ($left['id'] ?? 0));
        });

        return $result;
    }

    /**
     * @param array<int, int> $reportIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function photosByReportIds(array $reportIds): array
    {
        $safeIds = array_values(array_filter(array_map('intval', $reportIds), static fn(int $id): bool => $id > 0));
        if ($safeIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($safeIds), '?'));
        $statement = $this->pdo->prepare(
            "SELECT id,
                    report_id,
                    drive_url,
                    caption,
                    location_lat,
                    location_lng,
                    location_accuracy_m,
                    location_source,
                    created_at
             FROM construction_daily_photos
             WHERE report_id IN ($placeholders)
             ORDER BY id ASC"
        );
        $statement->execute($safeIds);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $reportId = (int) ($row['report_id'] ?? 0);
            if ($reportId <= 0) {
                continue;
            }

            if (!isset($result[$reportId])) {
                $result[$reportId] = [];
            }
            $result[$reportId][] = $row;
        }

        return $result;
    }

    /**
     * @param array<int, int> $reportIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function activitiesByReportIds(array $reportIds): array
    {
        $safeIds = array_values(array_filter(array_map('intval', $reportIds), static fn(int $id): bool => $id > 0));
        if ($safeIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($safeIds), '?'));
        $statement = $this->pdo->prepare(
            "SELECT id,
                    report_id,
                    catalog_activity_id,
                    group_name,
                    activity_name,
                    quantity,
                    unit_label,
                    notes,
                    created_at
             FROM construction_daily_report_activities
             WHERE report_id IN ($placeholders)
             ORDER BY id ASC"
        );
        $statement->execute($safeIds);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === []) {
            return [];
        }

        $activityIds = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $activityIds[] = (int) ($row['id'] ?? 0);
        }
        $materialsByActivity = $this->materialsByActivityIds($activityIds);

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $reportId = (int) ($row['report_id'] ?? 0);
            $activityId = (int) ($row['id'] ?? 0);
            if ($reportId <= 0 || $activityId <= 0) {
                continue;
            }

            if (!isset($result[$reportId])) {
                $result[$reportId] = [];
            }

            $row['materials'] = $materialsByActivity[$activityId] ?? [];
            $result[$reportId][] = $row;
        }

        return $result;
    }

    /**
     * @param array<int, int> $activityIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function materialsByActivityIds(array $activityIds): array
    {
        $safeIds = array_values(array_filter(array_map('intval', $activityIds), static fn(int $id): bool => $id > 0));
        if ($safeIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($safeIds), '?'));
        $statement = $this->pdo->prepare(
            "SELECT id, report_activity_id, material_name, quantity, unit_label, created_at
             FROM construction_daily_activity_materials
             WHERE report_activity_id IN ($placeholders)
             ORDER BY id ASC"
        );
        $statement->execute($safeIds);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $activityId = (int) ($row['report_activity_id'] ?? 0);
            if ($activityId <= 0) {
                continue;
            }

            if (!isset($result[$activityId])) {
                $result[$activityId] = [];
            }
            $result[$activityId][] = $row;
        }

        return $result;
    }

    private function catalogActivityId(string $groupName, string $activityName): int
    {
        $statement = $this->pdo->prepare(
            'SELECT id
             FROM construction_activity_catalog
             WHERE group_name = :group_name
               AND activity_name = :activity_name
             LIMIT 1'
        );
        $statement->execute([
            'group_name' => $groupName,
            'activity_name' => $activityName,
        ]);

        return (int) ($statement->fetchColumn() ?: 0);
    }

    private function groupNameById(int $groupId): string
    {
        if ($groupId <= 0) {
            return '';
        }

        $statement = $this->pdo->prepare(
            'SELECT group_name
             FROM construction_activity_groups
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $groupId]);

        $value = $statement->fetchColumn();
        return is_string($value) ? trim($value) : '';
    }

    private function sanitizeCoordinate(mixed $value, float $min, float $max): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        if (!is_numeric($value)) {
            return null;
        }

        $number = (float) $value;
        if ($number < $min || $number > $max) {
            return null;
        }

        return number_format($number, 7, '.', '');
    }

    private function sanitizeDecimal(mixed $value, float $minExclusive, float $max, int $scale): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        if (!is_numeric($value)) {
            return null;
        }

        $number = (float) $value;
        if ($number <= $minExclusive) {
            return null;
        }

        if ($number > $max) {
            $number = $max;
        }

        return number_format($number, $scale, '.', '');
    }

    private function ensureColumn(string $table, string $column, string $ddl): void
    {
        try {
            if ($this->columnExists($table, $column)) {
                return;
            }

            $this->pdo->exec('ALTER TABLE ' . $table . ' ' . $ddl);
        } catch (Throwable $exception) {
            // Keep module operational on restrictive MySQL variants.
        }
    }

    private function ensureCatalogGroupColumn(): void
    {
        $this->ensureColumn(
            'construction_activity_catalog',
            'group_id',
            'ADD COLUMN group_id BIGINT UNSIGNED NULL AFTER id'
        );
    }

    private function ensureMaterialGroupColumn(): void
    {
        $this->ensureColumn(
            'construction_material_catalog',
            'group_id',
            'ADD COLUMN group_id BIGINT UNSIGNED NULL AFTER id'
        );
    }

    private function syncCatalogGroups(): void
    {
        try {
            $this->pdo->exec(
                "INSERT IGNORE INTO construction_activity_groups (group_name, is_active)
                 SELECT DISTINCT c.group_name, 1
                 FROM construction_activity_catalog c
                 WHERE TRIM(COALESCE(c.group_name, '')) <> ''"
            );
            $this->pdo->exec(
                "INSERT IGNORE INTO construction_activity_groups (group_name, is_active)
                 SELECT DISTINCT m.group_name, 1
                 FROM construction_material_catalog m
                 WHERE TRIM(COALESCE(m.group_name, '')) <> ''"
            );

            $this->pdo->exec(
                "UPDATE construction_activity_catalog c
                 INNER JOIN construction_activity_groups g ON g.group_name = c.group_name
                 SET c.group_id = g.id
                 WHERE c.group_id IS NULL"
            );
            $this->pdo->exec(
                "UPDATE construction_material_catalog m
                 INNER JOIN construction_activity_groups g ON g.group_name = m.group_name
                 SET m.group_id = g.id
                 WHERE m.group_id IS NULL"
            );
        } catch (Throwable $exception) {
            // Keep module operational if synchronization is restricted by SQL mode.
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        $schema = $this->schemaName();
        if ($schema === '') {
            return false;
        }

        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = :schema
               AND TABLE_NAME = :table_name
               AND COLUMN_NAME = :column_name'
        );
        $statement->execute([
            'schema' => $schema,
            'table_name' => $table,
            'column_name' => $column,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function schemaName(): string
    {
        if ($this->schemaName !== null) {
            return $this->schemaName;
        }

        $statement = $this->pdo->query('SELECT DATABASE()');
        $value = $statement->fetchColumn();
        $this->schemaName = is_string($value) ? trim($value) : '';

        return $this->schemaName;
    }
}
