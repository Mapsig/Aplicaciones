<section class="page-header">
    <h1>Gestion de modulos</h1>
    <a href="<?= h(url_for('module_create')) ?>" class="btn btn-primary">Crear modulo</a>
</section>

<section class="card table-wrap">
    <?php if ($modules === []): ?>
        <p>No hay modulos creados.</p>
    <?php else: ?>
        <table>
            <thead>
            <tr>
                <th>Nombre</th>
                <th>Slug</th>
                <th>Tipo</th>
                <th>URL externa</th>
                <th>Activo</th>
                <th>Orden</th>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($modules as $module): ?>
                <tr>
                    <td><?= h((string) ($module['name'] ?? '')) ?></td>
                    <td><code><?= h((string) ($module['slug'] ?? '')) ?></code></td>
                    <td>
                        <span class="badge <?= (($module['type'] ?? 'internal') === 'external') ? 'external' : '' ?>">
                            <?= h((string) ($module['type'] ?? 'internal')) ?>
                        </span>
                    </td>
                    <td>
                        <?php if (($module['external_url'] ?? '') !== ''): ?>
                            <a href="<?= h((string) $module['external_url']) ?>" target="_blank" rel="noopener noreferrer">Abrir enlace</a>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((int) ($module['is_active'] ?? 0) === 1): ?>
                            <span class="badge">Si</span>
                        <?php else: ?>
                            <span class="badge inactive">No</span>
                        <?php endif; ?>
                    </td>
                    <td><?= h((string) ($module['position'] ?? '0')) ?></td>
                    <td>
                        <div class="inline-actions">
                            <a class="btn" href="<?= h(url_for('module_edit', ['id' => (int) ($module['id'] ?? 0)])) ?>">Editar</a>
                            <form method="post" action="<?= h(url_for('module_delete')) ?>" onsubmit="return confirm('Eliminar modulo?');">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="id" value="<?= h((string) ($module['id'] ?? 0)) ?>">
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

