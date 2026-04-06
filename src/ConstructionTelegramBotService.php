<?php
declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

final class ConstructionTelegramBotService
{
    private const STATE_IDLE = 'idle';
    private const STATE_AWAIT_PROJECT = 'await_project';
    private const STATE_AWAIT_DATE = 'await_date';
    private const STATE_AWAIT_ROWS = 'await_rows';
    private const STATE_AWAIT_TASKS = 'await_tasks';
    private const STATE_AWAIT_GEO = 'await_geo';
    private const STATE_AWAIT_CONFIRM = 'await_confirm';

    private bool $schemaEnsured = false;

    private ConstructionDailyRepository $constructionRepository;
    private PermissionRepository $permissionRepository;

    /**
     * @param array<string, mixed> $telegramConfig
     */
    public function __construct(private PDO $pdo, private array $telegramConfig = [])
    {
        $this->constructionRepository = new ConstructionDailyRepository($pdo);
        $this->permissionRepository = new PermissionRepository($pdo);
    }

    public function isEnabled(): bool
    {
        $enabledRaw = trim((string) ($this->telegramConfig['enabled'] ?? '0'));
        $token = trim((string) ($this->telegramConfig['bot_token'] ?? ''));
        if ($token === '') {
            return false;
        }

        return in_array(strtolower($enabledRaw), ['1', 'true', 'yes', 'on'], true);
    }

    public function webhookSecret(): string
    {
        return trim((string) ($this->telegramConfig['webhook_secret'] ?? ''));
    }

    /**
     * @param array<string, mixed> $update
     */
    public function handleUpdate(array $update): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $incoming = $this->normalizeIncoming($update);
        if ($incoming === null) {
            return;
        }

        $chatId = (int) ($incoming['chat_id'] ?? 0);
        $telegramUserId = (int) ($incoming['telegram_user_id'] ?? 0);
        if ($chatId <= 0 || $telegramUserId <= 0) {
            return;
        }

        if ((string) ($incoming['chat_type'] ?? 'private') !== 'private') {
            return;
        }

        $this->ensureSchema();
        $this->constructionRepository->ensureSchema();

        $this->upsertTelegramUser(
            $telegramUserId,
            $chatId,
            (string) ($incoming['username'] ?? ''),
            (string) ($incoming['first_name'] ?? ''),
            (string) ($incoming['last_name'] ?? '')
        );

        $telegramUser = $this->telegramUserById($telegramUserId);
        if (!is_array($telegramUser)) {
            return;
        }

        $linkedUser = $this->linkedAppUser($telegramUser);

        $callbackData = trim((string) ($incoming['callback_data'] ?? ''));
        if ($callbackData !== '') {
            $this->handleCallback($incoming, $callbackData, $linkedUser);
            return;
        }

        $text = trim((string) ($incoming['text'] ?? ''));
        $hasLocation = isset($incoming['location_lat'], $incoming['location_lng'])
            && $incoming['location_lat'] !== null
            && $incoming['location_lng'] !== null;

        if ($text === '' && !$hasLocation) {
            return;
        }

        if ($text !== '') {
            [$command, $args] = $this->parseCommand($text);
            if ($command !== '') {
                $this->handleCommand($command, $args, $incoming, $linkedUser);
                return;
            }

            [$plainCommand, $plainArgs] = $this->parsePlainCommand($text);
            if ($plainCommand !== '') {
                $this->handleCommand($plainCommand, $plainArgs, $incoming, $linkedUser);
                return;
            }
        }

        if (!is_array($linkedUser)) {
            $this->sendMessage(
                $chatId,
                "Tu cuenta de Telegram aun no esta vinculada.\nUsa: /vincular correo@mapsig.cl"
            );
            return;
        }

        $session = $this->sessionByChatId($chatId);
        $this->handleSessionText($incoming, $session, $linkedUser);
    }

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_telegram_users (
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

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS construction_telegram_sessions (
                telegram_chat_id BIGINT NOT NULL PRIMARY KEY,
                telegram_user_id BIGINT NOT NULL,
                session_state VARCHAR(50) NOT NULL DEFAULT 'idle',
                payload JSON NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_cts_user_updated (telegram_user_id, updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->schemaEnsured = true;
    }

    /**
     * @param array<string, mixed> $update
     * @return array<string, mixed>|null
     */
    private function normalizeIncoming(array $update): ?array
    {
        $message = $update['message'] ?? null;
        if (is_array($message)) {
            $chat = is_array($message['chat'] ?? null) ? $message['chat'] : [];
            $from = is_array($message['from'] ?? null) ? $message['from'] : [];
            $location = is_array($message['location'] ?? null) ? $message['location'] : [];

            return [
                'update_id' => (int) ($update['update_id'] ?? 0),
                'chat_id' => (int) ($chat['id'] ?? 0),
                'chat_type' => trim((string) ($chat['type'] ?? 'private')),
                'telegram_user_id' => (int) ($from['id'] ?? 0),
                'username' => trim((string) ($from['username'] ?? '')),
                'first_name' => trim((string) ($from['first_name'] ?? '')),
                'last_name' => trim((string) ($from['last_name'] ?? '')),
                'text' => (string) ($message['text'] ?? ''),
                'callback_data' => '',
                'callback_query_id' => '',
                'location_lat' => isset($location['latitude']) ? (float) $location['latitude'] : null,
                'location_lng' => isset($location['longitude']) ? (float) $location['longitude'] : null,
                'location_accuracy' => isset($location['horizontal_accuracy']) ? (float) $location['horizontal_accuracy'] : null,
            ];
        }

        $callbackQuery = $update['callback_query'] ?? null;
        if (!is_array($callbackQuery)) {
            return null;
        }

        $from = is_array($callbackQuery['from'] ?? null) ? $callbackQuery['from'] : [];
        $message = is_array($callbackQuery['message'] ?? null) ? $callbackQuery['message'] : [];
        $chat = is_array($message['chat'] ?? null) ? $message['chat'] : [];

        return [
            'update_id' => (int) ($update['update_id'] ?? 0),
            'chat_id' => (int) ($chat['id'] ?? 0),
            'chat_type' => trim((string) ($chat['type'] ?? 'private')),
            'telegram_user_id' => (int) ($from['id'] ?? 0),
            'username' => trim((string) ($from['username'] ?? '')),
            'first_name' => trim((string) ($from['first_name'] ?? '')),
            'last_name' => trim((string) ($from['last_name'] ?? '')),
            'text' => '',
            'callback_data' => trim((string) ($callbackQuery['data'] ?? '')),
            'callback_query_id' => trim((string) ($callbackQuery['id'] ?? '')),
            'location_lat' => null,
            'location_lng' => null,
            'location_accuracy' => null,
        ];
    }

    private function upsertTelegramUser(
        int $telegramUserId,
        int $chatId,
        string $username,
        string $firstName,
        string $lastName
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO construction_telegram_users
                (telegram_user_id, telegram_chat_id, telegram_username, telegram_first_name, telegram_last_name, is_active)
             VALUES
                (:telegram_user_id, :telegram_chat_id, :telegram_username, :telegram_first_name, :telegram_last_name, 1)
             ON DUPLICATE KEY UPDATE
                telegram_chat_id = VALUES(telegram_chat_id),
                telegram_username = VALUES(telegram_username),
                telegram_first_name = VALUES(telegram_first_name),
                telegram_last_name = VALUES(telegram_last_name),
                is_active = 1,
                updated_at = CURRENT_TIMESTAMP'
        );

        $statement->execute([
            'telegram_user_id' => $telegramUserId,
            'telegram_chat_id' => $chatId,
            'telegram_username' => $username !== '' ? substr($username, 0, 80) : null,
            'telegram_first_name' => $firstName !== '' ? substr($firstName, 0, 120) : null,
            'telegram_last_name' => $lastName !== '' ? substr($lastName, 0, 120) : null,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function telegramUserById(int $telegramUserId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT telegram_user_id,
                    telegram_chat_id,
                    telegram_username,
                    telegram_first_name,
                    telegram_last_name,
                    linked_user_id,
                    linked_at,
                    is_active,
                    created_at,
                    updated_at
             FROM construction_telegram_users
             WHERE telegram_user_id = :telegram_user_id
             LIMIT 1'
        );
        $statement->execute(['telegram_user_id' => $telegramUserId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $telegramUser
     * @return array<string, mixed>|null
     */
    private function linkedAppUser(array $telegramUser): ?array
    {
        $linkedUserId = (int) ($telegramUser['linked_user_id'] ?? 0);
        if ($linkedUserId <= 0) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT id, name, email, is_admin, is_super_user, is_active
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $linkedUserId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        if ((int) ($row['is_active'] ?? 0) !== 1) {
            return null;
        }

        return $row;
    }

    /**
     * @return array{0:string,1:array<int,string>}
     */
    private function parseCommand(string $text): array
    {
        $text = trim($text);
        if ($text === '' || $text[0] !== '/') {
            return ['', []];
        }

        $parts = preg_split('/\s+/', $text) ?: [];
        if ($parts === []) {
            return ['', []];
        }

        $rawCommand = strtolower(ltrim((string) $parts[0], '/'));
        $commandParts = explode('@', $rawCommand, 2);
        $command = trim((string) ($commandParts[0] ?? ''));

        $args = [];
        for ($i = 1, $count = count($parts); $i < $count; $i++) {
            $value = trim((string) ($parts[$i] ?? ''));
            if ($value !== '') {
                $args[] = $value;
            }
        }

        return [$command, $args];
    }

    /**
     * @return array{0:string,1:array<int,string>}
     */
    private function parsePlainCommand(string $text): array
    {
        $raw = trim($text);
        if ($raw === '') {
            return ['', []];
        }

        if (function_exists('mb_strtolower')) {
            $raw = mb_strtolower($raw, 'UTF-8');
        } else {
            $raw = strtolower($raw);
        }
        $raw = preg_replace('/\s+/', ' ', $raw) ?? '';
        if ($raw === '') {
            return ['', []];
        }

        $parts = preg_split('/\s+/', $raw) ?: [];
        if ($parts === []) {
            return ['', []];
        }

        $first = trim((string) ($parts[0] ?? ''));
        $aliases = [
            'catalogo' => 'catalogo',
            'catálogo' => 'catalogo',
            'catalog' => 'catalogo',
            'lista' => 'catalogo',
            'listas' => 'catalogo',
            'grupos' => 'grupos',
            'grupo' => 'grupos',
            'actividades' => 'actividades',
            'actividad' => 'actividades',
            'materiales' => 'materiales',
            'material' => 'materiales',
            'proyectos' => 'proyectos',
            'nuevo' => 'nuevo',
            'continuar' => 'continuar',
            'cancelar' => 'cancelar',
            'ayuda' => 'ayuda',
        ];

        $command = (string) ($aliases[$first] ?? '');
        if ($command === '') {
            return ['', []];
        }

        $args = [];
        for ($i = 1, $count = count($parts); $i < $count; $i++) {
            $item = trim((string) ($parts[$i] ?? ''));
            if ($item !== '') {
                $args[] = $item;
            }
        }

        return [$command, $args];
    }

    /**
     * @param array<int, string> $args
     * @param array<string, mixed> $incoming
     * @param array<string, mixed>|null $linkedUser
     */
    private function handleCommand(
        string $command,
        array $args,
        array $incoming,
        ?array $linkedUser
    ): void {
        $chatId = (int) ($incoming['chat_id'] ?? 0);
        $telegramUserId = (int) ($incoming['telegram_user_id'] ?? 0);

        if ($command === 'start' || $command === 'ayuda' || $command === 'help') {
            $this->sendHelp($chatId, $linkedUser);
            return;
        }

        if ($command === 'vincular') {
            $this->commandLink($chatId, $telegramUserId, $args);
            return;
        }

        if ($command === 'desvincular') {
            $this->commandUnlink($chatId, $telegramUserId, $args);
            return;
        }

        if ($command === 'estado') {
            $this->commandStatus($chatId, $linkedUser);
            return;
        }

        if ($command === 'proyectos') {
            $this->commandProjects($chatId, $linkedUser);
            return;
        }

        if (in_array($command, ['catalogo', 'catálogo', 'catalog', 'lista', 'grupos', 'actividades', 'materiales'], true)) {
            $this->commandCatalog($chatId, $linkedUser, $args, $command);
            return;
        }

        if ($command === 'nuevo') {
            $this->commandNewFlow($chatId, $telegramUserId, $linkedUser);
            return;
        }

        if ($command === 'miniapp' || $command === 'app') {
            $this->commandMiniApp($chatId, $linkedUser);
            return;
        }

        if ($command === 'continuar') {
            if (!is_array($linkedUser)) {
                $this->sendMessage($chatId, 'Primero vincula tu cuenta con /vincular correo@mapsig.cl');
                return;
            }
            $session = $this->sessionByChatId($chatId);
            $this->continueFromRows($chatId, $telegramUserId, $session);
            return;
        }

        if ($command === 'cancelar') {
            $this->clearSession($chatId);
            $this->sendMessage($chatId, 'Flujo cancelado. Puedes iniciar de nuevo con /nuevo');
            return;
        }

        $this->sendMessage($chatId, 'Comando no reconocido. Usa /ayuda');
    }

    /**
     * @param array<string, mixed>|null $linkedUser
     */
    private function sendHelp(int $chatId, ?array $linkedUser): void
    {
        $text = "Bot Construccion diaria\n\n";
        if (is_array($linkedUser)) {
            $text .= 'Usuario vinculado: ' . trim((string) ($linkedUser['name'] ?? 'Tecnico')) . "\n\n";
            $text .= "Comandos:\n";
            $text .= "/nuevo - Iniciar nueva bitacora diaria\n";
            $text .= "/miniapp - Abrir formulario Mini App con botones\n";
            $text .= "/proyectos - Ver proyectos disponibles\n";
            $text .= "/catalogo [actividad] - Ver actividades y materiales asociados\n";
            $text .= "/actividades [texto] - Ver actividades del catalogo\n";
            $text .= "/materiales [actividad] - Ver materiales asociados\n";
            $text .= "/estado - Ver estado de permisos y sesion\n";
            $text .= "/cancelar - Cancelar flujo en curso\n";
            $text .= "/desvincular - Quitar enlace Telegram-usuario";
        } else {
            $text .= "Primero debes vincular tu cuenta:\n";
            $text .= "/vincular correo@mapsig.cl\n\n";
            if ($this->linkCode() !== '') {
                $text .= "Este bot requiere codigo:\n";
                $text .= "/vincular correo@mapsig.cl CODIGO";
            }
        }

        $this->sendMessage($chatId, $text);
    }

    /**
     * @param array<int, string> $args
     */
    private function commandLink(int $chatId, int $telegramUserId, array $args): void
    {
        if ($args === []) {
            $this->sendMessage($chatId, 'Uso: /vincular correo@mapsig.cl');
            return;
        }

        $requiredCode = $this->linkCode();
        $email = strtolower(trim((string) ($args[0] ?? '')));
        $providedCode = trim((string) ($args[1] ?? ''));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->sendMessage($chatId, 'Correo invalido. Ejemplo: /vincular usuario@mapsig.cl');
            return;
        }

        if ($requiredCode !== '' && !hash_equals($requiredCode, $providedCode)) {
            $this->sendMessage($chatId, 'Codigo de vinculacion invalido.');
            return;
        }

        $statement = $this->pdo->prepare(
            'SELECT id, name, email, is_active
             FROM users
             WHERE email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($user)) {
            $this->sendMessage($chatId, 'No existe un usuario activo con ese correo.');
            return;
        }

        if ((int) ($user['is_active'] ?? 0) !== 1) {
            $this->sendMessage($chatId, 'El usuario existe pero esta inactivo.');
            return;
        }

        $userId = (int) ($user['id'] ?? 0);
        if ($userId <= 0) {
            $this->sendMessage($chatId, 'No se pudo vincular el usuario solicitado.');
            return;
        }

        $linkCheck = $this->pdo->prepare(
            'SELECT telegram_user_id
             FROM construction_telegram_users
             WHERE linked_user_id = :linked_user_id
               AND telegram_user_id <> :telegram_user_id
             LIMIT 1'
        );
        $linkCheck->execute([
            'linked_user_id' => $userId,
            'telegram_user_id' => $telegramUserId,
        ]);
        if ((int) ($linkCheck->fetchColumn() ?: 0) > 0) {
            $this->sendMessage($chatId, 'Ese usuario ya esta vinculado a otra cuenta de Telegram.');
            return;
        }

        $update = $this->pdo->prepare(
            'UPDATE construction_telegram_users
             SET linked_user_id = :linked_user_id,
                 linked_at = CURRENT_TIMESTAMP,
                 is_active = 1,
                 updated_at = CURRENT_TIMESTAMP
             WHERE telegram_user_id = :telegram_user_id'
        );
        $update->execute([
            'linked_user_id' => $userId,
            'telegram_user_id' => $telegramUserId,
        ]);

        $this->clearSession($chatId);
        $this->sendMessage(
            $chatId,
            'Vinculacion lista con ' . trim((string) ($user['name'] ?? 'Tecnico')) . ".\n" .
            'Puedes iniciar carga diaria con /nuevo'
        );
    }

    /**
     * @param array<int, string> $args
     */
    private function commandUnlink(int $chatId, int $telegramUserId, array $args): void
    {
        $requiredCode = $this->linkCode();
        if ($requiredCode !== '') {
            $providedCode = trim((string) ($args[0] ?? ''));
            if (!hash_equals($requiredCode, $providedCode)) {
                $this->sendMessage($chatId, 'Codigo invalido. Uso: /desvincular CODIGO');
                return;
            }
        }

        $statement = $this->pdo->prepare(
            'UPDATE construction_telegram_users
             SET linked_user_id = NULL,
                 linked_at = NULL,
                 updated_at = CURRENT_TIMESTAMP
             WHERE telegram_user_id = :telegram_user_id'
        );
        $statement->execute(['telegram_user_id' => $telegramUserId]);

        $this->clearSession($chatId);
        $this->sendMessage($chatId, 'Cuenta desvinculada. Usa /vincular para enlazar de nuevo.');
    }

    /**
     * @param array<string, mixed>|null $linkedUser
     */
    private function commandStatus(int $chatId, ?array $linkedUser): void
    {
        if (!is_array($linkedUser)) {
            $this->sendMessage($chatId, 'Estado: sin vincular. Usa /vincular correo@mapsig.cl');
            return;
        }

        $context = $this->constructionAccessContext($linkedUser);
        $session = $this->sessionByChatId($chatId);

        $text = 'Estado de cuenta\n';
        $text .= 'Usuario: ' . trim((string) ($linkedUser['name'] ?? '')) . "\n";
        $text .= 'Correo: ' . trim((string) ($linkedUser['email'] ?? '')) . "\n";
        $text .= 'Modulo construccion: ' . (!empty($context['module_access']) ? 'habilitado' : 'sin acceso') . "\n";
        $text .= 'Puede editar carga diaria: ' . (!empty($context['can_edit_daily']) ? 'si' : 'no') . "\n";
        $text .= 'Proyectos visibles: ' . (string) count((array) ($context['projects'] ?? [])) . "\n";
        $text .= 'Sesion actual: ' . trim((string) ($session['state'] ?? self::STATE_IDLE));

        $this->sendMessage($chatId, $text);
    }

    /**
     * @param array<string, mixed>|null $linkedUser
     */
    private function commandProjects(int $chatId, ?array $linkedUser): void
    {
        if (!is_array($linkedUser)) {
            $this->sendMessage($chatId, 'Primero vincula tu cuenta con /vincular correo@mapsig.cl');
            return;
        }

        $context = $this->constructionAccessContext($linkedUser);
        if (empty($context['module_access'])) {
            $this->sendMessage($chatId, 'Tu usuario no tiene acceso al modulo Construccion diaria.');
            return;
        }

        $projects = is_array($context['projects'] ?? null) ? $context['projects'] : [];
        if ($projects === []) {
            if (!empty($context['restrict_projects'])) {
                $this->sendMessage($chatId, 'No tienes proyectos asignados por supervisor.');
            } else {
                $this->sendMessage($chatId, 'No hay proyectos disponibles desde Zener.');
            }
            return;
        }

        $this->sendMessage($chatId, $this->renderProjectSelectionText($projects, false));
    }

    /**
     * @param array<string, mixed>|null $linkedUser
     * @param array<int, string> $args
     */
    private function commandCatalog(int $chatId, ?array $linkedUser, array $args, string $command): void
    {
        if (!is_array($linkedUser)) {
            $this->sendMessage($chatId, 'Primero vincula tu cuenta con /vincular correo@mapsig.cl');
            return;
        }

        $context = $this->constructionAccessContext($linkedUser);
        if (empty($context['module_access'])) {
            $this->sendMessage($chatId, 'Tu usuario no tiene acceso al modulo Construccion diaria.');
            return;
        }

        $mode = 'all';
        if ($command === 'grupos' || $command === 'actividades') {
            $mode = 'activities';
        } elseif ($command === 'materiales') {
            $mode = 'materials';
        }

        $activityFilter = trim(implode(' ', $args));
        $catalogMaps = $this->catalogMaps();
        $text = $this->renderCatalogText($catalogMaps, $mode, $activityFilter);
        $this->sendMessage($chatId, $text);
    }

    /**
     * @param array<string, mixed> $catalogMaps
     */
    private function renderCatalogText(array $catalogMaps, string $mode = 'all', string $groupFilter = ''): string
    {
        $activitiesByNorm = is_array($catalogMaps['activities_by_norm'] ?? null)
            ? $catalogMaps['activities_by_norm']
            : [];
        $materialsByActivity = is_array($catalogMaps['materials_by_activity'] ?? null)
            ? $catalogMaps['materials_by_activity']
            : [];
        $materialLabelsByActivity = is_array($catalogMaps['material_labels_by_activity'] ?? null)
            ? $catalogMaps['material_labels_by_activity']
            : [];

        $allActivities = array_values(array_unique(array_values($activitiesByNorm)));
        natcasesort($allActivities);
        $allActivities = array_values($allActivities);

        if ($allActivities === []) {
            return 'No hay catalogo cargado. Carga etapas y materiales en Zener FTTH PMO.';
        }

        $activityFilter = trim($groupFilter);
        $matchedActivity = '';
        if ($activityFilter !== '') {
            $filterNorm = $this->normalizeLookupKey($activityFilter);
            foreach ($allActivities as $activityName) {
                if ($this->normalizeLookupKey($activityName) === $filterNorm) {
                    $matchedActivity = $activityName;
                    break;
                }
            }

            if ($matchedActivity === '') {
                return 'No encontre la actividad "' . $activityFilter . "\".\n" .
                    'Usa /actividades para ver nombres disponibles.';
            }
        }

        $activities = $matchedActivity !== '' ? [$matchedActivity] : $allActivities;
        $maxItemsPerActivity = 9999;

        if ($mode === 'groups') {
            $mode = 'activities';
        }

        $lines = [];
        if ($mode === 'activities') {
            $lines[] = 'Actividades de catalogo (' . count($allActivities) . '):';
            foreach ($activities as $activityName) {
                $lines[] = '- ' . $activityName;
            }
            if ($matchedActivity !== '') {
                $materialMap = is_array($materialsByActivity[$matchedActivity] ?? null)
                    ? $materialsByActivity[$matchedActivity]
                    : [];
                $materialLabels = is_array($materialLabelsByActivity[$matchedActivity] ?? null)
                    ? $materialLabelsByActivity[$matchedActivity]
                    : [];
                $materialItems = array_values(array_unique(array_values($materialMap)));
                natcasesort($materialItems);
                $materialItems = array_values($materialItems);
                $lines[] = '';
                if ($materialItems === []) {
                    $lines[] = 'Materiales asociados: (sin registros)';
                } else {
                    $visible = [];
                    foreach (array_slice($materialItems, 0, $maxItemsPerActivity) as $materialName) {
                        $visible[] = trim((string) ($materialLabels[$materialName] ?? $materialName));
                    }
                    $lines[] = 'Materiales asociados (' . count($materialItems) . '): ' . implode(', ', $visible);
                }
            }
            return implode("\n", $lines);
        }

        if ($mode === 'materials') {
            $lines[] = 'Catalogo de materiales por actividad';
        } else {
            $lines[] = 'Catalogo de actividades y materiales (Zener)';
            $lines[] = 'Actividades totales: ' . count($allActivities);
        }
        if ($matchedActivity !== '') {
            $lines[] = 'Filtro actividad: ' . $matchedActivity;
        }

        foreach ($activities as $activityName) {
            $lines[] = '';
            $lines[] = 'Actividad: ' . $activityName;

            $materialMap = is_array($materialsByActivity[$activityName] ?? null)
                ? $materialsByActivity[$activityName]
                : [];
            $materialLabels = is_array($materialLabelsByActivity[$activityName] ?? null)
                ? $materialLabelsByActivity[$activityName]
                : [];

            $materialItems = array_values(array_unique(array_values($materialMap)));
            natcasesort($materialItems);
            $materialItems = array_values($materialItems);
            if ($materialItems === []) {
                $lines[] = '- Materiales: (sin registros)';
                continue;
            }

            $visible = [];
            foreach (array_slice($materialItems, 0, $maxItemsPerActivity) as $materialName) {
                $visible[] = trim((string) ($materialLabels[$materialName] ?? $materialName));
            }

            $lines[] = '- Materiales (' . count($materialItems) . '): ' . implode(', ', $visible);
            if (count($materialItems) > count($visible)) {
                $lines[] = '  ... +' . (count($materialItems) - count($visible)) . ' materiales.';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed>|null $linkedUser
     */
    private function commandNewFlow(int $chatId, int $telegramUserId, ?array $linkedUser): void
    {
        if (!is_array($linkedUser)) {
            $this->sendMessage($chatId, 'Primero vincula tu cuenta con /vincular correo@mapsig.cl');
            return;
        }

        $context = $this->constructionAccessContext($linkedUser);
        if (empty($context['module_access'])) {
            $this->sendMessage($chatId, 'Tu usuario no tiene acceso al modulo Construccion diaria.');
            return;
        }

        if (empty($context['can_edit_daily'])) {
            $this->sendMessage($chatId, 'Tu usuario no tiene permiso de edicion para carga diaria.');
            return;
        }

        $projects = is_array($context['projects'] ?? null) ? $context['projects'] : [];
        if ($projects === []) {
            if (!empty($context['restrict_projects'])) {
                $this->sendMessage($chatId, 'No tienes proyectos asignados por supervisor.');
            } else {
                $this->sendMessage($chatId, 'No hay proyectos Zener disponibles.');
            }
            return;
        }

        $this->saveSession($chatId, $telegramUserId, self::STATE_AWAIT_PROJECT, [
            'activities_payload' => [],
        ]);

        $this->sendMessage($chatId, $this->renderProjectSelectionText($projects, true));
    }

    /**
     * @param array<string, mixed>|null $linkedUser
     */
    private function commandMiniApp(int $chatId, ?array $linkedUser): void
    {
        if (!is_array($linkedUser)) {
            $this->sendMessage($chatId, 'Primero vincula tu cuenta con /vincular correo@mapsig.cl');
            return;
        }

        $context = $this->constructionAccessContext($linkedUser);
        if (empty($context['module_access'])) {
            $this->sendMessage($chatId, 'Tu usuario no tiene acceso al modulo Construccion diaria.');
            return;
        }

        if (empty($context['can_edit_daily'])) {
            $this->sendMessage($chatId, 'Tu usuario no tiene permiso de edicion para carga diaria.');
            return;
        }

        $miniAppUrl = $this->miniAppUrl();
        if ($miniAppUrl === '' || filter_var($miniAppUrl, FILTER_VALIDATE_URL) === false) {
            $this->sendMessage($chatId, 'La Mini App no esta configurada correctamente en el servidor.');
            return;
        }

        $keyboard = [
            'inline_keyboard' => [
                [
                    [
                        'text' => 'Abrir Mini App',
                        'web_app' => [
                            'url' => $miniAppUrl,
                        ],
                    ],
                ],
            ],
        ];

        $this->sendMessage(
            $chatId,
            "Abre el formulario con botones desde aqui.\nSe cargan solo tus proyectos asignados.",
            $keyboard
        );
    }

    /**
     * @param array<string, mixed> $incoming
     * @param array<string, mixed> $session
     * @param array<string, mixed> $linkedUser
     */
    private function handleSessionText(
        array $incoming,
        array $session,
        array $linkedUser
    ): void {
        $chatId = (int) ($incoming['chat_id'] ?? 0);
        $telegramUserId = (int) ($incoming['telegram_user_id'] ?? 0);
        $text = trim((string) ($incoming['text'] ?? ''));

        $state = trim((string) ($session['state'] ?? self::STATE_IDLE));
        $payload = is_array($session['payload'] ?? null) ? $session['payload'] : [];

        if ($state === self::STATE_IDLE) {
            $this->sendMessage($chatId, 'No hay flujo activo. Usa /nuevo para iniciar una bitacora.');
            return;
        }

        if ($state === self::STATE_AWAIT_PROJECT) {
            $this->handleAwaitProject($chatId, $telegramUserId, $linkedUser, $payload, $text);
            return;
        }

        if ($state === self::STATE_AWAIT_DATE) {
            $this->handleAwaitDate($chatId, $telegramUserId, $payload, $text);
            return;
        }

        if ($state === self::STATE_AWAIT_ROWS) {
            if (strtolower($text) === 'continuar') {
                $this->continueFromRows($chatId, $telegramUserId, $session);
                return;
            }
            $this->handleAwaitRows($chatId, $telegramUserId, $payload, $text);
            return;
        }

        if ($state === self::STATE_AWAIT_TASKS) {
            $this->handleAwaitTasks($chatId, $telegramUserId, $payload, $text);
            return;
        }

        if ($state === self::STATE_AWAIT_GEO) {
            $this->handleAwaitGeo($chatId, $telegramUserId, $payload, $incoming);
            return;
        }

        if ($state === self::STATE_AWAIT_CONFIRM) {
            $this->handleAwaitConfirmByText($chatId, $linkedUser, $text);
            return;
        }

        $this->clearSession($chatId);
        $this->sendMessage($chatId, 'Sesion invalida, reinicia con /nuevo');
    }

    /**
     * @param array<string, mixed> $linkedUser
     * @param array<string, mixed> $payload
     */
    private function handleAwaitProject(
        int $chatId,
        int $telegramUserId,
        array $linkedUser,
        array $payload,
        string $text
    ): void {
        $projectId = $this->extractFirstInteger($text);
        if ($projectId <= 0) {
            $this->sendMessage($chatId, 'Debes responder con el ID numerico del proyecto.');
            return;
        }

        $context = $this->constructionAccessContext($linkedUser);
        if (empty($context['can_edit_daily'])) {
            $this->sendMessage($chatId, 'Tu usuario no tiene permiso de edicion para carga diaria.');
            return;
        }

        $projectsById = is_array($context['projects_by_id'] ?? null) ? $context['projects_by_id'] : [];
        $projectMeta = $projectsById[$projectId] ?? null;
        if (!is_array($projectMeta)) {
            $this->sendMessage($chatId, 'Proyecto no valido para tu perfil. Usa /proyectos para ver IDs disponibles.');
            return;
        }

        $payload['project_id'] = $projectId;
        $payload['project_code'] = trim((string) ($projectMeta['project_code'] ?? ''));
        $payload['project_name'] = trim((string) ($projectMeta['project_name'] ?? ''));

        $this->saveSession($chatId, $telegramUserId, self::STATE_AWAIT_DATE, $payload);
        $this->sendMessage($chatId, "Fecha de trabajo (YYYY-MM-DD).\nTambien puedes escribir: hoy o ayer");
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function handleAwaitDate(int $chatId, int $telegramUserId, array $payload, string $text): void
    {
        $workDate = $this->normalizeWorkDate($text);
        if ($workDate === null) {
            $this->sendMessage($chatId, 'Fecha invalida. Formato esperado: YYYY-MM-DD');
            return;
        }

        $payload['work_date'] = $workDate;
        if (!is_array($payload['activities_payload'] ?? null)) {
            $payload['activities_payload'] = [];
        }

        $this->saveSession($chatId, $telegramUserId, self::STATE_AWAIT_ROWS, $payload);

        $instructions = [];
        $instructions[] = 'Ahora envia una o mas lineas con este formato:';
        $instructions[] = 'Actividad1,Actividad2;Material1,Material2;Cantidad;Observacion actividad';
        $instructions[] = '';
        $instructions[] = 'Ejemplo:';
        $instructions[] = 'Tendido Red Externa Aerea;H700,C190;15.5;Tramo norte';
        $instructions[] = '';
        $instructions[] = 'Si no hay materiales, deja ese bloque vacio:';
        $instructions[] = 'Documentacion;;3;Sin materiales';
        $instructions[] = '';
        $instructions[] = 'Puedes revisar listas con /catalogo o /materiales NOMBRE_ACTIVIDAD';
        $instructions[] = '';
        $instructions[] = 'Cuando termines, envia /continuar';

        $this->sendMessage($chatId, implode("\n", $instructions));
        $this->sendMessage($chatId, $this->renderCatalogText($this->catalogMaps(), 'activities'));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function handleAwaitRows(int $chatId, int $telegramUserId, array $payload, string $text): void
    {
        $catalogMaps = $this->catalogMaps();
        $parsed = $this->parseRowsFromText($text, $catalogMaps);

        $errors = is_array($parsed['errors'] ?? null) ? $parsed['errors'] : [];
        if ($errors !== []) {
            $this->sendMessage(
                $chatId,
                "No pude procesar las filas:\n- " . implode("\n- ", $errors) .
                "\n\nTip: usa /catalogo para validar actividades y materiales."
            );
            return;
        }

        $entries = is_array($parsed['entries'] ?? null) ? $parsed['entries'] : [];
        if ($entries === []) {
            $this->sendMessage($chatId, 'No se detectaron filas validas.');
            return;
        }

        $current = is_array($payload['activities_payload'] ?? null) ? $payload['activities_payload'] : [];
        $payload['activities_payload'] = array_merge($current, $entries);

        $this->saveSession($chatId, $telegramUserId, self::STATE_AWAIT_ROWS, $payload);

        $total = count($payload['activities_payload']);
        $added = count($entries);
        $this->sendMessage(
            $chatId,
            'Filas agregadas: ' . $added . "\n" .
            'Actividades acumuladas: ' . $total . "\n" .
            'Puedes enviar mas filas o /continuar para pasar a observaciones del dia.'
        );
    }

    /**
     * @param array<string, mixed> $session
     */
    private function continueFromRows(int $chatId, int $telegramUserId, array $session): void
    {
        $state = trim((string) ($session['state'] ?? self::STATE_IDLE));
        $payload = is_array($session['payload'] ?? null) ? $session['payload'] : [];

        if ($state !== self::STATE_AWAIT_ROWS) {
            $this->sendMessage($chatId, 'No hay una captura de filas activa. Usa /nuevo para comenzar.');
            return;
        }

        $activities = is_array($payload['activities_payload'] ?? null) ? $payload['activities_payload'] : [];
        if ($activities === []) {
            $this->sendMessage($chatId, 'Debes cargar al menos una fila de actividad antes de continuar.');
            return;
        }

        $this->saveSession($chatId, $telegramUserId, self::STATE_AWAIT_TASKS, $payload);
        $this->sendMessage($chatId, 'Escribe las observaciones del dia (resumen final).');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function handleAwaitTasks(int $chatId, int $telegramUserId, array $payload, string $text): void
    {
        $tasksText = trim($text);
        if ($tasksText === '') {
            $this->sendMessage($chatId, 'Debes escribir observaciones del dia para continuar.');
            return;
        }

        $payload['tasks_text'] = $tasksText;
        $this->saveSession($chatId, $telegramUserId, self::STATE_AWAIT_GEO, $payload);
        $this->sendMessage(
            $chatId,
            "Ahora comparte tu ubicacion actual desde Telegram (Adjuntar > Ubicacion).\n" .
            'La georreferencia es obligatoria para guardar.'
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $incoming
     */
    private function handleAwaitGeo(int $chatId, int $telegramUserId, array $payload, array $incoming): void
    {
        $locationLat = $this->sanitizeCoordinate($incoming['location_lat'] ?? null, -90.0, 90.0);
        $locationLng = $this->sanitizeCoordinate($incoming['location_lng'] ?? null, -180.0, 180.0);
        $locationAccuracy = $this->sanitizePositiveDecimal($incoming['location_accuracy'] ?? null, 99999.0, 2);

        if ($locationLat === null || $locationLng === null) {
            $this->sendMessage(
                $chatId,
                "No recibi ubicacion valida.\n" .
                'Por favor comparte ubicacion en tiempo real o ubicacion actual.'
            );
            return;
        }

        $payload['geo'] = [
            'lat' => $locationLat,
            'lng' => $locationLng,
            'accuracy' => $locationAccuracy,
            'source' => 'telegram_location',
        ];

        $this->saveSession($chatId, $telegramUserId, self::STATE_AWAIT_CONFIRM, $payload);
        $this->sendConfirmation($chatId, $payload);
    }

    private function handleAwaitConfirmByText(int $chatId, array $linkedUser, string $text): void
    {
        $value = strtolower(trim($text));
        if (in_array($value, ['guardar', 'confirmar', 'si'], true)) {
            $session = $this->sessionByChatId($chatId);
            $this->finalizeSave($chatId, $linkedUser, $session);
            return;
        }

        if (in_array($value, ['cancelar', 'no'], true)) {
            $this->clearSession($chatId);
            $this->sendMessage($chatId, 'Carga cancelada. Puedes reiniciar con /nuevo');
            return;
        }

        $this->sendMessage($chatId, 'Responde Guardar o Cancelar.');
    }

    /**
     * @param array<string, mixed> $incoming
     * @param array<string, mixed>|null $linkedUser
     */
    private function handleCallback(
        array $incoming,
        string $callbackData,
        ?array $linkedUser
    ): void {
        $chatId = (int) ($incoming['chat_id'] ?? 0);
        $callbackQueryId = trim((string) ($incoming['callback_query_id'] ?? ''));

        if ($callbackData === 'cdr_cancel') {
            $this->clearSession($chatId);
            $this->answerCallback($callbackQueryId, 'Cancelado');
            $this->sendMessage($chatId, 'Carga cancelada. Usa /nuevo para iniciar otra.');
            return;
        }

        if ($callbackData !== 'cdr_save') {
            $this->answerCallback($callbackQueryId, 'Accion no soportada');
            return;
        }

        if (!is_array($linkedUser)) {
            $this->answerCallback($callbackQueryId, 'Cuenta no vinculada');
            $this->sendMessage($chatId, 'Primero vincula tu cuenta con /vincular correo@mapsig.cl');
            return;
        }

        $session = $this->sessionByChatId($chatId);
        $state = trim((string) ($session['state'] ?? self::STATE_IDLE));
        if ($state !== self::STATE_AWAIT_CONFIRM) {
            $this->answerCallback($callbackQueryId, 'Sesion vencida');
            $this->sendMessage($chatId, 'La sesion ya no esta en confirmacion. Usa /nuevo para empezar.');
            return;
        }

        $this->answerCallback($callbackQueryId, 'Guardando...');
        $this->finalizeSave($chatId, $linkedUser, $session);
    }

    /**
     * @param array<string, mixed> $linkedUser
     * @param array<string, mixed> $session
     */
    private function finalizeSave(int $chatId, array $linkedUser, array $session): void
    {
        $payload = is_array($session['payload'] ?? null) ? $session['payload'] : [];
        $projectId = (int) ($payload['project_id'] ?? 0);
        $workDate = trim((string) ($payload['work_date'] ?? ''));
        $tasksText = trim((string) ($payload['tasks_text'] ?? ''));
        $activitiesPayload = is_array($payload['activities_payload'] ?? null) ? $payload['activities_payload'] : [];
        $geoPayload = is_array($payload['geo'] ?? null) ? $payload['geo'] : [];
        $geoLat = $this->sanitizeCoordinate($geoPayload['lat'] ?? null, -90.0, 90.0);
        $geoLng = $this->sanitizeCoordinate($geoPayload['lng'] ?? null, -180.0, 180.0);
        $geoAccuracy = $this->sanitizePositiveDecimal($geoPayload['accuracy'] ?? null, 99999.0, 2);
        $geoSourceRaw = trim((string) ($geoPayload['source'] ?? ''));
        $geoSource = $geoSourceRaw !== '' ? substr($geoSourceRaw, 0, 40) : 'telegram_location';

        if ($projectId <= 0 || $workDate === '' || $tasksText === '' || $activitiesPayload === []) {
            $this->sendMessage($chatId, 'No hay datos completos para guardar. Reinicia con /nuevo');
            return;
        }

        if ($geoLat === null || $geoLng === null) {
            $sessionTelegramUserId = (int) ($session['telegram_user_id'] ?? 0);
            $this->saveSession($chatId, $sessionTelegramUserId, self::STATE_AWAIT_GEO, $payload);
            $this->sendMessage(
                $chatId,
                "Falta ubicacion georreferenciada.\n" .
                'Comparte ubicacion actual para continuar.'
            );
            return;
        }

        $context = $this->constructionAccessContext($linkedUser);
        if (empty($context['can_edit_daily'])) {
            $this->sendMessage($chatId, 'Tu usuario ya no tiene permisos de edicion para carga diaria.');
            return;
        }

        $projectsById = is_array($context['projects_by_id'] ?? null) ? $context['projects_by_id'] : [];
        $projectMeta = $projectsById[$projectId] ?? null;
        if (!is_array($projectMeta)) {
            $this->sendMessage($chatId, 'El proyecto ya no esta disponible para tu perfil.');
            return;
        }

        $technicianUserId = (int) ($linkedUser['id'] ?? 0);
        $technicianName = trim((string) ($linkedUser['name'] ?? 'Tecnico'));

        try {
            $reportId = $this->constructionRepository->createReport(
                [
                    'project_id' => $projectId,
                    'project_code' => (string) ($projectMeta['project_code'] ?? ''),
                    'project_name' => (string) ($projectMeta['project_name'] ?? ''),
                    'section_name' => 'General',
                    'work_date' => $workDate,
                    'tasks_text' => $tasksText,
                    'technician_user_id' => $technicianUserId > 0 ? $technicianUserId : null,
                    'technician_name' => $technicianName !== '' ? $technicianName : 'Tecnico',
                ],
                [],
                $activitiesPayload,
                [
                    'lat' => $geoLat,
                    'lng' => $geoLng,
                    'accuracy' => $geoAccuracy,
                    'source' => $geoSource,
                ]
            );
        } catch (Throwable $exception) {
            $this->sendMessage($chatId, 'Error al guardar en MySQL: ' . $exception->getMessage());
            return;
        }

        $this->clearSession($chatId);

        $this->sendMessage(
            $chatId,
            'Bitacora guardada con exito.\n' .
            'ID registro: ' . $reportId . "\n" .
            'Proyecto: ' . $this->projectLabel($projectMeta) . "\n" .
            'Fecha: ' . $workDate
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sendConfirmation(int $chatId, array $payload): void
    {
        $projectName = trim((string) ($payload['project_name'] ?? 'Proyecto'));
        $workDate = trim((string) ($payload['work_date'] ?? ''));
        $tasksText = trim((string) ($payload['tasks_text'] ?? ''));
        $activitiesPayload = is_array($payload['activities_payload'] ?? null) ? $payload['activities_payload'] : [];
        $geoPayload = is_array($payload['geo'] ?? null) ? $payload['geo'] : [];
        $geoLat = trim((string) ($geoPayload['lat'] ?? ''));
        $geoLng = trim((string) ($geoPayload['lng'] ?? ''));
        $geoAccuracy = trim((string) ($geoPayload['accuracy'] ?? ''));
        $geoText = 'pendiente';
        if ($geoLat !== '' && $geoLng !== '') {
            $geoText = $geoLat . ', ' . $geoLng;
            if ($geoAccuracy !== '') {
                $geoText .= ' (±' . $geoAccuracy . ' m)';
            }
        }

        $materialCount = 0;
        foreach ($activitiesPayload as $row) {
            if (!is_array($row)) {
                continue;
            }

            $materials = $row['materials'] ?? [];
            if (is_array($materials)) {
                $materialCount += count($materials);
            }
        }

        $summary = [];
        $summary[] = 'Confirma guardado de bitacora:';
        $summary[] = 'Proyecto: ' . ($projectName !== '' ? $projectName : 'N/D');
        $summary[] = 'Fecha: ' . ($workDate !== '' ? $workDate : 'N/D');
        $summary[] = 'Actividades: ' . (string) count($activitiesPayload);
        $summary[] = 'Materiales asociados: ' . (string) $materialCount;
        $summary[] = 'Geo: ' . $geoText;
        $summary[] = 'Observaciones dia: ' . ($tasksText !== '' ? $tasksText : '-');
        $summary[] = '';
        $summary[] = 'Pulsa Guardar o Cancelar.';

        $keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => 'Guardar', 'callback_data' => 'cdr_save'],
                    ['text' => 'Cancelar', 'callback_data' => 'cdr_cancel'],
                ],
            ],
        ];

        $this->sendMessage($chatId, implode("\n", $summary), $keyboard);
    }

    /**
     * @return array<string, mixed>
     */
    private function constructionAccessContext(array $linkedUser): array
    {
        $userId = (int) ($linkedUser['id'] ?? 0);
        $isAdmin = (int) ($linkedUser['is_admin'] ?? 0) === 1;
        $isSuperUser = (int) ($linkedUser['is_super_user'] ?? 0) === 1;
        $hasFullAccess = $isAdmin || $isSuperUser;

        $policy = $this->permissionRepository->policyForUserModule(
            $userId,
            $hasFullAccess,
            'construccion-diaria'
        );

        $moduleAccess = !empty($policy['module_access']);
        $canViewDaily = $this->policyCan($policy, 'daily_log', 'view');
        $canEditDaily = $this->policyCan($policy, 'daily_log', 'edit');
        $canViewAssignments = $this->policyCan($policy, 'assignments', 'view');
        $canEditAssignments = $this->policyCan($policy, 'assignments', 'edit');

        $projects = $this->constructionRepository->zenerProjects();
        $restrictProjects = !$hasFullAccess && !$canViewAssignments && !$canEditAssignments;

        if ($restrictProjects) {
            $assignedIds = $this->constructionRepository->assignedProjectIdsForTechnician($userId);
            if ($assignedIds === []) {
                $projects = [];
            } else {
                $allowedSet = array_fill_keys($assignedIds, true);
                $projects = array_values(array_filter(
                    $projects,
                    static function ($project) use ($allowedSet): bool {
                        if (!is_array($project)) {
                            return false;
                        }

                        $projectId = (int) ($project['id'] ?? 0);
                        return $projectId > 0 && isset($allowedSet[$projectId]);
                    }
                ));
            }
        }

        $projectsById = [];
        foreach ($projects as $project) {
            if (!is_array($project)) {
                continue;
            }

            $projectId = (int) ($project['id'] ?? 0);
            if ($projectId <= 0) {
                continue;
            }
            $projectsById[$projectId] = $project;
        }

        return [
            'module_access' => $moduleAccess,
            'can_view_daily' => $canViewDaily,
            'can_edit_daily' => $canEditDaily,
            'can_view_assignments' => $canViewAssignments,
            'can_edit_assignments' => $canEditAssignments,
            'restrict_projects' => $restrictProjects,
            'projects' => $projects,
            'projects_by_id' => $projectsById,
            'policy' => $policy,
        ];
    }

    /**
     * @param array<string, mixed> $policy
     */
    private function policyCan(array $policy, string $scopeKey, string $ability = 'view'): bool
    {
        if (!is_array($policy['scopes'] ?? null)) {
            return !empty($policy['module_access']);
        }

        $abilityKey = $ability === 'edit' ? 'can_edit' : 'can_view';
        $scopes = $policy['scopes'];
        $scope = $scopes[$scopeKey] ?? $scopes['module'] ?? null;
        if (!is_array($scope)) {
            return !empty($policy['module_access']);
        }

        if (!empty($scope['can_edit'])) {
            return true;
        }

        return !empty($scope[$abilityKey]);
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogMaps(): array
    {
        $catalog = $this->constructionRepository->zenerStageActivityMaterialCatalog(true);
        $activitiesRaw = is_array($catalog['activities'] ?? null) ? $catalog['activities'] : [];
        $activityUnitsRaw = is_array($catalog['activity_units'] ?? null) ? $catalog['activity_units'] : [];
        $materialsRaw = is_array($catalog['materials_by_activity'] ?? null)
            ? $catalog['materials_by_activity']
            : [];

        $activitiesByNorm = [];
        $materialsByActivity = [];
        $materialLabelsByActivity = [];
        $activityUnits = [];
        $materialUnits = [];

        foreach ($activitiesRaw as $activityItem) {
            $activityName = trim((string) $activityItem);
            if ($activityName === '') {
                continue;
            }

            $activityNorm = $this->normalizeLookupKey($activityName);
            if ($activityNorm === '') {
                continue;
            }

            $activitiesByNorm[$activityNorm] = $activityName;
            $activityUnits[$activityName] = trim((string) ($activityUnitsRaw[$activityName] ?? ''));
            if (!isset($materialsByActivity[$activityName])) {
                $materialsByActivity[$activityName] = [];
            }
            if (!isset($materialLabelsByActivity[$activityName])) {
                $materialLabelsByActivity[$activityName] = [];
            }
            if (!isset($materialUnits[$activityName])) {
                $materialUnits[$activityName] = [];
            }
        }

        foreach ($materialsRaw as $activityNameRaw => $materialItems) {
            $activityName = trim((string) $activityNameRaw);
            if ($activityName === '' || !is_array($materialItems)) {
                continue;
            }

            $activityNorm = $this->normalizeLookupKey($activityName);
            if ($activityNorm === '') {
                continue;
            }

            if (!isset($activitiesByNorm[$activityNorm])) {
                $activitiesByNorm[$activityNorm] = $activityName;
                $activityUnits[$activityName] = trim((string) ($activityUnitsRaw[$activityName] ?? ''));
            }
            if (!isset($materialsByActivity[$activityName])) {
                $materialsByActivity[$activityName] = [];
            }
            if (!isset($materialLabelsByActivity[$activityName])) {
                $materialLabelsByActivity[$activityName] = [];
            }
            if (!isset($materialUnits[$activityName])) {
                $materialUnits[$activityName] = [];
            }

            foreach ($materialItems as $materialRow) {
                if (!is_array($materialRow)) {
                    continue;
                }

                $materialCode = trim((string) ($materialRow['material_code'] ?? ''));
                $materialName = trim((string) ($materialRow['material_name'] ?? $materialCode));
                $materialLabel = trim((string) ($materialRow['material_label'] ?? $materialName));
                $materialDescription = trim((string) ($materialRow['material_description'] ?? ''));
                $unitLabel = trim((string) ($materialRow['unit_label'] ?? ''));

                $canonicalMaterial = $materialCode !== '' ? $materialCode : $materialName;
                if ($canonicalMaterial === '') {
                    continue;
                }

                $canonicalNorm = $this->normalizeLookupKey($canonicalMaterial);
                if ($canonicalNorm === '') {
                    continue;
                }

                $materialsByActivity[$activityName][$canonicalNorm] = $canonicalMaterial;
                $materialLabelsByActivity[$activityName][$canonicalMaterial] = $materialLabel !== ''
                    ? $materialLabel
                    : $canonicalMaterial;
                if ($unitLabel !== '') {
                    $materialUnits[$activityName][$canonicalMaterial] = $unitLabel;
                }

                $aliases = [
                    $materialCode,
                    $materialName,
                    $materialLabel,
                    $materialDescription,
                ];
                if ($materialCode !== '' && $materialDescription !== '') {
                    $aliases[] = $materialCode . ' - ' . $materialDescription;
                    $aliases[] = $materialCode . ' ' . $materialDescription;
                }

                foreach ($aliases as $alias) {
                    $aliasNorm = $this->normalizeLookupKey((string) $alias);
                    if ($aliasNorm !== '') {
                        $materialsByActivity[$activityName][$aliasNorm] = $canonicalMaterial;
                    }
                }
            }
        }

        return [
            'activities_by_norm' => $activitiesByNorm,
            'materials_by_activity' => $materialsByActivity,
            'material_labels_by_activity' => $materialLabelsByActivity,
            'activity_units' => $activityUnits,
            'material_units' => $materialUnits,
        ];
    }

    private function normalizeLookupKey(string $value): string
    {
        $normalized = trim($value);
        if ($normalized === '') {
            return '';
        }

        $normalized = $this->stripDiacritics($normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? '';
        if ($normalized === '') {
            return '';
        }

        if (function_exists('mb_strtolower')) {
            $normalized = mb_strtolower($normalized, 'UTF-8');
        } else {
            $normalized = strtolower($normalized);
        }

        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? '';
        return trim($normalized);
    }

    private function stripDiacritics(string $value): string
    {
        $mapped = strtr($value, [
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ã' => 'A', 'Å' => 'A',
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
            'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Õ' => 'O',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'Ñ' => 'N', 'ñ' => 'n',
            'Ç' => 'C', 'ç' => 'c',
        ]);

        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $mapped);
            if (is_string($ascii) && $ascii !== '') {
                $mapped = $ascii;
            }
        }

        return $mapped;
    }

    /**
     * @param array<string, mixed> $catalogMaps
     * @return array<string, mixed>
     */
    private function parseRowsFromText(string $text, array $catalogMaps): array
    {
        $entries = [];
        $errors = [];
        $activitiesByNorm = is_array($catalogMaps['activities_by_norm'] ?? null)
            ? $catalogMaps['activities_by_norm']
            : [];
        $materialsByActivity = is_array($catalogMaps['materials_by_activity'] ?? null)
            ? $catalogMaps['materials_by_activity']
            : [];
        $activityUnits = is_array($catalogMaps['activity_units'] ?? null) ? $catalogMaps['activity_units'] : [];
        $materialUnitsByActivity = is_array($catalogMaps['material_units'] ?? null)
            ? $catalogMaps['material_units']
            : [];

        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        foreach ($lines as $lineIndex => $lineRaw) {
            $line = trim((string) $lineRaw);
            if ($line === '') {
                continue;
            }

            $activityInput = '';
            $materialsInput = '';
            $quantityInput = '';
            $noteInput = '';

            $legacyParts = explode(';', $line, 5);
            if (count($legacyParts) >= 5) {
                $activityInput = trim((string) ($legacyParts[1] ?? ''));
                if ($activityInput === '') {
                    $activityInput = trim((string) ($legacyParts[0] ?? ''));
                }
                $materialsInput = trim((string) ($legacyParts[2] ?? ''));
                $quantityInput = trim((string) ($legacyParts[3] ?? ''));
                $noteInput = trim((string) ($legacyParts[4] ?? ''));
            } else {
                $parts = explode(';', $line, 4);
                while (count($parts) < 4) {
                    $parts[] = '';
                }
                $activityInput = trim((string) ($parts[0] ?? ''));
                $materialsInput = trim((string) ($parts[1] ?? ''));
                $quantityInput = trim((string) ($parts[2] ?? ''));
                $noteInput = trim((string) ($parts[3] ?? ''));
            }
            $rowNumber = $lineIndex + 1;

            if ($activityInput === '' || $quantityInput === '') {
                $errors[] = 'Linea ' . $rowNumber . ': falta actividad o cantidad.';
                continue;
            }

            $activityNames = [];
            foreach ($this->splitCsv($activityInput) as $activityCandidate) {
                $activityNorm = $this->normalizeLookupKey($activityCandidate);
                $activityName = (string) ($activitiesByNorm[$activityNorm] ?? '');
                if ($activityName === '') {
                    $errors[] = 'Linea ' . $rowNumber . ': actividad no existe en catalogo (' . $activityCandidate . ').';
                    continue 2;
                }
                $activityNames[] = $activityName;
            }
            $activityNames = array_values(array_unique($activityNames));
            if ($activityNames === []) {
                $errors[] = 'Linea ' . $rowNumber . ': no hay actividades validas.';
                continue;
            }

            $quantityNormalized = str_replace(',', '.', $quantityInput);
            if (!is_numeric($quantityNormalized) || (float) $quantityNormalized <= 0) {
                $errors[] = 'Linea ' . $rowNumber . ': cantidad invalida (debe ser > 0).';
                continue;
            }
            $quantity = number_format((float) $quantityNormalized, 2, '.', '');

            foreach ($activityNames as $activityName) {
                $activityMaterialsMap = is_array($materialsByActivity[$activityName] ?? null)
                    ? $materialsByActivity[$activityName]
                    : [];

                $materialNames = [];
                foreach ($this->splitCsv($materialsInput) as $materialCandidate) {
                    $materialNorm = $this->normalizeLookupKey($materialCandidate);
                    $materialName = (string) ($activityMaterialsMap[$materialNorm] ?? '');
                    if ($materialName === '') {
                        $errors[] = 'Linea ' . $rowNumber . ': material no asociado a actividad (' . $materialCandidate . ').';
                        continue 2;
                    }
                    $materialNames[] = $materialName;
                }
                $materialNames = array_values(array_unique($materialNames));

                $materialUnits = is_array($materialUnitsByActivity[$activityName] ?? null)
                    ? $materialUnitsByActivity[$activityName]
                    : [];
                $materialsPayload = [];
                foreach ($materialNames as $materialName) {
                    $materialUnit = trim((string) ($materialUnits[$materialName] ?? ''));
                    $materialsPayload[] = [
                        'material_name' => $materialName,
                        'quantity' => '1',
                        'unit_label' => $materialUnit,
                    ];
                }

                $activityUnit = trim((string) ($activityUnits[$activityName] ?? ''));
                $entries[] = [
                    'group_name' => $activityName,
                    'activity_name' => $activityName,
                    'quantity' => $quantity,
                    'unit_label' => $activityUnit,
                    'notes' => $noteInput !== '' ? substr($noteInput, 0, 255) : null,
                    'materials' => $materialsPayload,
                ];
            }
        }

        return [
            'entries' => $entries,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function splitCsv(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }

        $parts = explode(',', $value);
        $result = [];
        foreach ($parts as $part) {
            $clean = trim((string) $part);
            if ($clean !== '') {
                $result[] = $clean;
            }
        }

        return array_values(array_unique($result));
    }

    private function extractFirstInteger(string $value): int
    {
        if (preg_match('/\d+/', $value, $matches) !== 1) {
            return 0;
        }

        return (int) ($matches[0] ?? 0);
    }

    private function normalizeWorkDate(string $value): ?string
    {
        $raw = strtolower(trim($value));
        if ($raw === '') {
            return null;
        }

        if (in_array($raw, ['hoy', 'today'], true)) {
            return date('Y-m-d');
        }

        if (in_array($raw, ['ayer', 'yesterday'], true)) {
            return date('Y-m-d', strtotime('-1 day'));
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $raw);
        if (!$date || $date->format('Y-m-d') !== $raw) {
            return null;
        }

        return $raw;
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

    private function sanitizePositiveDecimal(mixed $value, float $max, int $scale): ?string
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
        if ($number <= 0) {
            return null;
        }
        if ($number > $max) {
            $number = $max;
        }

        return number_format($number, $scale, '.', '');
    }

    /**
     * @param array<int, array<string, mixed>> $projects
     */
    private function renderProjectSelectionText(array $projects, bool $forSelection): string
    {
        $lines = [];
        if ($forSelection) {
            $lines[] = 'Selecciona proyecto para la bitacora.';
            $lines[] = 'Responde solo con el ID del proyecto:';
            $lines[] = '';
        } else {
            $lines[] = 'Proyectos disponibles:';
            $lines[] = '';
        }

        $visibleRows = array_slice($projects, 0, 60);
        foreach ($visibleRows as $project) {
            if (!is_array($project)) {
                continue;
            }
            $projectId = (int) ($project['id'] ?? 0);
            if ($projectId <= 0) {
                continue;
            }
            $lines[] = $projectId . ' - ' . $this->projectLabel($project);
        }

        if (count($projects) > count($visibleRows)) {
            $lines[] = '';
            $lines[] = 'Se muestran los primeros ' . count($visibleRows) . ' proyectos.';
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $project
     */
    private function projectLabel(array $project): string
    {
        $projectId = (int) ($project['id'] ?? 0);
        $projectOwnId = trim((string) ($project['id_propio'] ?? ''));
        $projectName = trim((string) ($project['project_name'] ?? ''));
        $projectCode = trim((string) ($project['project_code'] ?? ''));

        $label = $projectName !== '' ? $projectName : ('Proyecto ' . $projectId);
        if ($projectOwnId !== '') {
            return 'ID_Propio ' . $projectOwnId . ' - ' . $label;
        }

        if ($projectCode !== '') {
            return $projectCode . ' - ' . $label;
        }

        return $label;
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionByChatId(int $chatId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT telegram_chat_id, telegram_user_id, session_state, payload
             FROM construction_telegram_sessions
             WHERE telegram_chat_id = :telegram_chat_id
             LIMIT 1'
        );
        $statement->execute(['telegram_chat_id' => $chatId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return [
                'state' => self::STATE_IDLE,
                'payload' => [],
            ];
        }

        $payloadRaw = $row['payload'] ?? null;
        $payload = [];
        if (is_string($payloadRaw)) {
            $decoded = json_decode($payloadRaw, true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        } elseif (is_array($payloadRaw)) {
            $payload = $payloadRaw;
        }

        return [
            'state' => trim((string) ($row['session_state'] ?? self::STATE_IDLE)),
            'payload' => $payload,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function saveSession(int $chatId, int $telegramUserId, string $state, array $payload): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO construction_telegram_sessions
                (telegram_chat_id, telegram_user_id, session_state, payload)
             VALUES
                (:telegram_chat_id, :telegram_user_id, :session_state, :payload)
             ON DUPLICATE KEY UPDATE
                telegram_user_id = VALUES(telegram_user_id),
                session_state = VALUES(session_state),
                payload = VALUES(payload),
                updated_at = CURRENT_TIMESTAMP'
        );

        $statement->execute([
            'telegram_chat_id' => $chatId,
            'telegram_user_id' => $telegramUserId,
            'session_state' => substr($state, 0, 50),
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private function clearSession(int $chatId): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM construction_telegram_sessions WHERE telegram_chat_id = :telegram_chat_id'
        );
        $statement->execute(['telegram_chat_id' => $chatId]);
    }

    private function linkCode(): string
    {
        return trim((string) ($this->telegramConfig['link_code'] ?? ''));
    }

    private function miniAppUrl(): string
    {
        $configured = trim((string) ($this->telegramConfig['construction_mini_app_url'] ?? ''));
        if ($configured !== '') {
            return $configured;
        }

        $fallback = 'https://mapsig.cl/aplicaciones/construction-miniapp.php';
        return $fallback;
    }

    /**
     * @param array<string, mixed>|null $replyMarkup
     */
    private function sendMessage(int $chatId, string $text, ?array $replyMarkup = null): void
    {
        $chunks = $this->splitMessage($text);
        $total = count($chunks);
        foreach ($chunks as $index => $chunk) {
            $params = [
                'chat_id' => $chatId,
                'text' => $chunk,
                'disable_web_page_preview' => '1',
            ];

            if ($replyMarkup !== null && $index === $total - 1) {
                $params['reply_markup'] = $replyMarkup;
            }

            $this->telegramRequest('sendMessage', $params);
        }
    }

    private function answerCallback(string $callbackQueryId, string $text): void
    {
        if ($callbackQueryId === '') {
            return;
        }

        $this->telegramRequest('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => substr($text, 0, 200),
            'show_alert' => '0',
        ]);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    private function telegramRequest(string $method, array $params): ?array
    {
        $token = trim((string) ($this->telegramConfig['bot_token'] ?? ''));
        if ($token === '') {
            return null;
        }

        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $params[$key] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        $baseUrl = trim((string) ($this->telegramConfig['api_base_url'] ?? 'https://api.telegram.org'));
        if ($baseUrl === '') {
            $baseUrl = 'https://api.telegram.org';
        }

        $url = rtrim($baseUrl, '/') . '/bot' . rawurlencode($token) . '/' . $method;
        $body = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n" .
                    "Accept: application/json\r\n" .
                    "User-Agent: mapsig-construction-telegram-bot/1.0\r\n",
                'content' => $body,
                'timeout' => 12,
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        if (!is_string($response) || trim($response) === '') {
            error_log('ConstructionTelegramBotService telegramRequest empty response (' . $method . ')');
            return null;
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            error_log('ConstructionTelegramBotService telegramRequest invalid JSON (' . $method . ')');
            return null;
        }

        if (empty($decoded['ok'])) {
            $description = trim((string) ($decoded['description'] ?? 'sin detalle'));
            error_log('ConstructionTelegramBotService telegramRequest API error (' . $method . '): ' . $description);
        }

        return $decoded;
    }

    /**
     * @return array<int, string>
     */
    private function splitMessage(string $text, int $limit = 3800): array
    {
        $strlen = static function (string $value): int {
            if (function_exists('mb_strlen')) {
                return mb_strlen($value, 'UTF-8');
            }

            return strlen($value);
        };
        $substr = static function (string $value, int $offset, int $length): string {
            if (function_exists('mb_substr')) {
                return mb_substr($value, $offset, $length, 'UTF-8');
            }

            return substr($value, $offset, $length);
        };

        $value = trim($text);
        if ($value === '') {
            return ['(sin contenido)'];
        }

        if ($strlen($value) <= $limit) {
            return [$value];
        }

        $chunks = [];
        $current = '';
        $lines = preg_split('/\r\n|\r|\n/', $value) ?: [$value];
        foreach ($lines as $line) {
            $lineValue = (string) $line;
            $candidate = $current === '' ? $lineValue : ($current . "\n" . $lineValue);
            if ($strlen($candidate) <= $limit) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $chunks[] = $current;
                $current = '';
            }

            if ($strlen($lineValue) <= $limit) {
                $current = $lineValue;
                continue;
            }

            $offset = 0;
            $lineLength = $strlen($lineValue);
            while ($offset < $lineLength) {
                $chunks[] = $substr($lineValue, $offset, $limit);
                $offset += $limit;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks === [] ? [$substr($value, 0, $limit)] : $chunks;
    }
}
