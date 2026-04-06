<?php
$basePath = '/aplicaciones/control-gastos';
$assetCandidates = [
    __DIR__ . '/../public/control-gastos/index.html',
    __DIR__ . '/../public/control-gastos/operaciones.html',
    __DIR__ . '/../public/control-gastos/gastos.html',
    __DIR__ . '/../public/control-gastos/plan-ingresos.html',
    __DIR__ . '/../public/control-gastos/styles.css',
    __DIR__ . '/../public/control-gastos/app.js',
    __DIR__ . '/../control-gastos/index.html',
    __DIR__ . '/../control-gastos/operaciones.html',
    __DIR__ . '/../control-gastos/gastos.html',
    __DIR__ . '/../control-gastos/plan-ingresos.html',
    __DIR__ . '/../control-gastos/styles.css',
    __DIR__ . '/../control-gastos/app.js',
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
$policyScopes = is_array($modulePolicy['scopes'] ?? null) ? $modulePolicy['scopes'] : [];
$canScope = static function (string $scopeKey, string $ability = 'view') use ($policyScopes): bool {
    $abilityKey = $ability === 'edit' ? 'can_edit' : 'can_view';
    $scope = $policyScopes[$scopeKey] ?? $policyScopes['module'] ?? null;
    if (!is_array($scope)) {
        return true;
    }

    return !empty($scope[$abilityKey]);
};

$moduleLinks = [
    ['label' => 'Dashboard', 'path' => '/index.html', 'scope' => 'dashboard'],
    ['label' => 'Operaciones', 'path' => '/operaciones.html', 'scope' => 'operaciones'],
    ['label' => 'Gastos', 'path' => '/gastos.html', 'scope' => 'gastos'],
    ['label' => 'Plan Ingresos', 'path' => '/plan-ingresos.html', 'scope' => 'plan_ingresos'],
];

$availableLinks = array_values(array_filter(
    $moduleLinks,
    static fn(array $item): bool => $canScope((string) ($item['scope'] ?? ''), 'view')
));

$defaultPath = $availableLinks !== [] ? (string) ($availableLinks[0]['path'] ?? '/operaciones.html') : '/operaciones.html';
$defaultPage = $basePath . $defaultPath . '?v=' . $assetVersion;
?>
<section class="page-header">
    <h1><?= h((string) ($module['name'] ?? 'Control Gastos')) ?></h1>
    <a href="<?= h(url_for('dashboard')) ?>" class="btn">Volver al panel</a>
</section>

<section class="card">
    <p><strong>Modo:</strong> Integrado interno (PHP + MySQL)</p>
    <p><strong>Datos:</strong> Persistencia en tabla <code>control_gastos_state</code> de MySQL.</p>
    <div class="inline-actions">
        <?php if ($availableLinks === []): ?>
            <span class="helper">Este usuario no tiene vistas habilitadas para Control Gastos.</span>
        <?php else: ?>
            <?php foreach ($availableLinks as $link): ?>
                <a
                    class="btn"
                    href="<?= h($basePath . (string) ($link['path'] ?? '/index.html') . '?v=' . $assetVersion) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <?= h((string) ($link['label'] ?? 'Abrir')) ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <iframe
        title="Control Gastos Integrado"
        src="<?= h($defaultPage) ?>"
        class="embedded-module-frame"
        loading="lazy"
        referrerpolicy="strict-origin-when-cross-origin"
    ></iframe>
</section>
