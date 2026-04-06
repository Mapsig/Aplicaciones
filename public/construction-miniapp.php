<?php
declare(strict_types=1);

use App\ConstructionDailyRepository;
use App\Database;
use App\PermissionRepository;

/**
 * @param array<int, string> $candidates
 */
function mini_first_existing_path(array $candidates): string
{
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }

    throw new RuntimeException('No se encontraron archivos base de la aplicacion.');
}

/**
 * @return array<string, mixed>
 */
function mini_load_config(): array
{
    $configPath = mini_first_existing_path([
        __DIR__ . '/../config/config.php',
        __DIR__ . '/config/config.php',
    ]);

    $config = require $configPath;
    if (!is_array($config)) {
        throw new RuntimeException('No se pudo cargar configuracion.');
    }

    return $config;
}

/**
 * @param array<string, mixed> $payload
 */
function mini_json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * @param array<string, mixed> $policy
 */
function mini_policy_can(array $policy, string $scopeKey, string $ability = 'view'): bool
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

function mini_project_label(array $project): string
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
 * @return array{ok:bool,error?:string,telegram_user_id?:int,user?:array<string,mixed>}
 */
function mini_validate_init_data(string $initData, string $botToken): array
{
    $raw = trim($initData);
    if ($raw === '') {
        return ['ok' => false, 'error' => 'init_data ausente. Abre esta mini app desde Telegram.'];
    }
    if ($botToken === '') {
        return ['ok' => false, 'error' => 'Token del bot no configurado en servidor.'];
    }

    $params = [];
    parse_str($raw, $params);
    if (!is_array($params) || $params === []) {
        return ['ok' => false, 'error' => 'init_data invalido.'];
    }

    $receivedHash = trim((string) ($params['hash'] ?? ''));
    if ($receivedHash === '') {
        return ['ok' => false, 'error' => 'Hash de validacion ausente.'];
    }

    unset($params['hash']);
    ksort($params, SORT_STRING);

    $pairs = [];
    foreach ($params as $key => $value) {
        if (!is_string($key) || $key === '') {
            continue;
        }

        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $pairs[] = $key . '=' . (string) $value;
    }
    $dataCheckString = implode("\n", $pairs);

    $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
    $calculatedHash = hash_hmac('sha256', $dataCheckString, $secretKey);
    if (!hash_equals($calculatedHash, $receivedHash)) {
        return ['ok' => false, 'error' => 'No se pudo validar la sesion Telegram.'];
    }

    $authDate = (int) ($params['auth_date'] ?? 0);
    if ($authDate <= 0 || abs(time() - $authDate) > 172800) {
        return ['ok' => false, 'error' => 'Sesion Telegram expirada. Cierra y vuelve a abrir la mini app.'];
    }

    $userRaw = (string) ($params['user'] ?? '');
    $user = json_decode($userRaw, true);
    if (!is_array($user)) {
        return ['ok' => false, 'error' => 'No se encontro usuario Telegram en init_data.'];
    }

    $telegramUserId = (int) ($user['id'] ?? 0);
    if ($telegramUserId <= 0) {
        return ['ok' => false, 'error' => 'ID Telegram invalido.'];
    }

    return [
        'ok' => true,
        'telegram_user_id' => $telegramUserId,
        'user' => $user,
    ];
}

/**
 * @return array{user:array<string,mixed>,context:array<string,mixed>}|null
 */
function mini_resolve_linked_user_context(
    PDO $pdo,
    ConstructionDailyRepository $constructionRepository,
    PermissionRepository $permissionRepository,
    int $telegramUserId
): ?array {
    $statement = $pdo->prepare(
        'SELECT tu.telegram_user_id,
                tu.linked_user_id,
                u.id AS user_id,
                u.name,
                u.email,
                u.is_admin,
                u.is_super_user,
                u.is_active
         FROM construction_telegram_users tu
         LEFT JOIN users u ON u.id = tu.linked_user_id
         WHERE tu.telegram_user_id = :telegram_user_id
         LIMIT 1'
    );
    $statement->execute(['telegram_user_id' => $telegramUserId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);

    if (!is_array($row)) {
        return null;
    }

    $linkedUserId = (int) ($row['user_id'] ?? 0);
    if ($linkedUserId <= 0 || (int) ($row['is_active'] ?? 0) !== 1) {
        return null;
    }

    $linkedUser = [
        'id' => $linkedUserId,
        'name' => trim((string) ($row['name'] ?? '')),
        'email' => trim((string) ($row['email'] ?? '')),
        'is_admin' => (int) ($row['is_admin'] ?? 0) === 1 ? 1 : 0,
        'is_super_user' => (int) ($row['is_super_user'] ?? 0) === 1 ? 1 : 0,
    ];

    $isAdmin = $linkedUser['is_admin'] === 1;
    $isSuperUser = $linkedUser['is_super_user'] === 1;
    $hasFullAccess = $isAdmin || $isSuperUser;

    $policy = $permissionRepository->policyForUserModule(
        $linkedUserId,
        $hasFullAccess,
        'construccion-diaria'
    );

    $canViewDaily = mini_policy_can($policy, 'daily_log', 'view');
    $canEditDaily = mini_policy_can($policy, 'daily_log', 'edit');
    $canViewAssignments = mini_policy_can($policy, 'assignments', 'view');
    $canEditAssignments = mini_policy_can($policy, 'assignments', 'edit');

    $projects = $constructionRepository->zenerProjects();
    $restrictProjects = !$hasFullAccess && !$canViewAssignments && !$canEditAssignments;

    if ($restrictProjects) {
        $assignedIds = $constructionRepository->assignedProjectIdsForTechnician($linkedUserId);
        if ($assignedIds === []) {
            $projects = [];
        } else {
            $allowed = array_fill_keys($assignedIds, true);
            $projects = array_values(array_filter(
                $projects,
                static function ($project) use ($allowed): bool {
                    if (!is_array($project)) {
                        return false;
                    }
                    $projectId = (int) ($project['id'] ?? 0);
                    return $projectId > 0 && isset($allowed[$projectId]);
                }
            ));
        }
    }

    $projectsById = [];
    $normalizedProjects = [];
    foreach ($projects as $project) {
        if (!is_array($project)) {
            continue;
        }

        $projectId = (int) ($project['id'] ?? 0);
        if ($projectId <= 0) {
            continue;
        }

        $project['label'] = mini_project_label($project);
        $projectsById[$projectId] = $project;
        $normalizedProjects[] = [
            'id' => $projectId,
            'id_propio' => trim((string) ($project['id_propio'] ?? '')),
            'project_code' => trim((string) ($project['project_code'] ?? '')),
            'project_name' => trim((string) ($project['project_name'] ?? '')),
            'label' => (string) $project['label'],
        ];
    }

    usort(
        $normalizedProjects,
        static fn(array $a, array $b): int => strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''))
    );

    $zenerCatalog = $constructionRepository->zenerStageActivityMaterialCatalog(true);
    $activitiesRaw = is_array($zenerCatalog['activities'] ?? null) ? $zenerCatalog['activities'] : [];
    $activityUnitsRaw = is_array($zenerCatalog['activity_units'] ?? null) ? $zenerCatalog['activity_units'] : [];
    $materialsRaw = is_array($zenerCatalog['materials_by_activity'] ?? null)
        ? $zenerCatalog['materials_by_activity']
        : [];

    $activitySet = [];
    $activityUnitByName = [];
    foreach ($activitiesRaw as $activityItem) {
        $activityName = trim((string) $activityItem);
        if ($activityName === '') {
            continue;
        }
        $activitySet[$activityName] = true;
        $activityUnitByName[$activityName] = trim((string) ($activityUnitsRaw[$activityName] ?? ''));
    }

    $materialByActivitySet = [];
    $materialUnitByActivity = [];
    $materialsByActivity = [];
    foreach ($materialsRaw as $activityNameRaw => $materialRows) {
        $activityName = trim((string) $activityNameRaw);
        if ($activityName === '' || !is_array($materialRows)) {
            continue;
        }

        if (!isset($activitySet[$activityName])) {
            $activitySet[$activityName] = true;
            $activityUnitByName[$activityName] = trim((string) ($activityUnitsRaw[$activityName] ?? ''));
        }

        if (!isset($materialByActivitySet[$activityName])) {
            $materialByActivitySet[$activityName] = [];
            $materialUnitByActivity[$activityName] = [];
            $materialsByActivity[$activityName] = [];
        }

        foreach ($materialRows as $materialRow) {
            if (!is_array($materialRow)) {
                continue;
            }

            $materialValue = trim((string) ($materialRow['material_code'] ?? $materialRow['material_name'] ?? ''));
            if ($materialValue === '') {
                continue;
            }

            $materialLabel = trim((string) ($materialRow['material_label'] ?? $materialValue));
            $materialUnit = trim((string) ($materialRow['unit_label'] ?? ''));

            $materialByActivitySet[$activityName][$materialValue] = true;
            if ($materialUnit !== '') {
                $materialUnitByActivity[$activityName][$materialValue] = $materialUnit;
            }

            $materialsByActivity[$activityName][$materialValue] = [
                'value' => $materialValue,
                'label' => $materialLabel !== '' ? $materialLabel : $materialValue,
            ];
        }
    }

    $activities = array_keys($activitySet);
    sort($activities);

    foreach ($activities as $activityName) {
        if (!isset($materialByActivitySet[$activityName])) {
            $materialByActivitySet[$activityName] = [];
        }
        if (!isset($materialUnitByActivity[$activityName])) {
            $materialUnitByActivity[$activityName] = [];
        }

        $items = array_values(is_array($materialsByActivity[$activityName] ?? null) ? $materialsByActivity[$activityName] : []);
        usort($items, static function (array $left, array $right): int {
            $leftLabel = trim((string) ($left['label'] ?? ''));
            $rightLabel = trim((string) ($right['label'] ?? ''));
            $labelCompare = strcmp($leftLabel, $rightLabel);
            if ($labelCompare !== 0) {
                return $labelCompare;
            }

            return strcmp((string) ($left['value'] ?? ''), (string) ($right['value'] ?? ''));
        });
        $materialsByActivity[$activityName] = $items;
    }

    return [
        'user' => $linkedUser,
        'context' => [
            'module_access' => !empty($policy['module_access']),
            'can_view_daily' => $canViewDaily,
            'can_edit_daily' => $canEditDaily,
            'restrict_projects' => $restrictProjects,
            'projects' => $normalizedProjects,
            'projects_by_id' => $projectsById,
            'activities' => $activities,
            'activity_set' => $activitySet,
            'activity_unit_by_name' => $activityUnitByName,
            'material_by_activity_set' => $materialByActivitySet,
            'material_unit_by_activity' => $materialUnitByActivity,
            'materials_by_activity' => $materialsByActivity,
        ],
    ];
}

/**
 * @param array<int, mixed> $rawValues
 * @return array<int, string>
 */
function mini_clean_multi_list(array $rawValues): array
{
    $clean = [];
    foreach ($rawValues as $raw) {
        $value = trim((string) $raw);
        if ($value !== '') {
            $clean[$value] = true;
        }
    }

    $result = array_keys($clean);
    sort($result);
    return array_values($result);
}

function mini_sanitize_coordinate(mixed $value, float $min, float $max): ?string
{
    if ($value === null) {
        return null;
    }

    $normalized = str_replace(',', '.', trim((string) $value));
    if ($normalized === '' || !is_numeric($normalized)) {
        return null;
    }

    $number = (float) $normalized;
    if ($number < $min || $number > $max) {
        return null;
    }

    return number_format($number, 7, '.', '');
}

function mini_sanitize_positive_decimal(mixed $value, float $max, int $scale): ?string
{
    if ($value === null) {
        return null;
    }

    $normalized = str_replace(',', '.', trim((string) $value));
    if ($normalized === '' || !is_numeric($normalized)) {
        return null;
    }

    $number = (float) $normalized;
    if ($number <= 0) {
        return null;
    }

    if ($number > $max) {
        $number = $max;
    }

    return number_format($number, $scale, '.', '');
}

/**
 * @param array<string, mixed> $payload
 * @param array<string, mixed> $context
 * @param array<string, mixed> $linkedUser
 * @return array{errors:array<int,string>,report:array<string,mixed>,activities:array<int,array<string,mixed>>,geo_meta:array<string,mixed>}
 */
function mini_build_report_payload(array $payload, array $context, array $linkedUser): array
{
    $errors = [];

    if (empty($context['can_edit_daily'])) {
        $errors[] = 'Tu usuario no tiene permisos de edicion para la carga diaria.';
    }

    $projectsById = is_array($context['projects_by_id'] ?? null) ? $context['projects_by_id'] : [];
    if ($projectsById === []) {
        $errors[] = !empty($context['restrict_projects'])
            ? 'No tienes proyectos asignados por supervisor.'
            : 'No hay proyectos disponibles para este modulo.';
    }

    $projectId = (int) ($payload['project_id'] ?? 0);
    $projectMeta = $projectsById[$projectId] ?? null;
    if ($projectId <= 0 || !is_array($projectMeta)) {
        $errors[] = 'Debes seleccionar un proyecto valido.';
    }

    $workDate = trim((string) ($payload['work_date'] ?? ''));
    $workDateObj = \DateTimeImmutable::createFromFormat('Y-m-d', $workDate);
    if (!$workDateObj || $workDateObj->format('Y-m-d') !== $workDate) {
        $errors[] = 'La fecha de trabajo no es valida.';
    }

    $tasksText = trim((string) ($payload['tasks_text'] ?? ''));
    if ($tasksText === '') {
        $errors[] = 'Debes ingresar observaciones del dia.';
    }

    $geoPayload = is_array($payload['geo'] ?? null) ? $payload['geo'] : [];
    $geoLat = mini_sanitize_coordinate($geoPayload['lat'] ?? null, -90.0, 90.0);
    $geoLng = mini_sanitize_coordinate($geoPayload['lng'] ?? null, -180.0, 180.0);
    $geoAccuracy = mini_sanitize_positive_decimal($geoPayload['accuracy'] ?? null, 99999.0, 2);
    $geoSourceRaw = trim((string) ($geoPayload['source'] ?? ''));
    $geoSource = $geoSourceRaw !== '' ? substr($geoSourceRaw, 0, 40) : 'telegram_miniapp_gps';
    if ($geoLat === null || $geoLng === null) {
        $errors[] = 'Debes capturar ubicacion georreferenciada antes de guardar.';
    }

    $rows = is_array($payload['rows'] ?? null) ? $payload['rows'] : [];
    if ($rows === []) {
        $errors[] = 'Debes agregar al menos una fila de actividad.';
    }

    $activitySet = is_array($context['activity_set'] ?? null) ? $context['activity_set'] : [];
    $materialByActivitySet = is_array($context['material_by_activity_set'] ?? null)
        ? $context['material_by_activity_set']
        : [];
    $activityUnitByName = is_array($context['activity_unit_by_name'] ?? null) ? $context['activity_unit_by_name'] : [];
    $materialUnitByActivity = is_array($context['material_unit_by_activity'] ?? null)
        ? $context['material_unit_by_activity']
        : [];

    $activitiesPayload = [];

    foreach ($rows as $rowIndex => $rawRow) {
        if (!is_array($rawRow)) {
            continue;
        }

        $rowNumber = (int) $rowIndex + 1;
        $activityNames = mini_clean_multi_list(is_array($rawRow['activity_names'] ?? null) ? $rawRow['activity_names'] : []);
        $materialNames = mini_clean_multi_list(is_array($rawRow['material_names'] ?? null) ? $rawRow['material_names'] : []);
        $quantityRaw = trim((string) ($rawRow['quantity'] ?? ''));
        $rowNotes = trim((string) ($rawRow['notes'] ?? ''));

        if ($activityNames === [] && $materialNames === [] && $quantityRaw === '' && $rowNotes === '') {
            continue;
        }

        if ($activityNames === []) {
            $errors[] = 'Fila ' . $rowNumber . ': debes seleccionar al menos una actividad.';
            continue;
        }

        $quantityNormalized = str_replace(',', '.', $quantityRaw);
        if (!is_numeric($quantityNormalized) || (float) $quantityNormalized <= 0) {
            $errors[] = 'Fila ' . $rowNumber . ': cantidad invalida (debe ser mayor a 0).';
            continue;
        }

        $rowHasError = false;
        foreach ($activityNames as $activityName) {
            if (!isset($activitySet[$activityName])) {
                $errors[] = 'Fila ' . $rowNumber . ': actividad no existe en catalogo.';
                $rowHasError = true;
                break;
            }

            $allowedMaterials = is_array($materialByActivitySet[$activityName] ?? null)
                ? $materialByActivitySet[$activityName]
                : [];
            $materialUnits = is_array($materialUnitByActivity[$activityName] ?? null)
                ? $materialUnitByActivity[$activityName]
                : [];
            $materialsPayload = [];

            foreach ($materialNames as $materialName) {
                if (!isset($allowedMaterials[$materialName])) {
                    $errors[] = 'Fila ' . $rowNumber . ': material no asociado a actividad "' . $activityName . '".';
                    $rowHasError = true;
                    break;
                }
                $materialsPayload[] = [
                    'material_name' => $materialName,
                    'quantity' => '1',
                    'unit_label' => (string) ($materialUnits[$materialName] ?? ''),
                ];
            }
            if ($rowHasError) {
                break;
            }

            $activitiesPayload[] = [
                'group_name' => $activityName,
                'activity_name' => $activityName,
                'quantity' => $quantityNormalized,
                'unit_label' => (string) ($activityUnitByName[$activityName] ?? ''),
                'notes' => $rowNotes,
                'materials' => $materialsPayload,
            ];
        }
        if ($rowHasError) {
            continue;
        }
    }

    if ($activitiesPayload === []) {
        $errors[] = 'Debes ingresar al menos una actividad valida con cantidad.';
    }

    $report = [
        'project_id' => $projectId,
        'project_code' => is_array($projectMeta) ? (string) ($projectMeta['project_code'] ?? '') : '',
        'project_name' => is_array($projectMeta) ? (string) ($projectMeta['project_name'] ?? '') : '',
        'section_name' => 'General',
        'work_date' => $workDate,
        'tasks_text' => $tasksText,
        'technician_user_id' => (int) ($linkedUser['id'] ?? 0),
        'technician_name' => trim((string) ($linkedUser['name'] ?? 'Tecnico')),
    ];

    return [
        'errors' => $errors,
        'report' => $report,
        'activities' => $activitiesPayload,
        'geo_meta' => [
            'lat' => $geoLat,
            'lng' => $geoLng,
            'accuracy' => $geoAccuracy,
            'source' => $geoSource,
        ],
    ];
}

try {
    $autoloadPath = mini_first_existing_path([
        __DIR__ . '/../src/autoload.php',
        __DIR__ . '/src/autoload.php',
    ]);
    require_once $autoloadPath;

    $config = mini_load_config();
    $dbConfig = is_array($config['db'] ?? null) ? $config['db'] : [];
    $telegramConfig = is_array($config['telegram'] ?? null) ? $config['telegram'] : [];

    $database = new Database($dbConfig);
    $pdo = $database->pdo();

    $constructionRepository = new ConstructionDailyRepository($pdo);
    $permissionRepository = new PermissionRepository($pdo);
    $constructionRepository->ensureSchema();
    $permissionRepository->ensureSchema();
} catch (Throwable $exception) {
    mini_json_response([
        'ok' => false,
        'error' => 'No se pudo iniciar mini app: ' . $exception->getMessage(),
    ], 500);
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'POST') {
    $rawBody = file_get_contents('php://input');
    $decoded = json_decode((string) $rawBody, true);
    if (!is_array($decoded)) {
        mini_json_response([
            'ok' => false,
            'error' => 'Payload JSON invalido.',
        ], 400);
    }

    $action = trim((string) ($decoded['action'] ?? ''));
    if ($action === '') {
        mini_json_response([
            'ok' => false,
            'error' => 'Accion requerida.',
        ], 400);
    }

    $initData = trim((string) ($decoded['init_data'] ?? ''));
    $botToken = trim((string) ($telegramConfig['bot_token'] ?? ''));
    $validation = mini_validate_init_data($initData, $botToken);
    if (empty($validation['ok'])) {
        mini_json_response([
            'ok' => false,
            'error' => (string) ($validation['error'] ?? 'No autorizado.'),
        ], 401);
    }

    $telegramUserId = (int) ($validation['telegram_user_id'] ?? 0);
    $resolved = mini_resolve_linked_user_context(
        $pdo,
        $constructionRepository,
        $permissionRepository,
        $telegramUserId
    );

    if ($resolved === null) {
        mini_json_response([
            'ok' => false,
            'error' => 'Tu cuenta Telegram no esta vinculada a un usuario activo. Usa /vincular en el bot.',
        ], 403);
    }

    $linkedUser = $resolved['user'];
    $context = $resolved['context'];

    if ($action === 'init') {
        mini_json_response([
            'ok' => true,
            'data' => [
                'user' => [
                    'id' => (int) ($linkedUser['id'] ?? 0),
                    'name' => (string) ($linkedUser['name'] ?? ''),
                    'email' => (string) ($linkedUser['email'] ?? ''),
                ],
                'permissions' => [
                    'module_access' => !empty($context['module_access']),
                    'can_edit_daily' => !empty($context['can_edit_daily']),
                    'restrict_projects' => !empty($context['restrict_projects']),
                ],
                'projects' => array_values(is_array($context['projects'] ?? null) ? $context['projects'] : []),
                'catalog' => [
                    'activities' => array_values(is_array($context['activities'] ?? null) ? $context['activities'] : []),
                    'materials_by_activity' => is_array($context['materials_by_activity'] ?? null) ? $context['materials_by_activity'] : [],
                ],
                'defaults' => [
                    'work_date' => date('Y-m-d'),
                ],
                'requirements' => [
                    'location_required' => true,
                ],
            ],
        ]);
    }

    if ($action === 'save') {
        if (empty($context['module_access'])) {
            mini_json_response([
                'ok' => false,
                'error' => 'Tu usuario no tiene acceso al modulo Construccion diaria.',
            ], 403);
        }

        $payload = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $reportBuild = mini_build_report_payload($payload, $context, $linkedUser);
        $errors = is_array($reportBuild['errors'] ?? null) ? $reportBuild['errors'] : [];
        if ($errors !== []) {
            mini_json_response([
                'ok' => false,
                'error' => 'Hay errores de validacion.',
                'errors' => array_values($errors),
            ], 422);
        }

        try {
            $reportId = $constructionRepository->createReport(
                is_array($reportBuild['report'] ?? null) ? $reportBuild['report'] : [],
                [],
                is_array($reportBuild['activities'] ?? null) ? $reportBuild['activities'] : [],
                is_array($reportBuild['geo_meta'] ?? null) ? $reportBuild['geo_meta'] : []
            );

            mini_json_response([
                'ok' => true,
                'data' => [
                    'report_id' => $reportId,
                    'message' => 'Bitacora guardada correctamente en MySQL.',
                ],
            ]);
        } catch (Throwable $exception) {
            mini_json_response([
                'ok' => false,
                'error' => 'No se pudo guardar: ' . $exception->getMessage(),
            ], 500);
        }
    }

    mini_json_response([
        'ok' => false,
        'error' => 'Accion no soportada.',
    ], 400);
}

header('Content-Type: text/html; charset=UTF-8');
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Mini App Construccion</title>
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <style>
        :root {
            --bg: #f2f5f9;
            --card: #ffffff;
            --line: #cdd8e6;
            --text: #102a4d;
            --muted: #5c6f89;
            --primary: #0057b8;
            --primary-soft: #e6f0ff;
            --ok: #0f8a4a;
            --error: #bb1f32;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            background: radial-gradient(circle at top left, #eef4ff 0%, #f2f5f9 42%, #e9eef5 100%);
            color: var(--text);
            font-family: "Segoe UI", "Helvetica Neue", Arial, sans-serif;
        }
        .wrap {
            max-width: 780px;
            margin: 0 auto;
            padding: 16px 12px 24px;
        }
        .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 14px;
            margin-bottom: 12px;
            box-shadow: 0 6px 18px rgba(19, 47, 84, 0.08);
        }
        h1 {
            margin: 0;
            font-size: 22px;
            line-height: 1.2;
        }
        .sub {
            margin-top: 6px;
            color: var(--muted);
            font-size: 14px;
        }
        .status {
            font-size: 14px;
            margin-top: 6px;
        }
        .status.ok {
            color: var(--ok);
        }
        .status.error {
            color: var(--error);
        }
        .grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
        }
        label {
            display: block;
            margin-bottom: 6px;
            font-weight: 700;
            font-size: 13px;
            color: #1f3d63;
        }
        input,
        select,
        textarea {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 15px;
            color: var(--text);
            background: #fff;
        }
        textarea {
            min-height: 96px;
            resize: vertical;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            border: 1px solid transparent;
            padding: 10px 12px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            min-height: 42px;
        }
        .btn:disabled {
            opacity: .65;
            cursor: not-allowed;
        }
        .btn-primary {
            background: var(--primary);
            color: #fff;
        }
        .btn-light {
            background: #fff;
            border-color: var(--line);
            color: var(--text);
        }
        .inline {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .rows {
            display: grid;
            gap: 12px;
        }
        .row-card {
            border: 1px solid var(--line);
            border-radius: 14px;
            padding: 12px;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbff 100%);
        }
        .row-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        .row-head strong {
            font-size: 14px;
        }
        .chip-grid {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .chip {
            border: 1px solid #9db4d4;
            background: #f6faff;
            color: #0f335d;
            border-radius: 999px;
            padding: 7px 10px;
            font-size: 12px;
            cursor: pointer;
        }
        .chip.selected {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }
        .chip-empty {
            font-size: 12px;
            color: var(--muted);
            padding: 4px 0;
        }
        .error-list {
            margin: 0;
            padding-left: 18px;
            color: var(--error);
            font-size: 13px;
        }
        .hidden {
            display: none !important;
        }
        @media (min-width: 700px) {
            .grid.two {
                grid-template-columns: 1fr 1fr;
            }
        }
    </style>
</head>
<body>
<div class="wrap">
    <section class="card">
        <h1>Construccion diaria</h1>
        <div class="sub">Mini App Telegram para carga rapida con botones de seleccion.</div>
        <div id="bootStatus" class="status">Conectando con Telegram...</div>
    </section>

    <section id="appCard" class="card hidden">
        <div class="grid two">
            <div>
                <label for="projectSelect">Proyecto</label>
                <select id="projectSelect"></select>
            </div>
            <div>
                <label for="workDateInput">Fecha</label>
                <input id="workDateInput" type="date">
            </div>
        </div>

        <div style="margin-top: 12px;">
            <label>Ubicacion georreferenciada *</label>
            <div class="inline">
                <button id="captureGeoBtn" type="button" class="btn btn-light">Capturar ubicacion</button>
            </div>
            <div id="geoStatus" class="status">Aun no se captura ubicacion.</div>
        </div>

        <div style="margin-top: 12px;">
            <label>Actividades y materiales</label>
            <div id="rowsContainer" class="rows"></div>
            <div class="inline" style="margin-top: 8px;">
                <button id="addRowBtn" type="button" class="btn btn-light">+ Agregar fila</button>
            </div>
        </div>

        <div style="margin-top: 12px;">
            <label for="tasksText">Observaciones finales</label>
            <textarea id="tasksText" placeholder="Resumen del dia, pendientes, riesgos, acuerdos..."></textarea>
        </div>

        <div class="inline" style="margin-top: 12px;">
            <button id="saveBtn" type="button" class="btn btn-primary">Guardar bitacora</button>
        </div>

        <div id="resultStatus" class="status"></div>
        <ul id="errorList" class="error-list hidden"></ul>
    </section>
</div>

<script>
(() => {
    const tg = window.Telegram && window.Telegram.WebApp ? window.Telegram.WebApp : null;
    if (tg) {
        tg.ready();
        tg.expand();
    }

    const state = {
        initData: tg && typeof tg.initData === 'string' ? tg.initData : '',
        context: null,
        rows: [],
        geo: {
            lat: '',
            lng: '',
            accuracy: '',
            source: '',
        },
        loading: false,
    };

    const bootStatus = document.getElementById('bootStatus');
    const appCard = document.getElementById('appCard');
    const projectSelect = document.getElementById('projectSelect');
    const workDateInput = document.getElementById('workDateInput');
    const captureGeoBtn = document.getElementById('captureGeoBtn');
    const geoStatus = document.getElementById('geoStatus');
    const rowsContainer = document.getElementById('rowsContainer');
    const addRowBtn = document.getElementById('addRowBtn');
    const tasksText = document.getElementById('tasksText');
    const saveBtn = document.getElementById('saveBtn');
    const resultStatus = document.getElementById('resultStatus');
    const errorList = document.getElementById('errorList');

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function setBoot(message, tone = 'info') {
        bootStatus.textContent = message;
        bootStatus.className = `status ${tone === 'error' ? 'error' : (tone === 'ok' ? 'ok' : '')}`;
    }

    function setResult(message, tone = 'info') {
        resultStatus.textContent = message;
        resultStatus.className = `status ${tone === 'error' ? 'error' : (tone === 'ok' ? 'ok' : '')}`;
    }

    function setErrors(errors) {
        const items = Array.isArray(errors) ? errors.filter(Boolean) : [];
        if (items.length === 0) {
            errorList.classList.add('hidden');
            errorList.innerHTML = '';
            return;
        }

        errorList.classList.remove('hidden');
        errorList.innerHTML = items.map((msg) => `<li>${escapeHtml(msg)}</li>`).join('');
    }

    function setGeoStatus(message, tone = 'info') {
        if (!geoStatus) {
            return;
        }
        geoStatus.textContent = message;
        geoStatus.className = `status ${tone === 'error' ? 'error' : (tone === 'ok' ? 'ok' : '')}`;
    }

    function hasGeo() {
        return String(state.geo.lat || '').trim() !== '' && String(state.geo.lng || '').trim() !== '';
    }

    function setGeoFromPosition(position, sourceLabel = 'telegram_miniapp_gps') {
        if (!position || !position.coords) {
            setGeoStatus('No se pudo leer ubicacion.', 'error');
            return;
        }

        const lat = Number(position.coords.latitude);
        const lng = Number(position.coords.longitude);
        const accuracy = Number(position.coords.accuracy || 0);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
            setGeoStatus('Coordenadas invalidas, intenta de nuevo.', 'error');
            return;
        }

        state.geo.lat = lat.toFixed(7);
        state.geo.lng = lng.toFixed(7);
        state.geo.accuracy = Number.isFinite(accuracy) && accuracy > 0 ? accuracy.toFixed(2) : '';
        state.geo.source = sourceLabel;

        let message = `Ubicacion capturada: ${state.geo.lat}, ${state.geo.lng}`;
        if (state.geo.accuracy !== '') {
            message += ` (±${state.geo.accuracy} m)`;
        }
        setGeoStatus(message, 'ok');
    }

    function captureGeo() {
        if (!navigator.geolocation) {
            setGeoStatus('Este dispositivo no permite geolocalizacion.', 'error');
            return Promise.resolve(false);
        }

        if (captureGeoBtn) {
            captureGeoBtn.disabled = true;
        }
        setGeoStatus('Capturando ubicacion...', 'info');

        return new Promise((resolve) => {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    setGeoFromPosition(position);
                    if (captureGeoBtn) {
                        captureGeoBtn.disabled = false;
                    }
                    resolve(true);
                },
                (error) => {
                    let message = 'No fue posible capturar ubicacion.';
                    if (error && typeof error.message === 'string' && error.message.trim() !== '') {
                        message = `No fue posible capturar ubicacion: ${error.message}`;
                    }
                    setGeoStatus(message, 'error');
                    if (captureGeoBtn) {
                        captureGeoBtn.disabled = false;
                    }
                    resolve(false);
                },
                {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 0,
                }
            );
        });
    }

    function api(action, data = {}) {
        return fetch(window.location.pathname, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                action,
                init_data: state.initData,
                data,
            }),
        }).then(async (response) => {
            let payload = null;
            try {
                payload = await response.json();
            } catch (_error) {
                payload = null;
            }

            if (!payload || typeof payload !== 'object') {
                throw new Error('Respuesta invalida del servidor.');
            }
            if (!payload.ok) {
                const message = typeof payload.error === 'string' && payload.error !== ''
                    ? payload.error
                    : 'Operacion no completada.';
                const wrapped = new Error(message);
                wrapped.details = payload;
                throw wrapped;
            }

            return payload;
        });
    }

    function createEmptyRow() {
        return {
            activity_names: [],
            material_names: [],
            quantity: '1',
            notes: '',
        };
    }

    function toggleInArray(source, value) {
        const items = Array.isArray(source) ? [...source] : [];
        const index = items.indexOf(value);
        if (index >= 0) {
            items.splice(index, 1);
            return items;
        }
        items.push(value);
        items.sort((a, b) => String(a).localeCompare(String(b), 'es'));
        return items;
    }

    function fillProjects(projects) {
        const list = Array.isArray(projects) ? projects : [];
        projectSelect.innerHTML = '';
        if (list.length === 0) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'Sin proyectos disponibles';
            projectSelect.appendChild(option);
            return;
        }

        const first = document.createElement('option');
        first.value = '';
        first.textContent = 'Selecciona proyecto';
        projectSelect.appendChild(first);

        for (const project of list) {
            const option = document.createElement('option');
            option.value = String(project.id || '');
            option.textContent = project.label || `Proyecto ${project.id || ''}`;
            projectSelect.appendChild(option);
        }

        if (list.length === 1) {
            projectSelect.value = String(list[0].id || '');
        }
    }

    function normalizeChipOptions(items) {
        const safeItems = Array.isArray(items) ? items : [];
        const out = [];
        for (const item of safeItems) {
            if (typeof item === 'string') {
                const value = item.trim();
                if (!value) {
                    continue;
                }
                out.push({ value, label: value });
                continue;
            }
            if (!item || typeof item !== 'object') {
                continue;
            }
            const value = String(item.value || '').trim();
            if (!value) {
                continue;
            }
            const label = String(item.label || value).trim() || value;
            out.push({ value, label });
        }

        out.sort((a, b) => String(a.label).localeCompare(String(b.label), 'es'));
        return out;
    }

    function catalogActivities() {
        return normalizeChipOptions(
            state.context && state.context.catalog && Array.isArray(state.context.catalog.activities)
                ? state.context.catalog.activities
                : []
        );
    }

    function catalogMaterialsByActivity() {
        return state.context && state.context.catalog && state.context.catalog.materials_by_activity
            ? state.context.catalog.materials_by_activity
            : {};
    }

    function materialOptionsForActivities(activityNames) {
        const selectedActivities = Array.isArray(activityNames) ? activityNames : [];
        const byActivity = catalogMaterialsByActivity();
        const merged = new Map();

        for (const activityName of selectedActivities) {
            const options = normalizeChipOptions(byActivity[activityName]);
            for (const option of options) {
                if (!merged.has(option.value)) {
                    merged.set(option.value, option.label);
                }
            }
        }

        const result = Array.from(merged.entries()).map(([value, label]) => ({ value, label }));
        result.sort((a, b) => String(a.label).localeCompare(String(b.label), 'es'));
        return result;
    }

    function keepAllowedMaterials(row) {
        if (!row || typeof row !== 'object') {
            return;
        }
        const allowed = new Set(materialOptionsForActivities(row.activity_names).map((item) => item.value));
        row.material_names = (Array.isArray(row.material_names) ? row.material_names : [])
            .filter((value) => allowed.has(value));
    }

    function renderChips(options, selectedItems, type, rowIndex, emptyText) {
        const safeOptions = normalizeChipOptions(options);
        if (safeOptions.length === 0) {
            return `<div class="chip-empty">${escapeHtml(emptyText || 'Sin opciones disponibles.')}</div>`;
        }

        const selectedSet = new Set(Array.isArray(selectedItems) ? selectedItems : []);
        return safeOptions.map((item) => {
            const selected = selectedSet.has(item.value) ? ' selected' : '';
            return `<button type="button" class="chip${selected}" data-chip-type="${type}" data-row-index="${rowIndex}" data-chip-value="${escapeHtml(item.value)}">${escapeHtml(item.label)}</button>`;
        }).join('');
    }

    function renderRows() {
        const activities = catalogActivities();

        if (state.rows.length === 0) {
            state.rows.push(createEmptyRow());
        }

        rowsContainer.innerHTML = state.rows.map((row, index) => {
            keepAllowedMaterials(row);
            const materials = materialOptionsForActivities(row.activity_names);
            const noMaterialText = (Array.isArray(row.activity_names) && row.activity_names.length > 0)
                ? 'Sin materiales asociados para las actividades seleccionadas.'
                : 'Selecciona actividades para habilitar materiales.';

            return `
                <div class="row-card" data-row-index="${index}">
                    <div class="row-head">
                        <strong>Fila ${index + 1}</strong>
                        <button type="button" class="btn btn-light" data-remove-row="${index}">Quitar</button>
                    </div>
                    <div class="grid">
                        <div>
                            <label>Actividades (multiple)</label>
                            <div class="chip-grid">${renderChips(activities, row.activity_names, 'activity', index, 'Sin actividades disponibles.')}</div>
                        </div>
                        <div>
                            <label>Materiales (multiple)</label>
                            <div class="chip-grid">${renderChips(materials, row.material_names, 'material', index, noMaterialText)}</div>
                        </div>
                        <div>
                            <label>Cantidad</label>
                            <input type="number" step="0.01" min="0" data-row-qty="${index}" value="${escapeHtml(row.quantity || '')}" placeholder="Ej: 12">
                        </div>
                        <div>
                            <label>Observacion fila</label>
                            <input type="text" maxlength="255" data-row-notes="${index}" value="${escapeHtml(row.notes || '')}" placeholder="Detalle de la actividad">
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function handleRowsEvents(event) {
        const target = event.target;
        if (!(target instanceof HTMLElement)) {
            return;
        }

        if (target.matches('[data-remove-row]')) {
            const index = Number(target.getAttribute('data-remove-row'));
            if (!Number.isInteger(index)) {
                return;
            }
            if (state.rows.length === 1) {
                state.rows[0] = createEmptyRow();
            } else {
                state.rows.splice(index, 1);
            }
            renderRows();
            return;
        }

        if (target.matches('[data-chip-type]')) {
            const rowIndex = Number(target.getAttribute('data-row-index'));
            const chipType = target.getAttribute('data-chip-type');
            const chipValue = target.getAttribute('data-chip-value') || '';
            if (!Number.isInteger(rowIndex) || !state.rows[rowIndex] || chipValue === '') {
                return;
            }
            if (chipType === 'activity') {
                state.rows[rowIndex].activity_names = toggleInArray(state.rows[rowIndex].activity_names, chipValue);
                keepAllowedMaterials(state.rows[rowIndex]);
            }
            if (chipType === 'material') {
                state.rows[rowIndex].material_names = toggleInArray(state.rows[rowIndex].material_names, chipValue);
            }
            renderRows();
            return;
        }

        if (target.matches('[data-row-qty]')) {
            const rowIndex = Number(target.getAttribute('data-row-qty'));
            if (!Number.isInteger(rowIndex) || !state.rows[rowIndex]) {
                return;
            }
            state.rows[rowIndex].quantity = target.value || '';
            return;
        }

        if (target.matches('[data-row-notes]')) {
            const rowIndex = Number(target.getAttribute('data-row-notes'));
            if (!Number.isInteger(rowIndex) || !state.rows[rowIndex]) {
                return;
            }
            state.rows[rowIndex].notes = target.value || '';
        }
    }

    function setLoading(loading) {
        state.loading = !!loading;
        saveBtn.disabled = state.loading;
        addRowBtn.disabled = state.loading;
        projectSelect.disabled = state.loading;
        workDateInput.disabled = state.loading;
        tasksText.disabled = state.loading;
        if (captureGeoBtn) {
            captureGeoBtn.disabled = state.loading;
        }
    }

    async function boot() {
        if (!state.initData) {
            setBoot('No se detecto init_data. Abre esta mini app desde el boton del bot /miniapp.', 'error');
            return;
        }

        setBoot('Validando sesion Telegram...', 'info');
        setLoading(true);
        try {
            const response = await api('init', {});
            const data = response.data || {};
            const permissions = data.permissions || {};

            if (!permissions.module_access) {
                setBoot('Tu usuario no tiene acceso al modulo Construccion diaria.', 'error');
                return;
            }
            if (!permissions.can_edit_daily) {
                setBoot('Tu usuario no tiene permiso de edicion para la carga diaria.', 'error');
                return;
            }

            state.context = data;
            fillProjects(data.projects || []);
            workDateInput.value = (data.defaults && data.defaults.work_date) ? data.defaults.work_date : '';
            tasksText.value = '';
            state.rows = [createEmptyRow()];
            state.geo = {
                lat: '',
                lng: '',
                accuracy: '',
                source: '',
            };
            renderRows();
            setErrors([]);
            setResult('');
            setGeoStatus('Aun no se captura ubicacion.', 'info');

            const userName = data.user && data.user.name ? data.user.name : 'Tecnico';
            const projectCount = Array.isArray(data.projects) ? data.projects.length : 0;
            setBoot(`Sesion activa: ${userName}. Proyectos disponibles: ${projectCount}.`, 'ok');
            appCard.classList.remove('hidden');
        } catch (error) {
            const message = error instanceof Error ? error.message : 'No se pudo iniciar mini app.';
            setBoot(message, 'error');
        } finally {
            setLoading(false);
        }
    }

    async function saveReport() {
        setResult('');
        setErrors([]);

        if (!hasGeo()) {
            setResult('La georreferencia es obligatoria. Captura ubicacion antes de guardar.', 'error');
            setErrors(['Ubicacion georreferenciada obligatoria.']);
            return;
        }

        const payload = {
            project_id: Number(projectSelect.value || 0),
            work_date: String(workDateInput.value || ''),
            tasks_text: String(tasksText.value || '').trim(),
            geo: {
                lat: state.geo.lat || '',
                lng: state.geo.lng || '',
                accuracy: state.geo.accuracy || '',
                source: state.geo.source || 'telegram_miniapp_gps',
            },
            rows: state.rows.map((row) => ({
                activity_names: Array.isArray(row.activity_names) ? row.activity_names : [],
                material_names: Array.isArray(row.material_names) ? row.material_names : [],
                quantity: row.quantity || '',
                notes: row.notes || '',
            })),
        };

        setLoading(true);
        setResult('Guardando bitacora en MySQL...', 'info');

        try {
            const response = await api('save', payload);
            const reportId = response.data && response.data.report_id ? response.data.report_id : '';
            setResult(`Bitacora guardada correctamente (ID ${reportId}).`, 'ok');
            setErrors([]);
            tasksText.value = '';
            state.rows = [createEmptyRow()];
            renderRows();
            state.geo = {
                lat: '',
                lng: '',
                accuracy: '',
                source: '',
            };
            setGeoStatus('Aun no se captura ubicacion.', 'info');
            if (tg && typeof tg.HapticFeedback === 'object' && typeof tg.HapticFeedback.notificationOccurred === 'function') {
                tg.HapticFeedback.notificationOccurred('success');
            }
        } catch (error) {
            let message = 'No se pudo guardar la bitacora.';
            let errors = [];
            if (error instanceof Error) {
                message = error.message;
                if (error.details && Array.isArray(error.details.errors)) {
                    errors = error.details.errors;
                }
            }
            setResult(message, 'error');
            setErrors(errors);
            if (tg && typeof tg.HapticFeedback === 'object' && typeof tg.HapticFeedback.notificationOccurred === 'function') {
                tg.HapticFeedback.notificationOccurred('error');
            }
        } finally {
            setLoading(false);
        }
    }

    addRowBtn.addEventListener('click', () => {
        state.rows.push(createEmptyRow());
        renderRows();
    });

    rowsContainer.addEventListener('click', handleRowsEvents);
    rowsContainer.addEventListener('change', handleRowsEvents);
    rowsContainer.addEventListener('input', handleRowsEvents);

    if (captureGeoBtn) {
        captureGeoBtn.addEventListener('click', async () => {
            if (!state.loading) {
                await captureGeo();
            }
        });
    }

    saveBtn.addEventListener('click', () => {
        if (!state.loading) {
            saveReport();
        }
    });

    boot();
})();
</script>
</body>
</html>
