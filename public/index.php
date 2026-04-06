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

use App\Auth;
use App\AccessLogRepository;
use App\ConstructionDriveUploader;
use App\ConstructionDailyRepository;
use App\FtthProjectPhotoRepository;
use App\ModuleMiniDashboardRepository;
use App\PermissionCatalog;
use App\PermissionRepository;
use App\Database;
use App\ModuleRepository;
use App\UserRepository;

$configPath = first_existing_path([
    __DIR__ . '/../config/config.php', // repo structure
    __DIR__ . '/config/config.php',    // deployed flat structure
]);
$config = require $configPath;

$templatesDir = first_existing_path([
    __DIR__ . '/../templates', // repo structure
    __DIR__ . '/templates',    // deployed flat structure
]);

/**
 * @param array<string, scalar|null> $params
 */
function url_for(string $action, array $params = []): string
{
    $query = array_merge(['action' => $action], $params);
    return 'index.php?' . http_build_query($query);
}

/**
 * @param array<string, scalar|null> $params
 */
function redirect_to(string $action, array $params = []): never
{
    header('Location: ' . url_for($action, $params));
    exit;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function avatar_seed(string $email, int $userId, string $seed = ''): string
{
    $normalized = strtolower(trim($seed));
    $normalized = preg_replace('/[^a-z0-9]/', '', $normalized) ?? '';
    $normalized = substr($normalized, 0, 32);
    if ($normalized !== '') {
        return $normalized;
    }

    $fallback = strtolower(trim($email));
    if ($fallback === '') {
        $fallback = 'user-' . $userId;
    }

    return substr(sha1($userId . ':' . $fallback), 0, 16);
}

function avatar_initials(string $name, string $email): string
{
    $safeName = trim($name);
    if ($safeName !== '') {
        $parts = preg_split('/\s+/', $safeName) ?: [];
        $letters = '';
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '') {
                continue;
            }
            $letters .= strtoupper(substr($part, 0, 1));
            if (strlen($letters) >= 2) {
                break;
            }
        }
        if ($letters !== '') {
            return $letters;
        }
    }

    $fallback = strtolower(trim($email));
    if ($fallback === '') {
        return 'U';
    }

    $fallback = preg_replace('/[^a-z0-9]/', '', $fallback) ?? '';
    if ($fallback === '') {
        return 'U';
    }

    return strtoupper(substr($fallback, 0, 2));
}

function avatar_style(string $seed): string
{
    $hash = sprintf('%u', crc32($seed));
    $hue = (int) ($hash % 360);
    $saturation = 64 + ((int) (($hash / 7) % 12));
    $lightness = 42 + ((int) (($hash / 13) % 10));

    return 'background:hsl(' . $hue . ',' . $saturation . '%,' . $lightness . '%);color:#fff;';
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

function flash(string $type, string $message): void
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }

    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * @return array<int, array{type:string,message:string}>
 */
function consume_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    if (!is_array($messages)) {
        return [];
    }

    $normalized = [];
    foreach ($messages as $item) {
        if (!is_array($item)) {
            continue;
        }

        $normalized[] = [
            'type' => (string) ($item['type'] ?? 'info'),
            'message' => (string) ($item['message'] ?? ''),
        ];
    }

    return $normalized;
}

function user_form_error_message(Throwable $exception, string $fallback): string
{
    $message = trim($exception->getMessage());
    $combined = strtolower($message . ' ' . (string) $exception->getCode());

    if (
        str_contains($combined, '23000')
        || str_contains($combined, 'duplicate')
        || str_contains($combined, 'duplic')
        || str_contains($combined, 'unique')
        || str_contains($combined, 'integrity constraint')
        || str_contains($combined, 'users.email')
    ) {
        return 'No se pudo guardar el usuario: el correo ya esta registrado.';
    }

    if ($message !== '') {
        return $fallback . ' Detalle: ' . $message;
    }

    return $fallback;
}

function slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');

    if ($value === '') {
        $value = 'modulo-' . date('YmdHis');
    }

    return $value;
}

/**
 * @return array<int, array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function normalize_uploaded_files(string $fieldName): array
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return [];
    }

    $files = $_FILES[$fieldName];
    $names = $files['name'] ?? [];
    $types = $files['type'] ?? [];
    $tmpNames = $files['tmp_name'] ?? [];
    $errors = $files['error'] ?? [];
    $sizes = $files['size'] ?? [];

    if (!is_array($names)) {
        return [[
            'name' => (string) $names,
            'type' => (string) $types,
            'tmp_name' => (string) $tmpNames,
            'error' => (int) $errors,
            'size' => (int) $sizes,
        ]];
    }

    $rows = [];
    $count = count($names);
    for ($i = 0; $i < $count; $i++) {
        $rows[] = [
            'name' => (string) ($names[$i] ?? ''),
            'type' => (string) ($types[$i] ?? ''),
            'tmp_name' => (string) ($tmpNames[$i] ?? ''),
            'error' => (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($sizes[$i] ?? 0),
        ];
    }

    return $rows;
}

function exif_fraction_to_float(mixed $value): ?float
{
    if (is_string($value)) {
        $parts = explode('/', $value, 2);
        if (count($parts) === 2) {
            $num = (float) $parts[0];
            $den = (float) $parts[1];
            if ($den == 0.0) {
                return null;
            }
            return $num / $den;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        return null;
    }

    if (is_int($value) || is_float($value)) {
        return (float) $value;
    }

    return null;
}

/**
 * @param array<int, mixed> $parts
 */
function exif_gps_to_decimal(array $parts, string $ref): ?float
{
    if (count($parts) < 3) {
        return null;
    }

    $degrees = exif_fraction_to_float($parts[0]);
    $minutes = exif_fraction_to_float($parts[1]);
    $seconds = exif_fraction_to_float($parts[2]);
    if ($degrees === null || $minutes === null || $seconds === null) {
        return null;
    }

    $decimal = $degrees + ($minutes / 60.0) + ($seconds / 3600.0);
    $ref = strtoupper(trim($ref));
    if (in_array($ref, ['S', 'W'], true)) {
        $decimal *= -1;
    }

    return $decimal;
}

/**
 * @return array{lat:?float,lng:?float,source:string}
 */
function photo_exif_location(string $filePath): array
{
    $result = [
        'lat' => null,
        'lng' => null,
        'source' => '',
    ];

    if (!function_exists('exif_read_data') || !is_file($filePath)) {
        return $result;
    }

    try {
        $exif = @exif_read_data($filePath, null, true, false);
        if (!is_array($exif)) {
            return $result;
        }

        $gpsLat = $exif['GPS']['GPSLatitude'] ?? $exif['EXIF']['GPSLatitude'] ?? null;
        $gpsLatRef = (string) ($exif['GPS']['GPSLatitudeRef'] ?? $exif['EXIF']['GPSLatitudeRef'] ?? '');
        $gpsLng = $exif['GPS']['GPSLongitude'] ?? $exif['EXIF']['GPSLongitude'] ?? null;
        $gpsLngRef = (string) ($exif['GPS']['GPSLongitudeRef'] ?? $exif['EXIF']['GPSLongitudeRef'] ?? '');

        if (is_array($gpsLat) && is_array($gpsLng)) {
            $lat = exif_gps_to_decimal(array_values($gpsLat), $gpsLatRef);
            $lng = exif_gps_to_decimal(array_values($gpsLng), $gpsLngRef);
            if ($lat !== null && $lng !== null) {
                $result['lat'] = $lat;
                $result['lng'] = $lng;
                $result['source'] = 'photo_exif';
            }
        }
    } catch (Throwable $exception) {
        return $result;
    }

    return $result;
}

/**
 * @param array<int, array<string, mixed>> $modules
 * @return array<int, array<string, array<string, string>>>
 */
function module_scope_catalog(array $modules): array
{
    $catalog = [];

    foreach ($modules as $module) {
        $moduleId = (int) ($module['id'] ?? 0);
        $slug = (string) ($module['slug'] ?? '');
        if ($moduleId <= 0 || $slug === '') {
            continue;
        }

        $catalog[$moduleId] = PermissionCatalog::scopesForModuleSlug($slug);
    }

    return $catalog;
}

/**
 * @param array<mixed> $raw
 * @param array<int, array<string, array<string, string>>> $scopeCatalog
 * @param array<int, int> $selectedModuleIds
 * @return array<int, array<string, array{can_view:int,can_edit:int}>>
 */
function normalize_scope_permissions_input(array $raw, array $scopeCatalog, array $selectedModuleIds): array
{
    $selectedMap = [];
    foreach ($selectedModuleIds as $moduleId) {
        $safeId = (int) $moduleId;
        if ($safeId > 0) {
            $selectedMap[$safeId] = true;
        }
    }

    $normalized = [];
    foreach ($scopeCatalog as $moduleId => $scopeDefinitions) {
        $safeModuleId = (int) $moduleId;
        if (!isset($selectedMap[$safeModuleId])) {
            continue;
        }

        $moduleRaw = $raw[(string) $safeModuleId] ?? $raw[$safeModuleId] ?? null;
        if (!is_array($moduleRaw)) {
            continue;
        }

        foreach ($scopeDefinitions as $scopeKey => $scopeMeta) {
            unset($scopeMeta);
            $scopeRaw = $moduleRaw[$scopeKey] ?? null;
            if (!is_array($scopeRaw)) {
                continue;
            }

            $canView = isset($scopeRaw['view']) || isset($scopeRaw['can_view']);
            $canEdit = isset($scopeRaw['edit']) || isset($scopeRaw['can_edit']);
            if ($canEdit) {
                $canView = true;
            }

            if (!$canView && !$canEdit) {
                continue;
            }

            if (!isset($normalized[$safeModuleId])) {
                $normalized[$safeModuleId] = [];
            }

            $normalized[$safeModuleId][$scopeKey] = [
                'can_view' => $canView ? 1 : 0,
                'can_edit' => $canEdit ? 1 : 0,
            ];
        }
    }

    return $normalized;
}

/**
 * @param array<string, mixed>|null $currentUser
 */
function current_user_is_admin(?array $currentUser): bool
{
    if ($currentUser === null) {
        return false;
    }

    return (int) ($currentUser['is_admin'] ?? 0) === 1;
}

/**
 * @param array<string, mixed>|null $currentUser
 */
function current_user_is_super_user(?array $currentUser): bool
{
    if ($currentUser === null) {
        return false;
    }

    return (int) ($currentUser['is_super_user'] ?? 0) === 1;
}

/**
 * @param array<string, mixed>|null $currentUser
 */
function current_user_has_full_access(?array $currentUser): bool
{
    return current_user_is_admin($currentUser) || current_user_is_super_user($currentUser);
}

/**
 * @param array<string, mixed>|null $currentUser
 */
function require_admin(?array $currentUser): void
{
    if (!current_user_is_admin($currentUser)) {
        flash('error', 'No tienes permisos para esta seccion.');
        redirect_to('dashboard');
    }
}

/**
 * @param array<string, mixed> $modulePolicy
 */
function module_policy_can(array $modulePolicy, string $scopeKey, string $ability = 'view'): bool
{
    if (!is_array($modulePolicy['scopes'] ?? null)) {
        return !empty($modulePolicy['module_access']);
    }

    $abilityKey = $ability === 'edit' ? 'can_edit' : 'can_view';
    $scopes = $modulePolicy['scopes'];
    $scope = $scopes[$scopeKey] ?? $scopes['module'] ?? null;
    if (!is_array($scope)) {
        return !empty($modulePolicy['module_access']);
    }

    return !empty($scope[$abilityKey]);
}

/**
 * @param array<string, mixed> $params
 */
function render(
    string $view,
    array $params,
    string $title,
    string $activeNav,
    string $appName,
    ?array $currentUser
): never {
    global $templatesDir;

    $flashMessages = consume_flash();

    extract($params, EXTR_SKIP);

    ob_start();
    require rtrim($templatesDir, '/\\') . '/' . $view . '.php';
    $content = (string) ob_get_clean();

    require rtrim($templatesDir, '/\\') . '/layout.php';
    exit;
}

try {
    $db = new Database($config['db']);
    $pdo = $db->pdo();
    $auth = new Auth($pdo);
    $moduleRepository = new ModuleRepository($pdo);
    $moduleMiniDashboardRepository = new ModuleMiniDashboardRepository($pdo);
    $constructionDailyRepository = new ConstructionDailyRepository($pdo);
    $userRepository = new UserRepository($pdo);
    $permissionRepository = new PermissionRepository($pdo);
    $accessLogRepository = new AccessLogRepository($pdo);
    $ftthProjectPhotoRepository = new FtthProjectPhotoRepository($pdo);
    $permissionRepository->ensureSchema();
    $accessLogRepository->ensureSchema();
    $constructionDailyRepository->ensureSchema();
    $ftthProjectPhotoRepository->ensureSchema();
} catch (Throwable $exception) {
    http_response_code(500);
    ?>
    <!doctype html>
    <html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Error de configuracion</title>
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; margin: 2rem; }
            code { background: #f4f4f4; padding: 0.2rem 0.4rem; border-radius: 4px; }
        </style>
    </head>
    <body>
        <h1>No se pudo iniciar la aplicacion</h1>
        <p><?= h($exception->getMessage()) ?></p>
        <p>Ejecuta primero <code>install.php</code> (o su version protegida) y revisa el archivo <code>.env</code>.</p>
    </body>
    </html>
    <?php
    exit;
}

$action = (string) ($_GET['action'] ?? 'dashboard');
$isLoggedIn = $auth->check();
$currentUser = $auth->user();
$appName = (string) ($config['app_name'] ?? 'App Unificada');

$publicActions = ['login'];
if (!$isLoggedIn && !in_array($action, $publicActions, true)) {
    redirect_to('login');
}

if ($isLoggedIn && $action === 'login') {
    redirect_to('dashboard');
}

switch ($action) {
    case 'login':
        $errors = [];
        $email = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = trim((string) ($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if (!verify_csrf($_POST['csrf_token'] ?? null)) {
                $errors[] = 'Token de seguridad invalido. Recarga la pagina.';
            } elseif ($email === '' || $password === '') {
                $errors[] = 'Debes ingresar correo y contrasena.';
            } elseif (!$auth->attempt($email, $password)) {
                $errors[] = 'Credenciales no validas.';
            } else {
                flash('success', 'Sesion iniciada correctamente.');
                redirect_to('dashboard');
            }
        }

        render(
            'login',
            [
                'errors' => $errors,
                'email' => $email,
            ],
            'Iniciar sesion',
            'login',
            $appName,
            $currentUser
        );

    case 'logout':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? null)) {
            flash('error', 'No fue posible cerrar sesion.');
            redirect_to('dashboard');
        }

        $auth->logout();
        flash('success', 'Sesion cerrada.');
        redirect_to('login');

    case 'dashboard':
        $modules = $moduleRepository->activeForUser(
            (int) ($currentUser['id'] ?? 0),
            current_user_has_full_access($currentUser)
        );
        $moduleSummaries = $moduleMiniDashboardRepository->summariesForModules($modules);
        render(
            'dashboard',
            [
                'modules' => $modules,
                'moduleSummaries' => $moduleSummaries,
            ],
            'Panel principal',
            'dashboard',
            $appName,
            $currentUser
        );

    case 'modules':
        require_admin($currentUser);
        $modules = $moduleRepository->all();
        render(
            'modules',
            [
                'modules' => $modules,
            ],
            'Gestion de modulos',
            'modules',
            $appName,
            $currentUser
        );

    case 'admin_module':
        require_admin($currentUser);
        $users = $userRepository->all();
        $totalUsers = count($users);
        $activeUsers = 0;
        $adminUsers = 0;
        foreach ($users as $userItem) {
            if (!is_array($userItem)) {
                continue;
            }
            if ((int) ($userItem['is_active'] ?? 0) === 1) {
                $activeUsers++;
            }
            if ((int) ($userItem['is_admin'] ?? 0) === 1) {
                $adminUsers++;
            }
        }
        try {
            if (method_exists($accessLogRepository, 'count')) {
                $recentAccessCount = min(200, $accessLogRepository->count());
            } else {
                $recentAccessCount = min(200, count($accessLogRepository->recent(200)));
            }
        } catch (Throwable $exception) {
            $recentAccessCount = 0;
        }
        render(
            'admin-module',
            [
                'totalUsers' => $totalUsers,
                'activeUsers' => $activeUsers,
                'adminUsers' => $adminUsers,
                'recentAccessCount' => $recentAccessCount,
            ],
            'Modulo de administracion',
            'admin',
            $appName,
            $currentUser
        );

    case 'module_create':
        require_admin($currentUser);
        $errors = [];
        $module = [
            'name' => '',
            'slug' => '',
            'description' => '',
            'type' => 'internal',
            'external_url' => '',
            'icon' => 'app',
            'position' => 10,
            'is_active' => 1,
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf($_POST['csrf_token'] ?? null)) {
                $errors[] = 'Token de seguridad invalido.';
            } else {
                $module = [
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'slug' => trim((string) ($_POST['slug'] ?? '')),
                    'description' => trim((string) ($_POST['description'] ?? '')),
                    'type' => (string) ($_POST['type'] ?? 'internal'),
                    'external_url' => trim((string) ($_POST['external_url'] ?? '')),
                    'icon' => trim((string) ($_POST['icon'] ?? 'app')),
                    'position' => (int) ($_POST['position'] ?? 10),
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                ];

                if ($module['name'] === '') {
                    $errors[] = 'El nombre del modulo es obligatorio.';
                }

                if ($module['slug'] === '') {
                    $module['slug'] = slugify($module['name']);
                } else {
                    $module['slug'] = slugify($module['slug']);
                }

                if ($module['type'] === 'external' && $module['external_url'] !== '') {
                    if (filter_var($module['external_url'], FILTER_VALIDATE_URL) === false) {
                        $errors[] = 'La URL externa no es valida.';
                    }
                }

                if ($module['type'] === 'external' && $module['external_url'] === '') {
                    $errors[] = 'Si el modulo es externo, debes definir una URL.';
                }

                if ($errors === []) {
                    try {
                        $moduleRepository->create($module);
                        flash('success', 'Modulo creado correctamente.');
                        redirect_to('modules');
                    } catch (Throwable $exception) {
                        $errors[] = 'No se pudo crear el modulo. El slug podria estar repetido.';
                    }
                }
            }
        }

        render(
            'module-form',
            [
                'errors' => $errors,
                'module' => $module,
                'mode' => 'create',
            ],
            'Nuevo modulo',
            'modules',
            $appName,
            $currentUser
        );

    case 'module_edit':
        require_admin($currentUser);
        $id = (int) ($_GET['id'] ?? 0);
        $module = $moduleRepository->find($id);

        if ($module === null) {
            flash('error', 'Modulo no encontrado.');
            redirect_to('modules');
        }

        $errors = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf($_POST['csrf_token'] ?? null)) {
                $errors[] = 'Token de seguridad invalido.';
            } else {
                $module = [
                    'id' => $id,
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'slug' => trim((string) ($_POST['slug'] ?? '')),
                    'description' => trim((string) ($_POST['description'] ?? '')),
                    'type' => (string) ($_POST['type'] ?? 'internal'),
                    'external_url' => trim((string) ($_POST['external_url'] ?? '')),
                    'icon' => trim((string) ($_POST['icon'] ?? 'app')),
                    'position' => (int) ($_POST['position'] ?? 10),
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                ];

                if ($module['name'] === '') {
                    $errors[] = 'El nombre del modulo es obligatorio.';
                }

                if ($module['slug'] === '') {
                    $module['slug'] = slugify($module['name']);
                } else {
                    $module['slug'] = slugify($module['slug']);
                }

                if ($module['type'] === 'external' && $module['external_url'] === '') {
                    $errors[] = 'Si el modulo es externo, debes definir una URL.';
                }

                if ($module['type'] === 'external' && $module['external_url'] !== '') {
                    if (filter_var($module['external_url'], FILTER_VALIDATE_URL) === false) {
                        $errors[] = 'La URL externa no es valida.';
                    }
                }

                if ($errors === []) {
                    try {
                        $moduleRepository->update($id, $module);
                        flash('success', 'Modulo actualizado.');
                        redirect_to('modules');
                    } catch (Throwable $exception) {
                        $errors[] = 'No se pudo actualizar. El slug podria estar repetido.';
                    }
                }
            }
        }

        render(
            'module-form',
            [
                'errors' => $errors,
                'module' => $module,
                'mode' => 'edit',
            ],
            'Editar modulo',
            'modules',
            $appName,
            $currentUser
        );

    case 'module_delete':
        require_admin($currentUser);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? null)) {
            flash('error', 'Solicitud invalida para eliminar modulo.');
            redirect_to('modules');
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $moduleRepository->delete($id);
            flash('success', 'Modulo eliminado.');
        } else {
            flash('error', 'Modulo invalido.');
        }

        redirect_to('modules');

    case 'open_module':
        $id = (int) ($_GET['id'] ?? 0);
        $canAccess = $moduleRepository->userCanAccess(
            $id,
            (int) ($currentUser['id'] ?? 0),
            current_user_has_full_access($currentUser)
        );
        if (!$canAccess) {
            flash('error', 'No tienes permisos para abrir este modulo.');
            redirect_to('dashboard');
        }

        $module = $moduleRepository->find($id);
        if ($module === null) {
            flash('error', 'Modulo no encontrado.');
            redirect_to('dashboard');
        }

        $moduleSlug = (string) ($module['slug'] ?? '');
        $modulePolicy = $permissionRepository->policyForUserModule(
            (int) ($currentUser['id'] ?? 0),
            current_user_has_full_access($currentUser),
            $moduleSlug
        );
        if ($moduleSlug === 'control-gastos') {
            render(
                'control-gastos-module',
                [
                    'module' => $module,
                    'modulePolicy' => $modulePolicy,
                ],
                'Modulo: ' . (string) ($module['name'] ?? ''),
                'dashboard',
                $appName,
                $currentUser
            );
        }

        if (in_array($moduleSlug, ['gestion-empalmes-electricos', 'empalmes-electricos', 'control-empalmes-electricos'], true)) {
            render(
                'empalmes-module',
                [
                    'module' => $module,
                    'modulePolicy' => $modulePolicy,
                ],
                'Modulo: ' . (string) ($module['name'] ?? ''),
                'dashboard',
                $appName,
                $currentUser
            );
        }

        if (in_array($moduleSlug, ['zener-ftth-pmo', 'zener-ftth', 'pmo-zener-ftth'], true)) {
            render(
                'zener-ftth-module',
                [
                    'module' => $module,
                    'modulePolicy' => $modulePolicy,
                ],
                'Modulo: ' . (string) ($module['name'] ?? ''),
                'dashboard',
                $appName,
                $currentUser
            );
        }

        if (in_array($moduleSlug, ['solicitud-etiquetas', 'solicitud-etiquetas-ims', 'etiquetas-ims'], true)) {
            if (empty($modulePolicy['can_view_any'])) {
                flash('error', 'No tienes permisos para ver este modulo.');
                redirect_to('dashboard');
            }

            render(
                'solicitud-etiquetas-module',
                [
                    'module' => $module,
                    'modulePolicy' => $modulePolicy,
                ],
                'Modulo: ' . (string) ($module['name'] ?? ''),
                'dashboard',
                $appName,
                $currentUser
            );
        }

        if (in_array($moduleSlug, ['construccion-diaria', 'app-construccion', 'construccion-obras'], true)) {
            if (empty($modulePolicy['can_view_any'])) {
                flash('error', 'No tienes permisos para ver este modulo.');
                redirect_to('dashboard');
            }

            $canViewCatalog = module_policy_can($modulePolicy, 'catalog', 'view');
            $canEditCatalog = module_policy_can($modulePolicy, 'catalog', 'edit');
            $canViewDaily = module_policy_can($modulePolicy, 'daily_log', 'view');
            $canEditDaily = module_policy_can($modulePolicy, 'daily_log', 'edit');
            $canViewPhotos = module_policy_can($modulePolicy, 'photos', 'view');
            $canEditPhotos = module_policy_can($modulePolicy, 'photos', 'edit');
            $canViewReview = module_policy_can($modulePolicy, 'review', 'view');
            $canViewAssignments = module_policy_can($modulePolicy, 'assignments', 'view');
            $canEditAssignments = module_policy_can($modulePolicy, 'assignments', 'edit');
            if ($canEditCatalog) {
                $canViewCatalog = true;
            }
            if ($canEditDaily) {
                $canViewDaily = true;
            }
            if ($canEditPhotos) {
                $canViewPhotos = true;
            }
            if ($canEditAssignments) {
                $canViewAssignments = true;
            }

            if (!$canViewCatalog && !$canViewDaily && !$canViewReview && !$canViewPhotos && !$canViewAssignments) {
                flash('error', 'Tu perfil no tiene alcance habilitado en Construccion diaria.');
                redirect_to('dashboard');
            }

            $availableSheets = [];
            if ($canViewDaily) {
                $availableSheets['daily'] = 'Trabajo diario';
            }
            if ($canViewCatalog) {
                $availableSheets['catalog_groups'] = 'Catalogo grupos';
                $availableSheets['catalog_activities'] = 'Catalogo actividades';
                $availableSheets['catalog_materials'] = 'Catalogo materiales';
            }
            if ($canViewAssignments) {
                $availableSheets['assignments'] = 'Asignaciones';
            }
            if ($canViewReview) {
                $availableSheets['history'] = 'Historial';
            }

            $projects = $constructionDailyRepository->zenerProjects();
            $currentUserId = (int) ($currentUser['id'] ?? 0);
            $isPrivilegedUser = current_user_has_full_access($currentUser);
            $restrictProjectsToAssignments = !$isPrivilegedUser && !$canViewAssignments && !$canEditAssignments;
            $assignedProjectIdsForCurrentUser = [];
            if ($restrictProjectsToAssignments && $currentUserId > 0) {
                $assignedProjectIdsForCurrentUser = $constructionDailyRepository->assignedProjectIdsForTechnician($currentUserId);
                if ($assignedProjectIdsForCurrentUser !== []) {
                    $allowedProjectSet = array_fill_keys($assignedProjectIdsForCurrentUser, true);
                    $projects = array_values(array_filter(
                        $projects,
                        static function ($project) use ($allowedProjectSet): bool {
                            if (!is_array($project)) {
                                return false;
                            }

                            $projectId = (int) ($project['id'] ?? 0);
                            return $projectId > 0 && isset($allowedProjectSet[$projectId]);
                        }
                    ));
                } else {
                    $projects = [];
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

            $selectedProjectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
            if ($selectedProjectId > 0 && !isset($projectsById[$selectedProjectId])) {
                $selectedProjectId = 0;
            }

            $sheet = trim((string) ($_GET['sheet'] ?? $_POST['sheet'] ?? 'daily'));
            if ($sheet === '') {
                $sheet = 'daily';
            }
            if (!isset($availableSheets[$sheet])) {
                $firstSheet = array_key_first($availableSheets);
                $sheet = is_string($firstSheet) && $firstSheet !== '' ? $firstSheet : 'daily';
                if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                    $redirectParams = [
                        'id' => $id,
                        'sheet' => $sheet,
                    ];
                    if ($selectedProjectId > 0) {
                        $redirectParams['project_id'] = $selectedProjectId;
                    }
                    redirect_to('open_module', $redirectParams);
                }
            }

            $activityGroups = $constructionDailyRepository->activityGroups(true);
            $activityGroupsById = [];
            foreach ($activityGroups as $groupItem) {
                if (!is_array($groupItem)) {
                    continue;
                }
                $groupId = (int) ($groupItem['id'] ?? 0);
                if ($groupId <= 0) {
                    continue;
                }
                $activityGroupsById[$groupId] = $groupItem;
            }

            $activityCatalog = $constructionDailyRepository->activityCatalog(true);
            $activityCatalogByGroup = [];
            $activityCatalogNamesByGroup = [];
            $activityCatalogUnitByGroup = [];
            foreach ($activityCatalog as $catalogItem) {
                if (!is_array($catalogItem)) {
                    continue;
                }

                $groupName = trim((string) ($catalogItem['group_name'] ?? ''));
                $activityName = trim((string) ($catalogItem['activity_name'] ?? ''));
                $unitLabel = trim((string) ($catalogItem['unit_label'] ?? ''));
                if ($groupName === '') {
                    continue;
                }
                if ($activityName === '') {
                    continue;
                }

                if (!isset($activityCatalogByGroup[$groupName])) {
                    $activityCatalogByGroup[$groupName] = [];
                }
                $activityCatalogByGroup[$groupName][] = $catalogItem;
                $activityCatalogNamesByGroup[$groupName][$activityName] = true;
                if ($unitLabel !== '') {
                    $activityCatalogUnitByGroup[$groupName][$activityName] = $unitLabel;
                }
            }
            ksort($activityCatalogByGroup);

            $materialCatalog = $constructionDailyRepository->materialCatalog(true);
            $materialCatalogByGroup = [];
            $materialCatalogNamesByGroup = [];
            $materialCatalogUnitByGroup = [];
            foreach ($materialCatalog as $catalogItem) {
                if (!is_array($catalogItem)) {
                    continue;
                }

                $groupName = trim((string) ($catalogItem['group_name'] ?? ''));
                $materialName = trim((string) ($catalogItem['material_name'] ?? ''));
                $unitLabel = trim((string) ($catalogItem['unit_label'] ?? ''));
                if ($groupName === '' || $materialName === '') {
                    continue;
                }

                if (!isset($materialCatalogByGroup[$groupName])) {
                    $materialCatalogByGroup[$groupName] = [];
                }
                $materialCatalogByGroup[$groupName][] = $catalogItem;
                $materialCatalogNamesByGroup[$groupName][$materialName] = true;
                if ($unitLabel !== '') {
                    $materialCatalogUnitByGroup[$groupName][$materialName] = $unitLabel;
                }
            }
            ksort($materialCatalogByGroup);

            $catalogGroupFormErrors = [];
            $catalogActivityFormErrors = [];
            $catalogMaterialFormErrors = [];
            $catalogGroupForm = [
                'group_name' => '',
            ];
            $catalogActivityForm = [
                'group_id' => 0,
                'activity_name' => '',
                'unit_label' => '',
            ];
            $catalogMaterialForm = [
                'group_id' => 0,
                'material_name' => '',
                'unit_label' => '',
            ];
            $assignmentFormErrors = [];
            $assignmentForm = [
                'project_id' => $selectedProjectId,
                'technician_user_id' => 0,
            ];

            $technicians = [];
            $techniciansById = [];
            foreach ($userRepository->all() as $userRow) {
                if (!is_array($userRow)) {
                    continue;
                }

                $userId = (int) ($userRow['id'] ?? 0);
                if ($userId <= 0) {
                    continue;
                }
                if ((int) ($userRow['is_active'] ?? 0) !== 1) {
                    continue;
                }
                if ((int) ($userRow['is_admin'] ?? 0) === 1) {
                    continue;
                }

                $technicians[] = $userRow;
                $techniciansById[$userId] = $userRow;
            }

            $reportFormErrors = [];
            $technicianDefaultName = trim((string) ($currentUser['name'] ?? ''));
            if ($technicianDefaultName === '') {
                $technicianDefaultName = 'Tecnico';
            }
            $normalizeIndexedScalarRows = static function (mixed $value): array {
                if (!is_array($value)) {
                    return [];
                }

                $rows = [];
                foreach ($value as $rowKey => $rowValue) {
                    $rowIndex = is_numeric($rowKey) ? (int) $rowKey : count($rows);
                    if ($rowIndex < 0) {
                        $rowIndex = count($rows);
                    }
                    $rows[$rowIndex] = trim((string) $rowValue);
                }

                ksort($rows);
                return $rows;
            };
            $normalizeIndexedMultiRows = static function (mixed $value): array {
                if (!is_array($value)) {
                    return [];
                }

                $rows = [];
                foreach ($value as $rowKey => $rowValue) {
                    $rowIndex = is_numeric($rowKey) ? (int) $rowKey : count($rows);
                    if ($rowIndex < 0) {
                        $rowIndex = count($rows);
                    }

                    $values = is_array($rowValue) ? $rowValue : [$rowValue];
                    $cleanValues = [];
                    foreach ($values as $item) {
                        $cleanItem = trim((string) $item);
                        if ($cleanItem !== '') {
                            $cleanValues[] = $cleanItem;
                        }
                    }

                    $rows[$rowIndex] = array_values(array_unique($cleanValues));
                }

                ksort($rows);
                return $rows;
            };
            $form = [
                'project_id' => $selectedProjectId,
                'work_date' => date('Y-m-d'),
                'tasks_text' => '',
                'technician_name' => $technicianDefaultName,
                'geo_lat' => '',
                'geo_lng' => '',
                'geo_accuracy' => '',
                'geo_source' => '',
                'activity_group' => [0 => ''],
                'activity_name' => [0 => []],
                'activity_materials' => [0 => []],
                'activity_quantity' => [0 => ''],
                'activity_notes' => [0 => ''],
            ];

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $formKind = trim((string) ($_POST['form_kind'] ?? 'report_create'));
                $returnSheetRaw = trim((string) ($_POST['return_sheet'] ?? ''));
                $allowedReturnSheets = [
                    'daily',
                    'catalog_groups',
                    'catalog_activities',
                    'catalog_materials',
                    'assignments',
                    'history',
                ];
                $returnSheet = in_array($returnSheetRaw, $allowedReturnSheets, true) ? $returnSheetRaw : '';
                if ($formKind === 'catalog_group_create') {
                    $sheet = $returnSheet !== '' ? $returnSheet : 'catalog_groups';
                } elseif ($formKind === 'catalog_activity_create') {
                    $sheet = $returnSheet !== '' ? $returnSheet : 'catalog_activities';
                } elseif ($formKind === 'catalog_material_create') {
                    $sheet = $returnSheet !== '' ? $returnSheet : 'catalog_materials';
                } elseif ($formKind === 'assignment_add' || $formKind === 'assignment_remove') {
                    $sheet = $returnSheet !== '' ? $returnSheet : 'assignments';
                } else {
                    $sheet = 'daily';
                }
                if (!verify_csrf($_POST['csrf_token'] ?? null)) {
                    if ($formKind === 'catalog_group_create') {
                        $catalogGroupFormErrors[] = 'Token de seguridad invalido.';
                    } elseif ($formKind === 'catalog_activity_create') {
                        $catalogActivityFormErrors[] = 'Token de seguridad invalido.';
                    } elseif ($formKind === 'catalog_material_create') {
                        $catalogMaterialFormErrors[] = 'Token de seguridad invalido.';
                    } elseif ($formKind === 'assignment_add' || $formKind === 'assignment_remove') {
                        $assignmentFormErrors[] = 'Token de seguridad invalido.';
                    } else {
                        $reportFormErrors[] = 'Token de seguridad invalido.';
                    }
                } elseif ($formKind === 'catalog_group_create') {
                    $catalogGroupForm = [
                        'group_name' => trim((string) ($_POST['catalog_group_name'] ?? '')),
                    ];

                    if (!$canEditCatalog) {
                        $catalogGroupFormErrors[] = 'No tienes permisos para editar grupos de actividades.';
                    }
                    if ((string) $catalogGroupForm['group_name'] === '') {
                        $catalogGroupFormErrors[] = 'El nombre del grupo es obligatorio.';
                    }

                    if ($catalogGroupFormErrors === []) {
                        try {
                            $constructionDailyRepository->createActivityGroup([
                                'group_name' => (string) $catalogGroupForm['group_name'],
                                'created_by_user_id' => (int) ($currentUser['id'] ?? 0),
                                'is_active' => 1,
                            ]);
                            flash('success', 'Grupo guardado correctamente.');
                            redirect_to('open_module', [
                                'id' => $id,
                                'sheet' => $returnSheet !== '' ? $returnSheet : 'catalog_groups',
                            ]);
                        } catch (Throwable $exception) {
                            $catalogGroupFormErrors[] = 'No se pudo guardar el grupo: ' . $exception->getMessage();
                        }
                    }
                } elseif ($formKind === 'catalog_activity_create') {
                    $catalogActivityForm = [
                        'group_id' => (int) ($_POST['catalog_group_id'] ?? 0),
                        'activity_name' => trim((string) ($_POST['catalog_activity_name'] ?? '')),
                        'unit_label' => trim((string) ($_POST['catalog_unit_label'] ?? '')),
                    ];

                    if (!$canEditCatalog) {
                        $catalogActivityFormErrors[] = 'No tienes permisos para editar actividades del catalogo.';
                    }
                    if ((int) $catalogActivityForm['group_id'] <= 0 || !isset($activityGroupsById[(int) $catalogActivityForm['group_id']])) {
                        $catalogActivityFormErrors[] = 'Debes seleccionar un grupo valido.';
                    }
                    if ((string) $catalogActivityForm['activity_name'] === '') {
                        $catalogActivityFormErrors[] = 'El nombre de actividad es obligatorio.';
                    }

                    if ($catalogActivityFormErrors === []) {
                        try {
                            $constructionDailyRepository->createCatalogActivity([
                                'group_id' => (int) $catalogActivityForm['group_id'],
                                'activity_name' => (string) $catalogActivityForm['activity_name'],
                                'unit_label' => (string) $catalogActivityForm['unit_label'],
                                'created_by_user_id' => (int) ($currentUser['id'] ?? 0),
                                'is_active' => 1,
                            ]);
                            flash('success', 'Actividad guardada correctamente.');
                            redirect_to('open_module', [
                                'id' => $id,
                                'sheet' => $returnSheet !== '' ? $returnSheet : 'catalog_activities',
                            ]);
                        } catch (Throwable $exception) {
                            $catalogActivityFormErrors[] = 'No se pudo guardar la actividad: ' . $exception->getMessage();
                        }
                    }
                } elseif ($formKind === 'catalog_material_create') {
                    $catalogMaterialForm = [
                        'group_id' => (int) ($_POST['catalog_group_id'] ?? 0),
                        'material_name' => trim((string) ($_POST['catalog_material_name'] ?? '')),
                        'unit_label' => trim((string) ($_POST['catalog_unit_label'] ?? '')),
                    ];

                    if (!$canEditCatalog) {
                        $catalogMaterialFormErrors[] = 'No tienes permisos para editar materiales del catalogo.';
                    }
                    if ((int) $catalogMaterialForm['group_id'] <= 0 || !isset($activityGroupsById[(int) $catalogMaterialForm['group_id']])) {
                        $catalogMaterialFormErrors[] = 'Debes seleccionar un grupo valido.';
                    }
                    if ((string) $catalogMaterialForm['material_name'] === '') {
                        $catalogMaterialFormErrors[] = 'El nombre de material es obligatorio.';
                    }

                    if ($catalogMaterialFormErrors === []) {
                        try {
                            $constructionDailyRepository->createCatalogMaterial([
                                'group_id' => (int) $catalogMaterialForm['group_id'],
                                'material_name' => (string) $catalogMaterialForm['material_name'],
                                'unit_label' => (string) $catalogMaterialForm['unit_label'],
                                'created_by_user_id' => (int) ($currentUser['id'] ?? 0),
                                'is_active' => 1,
                            ]);
                            flash('success', 'Material guardado correctamente.');
                            redirect_to('open_module', [
                                'id' => $id,
                                'sheet' => $returnSheet !== '' ? $returnSheet : 'catalog_materials',
                            ]);
                        } catch (Throwable $exception) {
                            $catalogMaterialFormErrors[] = 'No se pudo guardar el material: ' . $exception->getMessage();
                        }
                    }
                } elseif ($formKind === 'assignment_add') {
                    $assignmentForm = [
                        'project_id' => (int) ($_POST['assignment_project_id'] ?? 0),
                        'technician_user_id' => (int) ($_POST['assignment_technician_user_id'] ?? 0),
                    ];

                    if (!$canEditAssignments) {
                        $assignmentFormErrors[] = 'No tienes permisos para asignar proyectos.';
                    }
                    if ((int) $assignmentForm['project_id'] <= 0 || !isset($projectsById[(int) $assignmentForm['project_id']])) {
                        $assignmentFormErrors[] = 'Debes seleccionar un proyecto valido.';
                    }
                    if ((int) $assignmentForm['technician_user_id'] <= 0 || !isset($techniciansById[(int) $assignmentForm['technician_user_id']])) {
                        $assignmentFormErrors[] = 'Debes seleccionar un tecnico valido.';
                    }

                    if ($assignmentFormErrors === []) {
                        try {
                            $constructionDailyRepository->assignProjectToTechnician(
                                (int) $assignmentForm['project_id'],
                                (int) $assignmentForm['technician_user_id'],
                                (int) ($currentUser['id'] ?? 0)
                            );
                            flash('success', 'Asignacion guardada correctamente.');
                            redirect_to('open_module', ['id' => $id, 'sheet' => 'assignments', 'project_id' => (int) $assignmentForm['project_id']]);
                        } catch (Throwable $exception) {
                            $assignmentFormErrors[] = 'No se pudo guardar la asignacion: ' . $exception->getMessage();
                        }
                    }
                } elseif ($formKind === 'assignment_remove') {
                    $assignmentForm = [
                        'project_id' => (int) ($_POST['assignment_project_id'] ?? 0),
                        'technician_user_id' => (int) ($_POST['assignment_technician_user_id'] ?? 0),
                    ];

                    if (!$canEditAssignments) {
                        $assignmentFormErrors[] = 'No tienes permisos para quitar asignaciones.';
                    }
                    if ((int) $assignmentForm['project_id'] <= 0) {
                        $assignmentFormErrors[] = 'Proyecto no valido para quitar asignacion.';
                    }
                    if ((int) $assignmentForm['technician_user_id'] <= 0) {
                        $assignmentFormErrors[] = 'Tecnico no valido para quitar asignacion.';
                    }

                    if ($assignmentFormErrors === []) {
                        try {
                            $constructionDailyRepository->removeProjectAssignment(
                                (int) $assignmentForm['project_id'],
                                (int) $assignmentForm['technician_user_id']
                            );
                            flash('success', 'Asignacion eliminada correctamente.');
                            redirect_to('open_module', ['id' => $id, 'sheet' => 'assignments', 'project_id' => (int) $assignmentForm['project_id']]);
                        } catch (Throwable $exception) {
                            $assignmentFormErrors[] = 'No se pudo eliminar la asignacion: ' . $exception->getMessage();
                        }
                    }
                } else {
                    $form = [
                        'project_id' => (int) ($_POST['project_id'] ?? 0),
                        'work_date' => trim((string) ($_POST['work_date'] ?? '')),
                        'tasks_text' => trim((string) ($_POST['tasks_text'] ?? '')),
                        'technician_name' => $technicianDefaultName,
                        'geo_lat' => trim((string) ($_POST['geo_lat'] ?? '')),
                        'geo_lng' => trim((string) ($_POST['geo_lng'] ?? '')),
                        'geo_accuracy' => trim((string) ($_POST['geo_accuracy'] ?? '')),
                        'geo_source' => trim((string) ($_POST['geo_source'] ?? '')),
                        'activity_group' => $normalizeIndexedScalarRows($_POST['activity_group'] ?? []),
                        'activity_name' => $normalizeIndexedMultiRows($_POST['activity_name'] ?? []),
                        'activity_materials' => $normalizeIndexedMultiRows($_POST['activity_materials'] ?? []),
                        'activity_quantity' => $normalizeIndexedScalarRows($_POST['activity_quantity'] ?? []),
                        'activity_notes' => $normalizeIndexedScalarRows($_POST['activity_notes'] ?? []),
                    ];

                    if (!$canEditDaily) {
                        $reportFormErrors[] = 'Tu usuario no tiene permisos de edicion para cargar bitacoras.';
                    }
                    if ($projectsById === []) {
                        $reportFormErrors[] = 'No hay proyectos Zener disponibles para seleccionar.';
                    }

                    $projectId = (int) $form['project_id'];
                    $projectMeta = $projectsById[$projectId] ?? null;
                    if ($projectId <= 0 || !is_array($projectMeta)) {
                        $reportFormErrors[] = 'Debes seleccionar un proyecto valido de Zener.';
                    }
                    if ($form['tasks_text'] === '') {
                        $reportFormErrors[] = 'Debes ingresar las tareas del dia.';
                    }

                    $workDate = (string) $form['work_date'];
                    $workDateObj = \DateTimeImmutable::createFromFormat('Y-m-d', $workDate);
                    if (!$workDateObj || $workDateObj->format('Y-m-d') !== $workDate) {
                        $reportFormErrors[] = 'La fecha de trabajo no es valida.';
                    }

                    $geoLatRaw = str_replace(',', '.', (string) ($form['geo_lat'] ?? ''));
                    $geoLngRaw = str_replace(',', '.', (string) ($form['geo_lng'] ?? ''));
                    $geoAccuracyRaw = str_replace(',', '.', (string) ($form['geo_accuracy'] ?? ''));
                    $geoSource = trim((string) ($form['geo_source'] ?? ''));

                    $geoLat = null;
                    $geoLng = null;
                    $geoAccuracy = null;

                    if ($geoLatRaw === '' || $geoLngRaw === '') {
                        $reportFormErrors[] = 'La ubicacion georreferenciada es obligatoria para guardar.';
                    } else {
                        if (!is_numeric($geoLatRaw) || (float) $geoLatRaw < -90.0 || (float) $geoLatRaw > 90.0) {
                            $reportFormErrors[] = 'Latitud georreferenciada invalida.';
                        } else {
                            $geoLat = number_format((float) $geoLatRaw, 7, '.', '');
                        }

                        if (!is_numeric($geoLngRaw) || (float) $geoLngRaw < -180.0 || (float) $geoLngRaw > 180.0) {
                            $reportFormErrors[] = 'Longitud georreferenciada invalida.';
                        } else {
                            $geoLng = number_format((float) $geoLngRaw, 7, '.', '');
                        }
                    }

                    if ($geoAccuracyRaw !== '') {
                        if (!is_numeric($geoAccuracyRaw) || (float) $geoAccuracyRaw <= 0.0) {
                            $reportFormErrors[] = 'Precision de ubicacion invalida.';
                        } else {
                            $geoAccuracy = number_format(min((float) $geoAccuracyRaw, 99999.0), 2, '.', '');
                        }
                    }

                    if ($geoSource === '') {
                        $geoSource = 'browser_gps';
                    }

                    $groupRows = (array) ($form['activity_group'] ?? []);
                    $nameRows = (array) ($form['activity_name'] ?? []);
                    $materialRows = (array) ($form['activity_materials'] ?? []);
                    $qtyRows = (array) ($form['activity_quantity'] ?? []);
                    $noteRows = (array) ($form['activity_notes'] ?? []);
                    $rowIndexes = array_values(
                        array_unique(
                            array_map(
                                static fn ($value): int => (int) $value,
                                array_merge(
                                    array_keys($groupRows),
                                    array_keys($nameRows),
                                    array_keys($materialRows),
                                    array_keys($qtyRows),
                                    array_keys($noteRows)
                                )
                            )
                        )
                    );
                    sort($rowIndexes);

                    $activitiesPayload = [];
                    foreach ($rowIndexes as $index) {
                        $groupName = trim((string) ($groupRows[$index] ?? ''));
                        $activityNames = [];
                        foreach ((array) ($nameRows[$index] ?? []) as $value) {
                            $clean = trim((string) $value);
                            if ($clean !== '') {
                                $activityNames[] = $clean;
                            }
                        }
                        $activityNames = array_values(array_unique($activityNames));

                        $materialNames = [];
                        foreach ((array) ($materialRows[$index] ?? []) as $value) {
                            $clean = trim((string) $value);
                            if ($clean !== '') {
                                $materialNames[] = $clean;
                            }
                        }
                        $materialNames = array_values(array_unique($materialNames));

                        $quantityRaw = trim((string) ($qtyRows[$index] ?? ''));
                        $activityNotes = trim((string) ($noteRows[$index] ?? ''));

                        if (
                            $groupName === ''
                            && $activityNames === []
                            && $materialNames === []
                            && $quantityRaw === ''
                            && $activityNotes === ''
                        ) {
                            continue;
                        }

                        $quantityNormalized = str_replace(',', '.', $quantityRaw);
                        if ($groupName === '') {
                            $reportFormErrors[] = 'Cada actividad debe tener grupo.';
                            continue;
                        }
                        if ($activityNames === []) {
                            $reportFormErrors[] = 'Cada fila debe tener al menos una actividad.';
                            continue;
                        }
                        if (!is_numeric($quantityNormalized) || (float) $quantityNormalized <= 0) {
                            $reportFormErrors[] = 'Cada actividad debe tener cantidad mayor a cero.';
                            continue;
                        }
                        if (!isset($activityCatalogNamesByGroup[$groupName])) {
                            $reportFormErrors[] = 'El grupo seleccionado no existe en el catalogo de actividades.';
                            continue;
                        }

                        $materialsPayload = [];
                        $rowHasError = false;
                        foreach ($materialNames as $materialName) {
                            if (!isset($materialCatalogNamesByGroup[$groupName][$materialName])) {
                                $reportFormErrors[] = 'Hay materiales seleccionados que no pertenecen al grupo elegido.';
                                $rowHasError = true;
                                break;
                            }
                            $materialUnitLabel = (string) ($materialCatalogUnitByGroup[$groupName][$materialName] ?? '');
                            $materialsPayload[] = [
                                'material_name' => $materialName,
                                'quantity' => '1',
                                'unit_label' => $materialUnitLabel,
                            ];
                        }
                        if ($rowHasError) {
                            continue;
                        }

                        foreach ($activityNames as $activityName) {
                            if (!isset($activityCatalogNamesByGroup[$groupName][$activityName])) {
                                $reportFormErrors[] = 'Hay actividades seleccionadas que no pertenecen al grupo elegido.';
                                $rowHasError = true;
                                break;
                            }

                            $activitiesPayload[] = [
                                'group_name' => $groupName,
                                'activity_name' => $activityName,
                                'quantity' => $quantityNormalized,
                                'unit_label' => (string) ($activityCatalogUnitByGroup[$groupName][$activityName] ?? ''),
                                'notes' => $activityNotes,
                                'materials' => $materialsPayload,
                            ];
                        }
                        if ($rowHasError) {
                            continue;
                        }
                    }

                    if ($activitiesPayload === []) {
                        $reportFormErrors[] = 'Debes ingresar al menos una actividad con cantidad.';
                    }

                    if ($reportFormErrors === []) {
                        try {
                            $constructionDailyRepository->createReport(
                                [
                                    'project_id' => $projectId,
                                    'project_code' => (string) ($projectMeta['project_code'] ?? ''),
                                    'project_name' => (string) ($projectMeta['project_name'] ?? ''),
                                    'section_name' => 'General',
                                    'work_date' => (string) $form['work_date'],
                                    'tasks_text' => (string) $form['tasks_text'],
                                    'technician_user_id' => (int) ($currentUser['id'] ?? 0),
                                    'technician_name' => $technicianDefaultName,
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

                            flash('success', 'Bitacora diaria guardada correctamente.');
                            redirect_to('open_module', [
                                'id' => $id,
                                'sheet' => 'daily',
                                'project_id' => $projectId,
                            ]);
                        } catch (Throwable $exception) {
                            $reportFormErrors[] = 'No se pudo guardar el registro: ' . $exception->getMessage();
                        }
                    }
                }
            }

            $assignmentRecords = $canViewAssignments
                ? $constructionDailyRepository->projectAssignments($selectedProjectId)
                : [];

            $reports = $canViewReview
                ? $constructionDailyRepository->recentReports(180, $selectedProjectId)
                : [];
            if ($restrictProjectsToAssignments) {
                if ($assignedProjectIdsForCurrentUser === []) {
                    $reports = [];
                } else {
                    $allowedSet = array_fill_keys($assignedProjectIdsForCurrentUser, true);
                    $reports = array_values(array_filter(
                        $reports,
                        static function ($report) use ($allowedSet): bool {
                            if (!is_array($report)) {
                                return false;
                            }

                            $projectId = (int) ($report['project_id'] ?? 0);
                            return $projectId > 0 && isset($allowedSet[$projectId]);
                        }
                    ));
                }
            }

            render(
                'construction-daily',
                [
                    'module' => $module,
                    'modulePolicy' => $modulePolicy,
                    'projects' => $projects,
                    'activityGroups' => $activityGroups,
                    'activityCatalog' => $activityCatalog,
                    'activityCatalogByGroup' => $activityCatalogByGroup,
                    'materialCatalog' => $materialCatalog,
                    'materialCatalogByGroup' => $materialCatalogByGroup,
                    'assignmentRecords' => $assignmentRecords,
                    'technicians' => $technicians,
                    'selectedProjectId' => $selectedProjectId,
                    'reports' => $reports,
                    'sheet' => $sheet,
                    'availableSheets' => $availableSheets,
                    'form' => $form,
                    'restrictProjectsToAssignments' => $restrictProjectsToAssignments,
                    'assignedProjectIdsForCurrentUser' => $assignedProjectIdsForCurrentUser,
                    'reportFormErrors' => $reportFormErrors,
                    'catalogGroupForm' => $catalogGroupForm,
                    'catalogActivityForm' => $catalogActivityForm,
                    'catalogMaterialForm' => $catalogMaterialForm,
                    'assignmentForm' => $assignmentForm,
                    'catalogGroupFormErrors' => $catalogGroupFormErrors,
                    'catalogActivityFormErrors' => $catalogActivityFormErrors,
                    'catalogMaterialFormErrors' => $catalogMaterialFormErrors,
                    'assignmentFormErrors' => $assignmentFormErrors,
                    'canViewCatalog' => $canViewCatalog,
                    'canEditCatalog' => $canEditCatalog,
                    'canViewAssignments' => $canViewAssignments,
                    'canEditAssignments' => $canEditAssignments,
                    'canViewDaily' => $canViewDaily,
                    'canEditDaily' => $canEditDaily,
                    'canViewPhotos' => $canViewPhotos,
                    'canEditPhotos' => $canEditPhotos,
                    'canViewReview' => $canViewReview,
                ],
                'Modulo: ' . (string) ($module['name'] ?? ''),
                'dashboard',
                $appName,
                $currentUser
            );
        }

        if (in_array($moduleSlug, ['zener-ftth-fotos', 'ftth-fotos-zener', 'fotos-ftth-zener'], true)) {
            if (empty($modulePolicy['can_view_any'])) {
                flash('error', 'No tienes permisos para ver este modulo.');
                redirect_to('dashboard');
            }

            $canViewUpload = module_policy_can($modulePolicy, 'upload', 'view');
            $canEditUpload = module_policy_can($modulePolicy, 'upload', 'edit');
            $canViewGallery = module_policy_can($modulePolicy, 'gallery', 'view');
            $canEditGallery = module_policy_can($modulePolicy, 'gallery', 'edit');
            $canViewAssignments = module_policy_can($modulePolicy, 'assignments', 'view');
            $canEditAssignments = module_policy_can($modulePolicy, 'assignments', 'edit');
            if ($canEditUpload) {
                $canViewUpload = true;
            }
            if ($canEditGallery) {
                $canViewGallery = true;
            }
            if ($canEditAssignments) {
                $canViewAssignments = true;
            }

            if (!$canViewUpload && !$canViewGallery && !$canViewAssignments) {
                flash('error', 'Tu perfil no tiene alcance habilitado en Fotos FTTH Zener.');
                redirect_to('dashboard');
            }

            $availableSheets = [];
            if ($canViewUpload) {
                $availableSheets['upload'] = 'Subir fotos';
            }
            if ($canViewGallery) {
                $availableSheets['gallery'] = 'Galeria';
            }
            if ($canViewAssignments) {
                $availableSheets['assignments'] = 'Asignaciones';
            }

            $projects = $constructionDailyRepository->zenerProjects();
            $currentUserId = (int) ($currentUser['id'] ?? 0);
            $isPrivilegedUser = current_user_has_full_access($currentUser);
            $restrictProjectsToAssignments = !$isPrivilegedUser && !$canViewAssignments && !$canEditAssignments;
            $assignedProjectIdsForCurrentUser = [];
            if ($restrictProjectsToAssignments && $currentUserId > 0) {
                $assignedProjectIdsForCurrentUser = $constructionDailyRepository->assignedProjectIdsForTechnician($currentUserId);
                if ($assignedProjectIdsForCurrentUser !== []) {
                    $allowedProjectSet = array_fill_keys($assignedProjectIdsForCurrentUser, true);
                    $projects = array_values(array_filter(
                        $projects,
                        static function ($project) use ($allowedProjectSet): bool {
                            if (!is_array($project)) {
                                return false;
                            }

                            $projectId = (int) ($project['id'] ?? 0);
                            return $projectId > 0 && isset($allowedProjectSet[$projectId]);
                        }
                    ));
                } else {
                    $projects = [];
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

            $selectedProjectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
            if ($selectedProjectId > 0 && !isset($projectsById[$selectedProjectId])) {
                $selectedProjectId = 0;
            }

            $sectionOptions = [
                'general' => 'General',
                'avance' => 'Avance de obra',
                'obra_final' => 'Obra final',
                'calidad' => 'Calidad / Observaciones',
                'pre_entrega' => 'Pre entrega',
                'cierre' => 'Cierre',
            ];
            $selectedSectionKey = trim((string) ($_GET['section'] ?? $_POST['section'] ?? ''));
            if ($selectedSectionKey !== '' && !array_key_exists($selectedSectionKey, $sectionOptions)) {
                $selectedSectionKey = '';
            }

            $sheet = trim((string) ($_GET['sheet'] ?? $_POST['sheet'] ?? 'upload'));
            if ($sheet === '') {
                $sheet = 'upload';
            }
            if (!isset($availableSheets[$sheet])) {
                $firstSheet = array_key_first($availableSheets);
                $sheet = is_string($firstSheet) && $firstSheet !== '' ? $firstSheet : 'upload';
                if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                    $redirectParams = [
                        'id' => $id,
                        'sheet' => $sheet,
                    ];
                    if ($selectedProjectId > 0) {
                        $redirectParams['project_id'] = $selectedProjectId;
                    }
                    if ($selectedSectionKey !== '') {
                        $redirectParams['section'] = $selectedSectionKey;
                    }
                    redirect_to('open_module', $redirectParams);
                }
            }

            $galleryLimit = (int) ($_GET['limit'] ?? $_POST['limit'] ?? 120);
            if ($galleryLimit < 20) {
                $galleryLimit = 20;
            }
            if ($galleryLimit > 500) {
                $galleryLimit = 500;
            }

            $uploadFormErrors = [];
            $galleryFormErrors = [];
            $assignmentFormErrors = [];
            $uploadForm = [
                'project_id' => $selectedProjectId,
                'section_key' => $selectedSectionKey !== '' ? $selectedSectionKey : 'general',
                'caption' => '',
                'shot_at' => '',
                'geo_lat' => '',
                'geo_lng' => '',
                'geo_accuracy' => '',
                'geo_source' => '',
            ];
            $assignmentForm = [
                'project_id' => $selectedProjectId,
                'technician_user_id' => 0,
            ];

            $technicians = [];
            $techniciansById = [];
            foreach ($userRepository->all() as $userRow) {
                if (!is_array($userRow)) {
                    continue;
                }

                $userId = (int) ($userRow['id'] ?? 0);
                if ($userId <= 0) {
                    continue;
                }
                if ((int) ($userRow['is_active'] ?? 0) !== 1) {
                    continue;
                }
                if ((int) ($userRow['is_admin'] ?? 0) === 1) {
                    continue;
                }

                $technicians[] = $userRow;
                $techniciansById[$userId] = $userRow;
            }

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $formKind = trim((string) ($_POST['form_kind'] ?? 'photo_upload'));
                if (!verify_csrf($_POST['csrf_token'] ?? null)) {
                    if ($formKind === 'photo_delete') {
                        $galleryFormErrors[] = 'Token de seguridad invalido.';
                    } elseif ($formKind === 'assignment_add' || $formKind === 'assignment_remove') {
                        $assignmentFormErrors[] = 'Token de seguridad invalido.';
                    } else {
                        $uploadFormErrors[] = 'Token de seguridad invalido.';
                    }
                } elseif ($formKind === 'assignment_add') {
                    $sheet = 'assignments';
                    $assignmentForm = [
                        'project_id' => (int) ($_POST['assignment_project_id'] ?? 0),
                        'technician_user_id' => (int) ($_POST['assignment_technician_user_id'] ?? 0),
                    ];

                    if (!$canEditAssignments) {
                        $assignmentFormErrors[] = 'No tienes permisos para asignar proyectos.';
                    }
                    if ((int) $assignmentForm['project_id'] <= 0 || !isset($projectsById[(int) $assignmentForm['project_id']])) {
                        $assignmentFormErrors[] = 'Debes seleccionar un proyecto valido.';
                    }
                    if ((int) $assignmentForm['technician_user_id'] <= 0 || !isset($techniciansById[(int) $assignmentForm['technician_user_id']])) {
                        $assignmentFormErrors[] = 'Debes seleccionar un tecnico valido.';
                    }

                    if ($assignmentFormErrors === []) {
                        try {
                            $constructionDailyRepository->assignProjectToTechnician(
                                (int) $assignmentForm['project_id'],
                                (int) $assignmentForm['technician_user_id'],
                                (int) ($currentUser['id'] ?? 0)
                            );
                            flash('success', 'Asignacion guardada correctamente.');
                            redirect_to('open_module', ['id' => $id, 'sheet' => 'assignments', 'project_id' => (int) $assignmentForm['project_id']]);
                        } catch (Throwable $exception) {
                            $assignmentFormErrors[] = 'No se pudo guardar la asignacion: ' . $exception->getMessage();
                        }
                    }
                } elseif ($formKind === 'assignment_remove') {
                    $sheet = 'assignments';
                    $assignmentForm = [
                        'project_id' => (int) ($_POST['assignment_project_id'] ?? 0),
                        'technician_user_id' => (int) ($_POST['assignment_technician_user_id'] ?? 0),
                    ];

                    if (!$canEditAssignments) {
                        $assignmentFormErrors[] = 'No tienes permisos para quitar asignaciones.';
                    }
                    if ((int) $assignmentForm['project_id'] <= 0) {
                        $assignmentFormErrors[] = 'Proyecto no valido para quitar asignacion.';
                    }
                    if ((int) $assignmentForm['technician_user_id'] <= 0) {
                        $assignmentFormErrors[] = 'Tecnico no valido para quitar asignacion.';
                    }

                    if ($assignmentFormErrors === []) {
                        try {
                            $constructionDailyRepository->removeProjectAssignment(
                                (int) $assignmentForm['project_id'],
                                (int) $assignmentForm['technician_user_id']
                            );
                            flash('success', 'Asignacion eliminada correctamente.');
                            redirect_to('open_module', ['id' => $id, 'sheet' => 'assignments', 'project_id' => (int) $assignmentForm['project_id']]);
                        } catch (Throwable $exception) {
                            $assignmentFormErrors[] = 'No se pudo eliminar la asignacion: ' . $exception->getMessage();
                        }
                    }
                } elseif ($formKind === 'photo_delete') {
                    $sheet = 'gallery';
                    $photoId = (int) ($_POST['photo_id'] ?? 0);
                    if (!$canEditGallery) {
                        $galleryFormErrors[] = 'No tienes permisos para eliminar registros de fotos.';
                    }
                    if ($photoId <= 0) {
                        $galleryFormErrors[] = 'Foto invalida para eliminar.';
                    }

                    $photoRow = null;
                    if ($galleryFormErrors === []) {
                        $photoRow = $ftthProjectPhotoRepository->photoById($photoId);
                        if (!is_array($photoRow)) {
                            $galleryFormErrors[] = 'La foto ya no existe en la base de datos.';
                        }
                    }

                    if ($galleryFormErrors === [] && is_array($photoRow)) {
                        $photoProjectId = (int) ($photoRow['project_id'] ?? 0);
                        if (
                            $restrictProjectsToAssignments
                            && !in_array($photoProjectId, $assignedProjectIdsForCurrentUser, true)
                        ) {
                            $galleryFormErrors[] = 'No puedes eliminar fotos de un proyecto no asignado a tu usuario.';
                        }
                    }

                    if ($galleryFormErrors === []) {
                        $deleted = $ftthProjectPhotoRepository->deletePhoto($photoId);
                        if ($deleted) {
                            flash('success', 'Registro de foto eliminado de la galeria.');
                        } else {
                            flash('error', 'No se encontro el registro para eliminar.');
                        }
                        $redirectParams = [
                            'id' => $id,
                            'sheet' => 'gallery',
                        ];
                        if ($selectedProjectId > 0) {
                            $redirectParams['project_id'] = $selectedProjectId;
                        }
                        if ($selectedSectionKey !== '') {
                            $redirectParams['section'] = $selectedSectionKey;
                        }
                        redirect_to('open_module', $redirectParams);
                    }
                } else {
                    $sheet = 'upload';
                    $uploadForm = [
                        'project_id' => (int) ($_POST['project_id'] ?? 0),
                        'section_key' => trim((string) ($_POST['section_key'] ?? 'general')),
                        'caption' => trim((string) ($_POST['caption'] ?? '')),
                        'shot_at' => trim((string) ($_POST['shot_at'] ?? '')),
                        'geo_lat' => trim((string) ($_POST['geo_lat'] ?? '')),
                        'geo_lng' => trim((string) ($_POST['geo_lng'] ?? '')),
                        'geo_accuracy' => trim((string) ($_POST['geo_accuracy'] ?? '')),
                        'geo_source' => trim((string) ($_POST['geo_source'] ?? '')),
                    ];

                    if (!$canEditUpload) {
                        $uploadFormErrors[] = 'No tienes permisos para subir fotos.';
                    }

                    $projectId = (int) ($uploadForm['project_id'] ?? 0);
                    $projectMeta = $projectsById[$projectId] ?? null;
                    if ($projectId <= 0 || !is_array($projectMeta)) {
                        $uploadFormErrors[] = 'Debes seleccionar un proyecto valido.';
                    }

                    $sectionKey = (string) ($uploadForm['section_key'] ?? '');
                    if (!array_key_exists($sectionKey, $sectionOptions)) {
                        $uploadFormErrors[] = 'Debes seleccionar una seccion valida para clasificar las fotos.';
                    }

                    $shotAtRaw = (string) ($uploadForm['shot_at'] ?? '');
                    $shotAtNormalized = '';
                    if ($shotAtRaw !== '') {
                        $shotAtValue = str_replace('T', ' ', $shotAtRaw);
                        $shotAtTs = strtotime($shotAtValue);
                        if ($shotAtTs === false) {
                            $uploadFormErrors[] = 'Fecha/hora de captura invalida.';
                        } else {
                            $shotAtNormalized = date('Y-m-d H:i:s', $shotAtTs);
                        }
                    }

                    $files = normalize_uploaded_files('ftth_photos');
                    $uploadCandidates = [];
                    foreach ($files as $fileRow) {
                        if (!is_array($fileRow)) {
                            continue;
                        }
                        if ((int) ($fileRow['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                            continue;
                        }
                        $uploadCandidates[] = $fileRow;
                    }

                    if ($uploadCandidates === []) {
                        $uploadFormErrors[] = 'Debes seleccionar al menos una foto para subir.';
                    } elseif (count($uploadCandidates) > 10) {
                        $uploadFormErrors[] = 'El maximo por carga es 10 fotos.';
                    }

                    $geoLatInput = str_replace(',', '.', (string) ($uploadForm['geo_lat'] ?? ''));
                    $geoLngInput = str_replace(',', '.', (string) ($uploadForm['geo_lng'] ?? ''));
                    $geoAccuracyInput = str_replace(',', '.', (string) ($uploadForm['geo_accuracy'] ?? ''));
                    $geoSourceInput = trim((string) ($uploadForm['geo_source'] ?? ''));
                    $geoLat = '';
                    $geoLng = '';
                    $geoAccuracy = '';
                    if ($geoLatInput !== '' && $geoLngInput !== '') {
                        if (is_numeric($geoLatInput) && is_numeric($geoLngInput)) {
                            $latValue = (float) $geoLatInput;
                            $lngValue = (float) $geoLngInput;
                            if ($latValue >= -90.0 && $latValue <= 90.0 && $lngValue >= -180.0 && $lngValue <= 180.0) {
                                $geoLat = number_format($latValue, 7, '.', '');
                                $geoLng = number_format($lngValue, 7, '.', '');
                            }
                        }
                    }
                    if ($geoAccuracyInput !== '' && is_numeric($geoAccuracyInput)) {
                        $accuracyValue = (float) $geoAccuracyInput;
                        if ($accuracyValue > 0.0) {
                            $geoAccuracy = number_format(min($accuracyValue, 99999.0), 2, '.', '');
                        }
                    }
                    if ($geoSourceInput === '') {
                        $geoSourceInput = 'browser_gps';
                    }

                    $driveUploader = null;
                    if ($uploadFormErrors === []) {
                        $driveUploader = new ConstructionDriveUploader($config['drive'] ?? [], $constructionDailyRepository);
                        $driveIssue = $driveUploader->configurationIssue();
                        if ($driveIssue !== null) {
                            $uploadFormErrors[] = $driveIssue;
                        }
                    }

                    if ($uploadFormErrors === [] && $driveUploader instanceof ConstructionDriveUploader && is_array($projectMeta)) {
                        $uploadedCount = 0;
                        $warningMessages = [];
                        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
                        foreach ($uploadCandidates as $fileRow) {
                            $originalName = trim((string) ($fileRow['name'] ?? 'foto.jpg'));
                            $tmpName = (string) ($fileRow['tmp_name'] ?? '');
                            $errorCode = (int) ($fileRow['error'] ?? UPLOAD_ERR_NO_FILE);
                            $sizeBytes = (int) ($fileRow['size'] ?? 0);

                            if ($errorCode !== UPLOAD_ERR_OK) {
                                $warningMessages[] = 'No se pudo cargar "' . $originalName . '" (codigo ' . $errorCode . ').';
                                continue;
                            }
                            if ($tmpName === '' || !is_uploaded_file($tmpName)) {
                                $warningMessages[] = 'El archivo "' . $originalName . '" no es valido en el servidor.';
                                continue;
                            }
                            if ($sizeBytes <= 0) {
                                $warningMessages[] = 'El archivo "' . $originalName . '" esta vacio.';
                                continue;
                            }
                            if ($sizeBytes > (25 * 1024 * 1024)) {
                                $warningMessages[] = 'El archivo "' . $originalName . '" supera 25 MB.';
                                continue;
                            }

                            $detectedMime = '';
                            if ($finfo !== false) {
                                $finfoValue = finfo_file($finfo, $tmpName);
                                if (is_string($finfoValue)) {
                                    $detectedMime = strtolower(trim($finfoValue));
                                }
                            }
                            if ($detectedMime === '') {
                                $detectedMime = strtolower(trim((string) ($fileRow['type'] ?? '')));
                            }
                            if (!str_starts_with($detectedMime, 'image/')) {
                                $warningMessages[] = 'El archivo "' . $originalName . '" no es imagen valida.';
                                continue;
                            }

                            $exifGeo = photo_exif_location($tmpName);
                            $photoLat = $geoLat !== '' ? $geoLat : (($exifGeo['lat'] ?? null) !== null ? number_format((float) $exifGeo['lat'], 7, '.', '') : null);
                            $photoLng = $geoLng !== '' ? $geoLng : (($exifGeo['lng'] ?? null) !== null ? number_format((float) $exifGeo['lng'], 7, '.', '') : null);
                            $photoSource = ($geoLat !== '' && $geoLng !== '')
                                ? $geoSourceInput
                                : (trim((string) ($exifGeo['source'] ?? '')) ?: 'file_upload');

                            try {
                                $uploaded = $driveUploader->uploadProjectPhoto(
                                    $projectMeta,
                                    $tmpName,
                                    $originalName !== '' ? $originalName : ('foto_' . date('Ymd_His') . '.jpg'),
                                    $detectedMime
                                );

                                $ftthProjectPhotoRepository->createPhoto([
                                    'project_id' => (int) ($projectMeta['id'] ?? 0),
                                    'project_code' => (string) ($projectMeta['project_code'] ?? ''),
                                    'project_name' => (string) ($projectMeta['project_name'] ?? ''),
                                    'section_key' => $sectionKey,
                                    'section_label' => (string) ($sectionOptions[$sectionKey] ?? $sectionKey),
                                    'caption' => (string) ($uploadForm['caption'] ?? ''),
                                    'drive_url' => (string) ($uploaded['drive_url'] ?? ''),
                                    'drive_file_id' => (string) ($uploaded['drive_file_id'] ?? ''),
                                    'drive_folder_id' => (string) ($uploaded['drive_folder_id'] ?? ''),
                                    'drive_folder_name' => (string) ($uploaded['drive_folder_name'] ?? ''),
                                    'drive_folder_url' => (string) ($uploaded['drive_folder_url'] ?? ''),
                                    'mime_type' => $detectedMime,
                                    'file_size_bytes' => $sizeBytes,
                                    'shot_at' => $shotAtNormalized,
                                    'location_lat' => $photoLat,
                                    'location_lng' => $photoLng,
                                    'location_accuracy_m' => $geoAccuracy !== '' ? $geoAccuracy : null,
                                    'location_source' => $photoSource,
                                    'uploaded_by_user_id' => (int) ($currentUser['id'] ?? 0),
                                    'uploaded_by_name' => (string) ($currentUser['name'] ?? ''),
                                    'uploaded_by_email' => (string) ($currentUser['email'] ?? ''),
                                ]);

                                $uploadedCount++;
                            } catch (Throwable $exception) {
                                $warningMessages[] = 'Error en "' . ($originalName !== '' ? $originalName : 'archivo') . '": ' . $exception->getMessage();
                            }
                        }

                        if ($finfo !== false) {
                            finfo_close($finfo);
                        }

                        if ($uploadedCount > 0) {
                            flash('success', 'Fotos cargadas correctamente: ' . $uploadedCount . '.');
                            if ($warningMessages !== []) {
                                flash('error', 'Algunas fotos no se cargaron: ' . implode(' | ', array_slice($warningMessages, 0, 3)));
                            }
                            $redirectParams = [
                                'id' => $id,
                                'sheet' => 'gallery',
                                'project_id' => (int) ($projectMeta['id'] ?? 0),
                            ];
                            if ($sectionKey !== '') {
                                $redirectParams['section'] = $sectionKey;
                            }
                            redirect_to('open_module', $redirectParams);
                        }

                        if ($warningMessages !== []) {
                            $uploadFormErrors[] = implode(' | ', array_slice($warningMessages, 0, 3));
                        } else {
                            $uploadFormErrors[] = 'No se pudo subir ninguna foto.';
                        }
                    }
                }
            }

            $photos = [];
            $photosSummary = [
                'total_photos' => 0,
                'total_projects' => 0,
                'last_upload_at' => null,
            ];
            if ($canViewGallery) {
                if ($restrictProjectsToAssignments && $assignedProjectIdsForCurrentUser === []) {
                    $photos = [];
                    $photosSummary = [
                        'total_photos' => 0,
                        'total_projects' => 0,
                        'last_upload_at' => null,
                    ];
                } else {
                    $allowedProjectIdsForQuery = $restrictProjectsToAssignments ? $assignedProjectIdsForCurrentUser : [];
                    $photos = $ftthProjectPhotoRepository->recentPhotos(
                        $galleryLimit,
                        $selectedProjectId,
                        $selectedSectionKey,
                        $allowedProjectIdsForQuery
                    );
                    $photosSummary = $ftthProjectPhotoRepository->summary(
                        $selectedProjectId,
                        $allowedProjectIdsForQuery
                    );
                }
            }
            $assignmentRecords = $canViewAssignments
                ? $constructionDailyRepository->projectAssignments($selectedProjectId)
                : [];

            render(
                'zener-ftth-photos-module',
                [
                    'module' => $module,
                    'modulePolicy' => $modulePolicy,
                    'projects' => $projects,
                    'selectedProjectId' => $selectedProjectId,
                    'selectedSectionKey' => $selectedSectionKey,
                    'sectionOptions' => $sectionOptions,
                    'sheet' => $sheet,
                    'availableSheets' => $availableSheets,
                    'uploadForm' => $uploadForm,
                    'uploadFormErrors' => $uploadFormErrors,
                    'galleryFormErrors' => $galleryFormErrors,
                    'photos' => $photos,
                    'photosSummary' => $photosSummary,
                    'galleryLimit' => $galleryLimit,
                    'assignmentRecords' => $assignmentRecords,
                    'assignmentForm' => $assignmentForm,
                    'assignmentFormErrors' => $assignmentFormErrors,
                    'technicians' => $technicians,
                    'restrictProjectsToAssignments' => $restrictProjectsToAssignments,
                    'assignedProjectIdsForCurrentUser' => $assignedProjectIdsForCurrentUser,
                    'canViewUpload' => $canViewUpload,
                    'canEditUpload' => $canEditUpload,
                    'canViewGallery' => $canViewGallery,
                    'canEditGallery' => $canEditGallery,
                    'canViewAssignments' => $canViewAssignments,
                    'canEditAssignments' => $canEditAssignments,
                ],
                'Modulo: ' . (string) ($module['name'] ?? ''),
                'dashboard',
                $appName,
                $currentUser
            );
        }

        if (($module['type'] ?? 'internal') === 'external') {
            $externalUrl = trim((string) ($module['external_url'] ?? ''));
            if ($externalUrl !== '') {
                header('Location: ' . $externalUrl);
                exit;
            }
        }

        render(
            'internal-module',
            [
                'module' => $module,
            ],
            'Modulo: ' . (string) ($module['name'] ?? ''),
            'dashboard',
            $appName,
            $currentUser
        );

    case 'users':
        require_admin($currentUser);
        $users = $userRepository->all();
        render(
            'users',
            [
                'users' => $users,
            ],
            'Usuarios y permisos',
            'admin',
            $appName,
            $currentUser
        );

    case 'access_logs':
        require_admin($currentUser);
        $users = $userRepository->all();
        $filters = [
            'user_id' => (int) ($_GET['user_id'] ?? 0),
            'event_key' => trim((string) ($_GET['event_key'] ?? '')),
            'query' => trim((string) ($_GET['q'] ?? '')),
            'date_from' => trim((string) ($_GET['date_from'] ?? '')),
            'date_to' => trim((string) ($_GET['date_to'] ?? '')),
        ];
        $limit = (int) ($_GET['limit'] ?? 400);
        $safeLimit = max(50, min($limit, 2000));
        $accessLogs = $accessLogRepository->search($filters, $safeLimit);
        render(
            'access-logs',
            [
                'users' => $users,
                'filters' => $filters,
                'limit' => $safeLimit,
                'eventLabels' => AccessLogRepository::eventLabelMap(),
                'accessLogs' => $accessLogs,
            ],
            'Accesos de usuarios',
            'admin',
            $appName,
            $currentUser
        );

    case 'user_create':
        require_admin($currentUser);
        $errors = [];
        $modules = $moduleRepository->active();
        $moduleScopeCatalog = module_scope_catalog($modules);
        $selectedPermissionIds = [];
        $selectedScopePermissions = [];
        $userForm = [
            'name' => '',
            'email' => '',
            'password' => '',
            'avatar_seed' => '',
            'is_admin' => 0,
            'is_super_user' => 0,
            'is_active' => 1,
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf($_POST['csrf_token'] ?? null)) {
                $errors[] = 'Token de seguridad invalido.';
            } else {
                $userForm = [
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
                    'password' => (string) ($_POST['password'] ?? ''),
                    'avatar_seed' => '',
                    'is_admin' => isset($_POST['is_admin']) ? 1 : 0,
                    'is_super_user' => isset($_POST['is_super_user']) ? 1 : 0,
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                ];

                $selectedPermissionIds = array_values(
                    array_unique(
                        array_map('intval', (array) ($_POST['module_permissions'] ?? []))
                    )
                );
                $selectedScopePermissions = normalize_scope_permissions_input(
                    (array) ($_POST['scope_permissions'] ?? []),
                    $moduleScopeCatalog,
                    $selectedPermissionIds
                );

                if ($userForm['name'] === '') {
                    $errors[] = 'El nombre es obligatorio.';
                }
                if ($userForm['email'] === '' || filter_var($userForm['email'], FILTER_VALIDATE_EMAIL) === false) {
                    $errors[] = 'Ingresa un correo valido.';
                }
                if (strlen($userForm['password']) < 6) {
                    $errors[] = 'La contrasena debe tener al menos 6 caracteres.';
                }

                if ($errors === []) {
                    try {
                        $newUserId = $userRepository->create($userForm);
                        $allModuleIds = array_values(array_map(
                            static fn(array $module): int => (int) ($module['id'] ?? 0),
                            $modules
                        ));
                        if ((int) $userForm['is_admin'] === 0 && (int) $userForm['is_super_user'] === 0) {
                            $userRepository->syncPermissions($newUserId, $selectedPermissionIds);
                            $permissionRepository->syncScopePermissions($newUserId, $selectedScopePermissions);
                        } elseif ((int) $userForm['is_super_user'] === 1) {
                            $userRepository->syncPermissions($newUserId, $allModuleIds);
                            $permissionRepository->syncScopePermissions($newUserId, []);
                        } else {
                            $userRepository->syncPermissions($newUserId, []);
                            $permissionRepository->syncScopePermissions($newUserId, []);
                        }
                        flash('success', 'Usuario creado correctamente.');
                        redirect_to('users');
                    } catch (Throwable $exception) {
                        $errors[] = user_form_error_message(
                            $exception,
                            'No se pudo crear el usuario.'
                        );
                    }
                }
            }
        }

        render(
            'user-form',
            [
                'errors' => $errors,
                'mode' => 'create',
                'userForm' => $userForm,
                'modules' => $modules,
                'selectedPermissionIds' => $selectedPermissionIds,
                'moduleScopeCatalog' => $moduleScopeCatalog,
                'selectedScopePermissions' => $selectedScopePermissions,
                'currentUserId' => (int) ($currentUser['id'] ?? 0),
            ],
            'Nuevo usuario',
            'admin',
            $appName,
            $currentUser
        );

    case 'user_edit':
        require_admin($currentUser);
        $id = (int) ($_GET['id'] ?? 0);
        $foundUser = $userRepository->find($id);
        if ($foundUser === null) {
            flash('error', 'Usuario no encontrado.');
            redirect_to('users');
        }

        $errors = [];
        $modules = $moduleRepository->active();
        $moduleScopeCatalog = module_scope_catalog($modules);
        $selectedPermissionIds = $userRepository->permissionModuleIds($id);
        $selectedScopePermissions = $permissionRepository->scopePermissionsByModule($id);
        if ((int) ($foundUser['is_super_user'] ?? 0) === 1) {
            $selectedPermissionIds = array_values(array_map(
                static fn(array $module): int => (int) ($module['id'] ?? 0),
                $modules
            ));
        }
        $userForm = [
            'name' => (string) ($foundUser['name'] ?? ''),
            'email' => (string) ($foundUser['email'] ?? ''),
            'password' => '',
            'avatar_seed' => (string) ($foundUser['avatar_seed'] ?? ''),
            'is_admin' => (int) ($foundUser['is_admin'] ?? 0),
            'is_super_user' => (int) ($foundUser['is_super_user'] ?? 0),
            'is_active' => (int) ($foundUser['is_active'] ?? 1),
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!verify_csrf($_POST['csrf_token'] ?? null)) {
                $errors[] = 'Token de seguridad invalido.';
            } else {
                $userForm = [
                    'name' => trim((string) ($_POST['name'] ?? '')),
                    'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
                    'password' => (string) ($_POST['password'] ?? ''),
                    'avatar_seed' => (string) ($foundUser['avatar_seed'] ?? ''),
                    'is_admin' => isset($_POST['is_admin']) ? 1 : 0,
                    'is_super_user' => isset($_POST['is_super_user']) ? 1 : 0,
                    'is_active' => isset($_POST['is_active']) ? 1 : 0,
                ];

                $selectedPermissionIds = array_values(
                    array_unique(
                        array_map('intval', (array) ($_POST['module_permissions'] ?? []))
                    )
                );
                $selectedScopePermissions = normalize_scope_permissions_input(
                    (array) ($_POST['scope_permissions'] ?? []),
                    $moduleScopeCatalog,
                    $selectedPermissionIds
                );

                if ($userForm['name'] === '') {
                    $errors[] = 'El nombre es obligatorio.';
                }
                if ($userForm['email'] === '' || filter_var($userForm['email'], FILTER_VALIDATE_EMAIL) === false) {
                    $errors[] = 'Ingresa un correo valido.';
                }
                if ($userForm['password'] !== '' && strlen($userForm['password']) < 6) {
                    $errors[] = 'La contrasena debe tener al menos 6 caracteres.';
                }

                $currentUserId = (int) ($currentUser['id'] ?? 0);
                if ($id === $currentUserId && (int) $userForm['is_admin'] !== 1) {
                    $errors[] = 'No puedes quitarte tu propio rol admin.';
                }
                if ($id === $currentUserId && (int) $userForm['is_active'] !== 1) {
                    $errors[] = 'No puedes desactivar tu propio usuario.';
                }

                if ($errors === []) {
                    try {
                        $userRepository->update($id, $userForm);
                        $allModuleIds = array_values(array_map(
                            static fn(array $module): int => (int) ($module['id'] ?? 0),
                            $modules
                        ));
                        if ((int) $userForm['is_admin'] === 0 && (int) $userForm['is_super_user'] === 0) {
                            $userRepository->syncPermissions($id, $selectedPermissionIds);
                            $permissionRepository->syncScopePermissions($id, $selectedScopePermissions);
                        } elseif ((int) $userForm['is_super_user'] === 1) {
                            $userRepository->syncPermissions($id, $allModuleIds);
                            $permissionRepository->syncScopePermissions($id, []);
                        } else {
                            $userRepository->syncPermissions($id, []);
                            $permissionRepository->syncScopePermissions($id, []);
                        }

                        if ($id === $currentUserId) {
                            $refreshedUser = $userRepository->find($id);
                            $refreshedAvatarSeed = avatar_seed(
                                (string) ($refreshedUser['email'] ?? $userForm['email']),
                                $id,
                                (string) ($refreshedUser['avatar_seed'] ?? '')
                            );
                            $_SESSION['auth_user']['name'] = $userForm['name'];
                            $_SESSION['auth_user']['email'] = $userForm['email'];
                            $_SESSION['auth_user']['avatar_seed'] = $refreshedAvatarSeed;
                            $_SESSION['auth_user']['is_admin'] = (int) $userForm['is_admin'];
                            $_SESSION['auth_user']['is_super_user'] = (int) $userForm['is_super_user'];
                            $_SESSION['auth_user']['is_active'] = (int) $userForm['is_active'];
                        }

                        flash('success', 'Usuario actualizado.');
                        redirect_to('users');
                    } catch (Throwable $exception) {
                        $errors[] = user_form_error_message(
                            $exception,
                            'No se pudo actualizar el usuario.'
                        );
                    }
                }
            }
        }

        render(
            'user-form',
            [
                'errors' => $errors,
                'mode' => 'edit',
                'userForm' => $userForm,
                'modules' => $modules,
                'selectedPermissionIds' => $selectedPermissionIds,
                'moduleScopeCatalog' => $moduleScopeCatalog,
                'selectedScopePermissions' => $selectedScopePermissions,
                'userId' => $id,
                'currentUserId' => (int) ($currentUser['id'] ?? 0),
            ],
            'Editar usuario',
            'admin',
            $appName,
            $currentUser
        );

    case 'user_delete':
        require_admin($currentUser);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? null)) {
            flash('error', 'Solicitud invalida para eliminar usuario.');
            redirect_to('users');
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            flash('error', 'Usuario invalido.');
            redirect_to('users');
        }

        if ($id === (int) ($currentUser['id'] ?? 0)) {
            flash('error', 'No puedes eliminar tu propio usuario.');
            redirect_to('users');
        }

        try {
            $userRepository->delete($id);
            flash('success', 'Usuario eliminado.');
        } catch (Throwable $exception) {
            flash('error', $exception->getMessage());
        }
        redirect_to('users');

    default:
        redirect_to('dashboard');
}
