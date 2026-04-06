<?php
declare(strict_types=1);

session_start();

/**
 * @param array<int, string> $candidates
 */
function first_existing_path(array $candidates): string
{
    foreach ($candidates as $path) {
        if (is_file($path) || is_dir($path)) {
            return $path;
        }
    }

    throw new RuntimeException('No se encontraron archivos base de la aplicacion.');
}

$autoloadPath = first_existing_path([
    __DIR__ . '/../src/autoload.php', // repo structure
    __DIR__ . '/src/autoload.php',    // deployed flat structure
]);
require_once $autoloadPath;

use App\Database;

$configPath = first_existing_path([
    __DIR__ . '/../config/config.php', // repo structure
    __DIR__ . '/config/config.php',    // deployed flat structure
]);
$config = require $configPath;

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['migrate_csrf']) || !is_string($_SESSION['migrate_csrf'])) {
        $_SESSION['migrate_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['migrate_csrf'];
}

function verify_csrf(?string $token): bool
{
    $sessionToken = $_SESSION['migrate_csrf'] ?? '';
    return is_string($sessionToken) && is_string($token) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

function column_exists(PDO $pdo, string $schema, string $table, string $column): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :table
           AND COLUMN_NAME = :column'
    );
    $statement->execute([
        'schema' => $schema,
        'table' => $table,
        'column' => $column,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function table_exists(PDO $pdo, string $schema, string $table): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :table'
    );
    $statement->execute([
        'schema' => $schema,
        'table' => $table,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

function index_exists(PDO $pdo, string $schema, string $table, string $index): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :table
           AND INDEX_NAME = :index_name'
    );
    $statement->execute([
        'schema' => $schema,
        'table' => $table,
        'index_name' => $index,
    ]);

    return (int) $statement->fetchColumn() > 0;
}

$errors = [];
$messages = [];

try {
    $db = new Database($config['db']);
    $pdo = $db->pdo();
} catch (Throwable $exception) {
    $errors[] = $exception->getMessage();
    $pdo = null;
}

if ($pdo !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token de seguridad invalido.';
    } else {
        try {
            $schemaName = (string) ($config['db']['name'] ?? '');

            if (!column_exists($pdo, $schemaName, 'users', 'is_admin')) {
                $pdo->exec(
                    'ALTER TABLE users
                     ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash'
                );
            }

            if (!column_exists($pdo, $schemaName, 'users', 'is_active')) {
                $pdo->exec(
                    'ALTER TABLE users
                     ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER is_admin'
                );
            }

            if (!column_exists($pdo, $schemaName, 'users', 'is_super_user')) {
                $pdo->exec(
                    'ALTER TABLE users
                     ADD COLUMN is_super_user TINYINT(1) NOT NULL DEFAULT 0 AFTER is_admin'
                );
            }

            if (!column_exists($pdo, $schemaName, 'users', 'avatar_seed')) {
                $pdo->exec(
                    "ALTER TABLE users
                     ADD COLUMN avatar_seed VARCHAR(32) NOT NULL DEFAULT '' AFTER password_hash"
                );
            }

            if (!table_exists($pdo, $schemaName, 'user_module_permissions')) {
                $pdo->exec(
                    "CREATE TABLE user_module_permissions (
                        user_id INT UNSIGNED NOT NULL,
                        module_id INT UNSIGNED NOT NULL,
                        can_access TINYINT(1) NOT NULL DEFAULT 1,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (user_id, module_id),
                        CONSTRAINT fk_ump_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                        CONSTRAINT fk_ump_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'user_module_scope_permissions')) {
                $pdo->exec(
                    "CREATE TABLE user_module_scope_permissions (
                        user_id INT UNSIGNED NOT NULL,
                        module_id INT UNSIGNED NOT NULL,
                        scope_key VARCHAR(80) NOT NULL,
                        can_view TINYINT(1) NOT NULL DEFAULT 1,
                        can_edit TINYINT(1) NOT NULL DEFAULT 0,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (user_id, module_id, scope_key),
                        KEY idx_umsp_user_module (user_id, module_id),
                        CONSTRAINT fk_umsp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                        CONSTRAINT fk_umsp_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'user_access_logs')) {
                $pdo->exec(
                    "CREATE TABLE user_access_logs (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        user_id INT UNSIGNED NULL,
                        email VARCHAR(160) NULL,
                        event_key VARCHAR(40) NOT NULL,
                        ip_address VARCHAR(64) NOT NULL,
                        user_agent VARCHAR(255) NOT NULL,
                        browser_name VARCHAR(80) NOT NULL DEFAULT '',
                        os_name VARCHAR(80) NOT NULL DEFAULT '',
                        device_type VARCHAR(40) NOT NULL DEFAULT '',
                        country_name VARCHAR(120) NULL,
                        region_name VARCHAR(120) NULL,
                        city_name VARCHAR(120) NULL,
                        isp_name VARCHAR(180) NULL,
                        latitude DECIMAL(10,7) NULL,
                        longitude DECIMAL(10,7) NULL,
                        location_source VARCHAR(60) NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        KEY idx_user_access_logs_user_created (user_id, created_at),
                        KEY idx_user_access_logs_email_created (email, created_at),
                        KEY idx_user_access_logs_created (created_at),
                        KEY idx_user_access_logs_event_created (event_key, created_at),
                        KEY idx_user_access_logs_ip_created (ip_address, created_at),
                        CONSTRAINT fk_user_access_logs_user
                            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (table_exists($pdo, $schemaName, 'user_access_logs')) {
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'browser_name')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN browser_name VARCHAR(80) NOT NULL DEFAULT '' AFTER user_agent");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'os_name')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN os_name VARCHAR(80) NOT NULL DEFAULT '' AFTER browser_name");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'device_type')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN device_type VARCHAR(40) NOT NULL DEFAULT '' AFTER os_name");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'country_name')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN country_name VARCHAR(120) NULL AFTER device_type");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'region_name')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN region_name VARCHAR(120) NULL AFTER country_name");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'city_name')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN city_name VARCHAR(120) NULL AFTER region_name");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'isp_name')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN isp_name VARCHAR(180) NULL AFTER city_name");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'latitude')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN latitude DECIMAL(10,7) NULL AFTER isp_name");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'longitude')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude");
                }
                if (!column_exists($pdo, $schemaName, 'user_access_logs', 'location_source')) {
                    $pdo->exec("ALTER TABLE user_access_logs ADD COLUMN location_source VARCHAR(60) NULL AFTER longitude");
                }
                if (!index_exists($pdo, $schemaName, 'user_access_logs', 'idx_user_access_logs_event_created')) {
                    $pdo->exec('CREATE INDEX idx_user_access_logs_event_created ON user_access_logs (event_key, created_at)');
                }
                if (!index_exists($pdo, $schemaName, 'user_access_logs', 'idx_user_access_logs_ip_created')) {
                    $pdo->exec('CREATE INDEX idx_user_access_logs_ip_created ON user_access_logs (ip_address, created_at)');
                }
            }

            if (!table_exists($pdo, $schemaName, 'empalmes_state')) {
                $pdo->exec(
                    "CREATE TABLE empalmes_state (
                        state_key VARCHAR(80) NOT NULL PRIMARY KEY,
                        data JSON NOT NULL,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'empalmes_state_history')) {
                $pdo->exec(
                    "CREATE TABLE empalmes_state_history (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        source VARCHAR(40) NOT NULL,
                        payload JSON NOT NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        KEY idx_empalmes_state_history_created_at (created_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'zener_ftth_state')) {
                $pdo->exec(
                    "CREATE TABLE zener_ftth_state (
                        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                        payload JSON NOT NULL,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'zener_ftth_state_history')) {
                $pdo->exec(
                    "CREATE TABLE zener_ftth_state_history (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        source VARCHAR(40) NOT NULL,
                        payload JSON NOT NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        KEY idx_zener_ftth_state_history_created_at (created_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'construction_daily_reports')) {
                $pdo->exec(
                    "CREATE TABLE construction_daily_reports (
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
            }

            if (table_exists($pdo, $schemaName, 'construction_daily_reports')) {
                if (!column_exists($pdo, $schemaName, 'construction_daily_reports', 'location_lat')) {
                    $pdo->exec("ALTER TABLE construction_daily_reports ADD COLUMN location_lat DECIMAL(10,7) NULL AFTER technician_name");
                }
                if (!column_exists($pdo, $schemaName, 'construction_daily_reports', 'location_lng')) {
                    $pdo->exec("ALTER TABLE construction_daily_reports ADD COLUMN location_lng DECIMAL(10,7) NULL AFTER location_lat");
                }
                if (!column_exists($pdo, $schemaName, 'construction_daily_reports', 'location_accuracy_m')) {
                    $pdo->exec("ALTER TABLE construction_daily_reports ADD COLUMN location_accuracy_m DECIMAL(10,2) NULL AFTER location_lng");
                }
                if (!column_exists($pdo, $schemaName, 'construction_daily_reports', 'location_source')) {
                    $pdo->exec("ALTER TABLE construction_daily_reports ADD COLUMN location_source VARCHAR(40) NULL AFTER location_accuracy_m");
                }
            }

            if (!table_exists($pdo, $schemaName, 'construction_daily_photos')) {
                $pdo->exec(
                    "CREATE TABLE construction_daily_photos (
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
            }

            if (table_exists($pdo, $schemaName, 'construction_daily_photos')) {
                if (!column_exists($pdo, $schemaName, 'construction_daily_photos', 'location_lat')) {
                    $pdo->exec("ALTER TABLE construction_daily_photos ADD COLUMN location_lat DECIMAL(10,7) NULL AFTER caption");
                }
                if (!column_exists($pdo, $schemaName, 'construction_daily_photos', 'location_lng')) {
                    $pdo->exec("ALTER TABLE construction_daily_photos ADD COLUMN location_lng DECIMAL(10,7) NULL AFTER location_lat");
                }
                if (!column_exists($pdo, $schemaName, 'construction_daily_photos', 'location_accuracy_m')) {
                    $pdo->exec("ALTER TABLE construction_daily_photos ADD COLUMN location_accuracy_m DECIMAL(10,2) NULL AFTER location_lng");
                }
                if (!column_exists($pdo, $schemaName, 'construction_daily_photos', 'location_source')) {
                    $pdo->exec("ALTER TABLE construction_daily_photos ADD COLUMN location_source VARCHAR(40) NULL AFTER location_accuracy_m");
                }
            }

            if (!table_exists($pdo, $schemaName, 'construction_activity_catalog')) {
                $pdo->exec(
                    "CREATE TABLE construction_activity_catalog (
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
            }

            if (!table_exists($pdo, $schemaName, 'construction_activity_groups')) {
                $pdo->exec(
                    "CREATE TABLE construction_activity_groups (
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
            }

            if (!table_exists($pdo, $schemaName, 'construction_material_catalog')) {
                $pdo->exec(
                    "CREATE TABLE construction_material_catalog (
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
            }

            if (table_exists($pdo, $schemaName, 'construction_activity_catalog')) {
                if (!column_exists($pdo, $schemaName, 'construction_activity_catalog', 'group_id')) {
                    $pdo->exec("ALTER TABLE construction_activity_catalog ADD COLUMN group_id BIGINT UNSIGNED NULL AFTER id");
                }
                if (!index_exists($pdo, $schemaName, 'construction_activity_catalog', 'idx_cac_group_id')) {
                    $pdo->exec('CREATE INDEX idx_cac_group_id ON construction_activity_catalog (group_id)');
                }
            }

            if (table_exists($pdo, $schemaName, 'construction_material_catalog')) {
                if (!column_exists($pdo, $schemaName, 'construction_material_catalog', 'group_id')) {
                    $pdo->exec("ALTER TABLE construction_material_catalog ADD COLUMN group_id BIGINT UNSIGNED NULL AFTER id");
                }
                if (!index_exists($pdo, $schemaName, 'construction_material_catalog', 'idx_cmc_group_id')) {
                    $pdo->exec('CREATE INDEX idx_cmc_group_id ON construction_material_catalog (group_id)');
                }
            }

            if (
                table_exists($pdo, $schemaName, 'construction_activity_groups')
                && table_exists($pdo, $schemaName, 'construction_activity_catalog')
            ) {
                $pdo->exec(
                    "INSERT IGNORE INTO construction_activity_groups (group_name, is_active)
                     SELECT DISTINCT group_name, 1
                     FROM construction_activity_catalog
                     WHERE TRIM(COALESCE(group_name, '')) <> ''"
                );
                $pdo->exec(
                    "UPDATE construction_activity_catalog c
                     INNER JOIN construction_activity_groups g ON g.group_name = c.group_name
                     SET c.group_id = g.id
                     WHERE c.group_id IS NULL"
                );
            }
            if (
                table_exists($pdo, $schemaName, 'construction_activity_groups')
                && table_exists($pdo, $schemaName, 'construction_material_catalog')
            ) {
                $pdo->exec(
                    "INSERT IGNORE INTO construction_activity_groups (group_name, is_active)
                     SELECT DISTINCT group_name, 1
                     FROM construction_material_catalog
                     WHERE TRIM(COALESCE(group_name, '')) <> ''"
                );
                $pdo->exec(
                    "UPDATE construction_material_catalog m
                     INNER JOIN construction_activity_groups g ON g.group_name = m.group_name
                     SET m.group_id = g.id
                     WHERE m.group_id IS NULL"
                );
            }

            if (!table_exists($pdo, $schemaName, 'construction_daily_report_activities')) {
                $pdo->exec(
                    "CREATE TABLE construction_daily_report_activities (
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
            }

            if (!table_exists($pdo, $schemaName, 'construction_daily_activity_materials')) {
                $pdo->exec(
                    "CREATE TABLE construction_daily_activity_materials (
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
            }

            if (!table_exists($pdo, $schemaName, 'construction_project_drive_folders')) {
                $pdo->exec(
                    "CREATE TABLE construction_project_drive_folders (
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
            }

            if (!table_exists($pdo, $schemaName, 'construction_project_assignments')) {
                $pdo->exec(
                    "CREATE TABLE construction_project_assignments (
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
            }

            if (!table_exists($pdo, $schemaName, 'construction_telegram_users')) {
                $pdo->exec(
                    "CREATE TABLE construction_telegram_users (
                        telegram_user_id BIGINT NOT NULL PRIMARY KEY,
                        telegram_chat_id BIGINT NOT NULL,
                        telegram_username VARCHAR(80) NULL,
                        telegram_first_name VARCHAR(120) NULL,
                        telegram_last_name VARCHAR(120) NULL,
                        linked_user_id INT UNSIGNED NULL,
                        linked_at TIMESTAMP NULL DEFAULT NULL,
                        is_active TINYINT(1) NOT NULL DEFAULT 1,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY uq_ctu_linked_user (linked_user_id),
                        KEY idx_ctu_chat (telegram_chat_id),
                        CONSTRAINT fk_ctu_user
                            FOREIGN KEY (linked_user_id) REFERENCES users(id) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'construction_telegram_sessions')) {
                $pdo->exec(
                    "CREATE TABLE construction_telegram_sessions (
                        telegram_chat_id BIGINT NOT NULL PRIMARY KEY,
                        telegram_user_id BIGINT NOT NULL,
                        session_state VARCHAR(50) NOT NULL DEFAULT 'idle',
                        payload JSON NOT NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        KEY idx_cts_user_updated (telegram_user_id, updated_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'ims_label_requests')) {
                $pdo->exec(
                    "CREATE TABLE ims_label_requests (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        order_number VARCHAR(120) NOT NULL,
                        request_period VARCHAR(80) NOT NULL,
                        client_name VARCHAR(120) NOT NULL,
                        manufacturer_name VARCHAR(120) NULL,
                        contractor_name VARCHAR(120) NOT NULL,
                        default_color VARCHAR(40) NOT NULL DEFAULT 'AZUL',
                        default_observation VARCHAR(255) NULL,
                        source_sheet VARCHAR(120) NULL,
                        created_by_user_id INT UNSIGNED NULL,
                        created_by_name VARCHAR(120) NULL,
                        created_by_email VARCHAR(160) NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        KEY idx_ilr_order_created (order_number, created_at),
                        KEY idx_ilr_created (created_at),
                        KEY idx_ilr_created_by (created_by_user_id),
                        CONSTRAINT fk_ilr_created_by
                            FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            if (!table_exists($pdo, $schemaName, 'ims_label_request_items')) {
                $pdo->exec(
                    "CREATE TABLE ims_label_request_items (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        request_id BIGINT UNSIGNED NOT NULL,
                        line_1 VARCHAR(180) NOT NULL,
                        line_2 VARCHAR(180) NOT NULL,
                        line_3 VARCHAR(180) NULL,
                        quantity INT UNSIGNED NOT NULL DEFAULT 1,
                        color VARCHAR(40) NOT NULL DEFAULT 'AZUL',
                        observation VARCHAR(255) NULL,
                        sort_order INT NOT NULL DEFAULT 0,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        KEY idx_ilri_request_sort (request_id, sort_order, id),
                        CONSTRAINT fk_ilri_request
                            FOREIGN KEY (request_id) REFERENCES ims_label_requests(id) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }

            $insertModule = $pdo->prepare(
                "INSERT INTO modules (name, slug, description, type, external_url, icon, position, is_active)
                 SELECT :name, :slug, :description, 'internal', NULL, :icon, :position, 1
                 FROM DUAL
                 WHERE NOT EXISTS (
                    SELECT 1 FROM modules WHERE slug = :slug_check
                 )"
            );
            $insertModule->execute([
                'name' => 'Gestion de Empalmes Electricos',
                'slug' => 'gestion-empalmes-electricos',
                'slug_check' => 'gestion-empalmes-electricos',
                'description' => 'Modulo interno de control de empalmes en PHP + MySQL',
                'icon' => 'bolt',
                'position' => 4,
            ]);
            $insertModule->execute([
                'name' => 'Zener FTTH PMO',
                'slug' => 'zener-ftth-pmo',
                'slug_check' => 'zener-ftth-pmo',
                'description' => 'Modulo interno PMO FTTH de Zener en PHP + MySQL',
                'icon' => 'network',
                'position' => 5,
            ]);
            $insertModule->execute([
                'name' => 'Construccion diaria',
                'slug' => 'construccion-diaria',
                'slug_check' => 'construccion-diaria',
                'description' => 'Bitacora diaria de tecnicos con fotos en Drive por proyecto Zener',
                'icon' => 'hard-hat',
                'position' => 6,
            ]);
            $insertModule->execute([
                'name' => 'Solicitud Etiquetas IMS',
                'slug' => 'solicitud-etiquetas',
                'slug_check' => 'solicitud-etiquetas',
                'description' => 'Formulario y base de datos para solicitud de etiquetas IMS',
                'icon' => 'tag',
                'position' => 7,
            ]);

            $pdo->exec('UPDATE users SET is_admin = 1 WHERE id = 1');
            $pdo->exec('UPDATE users SET is_super_user = 0 WHERE is_super_user IS NULL');
            $pdo->exec('UPDATE users SET is_active = 1 WHERE is_active IS NULL');
            $pdo->exec(
                "UPDATE users
                 SET avatar_seed = SUBSTRING(SHA2(CONCAT(id, ':', email, ':', created_at), 256), 1, 16)
                 WHERE TRIM(COALESCE(avatar_seed, '')) = ''"
            );
            $pdo->exec(
                "INSERT IGNORE INTO user_module_permissions (user_id, module_id, can_access)
                 SELECT u.id, m.id, 1
                 FROM users u
                 INNER JOIN modules m ON m.is_active = 1
                 WHERE u.is_admin = 0"
            );

            $messages[] = 'Migracion completada. Ya puedes usar permisos finos (ver/editar), super usuarios, icono unico por usuario y vista separada de accesos con IP, navegador y ubicacion.';
        } catch (Throwable $exception) {
            $errors[] = 'Error de migracion: ' . $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Migracion - <?= h((string) ($config['app_name'] ?? 'App Unificada')) ?></title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f6f7f9; margin: 0; }
        .container { max-width: 720px; margin: 2rem auto; background: #fff; padding: 1.5rem; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); }
        .alert { padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert.error { background: #ffe3e3; color: #a20f0f; }
        .alert.success { background: #ddf9e5; color: #0f7a34; }
        button { background: #1e6fd9; color: #fff; border: 0; border-radius: 8px; padding: 0.7rem 1.2rem; cursor: pointer; }
        code { background: #eff3f7; padding: 0.15rem 0.35rem; border-radius: 4px; }
    </style>
</head>
<body>
<div class="container">
    <h1>Migracion: Usuarios y Permisos</h1>
    <p>Ejecuta este paso una sola vez luego de subir el nuevo codigo.</p>

    <?php foreach ($errors as $error): ?>
        <div class="alert error"><?= h($error) ?></div>
    <?php endforeach; ?>

    <?php foreach ($messages as $message): ?>
        <div class="alert success"><?= h($message) ?></div>
    <?php endforeach; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <button type="submit">Ejecutar migracion</button>
    </form>

    <p>Luego, protege o elimina <code>migrate.php</code>.</p>
</div>
</body>
</html>
