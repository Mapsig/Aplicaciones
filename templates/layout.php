<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title . ' | ' . $appName) ?></title>
    <link rel="stylesheet" href="assets/styles.css?v=20260321-ui9">
    <?php if (isset($extraHead) && is_string($extraHead) && trim($extraHead) !== ''): ?>
        <?= $extraHead ?>
    <?php endif; ?>
</head>
<body>
<?php if ($currentUser !== null): ?>
    <?php
    $currentAvatarSeed = avatar_seed(
        (string) ($currentUser['email'] ?? ''),
        (int) ($currentUser['id'] ?? 0),
        (string) ($currentUser['avatar_seed'] ?? '')
    );
    $currentAvatarInitials = avatar_initials(
        (string) ($currentUser['name'] ?? ''),
        (string) ($currentUser['email'] ?? '')
    );
    ?>
    <div class="wrapper">
        <header class="topbar">
            <div class="brand brand-stack">
                <img class="brand-logo-global" src="control-gastos/assets/group-pb-logo.svg" alt="Group PB Telecom SpA">
                <span class="brand-app-name"><?= h($appName) ?></span>
            </div>
            <nav class="nav">
                <a href="<?= h(url_for('dashboard')) ?>" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">Panel</a>
                <?php if ((int) ($currentUser['is_admin'] ?? 0) === 1): ?>
                    <a href="<?= h(url_for('modules')) ?>" class="<?= $activeNav === 'modules' ? 'active' : '' ?>">Modulos</a>
                    <a href="<?= h(url_for('admin_module')) ?>" class="<?= $activeNav === 'admin' ? 'active' : '' ?>">Admin</a>
                <?php endif; ?>
                <form class="logout-form" method="post" action="<?= h(url_for('logout')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <button type="submit" class="btn user-chip">
                        <span class="user-avatar user-avatar-sm" style="<?= h(avatar_style($currentAvatarSeed)) ?>">
                            <?= h($currentAvatarInitials) ?>
                        </span>
                        <span>Salir (<?= h((string) $currentUser['name']) ?>)</span>
                    </button>
                </form>
            </nav>
        </header>

        <?php if ($flashMessages !== []): ?>
            <section class="flash-list">
                <?php foreach ($flashMessages as $flash): ?>
                    <div class="flash <?= h($flash['type']) ?>">
                        <?= h($flash['message']) ?>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <?= $content ?>
    </div>
<?php else: ?>
    <?= $content ?>
<?php endif; ?>
</body>
</html>
