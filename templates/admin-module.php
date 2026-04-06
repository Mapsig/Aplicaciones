<?php
$totalUsers = (int) ($totalUsers ?? 0);
$activeUsers = (int) ($activeUsers ?? 0);
$adminUsers = (int) ($adminUsers ?? 0);
$recentAccessCount = (int) ($recentAccessCount ?? 0);
?>
<section class="page-header">
    <h1>Modulo de administracion</h1>
    <a href="<?= h(url_for('dashboard')) ?>" class="btn">Volver al panel</a>
</section>

<section class="grid">
    <article class="card module-card">
        <h3>Usuarios y permisos</h3>
        <p class="module-meta">Alta, edicion, activacion y control de permisos por modulo y alcance.</p>
        <section class="mini-dashboard">
            <div class="mini-dashboard-grid">
                <div class="mini-kpi">
                    <span class="mini-kpi-label">Usuarios</span>
                    <strong class="mini-kpi-value"><?= h((string) $totalUsers) ?></strong>
                </div>
                <div class="mini-kpi">
                    <span class="mini-kpi-label">Activos</span>
                    <strong class="mini-kpi-value"><?= h((string) $activeUsers) ?></strong>
                </div>
                <div class="mini-kpi">
                    <span class="mini-kpi-label">Admins</span>
                    <strong class="mini-kpi-value"><?= h((string) $adminUsers) ?></strong>
                </div>
            </div>
        </section>
        <a class="btn btn-primary" href="<?= h(url_for('users')) ?>">Abrir usuarios</a>
    </article>

    <article class="card module-card">
        <h3>Accesos y auditoria</h3>
        <p class="module-meta">Monitoreo de ingresos, IP, navegador, ubicacion y mapa de georreferencia.</p>
        <section class="mini-dashboard">
            <div class="mini-dashboard-grid">
                <div class="mini-kpi">
                    <span class="mini-kpi-label">Registros recientes</span>
                    <strong class="mini-kpi-value"><?= h((string) $recentAccessCount) ?></strong>
                </div>
            </div>
        </section>
        <a class="btn btn-primary" href="<?= h(url_for('access_logs')) ?>">Abrir accesos</a>
    </article>
</section>
