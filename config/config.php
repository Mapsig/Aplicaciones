<?php
declare(strict_types=1);

/**
 * Loads .env key/value pairs if file exists.
 *
 * @return array<string, string>
 */
function load_env_file(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }

    $env = [];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $separatorPos = strpos($line, '=');
        if ($separatorPos === false) {
            continue;
        }

        $key = trim(substr($line, 0, $separatorPos));
        $value = trim(substr($line, $separatorPos + 1));
        $value = trim($value, "\"'");

        if ($key !== '') {
            $env[$key] = $value;
        }
    }

    return $env;
}

/**
 * Returns env value with fallback defaults.
 *
 * @param array<string, string> $env
 */
function env_value(array $env, string $key, string $default = ''): string
{
    if (array_key_exists($key, $env)) {
        return $env[$key];
    }

    $serverValue = $_SERVER[$key] ?? $_ENV[$key] ?? null;
    if (is_string($serverValue) && $serverValue !== '') {
        return $serverValue;
    }

    return $default;
}

$env = load_env_file(__DIR__ . '/../.env');

return [
    'app_name' => env_value($env, 'APP_NAME', 'App Unificada'),
    'db' => [
        'host' => env_value($env, 'DB_HOST', '127.0.0.1'),
        'port' => env_value($env, 'DB_PORT', '3306'),
        'name' => env_value($env, 'DB_NAME', 'app_unificada'),
        'user' => env_value($env, 'DB_USER', 'root'),
        'password' => env_value($env, 'DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],
    'drive' => [
        'enabled' => env_value($env, 'GDRIVE_ENABLED', '0'),
        'service_account_json_path' => env_value($env, 'GDRIVE_SERVICE_ACCOUNT_JSON_PATH', ''),
        'construction_root_folder_id' => env_value($env, 'GDRIVE_CONSTRUCTION_ROOT_FOLDER_ID', ''),
        'shared_drive_id' => env_value($env, 'GDRIVE_SHARED_DRIVE_ID', ''),
        'timeout_seconds' => env_value($env, 'GDRIVE_TIMEOUT_SECONDS', '35'),
    ],
    'zener' => [
        // Keep disabled by default in production to avoid split-brain (MySQL + JSON fallback).
        'allow_file_fallback' => env_value($env, 'ZENER_ALLOW_FILE_FALLBACK', '0'),
        // History snapshots are full JSON payloads. Keep rows low and throttle writes.
        'history_keep_rows' => env_value($env, 'ZENER_HISTORY_KEEP_ROWS', '25'),
        'history_min_interval_seconds' => env_value($env, 'ZENER_HISTORY_MIN_INTERVAL_SECONDS', '180'),
        // Optional CSV list: source_a,source_b,... (empty = internal defaults).
        'history_force_sources' => env_value($env, 'ZENER_HISTORY_FORCE_SOURCES', ''),
    ],
    'telegram' => [
        'enabled' => env_value($env, 'TELEGRAM_ENABLED', '0'),
        'bot_token' => env_value($env, 'TELEGRAM_BOT_TOKEN', ''),
        'webhook_secret' => env_value($env, 'TELEGRAM_WEBHOOK_SECRET', ''),
        'link_code' => env_value($env, 'TELEGRAM_CONSTRUCTION_LINK_CODE', ''),
        'construction_mini_app_url' => env_value($env, 'TELEGRAM_CONSTRUCTION_MINIAPP_URL', ''),
        'api_base_url' => env_value($env, 'TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),
    ],
];
