<section class="page-header">
    <h1>Apps unificadas</h1>
    <?php if ((int) ($currentUser['is_admin'] ?? 0) === 1): ?>
        <a href="<?= h(url_for('module_create')) ?>" class="btn btn-primary">Nuevo modulo</a>
    <?php endif; ?>
</section>

<?php if ($modules === []): ?>
    <section class="card">
        <p>Aun no hay modulos activos. Crea uno en la seccion Modulos.</p>
    </section>
<?php else: ?>
    <section class="grid">
        <?php if ((int) ($currentUser['is_admin'] ?? 0) === 1): ?>
            <article class="card module-card">
                <h3>Administracion</h3>
                <p class="module-meta">Modulo exclusivo para administradores: usuarios, permisos y auditoria de accesos.</p>
                <p class="module-meta">
                    Tipo:
                    <span class="badge">interno</span>
                </p>
                <a class="btn btn-primary" href="<?= h(url_for('admin_module')) ?>">Abrir</a>
            </article>
        <?php endif; ?>
        <?php foreach ($modules as $module): ?>
            <?php
            $moduleId = (int) ($module['id'] ?? 0);
            $summary = is_array($moduleSummaries[$moduleId] ?? null) ? $moduleSummaries[$moduleId] : null;
            $summaryItems = is_array($summary['items'] ?? null) ? $summary['items'] : [];
            $statusTone = trim((string) ($summary['status_tone'] ?? 'neutral'));
            $statusClass = 'mini-status-neutral';
            if ($statusTone === 'ok') {
                $statusClass = 'mini-status-ok';
            } elseif ($statusTone === 'warn') {
                $statusClass = 'mini-status-warn';
            }
            ?>
            <article class="card module-card">
                <h3><?= h((string) ($module['name'] ?? 'Modulo')) ?></h3>
                <p class="module-meta"><?= h((string) ($module['description'] ?? 'Sin descripcion')) ?></p>
                <p class="module-meta">
                    Tipo:
                    <span class="badge <?= (($module['type'] ?? 'internal') === 'external') ? 'external' : '' ?>">
                        <?= h((string) ($module['type'] ?? 'internal')) ?>
                    </span>
                </p>
                <?php if ($summary !== null): ?>
                    <section class="mini-dashboard">
                        <div class="mini-dashboard-head">
                            <span class="mini-status <?= h($statusClass) ?>"><?= h((string) ($summary['status_label'] ?? 'Resumen')) ?></span>
                            <?php if (is_string($summary['updated_at'] ?? null) && trim((string) $summary['updated_at']) !== ''): ?>
                                <span class="mini-updated"><?= h((string) $summary['updated_at']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($summaryItems !== []): ?>
                            <div class="mini-dashboard-grid">
                                <?php foreach ($summaryItems as $item): ?>
                                    <?php if (is_array($item)): ?>
                                        <div class="mini-kpi">
                                            <span class="mini-kpi-label"><?= h((string) ($item['label'] ?? '-')) ?></span>
                                            <strong class="mini-kpi-value"><?= h((string) ($item['value'] ?? '0')) ?></strong>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (is_string($summary['note'] ?? null) && trim((string) $summary['note']) !== ''): ?>
                            <p class="mini-note"><?= h((string) $summary['note']) ?></p>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <a class="btn btn-primary" href="<?= h(url_for('open_module', ['id' => (int) ($module['id'] ?? 0)])) ?>">Abrir</a>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
