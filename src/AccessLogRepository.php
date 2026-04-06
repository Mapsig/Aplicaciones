<?php
declare(strict_types=1);

namespace App;

use PDO;

final class AccessLogRepository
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
            "CREATE TABLE IF NOT EXISTS user_access_logs (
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

        $this->ensureColumn('user_access_logs', 'browser_name', "ALTER TABLE user_access_logs ADD COLUMN browser_name VARCHAR(80) NOT NULL DEFAULT '' AFTER user_agent");
        $this->ensureColumn('user_access_logs', 'os_name', "ALTER TABLE user_access_logs ADD COLUMN os_name VARCHAR(80) NOT NULL DEFAULT '' AFTER browser_name");
        $this->ensureColumn('user_access_logs', 'device_type', "ALTER TABLE user_access_logs ADD COLUMN device_type VARCHAR(40) NOT NULL DEFAULT '' AFTER os_name");
        $this->ensureColumn('user_access_logs', 'country_name', "ALTER TABLE user_access_logs ADD COLUMN country_name VARCHAR(120) NULL AFTER device_type");
        $this->ensureColumn('user_access_logs', 'region_name', "ALTER TABLE user_access_logs ADD COLUMN region_name VARCHAR(120) NULL AFTER country_name");
        $this->ensureColumn('user_access_logs', 'city_name', "ALTER TABLE user_access_logs ADD COLUMN city_name VARCHAR(120) NULL AFTER region_name");
        $this->ensureColumn('user_access_logs', 'isp_name', "ALTER TABLE user_access_logs ADD COLUMN isp_name VARCHAR(180) NULL AFTER city_name");
        $this->ensureColumn('user_access_logs', 'latitude', "ALTER TABLE user_access_logs ADD COLUMN latitude DECIMAL(10,7) NULL AFTER isp_name");
        $this->ensureColumn('user_access_logs', 'longitude', "ALTER TABLE user_access_logs ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude");
        $this->ensureColumn('user_access_logs', 'location_source', "ALTER TABLE user_access_logs ADD COLUMN location_source VARCHAR(60) NULL AFTER longitude");
        $this->ensureIndex('user_access_logs', 'idx_user_access_logs_event_created', 'CREATE INDEX idx_user_access_logs_event_created ON user_access_logs (event_key, created_at)');
        $this->ensureIndex('user_access_logs', 'idx_user_access_logs_ip_created', 'CREATE INDEX idx_user_access_logs_ip_created ON user_access_logs (ip_address, created_at)');

        self::$schemaEnsured = true;
    }

    public function record(?int $userId, string $email, string $eventKey): void
    {
        $this->ensureSchema();

        $ipAddress = $this->detectIpAddress();
        $userAgent = substr($this->detectUserAgent(), 0, 255);
        $clientInfo = $this->parseClientInfo($userAgent);
        $locationInfo = $this->resolveLocationByIp($ipAddress);

        $statement = $this->pdo->prepare(
            'INSERT INTO user_access_logs (
                user_id,
                email,
                event_key,
                ip_address,
                user_agent,
                browser_name,
                os_name,
                device_type,
                country_name,
                region_name,
                city_name,
                isp_name,
                latitude,
                longitude,
                location_source
            ) VALUES (
                :user_id,
                :email,
                :event_key,
                :ip_address,
                :user_agent,
                :browser_name,
                :os_name,
                :device_type,
                :country_name,
                :region_name,
                :city_name,
                :isp_name,
                :latitude,
                :longitude,
                :location_source
            )'
        );
        $statement->execute([
            'user_id' => $userId !== null && $userId > 0 ? $userId : null,
            'email' => trim(strtolower($email)) !== '' ? strtolower(trim($email)) : null,
            'event_key' => substr(trim($eventKey) !== '' ? trim($eventKey) : 'login', 0, 40),
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'browser_name' => (string) ($clientInfo['browser_name'] ?? 'Desconocido'),
            'os_name' => (string) ($clientInfo['os_name'] ?? 'Desconocido'),
            'device_type' => (string) ($clientInfo['device_type'] ?? 'Desconocido'),
            'country_name' => $locationInfo['country_name'] ?? null,
            'region_name' => $locationInfo['region_name'] ?? null,
            'city_name' => $locationInfo['city_name'] ?? null,
            'isp_name' => $locationInfo['isp_name'] ?? null,
            'latitude' => $locationInfo['latitude'] ?? null,
            'longitude' => $locationInfo['longitude'] ?? null,
            'location_source' => $locationInfo['location_source'] ?? null,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 200): array
    {
        return $this->search([], $limit);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function search(array $filters = [], int $limit = 400): array
    {
        $this->ensureSchema();

        $safeLimit = max(1, min($limit, 2000));
        [$where, $params] = $this->buildFilterParts($filters);

        $sql = 
            'SELECT l.id,
                    l.user_id,
                    l.email,
                    l.event_key,
                    l.ip_address,
                    l.user_agent,
                    l.browser_name,
                    l.os_name,
                    l.device_type,
                    l.country_name,
                    l.region_name,
                    l.city_name,
                    l.isp_name,
                    l.latitude,
                    l.longitude,
                    l.location_source,
                    l.created_at,
                    u.name AS user_name,
                    u.email AS user_email,
                    u.avatar_seed AS user_avatar_seed
             FROM user_access_logs l
             LEFT JOIN users u ON u.id = l.user_id';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY l.id DESC LIMIT ' . $safeLimit;

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function count(array $filters = []): int
    {
        $this->ensureSchema();
        [$where, $params] = $this->buildFilterParts($filters);

        $sql = 'SELECT COUNT(*)
                FROM user_access_logs l
                LEFT JOIN users u ON u.id = l.user_id';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    /**
     * @return array<string, string>
     */
    public static function eventLabelMap(): array
    {
        return [
            'login_success' => 'Inicio exitoso',
            'login_failed' => 'Inicio fallido',
            'login_inactive' => 'Usuario inactivo',
            'logout' => 'Cierre de sesion',
        ];
    }

    private function detectIpAddress(): string
    {
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
            $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || trim($candidate) === '') {
                continue;
            }

            $value = trim($candidate);
            if (str_contains($value, ',')) {
                $value = trim((string) explode(',', $value)[0]);
            }

            if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
                return $value;
            }
        }

        return '0.0.0.0';
    }

    private function detectUserAgent(): string
    {
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if (!is_string($userAgent) || trim($userAgent) === '') {
            return 'unknown';
        }

        return trim($userAgent);
    }

    private function ensureColumn(string $table, string $column, string $alterSql): void
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND COLUMN_NAME = :column_name'
        );
        $statement->execute([
            'table_name' => $table,
            'column_name' => $column,
        ]);

        if ((int) $statement->fetchColumn() === 0) {
            $this->pdo->exec($alterSql);
        }
    }

    private function ensureIndex(string $table, string $indexName, string $createSql): void
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND INDEX_NAME = :index_name'
        );
        $statement->execute([
            'table_name' => $table,
            'index_name' => $indexName,
        ]);

        if ((int) $statement->fetchColumn() === 0) {
            $this->pdo->exec($createSql);
        }
    }

    /**
     * @return array{browser_name:string,os_name:string,device_type:string}
     */
    private function parseClientInfo(string $userAgent): array
    {
        $value = strtolower($userAgent);

        $browser = 'Desconocido';
        if (str_contains($value, 'edg/')) {
            $browser = 'Microsoft Edge';
        } elseif (str_contains($value, 'opr/') || str_contains($value, 'opera')) {
            $browser = 'Opera';
        } elseif (str_contains($value, 'chrome/')) {
            $browser = 'Google Chrome';
        } elseif (str_contains($value, 'firefox/')) {
            $browser = 'Mozilla Firefox';
        } elseif (str_contains($value, 'safari/') && !str_contains($value, 'chrome/')) {
            $browser = 'Safari';
        } elseif (str_contains($value, 'trident/') || str_contains($value, 'msie')) {
            $browser = 'Internet Explorer';
        } elseif (str_contains($value, 'curl/')) {
            $browser = 'curl';
        }

        $os = 'Desconocido';
        if (str_contains($value, 'windows')) {
            $os = 'Windows';
        } elseif (str_contains($value, 'android')) {
            $os = 'Android';
        } elseif (str_contains($value, 'iphone') || str_contains($value, 'ipad') || str_contains($value, 'ipod')) {
            $os = 'iOS';
        } elseif (str_contains($value, 'mac os x') || str_contains($value, 'macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($value, 'linux')) {
            $os = 'Linux';
        } elseif (str_contains($value, 'cros')) {
            $os = 'Chrome OS';
        }

        $deviceType = 'Escritorio';
        if (str_contains($value, 'bot') || str_contains($value, 'crawler') || str_contains($value, 'spider')) {
            $deviceType = 'Bot';
        } elseif (str_contains($value, 'tablet') || str_contains($value, 'ipad')) {
            $deviceType = 'Tablet';
        } elseif (str_contains($value, 'mobile') || str_contains($value, 'iphone') || str_contains($value, 'android')) {
            $deviceType = 'Movil';
        }

        return [
            'browser_name' => $browser,
            'os_name' => $os,
            'device_type' => $deviceType,
        ];
    }

    /**
     * @return array{
     *   country_name:string|null,
     *   region_name:string|null,
     *   city_name:string|null,
     *   isp_name:string|null,
     *   latitude:float|null,
     *   longitude:float|null,
     *   location_source:string|null
     * }
     */
    private function resolveLocationByIp(string $ipAddress): array
    {
        $empty = [
            'country_name' => null,
            'region_name' => null,
            'city_name' => null,
            'isp_name' => null,
            'latitude' => null,
            'longitude' => null,
            'location_source' => null,
        ];

        if ($ipAddress === '' || $ipAddress === '0.0.0.0') {
            return $empty;
        }

        if (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return [
                'country_name' => 'Red privada',
                'region_name' => null,
                'city_name' => null,
                'isp_name' => null,
                'latitude' => null,
                'longitude' => null,
                'location_source' => 'local',
            ];
        }

        $cached = $this->cachedLocationForIp($ipAddress);
        if ($cached !== null) {
            return $cached;
        }

        $lookupUrl = 'https://ipwho.is/' . rawurlencode($ipAddress);
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 1.6,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\nUser-Agent: mapsig-access-log/1.0\r\n",
            ],
        ]);

        $raw = @file_get_contents($lookupUrl, false, $context);
        if (!is_string($raw) || trim($raw) === '') {
            return $empty;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $empty;
        }

        if (isset($decoded['success']) && $decoded['success'] === false) {
            return $empty;
        }

        $country = trim((string) ($decoded['country'] ?? ''));
        $region = trim((string) ($decoded['region'] ?? ''));
        $city = trim((string) ($decoded['city'] ?? ''));
        $isp = trim((string) ($decoded['connection']['isp'] ?? $decoded['isp'] ?? ''));
        $latitude = isset($decoded['latitude']) && is_numeric($decoded['latitude']) ? (float) $decoded['latitude'] : null;
        $longitude = isset($decoded['longitude']) && is_numeric($decoded['longitude']) ? (float) $decoded['longitude'] : null;

        return [
            'country_name' => $country !== '' ? $country : null,
            'region_name' => $region !== '' ? $region : null,
            'city_name' => $city !== '' ? $city : null,
            'isp_name' => $isp !== '' ? $isp : null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_source' => 'ipwho.is',
        ];
    }

    /**
     * @return array{
     *   country_name:string|null,
     *   region_name:string|null,
     *   city_name:string|null,
     *   isp_name:string|null,
     *   latitude:float|null,
     *   longitude:float|null,
     *   location_source:string|null
     * }|null
     */
    private function cachedLocationForIp(string $ipAddress): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT country_name, region_name, city_name, isp_name, latitude, longitude, location_source
             FROM user_access_logs
             WHERE ip_address = :ip_address
               AND (
                    country_name IS NOT NULL
                    OR city_name IS NOT NULL
                    OR latitude IS NOT NULL
                    OR longitude IS NOT NULL
               )
             ORDER BY id DESC
             LIMIT 1'
        );
        $statement->execute(['ip_address' => $ipAddress]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return [
            'country_name' => isset($row['country_name']) ? (string) $row['country_name'] : null,
            'region_name' => isset($row['region_name']) ? (string) $row['region_name'] : null,
            'city_name' => isset($row['city_name']) ? (string) $row['city_name'] : null,
            'isp_name' => isset($row['isp_name']) ? (string) $row['isp_name'] : null,
            'latitude' => isset($row['latitude']) && is_numeric($row['latitude']) ? (float) $row['latitude'] : null,
            'longitude' => isset($row['longitude']) && is_numeric($row['longitude']) ? (float) $row['longitude'] : null,
            'location_source' => isset($row['location_source']) ? (string) $row['location_source'] : 'cache',
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:array<int, string>,1:array<string, mixed>}
     */
    private function buildFilterParts(array $filters): array
    {
        $where = [];
        $params = [];

        $userId = (int) ($filters['user_id'] ?? 0);
        if ($userId > 0) {
            $where[] = 'l.user_id = :user_id';
            $params['user_id'] = $userId;
        }

        $eventKey = trim((string) ($filters['event_key'] ?? ''));
        if ($eventKey !== '') {
            $where[] = 'l.event_key = :event_key';
            $params['event_key'] = substr($eventKey, 0, 40);
        }

        $query = trim((string) ($filters['query'] ?? ''));
        if ($query !== '') {
            $where[] = '(u.name LIKE :query OR u.email LIKE :query OR l.email LIKE :query OR l.ip_address LIKE :query OR l.browser_name LIKE :query OR l.city_name LIKE :query OR l.country_name LIKE :query)';
            $params['query'] = '%' . $query . '%';
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1) {
            $where[] = 'l.created_at >= :date_from';
            $params['date_from'] = $dateFrom . ' 00:00:00';
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1) {
            $where[] = 'l.created_at <= :date_to';
            $params['date_to'] = $dateTo . ' 23:59:59';
        }

        return [$where, $params];
    }
}
