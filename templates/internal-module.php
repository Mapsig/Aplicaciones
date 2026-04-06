<section class="page-header">
    <h1><?= h((string) ($module['name'] ?? 'Modulo interno')) ?></h1>
    <a href="<?= h(url_for('dashboard')) ?>" class="btn">Volver al panel</a>
</section>

<section class="card">
    <p><strong>Slug:</strong> <code><?= h((string) ($module['slug'] ?? '')) ?></code></p>
    <p><strong>Descripcion:</strong> <?= h((string) ($module['description'] ?? 'Sin descripcion')) ?></p>
    <p>Este es un modulo interno placeholder. Aqui puedes mover la logica de tus apps anteriores y unificarla.</p>
</section>

