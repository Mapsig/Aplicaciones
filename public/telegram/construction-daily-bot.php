<?php
declare(strict_types=1);

use App\ConstructionTelegramBotService;
use App\Database;

/**
 * @param array<int, string> $candidates
 */
function telegram_require_first_existing(array $candidates): void
{
    foreach ($candidates as $path) {
        if (is_file($path)) {
            require_once $path;
            return;
        }
    }

    throw new RuntimeException('No se encontro bootstrap de la aplicacion.');
}

/**
 * @return array<string, mixed>
 */
function telegram_load_config(): array
{
    $candidateConfigs = [
        __DIR__ . '/../../config/config.php', // repo structure from /public/telegram
        __DIR__ . '/../config/config.php',    // deployed flat structure from /telegram
        __DIR__ . '/config/config.php',       // deployed flat structure from root
    ];

    foreach ($candidateConfigs as $configPath) {
        if (!is_file($configPath)) {
            continue;
        }

        $config = require $configPath;
        if (is_array($config)) {
            return $config;
        }
    }

    throw new RuntimeException('No se pudo cargar configuracion de la app.');
}

header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    telegram_require_first_existing([
        __DIR__ . '/../../src/autoload.php', // repo structure from /public/telegram
        __DIR__ . '/../src/autoload.php',    // deployed flat structure from /telegram
        __DIR__ . '/src/autoload.php',       // deployed flat structure from root
    ]);

    $config = telegram_load_config();
    $telegramConfig = is_array($config['telegram'] ?? null) ? $config['telegram'] : [];

    $database = new Database(is_array($config['db'] ?? null) ? $config['db'] : []);
    $pdo = $database->pdo();

    $service = new ConstructionTelegramBotService($pdo, $telegramConfig);
    if (!$service->isEnabled()) {
        http_response_code(503);
        echo json_encode([
            'ok' => false,
            'error' => 'Bot Telegram deshabilitado.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $requiredSecret = $service->webhookSecret();
    if ($requiredSecret !== '') {
        $incomingSecret = trim((string) ($_GET['k'] ?? $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''));
        if ($incomingSecret === '' || !hash_equals($requiredSecret, $incomingSecret)) {
            http_response_code(403);
            echo json_encode([
                'ok' => false,
                'error' => 'Webhook no autorizado.',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    $rawBody = file_get_contents('php://input');
    $decoded = json_decode((string) $rawBody, true);
    if (!is_array($decoded)) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => 'Payload invalido.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $service->handleUpdate($decoded);

    echo json_encode([
        'ok' => true,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
