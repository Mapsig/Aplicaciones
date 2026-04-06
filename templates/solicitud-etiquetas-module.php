<?php
$basePath = '/aplicaciones/solicitud-etiquetas';
$assetCandidates = [
    __DIR__ . '/../public/solicitud-etiquetas/index.html',
    __DIR__ . '/../public/solicitud-etiquetas/app.js',
    __DIR__ . '/../public/solicitud-etiquetas/styles.css',
    __DIR__ . '/../solicitud-etiquetas/index.html',
    __DIR__ . '/../solicitud-etiquetas/app.js',
    __DIR__ . '/../solicitud-etiquetas/styles.css',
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
    <h1><?= h((string) ($module['name'] ?? 'Solicitud Etiquetas IMS')) ?></h1>
    <a href="<?= h(url_for('dashboard')) ?>" class="btn">Volver al panel</a>
</section>

<section class="card">
    <p><strong>Modo:</strong> Integrado interno (PHP + MySQL)</p>
    <p><strong>Datos:</strong> Persistencia en tablas <code>ims_label_requests</code> y <code>ims_label_request_items</code>.</p>
    <div class="inline-actions">
        <a class="btn btn-primary" href="<?= h($basePath . '/index.html?v=' . $assetVersion) ?>" target="_blank" rel="noopener noreferrer">Abrir completo</a>
        <a class="btn" href="<?= h($basePath . '/api/policy.php') ?>" target="_blank" rel="noopener noreferrer">Estado permisos</a>
    </div>
</section>

<section class="card">
    <iframe
        title="Solicitud Etiquetas IMS"
        src="<?= h($defaultPage) ?>"
        class="embedded-module-frame"
        loading="lazy"
        referrerpolicy="strict-origin-when-cross-origin"
    ></iframe>
</section>
