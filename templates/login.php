<div class="login-wrap">
    <div class="card login-card">
        <div class="login-brand">
            <img src="control-gastos/assets/group-pb-logo.svg" alt="Group PB Telecom SpA">
        </div>
        <h1><?= h($appName) ?></h1>
        <p class="helper">Ingresa con tu usuario administrador.</p>

        <?php if ($errors !== []): ?>
            <?php foreach ($errors as $error): ?>
                <div class="flash error"><?= h((string) $error) ?></div>
            <?php endforeach; ?>
        <?php endif; ?>

        <form method="post" action="<?= h(url_for('login')) ?>">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

            <label for="email">Correo</label>
            <input id="email" name="email" type="email" value="<?= h((string) $email) ?>" required>

            <label for="password">Contrasena</label>
            <input id="password" name="password" type="password" required>

            <button class="btn btn-primary" type="submit">Entrar</button>
        </form>

        <p class="helper">Si es tu primera vez, ejecuta <code>install.php</code>.</p>
    </div>
</div>
