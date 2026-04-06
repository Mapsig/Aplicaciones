<?php
$basePath = '/aplicaciones/empalmes-electricos';
$assetCandidates = [
    __DIR__ . '/../public/empalmes-electricos/index.html',
    __DIR__ . '/../public/empalmes-electricos/app.js',
    __DIR__ . '/../public/empalmes-electricos/styles.css',
    __DIR__ . '/../empalmes-electricos/index.html',
    __DIR__ . '/../empalmes-electricos/app.js',
    __DIR__ . '/../empalmes-electricos/styles.css',
];
$latestAssetTime = 0;
foreach ($assetCandidates as $candidate) {
    if (!is_file($candidate)) {
        continue;
    }
    $mtime = @filemtime($candidate);
    if (is_int($mtime) && $mtime > $latestAssetTime) {
        $latestAssetTime = $mtime;
    }
}
$assetVersion = $latestAssetTime > 0 ? gmdate('YmdHis', $latestAssetTime) : gmdate('YmdHis');
$defaultPage = $basePath . '/index.html?v=' . $assetVersion;
?>
<section class="page-header">
    <h1><?= h((string) ($module['name'] ?? 'Gestion de Empalmes Electricos')) ?></h1>
    <a href="<?= h(url_for('dashboard')) ?>" class="btn">Volver al panel</a>
</section>

<section class="card">
    <p><strong>Modo:</strong> Integrado interno (PHP + MySQL)</p>
    <p><strong>Datos:</strong> Persistencia en tabla <code>empalmes_state</code> de MySQL.</p>
    <div class="inline-actions">
        <a class="btn btn-primary" href="<?= h($basePath . '/index.html?v=' . $assetVersion) ?>" target="_blank" rel="noopener noreferrer">Abrir completo</a>
        <a class="btn" href="<?= h($basePath . '/api/health') ?>" target="_blank" rel="noopener noreferrer">Estado API</a>
    </div>
</section>

<section class="card">
    <iframe
        title="Gestion de Empalmes Electricos"
        src="<?= h($defaultPage) ?>"
        class="embedded-module-frame"
        loading="lazy"
        referrerpolicy="strict-origin-when-cross-origin"
    ></iframe>
</section>
