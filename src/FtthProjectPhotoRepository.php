<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class FtthProjectPhotoRepository
{
    private bool $schemaEnsured = false;

    public function __construct(private PDO $pdo)
    {
    }

    public function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS zener_ftth_project_photos (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                project_id INT UNSIGNED NOT NULL,
                project_code VARCHAR(60) NULL,
                project_name VARCHAR(220) NULL,
                section_key VARCHAR(80) NOT NULL,
                section_label VARCHAR(120) NOT NULL,
                caption VARCHAR(255) NULL,
                drive_url VARCHAR(1024) NOT NULL,
                drive_file_id VARCHAR(120) NULL,
                drive_folder_id VARCHAR(120) NULL,
                drive_folder_name VARCHAR(220) NULL,
                drive_folder_url VARCHAR(1024) NULL,
                mime_type VARCHAR(120) NULL,
                file_size_bytes BIGINT UNSIGNED NULL,
                shot_at DATETIME NULL,
                location_lat DECIMAL(10,7) NULL,
                location_lng DECIMAL(10,7) NULL,
                location_accuracy_m DECIMAL(10,2) NULL,
                location_source VARCHAR(40) NULL,
                uploaded_by_user_id INT UNSIGNED NULL,
                uploaded_by_name VARCHAR(120) NULL,
                uploaded_by_email VARCHAR(190) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_zfpp_project_created (project_id, created_at),
                KEY idx_zfpp_section_created (section_key, created_at),
                KEY idx_zfpp_uploaded_by (uploaded_by_user_id, created_at),
                KEY idx_zfpp_drive_file (drive_file_id),
                CONSTRAINT fk_zfpp_uploaded_by
                    FOREIGN KEY (uploaded_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->schemaEnsured = true;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createPhoto(array $data): int
    {
        $this->ensureSchema();

        $projectId = (int) ($data['project_id'] ?? 0);
        $sectionKey = trim((string) ($data['section_key'] ?? ''));
        $sectionLabel = trim((string) ($data['section_label'] ?? ''));
        $driveUrl = trim((string) ($data['drive_url'] ?? ''));
        if ($projectId <= 0 || $sectionKey === '' || $sectionLabel === '' || $driveUrl === '') {
            throw new RuntimeException('Registro de foto FTTH incompleto.');
        }

        $shotAt = trim((string) ($data['shot_at'] ?? ''));
        if ($shotAt !== '') {
            $shotAtParsed = strtotime($shotAt);
            if ($shotAtParsed === false) {
                $shotAt = '';
            } else {
                $shotAt = date('Y-m-d H:i:s', $shotAtParsed);
            }
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO zener_ftth_project_photos
                (project_id, project_code, project_name, section_key, section_label, caption, drive_url, drive_file_id, drive_folder_id, drive_folder_name, drive_folder_url, mime_type, file_size_bytes, shot_at, location_lat, location_lng, location_accuracy_m, location_source, uploaded_by_user_id, uploaded_by_name, uploaded_by_email)
             VALUES
                (:project_id, :project_code, :project_name, :section_key, :section_label, :caption, :drive_url, :drive_file_id, :drive_folder_id, :drive_folder_name, :drive_folder_url, :mime_type, :file_size_bytes, :shot_at, :location_lat, :location_lng, :location_accuracy_m, :location_source, :uploaded_by_user_id, :uploaded_by_name, :uploaded_by_email)'
        );
        $statement->execute([
            'project_id' => $projectId,
            'project_code' => $this->truncateOrNull((string) ($data['project_code'] ?? ''), 60),
            'project_name' => $this->truncateOrNull((string) ($data['project_name'] ?? ''), 220),
            'section_key' => substr($sectionKey, 0, 80),
            'section_label' => substr($sectionLabel, 0, 120),
            'caption' => $this->truncateOrNull((string) ($data['caption'] ?? ''), 255),
            'drive_url' => substr($driveUrl, 0, 1024),
            'drive_file_id' => $this->truncateOrNull((string) ($data['drive_file_id'] ?? ''), 120),
            'drive_folder_id' => $this->truncateOrNull((string) ($data['drive_folder_id'] ?? ''), 120),
            'drive_folder_name' => $this->truncateOrNull((string) ($data['drive_folder_name'] ?? ''), 220),
            'drive_folder_url' => $this->truncateOrNull((string) ($data['drive_folder_url'] ?? ''), 1024),
            'mime_type' => $this->truncateOrNull((string) ($data['mime_type'] ?? ''), 120),
            'file_size_bytes' => $this->safeUnsignedBigint($data['file_size_bytes'] ?? null),
            'shot_at' => $shotAt !== '' ? $shotAt : null,
            'location_lat' => $this->safeCoordinate($data['location_lat'] ?? null, -90.0, 90.0),
            'location_lng' => $this->safeCoordinate($data['location_lng'] ?? null, -180.0, 180.0),
            'location_accuracy_m' => $this->safeDecimal($data['location_accuracy_m'] ?? null, 0.0, 99999.0, 2),
            'location_source' => $this->truncateOrNull((string) ($data['location_source'] ?? ''), 40),
            'uploaded_by_user_id' => $this->safeUnsignedInt($data['uploaded_by_user_id'] ?? null),
            'uploaded_by_name' => $this->truncateOrNull((string) ($data['uploaded_by_name'] ?? ''), 120),
            'uploaded_by_email' => $this->truncateOrNull((string) ($data['uploaded_by_email'] ?? ''), 190),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function photoById(int $photoId): ?array
    {
        $this->ensureSchema();
        if ($photoId <= 0) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT *
             FROM zener_ftth_project_photos
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $photoId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function deletePhoto(int $photoId): bool
    {
        $this->ensureSchema();
        if ($photoId <= 0) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'DELETE FROM zener_ftth_project_photos
             WHERE id = :id'
        );
        $statement->execute(['id' => $photoId]);
        return $statement->rowCount() > 0;
    }

    /**
     * @param array<int, int> $allowedProjectIds
     * @return array<int, array<string, mixed>>
     */
    public function recentPhotos(
        int $limit = 120,
        int $projectId = 0,
        string $sectionKey = '',
        array $allowedProjectIds = []
    ): array {
        $this->ensureSchema();

        $safeLimit = max(1, min($limit, 600));
        $sql = 'SELECT *
                FROM zener_ftth_project_photos';
        $where = [];
        $params = [];

        if ($projectId > 0) {
            $where[] = 'project_id = :project_id';
            $params['project_id'] = $projectId;
        }

        $sectionKey = trim($sectionKey);
        if ($sectionKey !== '') {
            $where[] = 'section_key = :section_key';
            $params['section_key'] = substr($sectionKey, 0, 80);
        }

        $safeAllowed = array_values(array_filter(array_map('intval', $allowedProjectIds), static fn(int $id): bool => $id > 0));
        if ($safeAllowed !== []) {
            $inParts = [];
            foreach ($safeAllowed as $index => $safeProjectId) {
                $paramKey = 'allowed_project_' . $index;
                $inParts[] = ':' . $paramKey;
                $params[$paramKey] = $safeProjectId;
            }
            $where[] = 'project_id IN (' . implode(',', $inParts) . ')';
        }

        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ' . $safeLimit;
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<int, int> $allowedProjectIds
     * @return array<string, mixed>
     */
    public function summary(int $projectId = 0, array $allowedProjectIds = []): array
    {
        $this->ensureSchema();

        $sql = 'SELECT
                    COUNT(*) AS total_photos,
                    COUNT(DISTINCT project_id) AS total_projects,
                    MAX(created_at) AS last_upload_at
                FROM zener_ftth_project_photos';
        $where = [];
        $params = [];

        if ($projectId > 0) {
            $where[] = 'project_id = :project_id';
            $params['project_id'] = $projectId;
        }

        $safeAllowed = array_values(array_filter(array_map('intval', $allowedProjectIds), static fn(int $id): bool => $id > 0));
        if ($safeAllowed !== []) {
            $inParts = [];
            foreach ($safeAllowed as $index => $safeProjectId) {
                $paramKey = 'allowed_project_' . $index;
                $inParts[] = ':' . $paramKey;
                $params[$paramKey] = $safeProjectId;
            }
            $where[] = 'project_id IN (' . implode(',', $inParts) . ')';
        }

        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return [
                'total_photos' => 0,
                'total_projects' => 0,
                'last_upload_at' => null,
            ];
        }

        return [
            'total_photos' => (int) ($row['total_photos'] ?? 0),
            'total_projects' => (int) ($row['total_projects'] ?? 0),
            'last_upload_at' => is_string($row['last_upload_at'] ?? null) ? $row['last_upload_at'] : null,
        ];
    }

    private function truncateOrNull(string $value, int $maxLength): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        return substr($trimmed, 0, max(1, $maxLength));
    }

    private function safeUnsignedInt(mixed $value): ?int
    {
        $safe = (int) $value;
        return $safe > 0 ? $safe : null;
    }

    private function safeUnsignedBigint(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }

        $safe = (int) floor((float) $value);
        if ($safe < 0) {
            return null;
        }

        return (string) $safe;
    }

    private function safeCoordinate(mixed $value, float $min, float $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = str_replace(',', '.', trim((string) $value));
        if (!is_numeric($raw)) {
            return null;
        }

        $float = (float) $raw;
        if ($float < $min || $float > $max) {
            return null;
        }

        return number_format($float, 7, '.', '');
    }

    private function safeDecimal(mixed $value, float $min, float $max, int $scale): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $raw = str_replace(',', '.', trim((string) $value));
        if (!is_numeric($raw)) {
            return null;
        }

        $float = (float) $raw;
        if ($float < $min || $float > $max) {
            return null;
        }

        return number_format($float, $scale, '.', '');
    }
}
