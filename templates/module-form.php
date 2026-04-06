<?php
$isEdit = ($mode === 'edit');
?>
<section class="page-header">
    <h1><?= $isEdit ? 'Editar modulo' : 'Nuevo modulo' ?></h1>
    <a href="<?= h(url_for('modules')) ?>" class="btn">Volver</a>
</section>

<section class="card">
    <?php if ($errors !== []): ?>
        <?php foreach ($errors as $error): ?>
            <div class="flash error"><?= h((string) $error) ?></div>
        <?php endforeach; ?>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

        <div class="form-grid">
            <div>
                <label for="name">Nombre</label>
                <input id="name" name="name" required value="<?= h((string) ($module['name'] ?? '')) ?>">
            </div>

            <div>
                <label for="slug">Slug (unico)</label>
                <input id="slug" name="slug" value="<?= h((string) ($module['slug'] ?? '')) ?>" placeholder="ejemplo-modulo">
            </div>

            <div class="full">
                <label for="description">Descripcion</label>
                <textarea id="description" name="description"><?= h((string) ($module['description'] ?? '')) ?></textarea>
            </div>

            <div>
                <label for="type">Tipo</label>
                <select id="type" name="type">
                    <option value="internal" <?= (($module['type'] ?? 'internal') === 'internal') ? 'selected' : '' ?>>Interno</option>
                    <option value="external" <?= (($module['type'] ?? '') === 'external') ? 'selected' : '' ?>>Externo</option>
                </select>
            </div>

            <div>
                <label for="external_url">URL externa (si aplica)</label>
                <input id="external_url" name="external_url" type="url" value="<?= h((string) ($module['external_url'] ?? '')) ?>">
            </div>

            <div>
                <label for="icon">Icono (texto)</label>
                <input id="icon" name="icon" value="<?= h((string) ($module['icon'] ?? 'app')) ?>">
            </div>

            <div>
                <label for="position">Orden</label>
                <input id="position" name="position" type="number" min="0" value="<?= h((string) ($module['position'] ?? 10)) ?>">
            </div>

            <div class="full">
                <label>
                    <input type="checkbox" name="is_active" <?= ((int) ($module['is_active'] ?? 0) === 1) ? 'checked' : '' ?>>
                    Activo en panel
                </label>
            </div>
        </div>

        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Guardar cambios' : 'Crear modulo' ?></button>
    </form>
</section>

