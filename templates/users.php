<section class="page-header">
    <h1>Usuarios y permisos</h1>
    <div class="inline-actions">
        <a href="<?= h(url_for('admin_module')) ?>" class="btn">Modulo admin</a>
        <a href="<?= h(url_for('access_logs')) ?>" class="btn">Ver accesos</a>
        <a href="<?= h(url_for('user_create')) ?>" class="btn btn-primary">Nuevo usuario</a>
    </div>
</section>

<section class="card table-wrap">
    <?php if ($users === []): ?>
        <p>No hay usuarios creados.</p>
    <?php else: ?>
        <table>
            <thead>
            <tr>
                <th>ID</th>
                <th>Icono</th>
                <th>Nombre</th>
                <th>Correo</th>
                <th>Rol</th>
                <th>Activo</th>
                <th>Creado</th>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $user): ?>
                <?php
                $avatarSeedValue = avatar_seed(
                    (string) ($user['email'] ?? ''),
                    (int) ($user['id'] ?? 0),
                    (string) ($user['avatar_seed'] ?? '')
                );
                $avatarInitials = avatar_initials(
                    (string) ($user['name'] ?? ''),
                    (string) ($user['email'] ?? '')
                );
                ?>
                <tr>
                    <td><?= h((string) ($user['id'] ?? '')) ?></td>
                    <td>
                        <span class="user-avatar" style="<?= h(avatar_style($avatarSeedValue)) ?>">
                            <?= h($avatarInitials) ?>
                        </span>
                    </td>
                    <td><?= h((string) ($user['name'] ?? '')) ?></td>
                    <td><?= h((string) ($user['email'] ?? '')) ?></td>
                    <td>
                        <?php if ((int) ($user['is_admin'] ?? 0) === 1): ?>
                            <span class="badge badge-role-admin">Admin</span>
                        <?php elseif ((int) ($user['is_super_user'] ?? 0) === 1): ?>
                            <span class="badge badge-role-super">Super Usuario</span>
                        <?php else: ?>
                            <span class="badge badge-role-user">Usuario</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((int) ($user['is_active'] ?? 0) === 1): ?>
                            <span class="badge">Si</span>
                        <?php else: ?>
                            <span class="badge inactive">No</span>
                        <?php endif; ?>
                    </td>
                    <td><?= h((string) ($user['created_at'] ?? '-')) ?></td>
                    <td>
                        <div class="inline-actions">
                            <a class="btn" href="<?= h(url_for('user_edit', ['id' => (int) ($user['id'] ?? 0)])) ?>">Editar</a>
                            <form method="post" action="<?= h(url_for('user_delete')) ?>" onsubmit="return confirm('Eliminar usuario?');">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="id" value="<?= h((string) ($user['id'] ?? 0)) ?>">
                                <button class="btn btn-danger" type="submit">Eliminar</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
