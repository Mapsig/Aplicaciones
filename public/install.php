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
    if (!isset($_SESSION['install_csrf']) || !is_string($_SESSION['install_csrf'])) {
        $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['install_csrf'];
}

function verify_csrf(?string $token): bool
{
    $sessionToken = $_SESSION['install_csrf'] ?? '';
    return is_string($sessionToken) && is_string($token) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

$errors = [];
$success = [];

try {
    $db = new Database($config['db']);
    $pdo = $db->pdo();
} catch (Throwable $exception) {
    $errors[] = $exception->getMessage();
    $pdo = null;
}

if ($pdo !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminName = trim((string) ($_POST['admin_name'] ?? ''));
    $adminEmail = trim((string) ($_POST['admin_email'] ?? ''));
    $adminPassword = (string) ($_POST['admin_password'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Token de seguridad invalido.';
    }
    if ($adminName === '') {
        $errors[] = 'Ingresa un nombre para el administrador.';
    }
    if ($adminEmail === '' || filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Ingresa un correo valido.';
    }
    if (strlen($adminPassword) < 6) {
        $errors[] = 'La contrasena debe tener al menos 6 caracteres.';
    }

    if ($errors === []) {
        try {
            $schemaPath = __DIR__ . '/../database/schema.sql';
            $schemaSql = file_get_contents($schemaPath);
            if ($schemaSql === false) {
                throw new RuntimeException('No se pudo leer database/schema.sql');
            }

            $pdo->exec($schemaSql);

            $countStmt = $pdo->query('SELECT COUNT(*) FROM users');
            $usersCount = (int) $countStmt->fetchColumn();

            if ($usersCount === 0) {
                $insertAdmin = $pdo->prepare(
                    'INSERT INTO users (name, email, password_hash, avatar_seed, is_admin, is_super_user, is_active)
                     VALUES (:name, :email, :password_hash, :avatar_seed, 1, 0, 1)'
                );
                $adminAvatarSeed = substr(sha1('admin:' . strtolower($adminEmail) . ':' . date('Y-m-d H:i:s')), 0, 16);
                $insertAdmin->execute([
                    'name' => $adminName,
                    'email' => strtolower($adminEmail),
                    'password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
                    'avatar_seed' => $adminAvatarSeed,
                ]);
            }

            $modulesCountStmt = $pdo->query('SELECT COUNT(*) FROM modules');
            $modulesCount = (int) $modulesCountStmt->fetchColumn();
            if ($modulesCount === 0) {
                $pdo->exec(
                    "INSERT INTO modules (name, slug, description, type, external_url, icon, position, is_active) VALUES
                    ('Ventas', 'ventas', 'Modulo para gestionar ventas unificadas', 'internal', NULL, 'cart', 1, 1),
                    ('Inventario', 'inventario', 'Modulo para stock y productos', 'internal', NULL, 'box', 2, 1),
                    ('Control Gastos', 'control-gastos', 'Modulo interno de control de gastos en PHP + MySQL', 'internal', NULL, 'chart', 3, 1),
                    ('Gestion de Empalmes Electricos', 'gestion-empalmes-electricos', 'Modulo interno de control de empalmes en PHP + MySQL', 'internal', NULL, 'bolt', 4, 1),
                    ('Zener FTTH PMO', 'zener-ftth-pmo', 'Modulo interno PMO FTTH de Zener en PHP + MySQL', 'internal', NULL, 'network', 5, 1),
                    ('Construccion diaria', 'construccion-diaria', 'Bitacora diaria de tecnicos con fotos en Drive por proyecto Zener', 'internal', NULL, 'hard-hat', 6, 1),
                    ('Solicitud Etiquetas IMS', 'solicitud-etiquetas', 'Formulario y base de datos para solicitud de etiquetas IMS', 'internal', NULL, 'tag', 7, 1)"
                );
            }

            // Ensure an admin exists for first user in legacy setups.
            $pdo->exec('UPDATE users SET is_admin = 1 WHERE id = 1');

            $success[] = 'Instalacion completada. Ya puedes entrar en index.php con el usuario administrador.';
        } catch (Throwable $exception) {
            $errors[] = 'No se pudo completar la instalacion: ' . $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalador - <?= h((string) ($config['app_name'] ?? 'App Unificada')) ?></title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f6f7f9; margin: 0; }
        .container { max-width: 720px; margin: 2rem auto; background: #fff; padding: 1.5rem; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); }
        h1 { margin-top: 0; }
        .alert { padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .alert.error { background: #ffe3e3; color: #a20f0f; }
        .alert.success { background: #ddf9e5; color: #0f7a34; }
        label { display: block; margin-bottom: 0.35rem; font-weight: 600; }
        input { width: 100%; box-sizing: border-box; padding: 0.7rem; border: 1px solid #cfd4db; border-radius: 8px; margin-bottom: 1rem; }
        button { background: #1e6fd9; color: #fff; border: 0; border-radius: 8px; padding: 0.7rem 1.2rem; cursor: pointer; }
        p.meta { color: #4f5d73; font-size: 0.95rem; }
        code { background: #eff3f7; padding: 0.15rem 0.35rem; border-radius: 4px; }
    </style>
</head>
<body>
<div class="container">
    <h1>Instalador de App Unificada</h1>
    <p class="meta">Este paso crea tablas y el usuario administrador en MySQL.</p>
    <p class="meta">Si cambiaste variables, verifica primero el archivo <code>.env</code>.</p>

    <?php foreach ($errors as $error): ?>
        <div class="alert error"><?= h($error) ?></div>
    <?php endforeach; ?>

    <?php foreach ($success as $message): ?>
        <div class="alert success"><?= h($message) ?></div>
    <?php endforeach; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

        <label for="admin_name">Nombre administrador</label>
        <input id="admin_name" name="admin_name" type="text" required value="<?= h((string) ($_POST['admin_name'] ?? 'Admin')) ?>">

        <label for="admin_email">Correo administrador</label>
        <input id="admin_email" name="admin_email" type="email" required value="<?= h((string) ($_POST['admin_email'] ?? 'admin@example.com')) ?>">

        <label for="admin_password">Contrasena administrador</label>
        <input id="admin_password" name="admin_password" type="password" minlength="6" required>

        <button type="submit">Instalar ahora</button>
    </form>
</div>
</body>
</html>
