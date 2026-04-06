<?php
$projects = is_array($projects ?? null) ? $projects : [];
$reports = is_array($reports ?? null) ? $reports : [];
$form = is_array($form ?? null) ? $form : [];
$reportFormErrors = is_array($reportFormErrors ?? null) ? $reportFormErrors : [];
$activityGroups = is_array($activityGroups ?? null) ? $activityGroups : [];
$activityCatalog = is_array($activityCatalog ?? null) ? $activityCatalog : [];
$activityCatalogByGroup = is_array($activityCatalogByGroup ?? null) ? $activityCatalogByGroup : [];
$materialCatalog = is_array($materialCatalog ?? null) ? $materialCatalog : [];
$materialCatalogByGroup = is_array($materialCatalogByGroup ?? null) ? $materialCatalogByGroup : [];
$assignmentRecords = is_array($assignmentRecords ?? null) ? $assignmentRecords : [];
$technicians = is_array($technicians ?? null) ? $technicians : [];
$availableSheets = is_array($availableSheets ?? null) ? $availableSheets : [];
$sheet = trim((string) ($sheet ?? 'daily'));
if ($sheet === '') {
    $sheet = 'daily';
}

$catalogGroupForm = is_array($catalogGroupForm ?? null) ? $catalogGroupForm : [];
$catalogActivityForm = is_array($catalogActivityForm ?? null) ? $catalogActivityForm : [];
$catalogMaterialForm = is_array($catalogMaterialForm ?? null) ? $catalogMaterialForm : [];
$assignmentForm = is_array($assignmentForm ?? null) ? $assignmentForm : [];
$catalogGroupFormErrors = is_array($catalogGroupFormErrors ?? null) ? $catalogGroupFormErrors : [];
$catalogActivityFormErrors = is_array($catalogActivityFormErrors ?? null) ? $catalogActivityFormErrors : [];
$catalogMaterialFormErrors = is_array($catalogMaterialFormErrors ?? null) ? $catalogMaterialFormErrors : [];
$assignmentFormErrors = is_array($assignmentFormErrors ?? null) ? $assignmentFormErrors : [];

$selectedProjectId = (int) ($selectedProjectId ?? 0);
$moduleId = (int) ($module['id'] ?? 0);

$canViewCatalog = !empty($canViewCatalog);
$canEditCatalog = !empty($canEditCatalog);
$canViewAssignments = !empty($canViewAssignments);
$canEditAssignments = !empty($canEditAssignments);
$canViewDaily = !empty($canViewDaily);
$canEditDaily = !empty($canEditDaily);
$canViewReview = !empty($canViewReview);
$restrictProjectsToAssignments = !empty($restrictProjectsToAssignments);
$assignedProjectIdsForCurrentUser = is_array($assignedProjectIdsForCurrentUser ?? null) ? $assignedProjectIdsForCurrentUser : [];

$formProjectId = (int) ($form['project_id'] ?? 0);
$formWorkDate = trim((string) ($form['work_date'] ?? date('Y-m-d')));
$formTasks = trim((string) ($form['tasks_text'] ?? ''));
$formTechnician = trim((string) ($form['technician_name'] ?? ''));
$formGeoLat = trim((string) ($form['geo_lat'] ?? ''));
$formGeoLng = trim((string) ($form['geo_lng'] ?? ''));
$formGeoAccuracy = trim((string) ($form['geo_accuracy'] ?? ''));
$formGeoSource = trim((string) ($form['geo_source'] ?? ''));

$catalogGroupName = trim((string) ($catalogGroupForm['group_name'] ?? ''));
$catalogActivityGroupId = (int) ($catalogActivityForm['group_id'] ?? 0);
$catalogActivityName = trim((string) ($catalogActivityForm['activity_name'] ?? ''));
$catalogUnitLabel = trim((string) ($catalogActivityForm['unit_label'] ?? ''));
$catalogMaterialGroupId = (int) ($catalogMaterialForm['group_id'] ?? 0);
$catalogMaterialName = trim((string) ($catalogMaterialForm['material_name'] ?? ''));
$catalogMaterialUnitLabel = trim((string) ($catalogMaterialForm['unit_label'] ?? ''));
$assignmentProjectId = (int) ($assignmentForm['project_id'] ?? $selectedProjectId);
$assignmentTechnicianUserId = (int) ($assignmentForm['technician_user_id'] ?? 0);

$normalizeScalarRows = static function (array $source): array {
    $rows = [];
    foreach ($source as $index => $value) {
        $rowIndex = is_numeric($index) ? (int) $index : count($rows);
        if ($rowIndex < 0) {
            $rowIndex = count($rows);
        }
        $rows[$rowIndex] = trim((string) $value);
    }
    ksort($rows);
    return $rows;
};
$normalizeMultiRows = static function (array $source): array {
    $rows = [];
    foreach ($source as $index => $value) {
        $rowIndex = is_numeric($index) ? (int) $index : count($rows);
        if ($rowIndex < 0) {
            $rowIndex = count($rows);
        }
        $items = is_array($value) ? $value : [$value];
        $clean = [];
        foreach ($items as $item) {
            $itemValue = trim((string) $item);
            if ($itemValue !== '') {
                $clean[] = $itemValue;
            }
        }
        $rows[$rowIndex] = array_values(array_unique($clean));
    }
    ksort($rows);
    return $rows;
};

$activityGroupRows = $normalizeScalarRows((array) ($form['activity_group'] ?? []));
$activityNameRows = $normalizeMultiRows((array) ($form['activity_name'] ?? []));
$activityMaterialRows = $normalizeMultiRows((array) ($form['activity_materials'] ?? []));
$activityQtyRows = $normalizeScalarRows((array) ($form['activity_quantity'] ?? []));
$activityNoteRows = $normalizeScalarRows((array) ($form['activity_notes'] ?? []));

$activityRowIndexes = array_values(array_unique(array_merge(
    array_keys($activityGroupRows),
    array_keys($activityNameRows),
    array_keys($activityMaterialRows),
    array_keys($activityQtyRows),
    array_keys($activityNoteRows)
)));
sort($activityRowIndexes);
if ($activityRowIndexes === []) {
    $activityRowIndexes = [0];
}

$catalogByGroupJson = json_encode($activityCatalogByGroup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($catalogByGroupJson) || trim($catalogByGroupJson) === '') {
    $catalogByGroupJson = '{}';
}
$materialCatalogByGroupJson = json_encode($materialCatalogByGroup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!is_string($materialCatalogByGroupJson) || trim($materialCatalogByGroupJson) === '') {
    $materialCatalogByGroupJson = '{}';
}

$groupNames = array_keys($activityCatalogByGroup);
sort($groupNames);

$projectLabel = static function (array $project): string {
    $projectId = (int) ($project['id'] ?? 0);
    $projectOwnId = trim((string) ($project['id_propio'] ?? ''));
    $projectName = trim((string) ($project['project_name'] ?? ''));
    $projectCode = trim((string) ($project['project_code'] ?? ''));
    $label = $projectName !== '' ? $projectName : ('Proyecto ' . $projectId);
    if ($projectOwnId !== '') {
        return 'ID_Propio ' . $projectOwnId . ' - ' . $label;
    }
    if ($projectCode !== '') {
        return $projectCode . ' - ' . $label;
    }

    return $label;
};
$projectsByIdMap = [];
foreach ($projects as $projectRow) {
    if (!is_array($projectRow)) {
        continue;
    }
    $projectId = (int) ($projectRow['id'] ?? 0);
    if ($projectId <= 0) {
        continue;
    }
    $projectsByIdMap[$projectId] = $projectRow;
}
?>
<section class="page-header">
    <h1><?= h((string) ($module['name'] ?? 'Construccion diaria')) ?></h1>
    <a href="<?= h(url_for('dashboard')) ?>" class="btn">Volver al panel</a>
</section>

<section class="card construction-guide">
    <p><strong>Objetivo:</strong> separar formularios por hoja para controlar acceso por perfil.</p>
    <p><strong>Tecnico:</strong> se completa automaticamente con el nombre del usuario conectado.</p>
</section>

<section class="card">
    <h2>Hojas del modulo</h2>
    <div class="inline-actions">
        <?php foreach ($availableSheets as $sheetKey => $sheetLabel): ?>
            <a
                class="btn <?= $sheetKey === $sheet ? 'btn-primary' : '' ?>"
                href="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => (string) $sheetKey, 'project_id' => $selectedProjectId > 0 ? $selectedProjectId : null])) ?>"
            >
                <?= h((string) $sheetLabel) ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($sheet === 'catalog_groups'): ?>
    <section class="card">
        <h2>Catalogo: Crear grupo</h2>

        <?php if (!$canViewCatalog): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <?php if (!$canEditCatalog): ?>
                <p class="helper">Tu perfil puede ver el catalogo, pero no editarlo.</p>
            <?php else: ?>
                <?php foreach ($catalogGroupFormErrors as $error): ?>
                    <div class="flash error"><?= h((string) $error) ?></div>
                <?php endforeach; ?>
                <form method="post" class="construction-catalog-form" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'catalog_groups'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="form_kind" value="catalog_group_create">
                    <input type="hidden" name="sheet" value="catalog_groups">

                    <label for="catalog_group_name">Nombre de grupo *</label>
                    <input id="catalog_group_name" name="catalog_group_name" type="text" required maxlength="120" value="<?= h($catalogGroupName) ?>" placeholder="Ej: Canalizacion, Empalmes, FO Vertical">

                    <div class="inline-actions">
                        <button class="btn btn-primary" type="submit">Guardar grupo</button>
                    </div>
                </form>
            <?php endif; ?>

            <h3>Grupos creados</h3>
            <?php if ($activityGroups === []): ?>
                <p class="helper">Aun no hay grupos registrados.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="construction-history-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Grupo</th>
                                <th>Estado</th>
                                <th>Creado</th>
                                <th>Actualizado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activityGroups as $group): ?>
                                <?php
                                if (!is_array($group)) {
                                    continue;
                                }
                                $groupId = (int) ($group['id'] ?? 0);
                                $groupName = trim((string) ($group['group_name'] ?? ''));
                                if ($groupId <= 0 || $groupName === '') {
                                    continue;
                                }
                                $isActive = (int) ($group['is_active'] ?? 0) === 1;
                                ?>
                                <tr>
                                    <td><?= $groupId ?></td>
                                    <td><?= h($groupName) ?></td>
                                    <td><?= $isActive ? 'Activo' : 'Inactivo' ?></td>
                                    <td><?= h((string) ($group['created_at'] ?? '-')) ?></td>
                                    <td><?= h((string) ($group['updated_at'] ?? '-')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($sheet === 'catalog_activities'): ?>
    <section class="card">
        <h2>Catalogo: Crear actividad</h2>

        <?php if (!$canViewCatalog): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <?php if (!$canEditCatalog): ?>
                <p class="helper">Tu perfil puede ver el catalogo, pero no editarlo.</p>
            <?php else: ?>
                <?php foreach ($catalogActivityFormErrors as $error): ?>
                    <div class="flash error"><?= h((string) $error) ?></div>
                <?php endforeach; ?>
                <form method="post" class="construction-catalog-form" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'catalog_activities'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="form_kind" value="catalog_activity_create">
                    <input type="hidden" name="sheet" value="catalog_activities">

                    <label for="catalog_group_id">Grupo *</label>
                    <select id="catalog_group_id" name="catalog_group_id" required>
                        <option value="">Selecciona grupo</option>
                        <?php foreach ($activityGroups as $group): ?>
                            <?php
                            if (!is_array($group)) {
                                continue;
                            }
                            $groupId = (int) ($group['id'] ?? 0);
                            $groupName = trim((string) ($group['group_name'] ?? ''));
                            if ($groupId <= 0 || $groupName === '') {
                                continue;
                            }
                            ?>
                            <option value="<?= $groupId ?>" <?= $groupId === $catalogActivityGroupId ? 'selected' : '' ?>><?= h($groupName) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label for="catalog_activity_name">Actividad *</label>
                    <input id="catalog_activity_name" name="catalog_activity_name" type="text" required maxlength="180" value="<?= h($catalogActivityName) ?>" placeholder="Ej: Tendido de FO troncal">

                    <label for="catalog_unit_label">Unidad sugerida</label>
                    <input id="catalog_unit_label" name="catalog_unit_label" type="text" maxlength="20" placeholder="m2, ml, und" value="<?= h($catalogUnitLabel) ?>">

                    <div class="inline-actions">
                        <button class="btn btn-primary" type="submit">Guardar actividad</button>
                    </div>
                </form>
            <?php endif; ?>

            <h3>Actividades creadas</h3>
            <?php if ($activityCatalog === []): ?>
                <p class="helper">Aun no hay actividades registradas.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="construction-history-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Grupo</th>
                                <th>Actividad</th>
                                <th>Unidad</th>
                                <th>Estado</th>
                                <th>Creado</th>
                                <th>Actualizado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activityCatalog as $catalogItem): ?>
                                <?php
                                if (!is_array($catalogItem)) {
                                    continue;
                                }
                                $activityId = (int) ($catalogItem['id'] ?? 0);
                                $groupName = trim((string) ($catalogItem['group_name'] ?? ''));
                                $activityName = trim((string) ($catalogItem['activity_name'] ?? ''));
                                if ($activityId <= 0 || $groupName === '' || $activityName === '') {
                                    continue;
                                }
                                $unitLabel = trim((string) ($catalogItem['unit_label'] ?? ''));
                                $isActive = (int) ($catalogItem['is_active'] ?? 0) === 1;
                                ?>
                                <tr>
                                    <td><?= $activityId ?></td>
                                    <td><?= h($groupName) ?></td>
                                    <td><?= h($activityName) ?></td>
                                    <td><?= h($unitLabel !== '' ? $unitLabel : '-') ?></td>
                                    <td><?= $isActive ? 'Activo' : 'Inactivo' ?></td>
                                    <td><?= h((string) ($catalogItem['created_at'] ?? '-')) ?></td>
                                    <td><?= h((string) ($catalogItem['updated_at'] ?? '-')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($sheet === 'catalog_materials'): ?>
    <section class="card">
        <h2>Catalogo: Crear material</h2>

        <?php if (!$canViewCatalog): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <?php if (!$canEditCatalog): ?>
                <p class="helper">Tu perfil puede ver el catalogo, pero no editarlo.</p>
            <?php else: ?>
                <?php foreach ($catalogMaterialFormErrors as $error): ?>
                    <div class="flash error"><?= h((string) $error) ?></div>
                <?php endforeach; ?>
                <form method="post" class="construction-catalog-form" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'catalog_materials'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="form_kind" value="catalog_material_create">
                    <input type="hidden" name="sheet" value="catalog_materials">

                    <label for="catalog_material_group_id">Grupo *</label>
                    <select id="catalog_material_group_id" name="catalog_group_id" required>
                        <option value="">Selecciona grupo</option>
                        <?php foreach ($activityGroups as $group): ?>
                            <?php
                            if (!is_array($group)) {
                                continue;
                            }
                            $groupId = (int) ($group['id'] ?? 0);
                            $groupName = trim((string) ($group['group_name'] ?? ''));
                            if ($groupId <= 0 || $groupName === '') {
                                continue;
                            }
                            ?>
                            <option value="<?= $groupId ?>" <?= $groupId === $catalogMaterialGroupId ? 'selected' : '' ?>><?= h($groupName) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label for="catalog_material_name">Material *</label>
                    <input id="catalog_material_name" name="catalog_material_name" type="text" required maxlength="180" value="<?= h($catalogMaterialName) ?>" placeholder="Ej: Cable drop, Roseta, Mufa">

                    <label for="catalog_material_unit_label">Unidad sugerida</label>
                    <input id="catalog_material_unit_label" name="catalog_unit_label" type="text" maxlength="20" placeholder="und, ml, kg" value="<?= h($catalogMaterialUnitLabel) ?>">

                    <div class="inline-actions">
                        <button class="btn btn-primary" type="submit">Guardar material</button>
                    </div>
                </form>
            <?php endif; ?>

            <h3>Materiales creados</h3>
            <?php if ($materialCatalog === []): ?>
                <p class="helper">Aun no hay materiales registrados.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="construction-history-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Grupo</th>
                                <th>Material</th>
                                <th>Unidad</th>
                                <th>Estado</th>
                                <th>Creado</th>
                                <th>Actualizado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($materialCatalog as $catalogItem): ?>
                                <?php
                                if (!is_array($catalogItem)) {
                                    continue;
                                }
                                $materialId = (int) ($catalogItem['id'] ?? 0);
                                $groupName = trim((string) ($catalogItem['group_name'] ?? ''));
                                $materialName = trim((string) ($catalogItem['material_name'] ?? ''));
                                if ($materialId <= 0 || $groupName === '' || $materialName === '') {
                                    continue;
                                }
                                $unitLabel = trim((string) ($catalogItem['unit_label'] ?? ''));
                                $isActive = (int) ($catalogItem['is_active'] ?? 0) === 1;
                                ?>
                                <tr>
                                    <td><?= $materialId ?></td>
                                    <td><?= h($groupName) ?></td>
                                    <td><?= h($materialName) ?></td>
                                    <td><?= h($unitLabel !== '' ? $unitLabel : '-') ?></td>
                                    <td><?= $isActive ? 'Activo' : 'Inactivo' ?></td>
                                    <td><?= h((string) ($catalogItem['created_at'] ?? '-')) ?></td>
                                    <td><?= h((string) ($catalogItem['updated_at'] ?? '-')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($sheet === 'assignments'): ?>
    <section class="card">
        <h2>Asignaciones Supervisor - Tecnico</h2>

        <?php if (!$canViewAssignments): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <?php foreach ($assignmentFormErrors as $error): ?>
                <div class="flash error"><?= h((string) $error) ?></div>
            <?php endforeach; ?>

            <?php if ($canEditAssignments): ?>
                <form method="post" class="construction-catalog-form" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'assignments'])) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="form_kind" value="assignment_add">
                    <input type="hidden" name="sheet" value="assignments">

                    <div class="form-grid">
                        <div>
                            <label for="assignment_project_id">Proyecto *</label>
                            <select id="assignment_project_id" name="assignment_project_id" required>
                                <option value="">Selecciona proyecto</option>
                                <?php foreach ($projects as $project): ?>
                                    <?php
                                    if (!is_array($project)) {
                                        continue;
                                    }
                                    $projectId = (int) ($project['id'] ?? 0);
                                    if ($projectId <= 0) {
                                        continue;
                                    }
                                    ?>
                                    <option value="<?= $projectId ?>" <?= $projectId === $assignmentProjectId ? 'selected' : '' ?>>
                                        <?= h($projectLabel($project)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="assignment_technician_user_id">Tecnico *</label>
                            <select id="assignment_technician_user_id" name="assignment_technician_user_id" required>
                                <option value="">Selecciona tecnico</option>
                                <?php foreach ($technicians as $technician): ?>
                                    <?php
                                    if (!is_array($technician)) {
                                        continue;
                                    }
                                    $technicianId = (int) ($technician['id'] ?? 0);
                                    $technicianName = trim((string) ($technician['name'] ?? ''));
                                    $technicianEmail = trim((string) ($technician['email'] ?? ''));
                                    if ($technicianId <= 0 || $technicianName === '') {
                                        continue;
                                    }
                                    $technicianLabel = $technicianName;
                                    if ($technicianEmail !== '') {
                                        $technicianLabel .= ' (' . $technicianEmail . ')';
                                    }
                                    ?>
                                    <option value="<?= $technicianId ?>" <?= $technicianId === $assignmentTechnicianUserId ? 'selected' : '' ?>>
                                        <?= h($technicianLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="inline-actions">
                        <button class="btn btn-primary" type="submit">Asignar proyecto</button>
                    </div>
                </form>
            <?php else: ?>
                <p class="helper">Tu perfil puede ver asignaciones, pero no modificarlas.</p>
            <?php endif; ?>

            <?php if ($assignmentRecords === []): ?>
                <p class="helper">No hay asignaciones registradas para este filtro.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="construction-history-table">
                        <thead>
                            <tr>
                                <th>Proyecto</th>
                                <th>Tecnico</th>
                                <th>Asignado por</th>
                                <th>Actualizado</th>
                                <?php if ($canEditAssignments): ?>
                                    <th>Accion</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assignmentRecords as $assignment): ?>
                                <?php
                                if (!is_array($assignment)) {
                                    continue;
                                }
                                $projectId = (int) ($assignment['project_id'] ?? 0);
                                $projectMeta = is_array($projectsByIdMap[$projectId] ?? null) ? $projectsByIdMap[$projectId] : null;
                                $projectLabelText = $projectMeta !== null
                                    ? $projectLabel($projectMeta)
                                    : ('Proyecto ' . $projectId);
                                $technicianName = trim((string) ($assignment['technician_name'] ?? ''));
                                $technicianEmail = trim((string) ($assignment['technician_email'] ?? ''));
                                $technicianLabel = $technicianName !== '' ? $technicianName : 'Tecnico';
                                if ($technicianEmail !== '') {
                                    $technicianLabel .= ' (' . $technicianEmail . ')';
                                }
                                $supervisorName = trim((string) ($assignment['assigned_by_name'] ?? ''));
                                $supervisorEmail = trim((string) ($assignment['assigned_by_email'] ?? ''));
                                $supervisorLabel = $supervisorName !== '' ? $supervisorName : '-';
                                if ($supervisorEmail !== '') {
                                    $supervisorLabel .= ' (' . $supervisorEmail . ')';
                                }
                                ?>
                                <tr>
                                    <td><?= h($projectLabelText) ?></td>
                                    <td><?= h($technicianLabel) ?></td>
                                    <td><?= h($supervisorLabel) ?></td>
                                    <td><?= h((string) ($assignment['updated_at'] ?? '-')) ?></td>
                                    <?php if ($canEditAssignments): ?>
                                        <td>
                                            <form method="post" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'assignments'])) ?>">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="form_kind" value="assignment_remove">
                                                <input type="hidden" name="sheet" value="assignments">
                                                <input type="hidden" name="assignment_project_id" value="<?= $projectId ?>">
                                                <input type="hidden" name="assignment_technician_user_id" value="<?= (int) ($assignment['technician_user_id'] ?? 0) ?>">
                                                <button class="btn btn-danger" type="submit">Quitar</button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($sheet === 'daily'): ?>
    <section class="card">
        <h2>Trabajo diario</h2>

        <?php foreach ($reportFormErrors as $error): ?>
            <div class="flash error"><?= h((string) $error) ?></div>
        <?php endforeach; ?>

        <?php if (!$canViewDaily): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php elseif ($projects === []): ?>
            <?php if ($restrictProjectsToAssignments): ?>
                <p class="helper">No tienes proyectos asignados por tu supervisor. Solicita asignacion para poder cargar trabajos diarios.</p>
            <?php else: ?>
                <p class="helper">No hay proyectos disponibles desde Zener. Sincroniza primero la data de Zener FTTH.</p>
            <?php endif; ?>
        <?php elseif (!$canEditDaily): ?>
            <p class="helper">Tu perfil puede ver este modulo, pero no tiene permisos de edicion para subir registros.</p>
        <?php else: ?>
            <?php if ($canViewCatalog): ?>
                <section class="construction-activities-section">
                    <div class="construction-activities-head">
                        <h3>Catalogo rapido (sin cambiar hoja)</h3>
                        <a class="btn" href="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'catalog_groups'])) ?>">Vista completa</a>
                    </div>
                    <p class="construction-activity-helper">Crea grupos, actividades y materiales desde esta misma vista para cargar mas rapido.</p>

                    <?php if (!$canEditCatalog): ?>
                        <p class="helper">Tu perfil puede consultar catalogos, pero no editarlos.</p>
                    <?php else: ?>
                        <div class="form-grid">
                            <div>
                                <details open>
                                    <summary><strong>Crear grupo</strong></summary>
                                    <?php foreach ($catalogGroupFormErrors as $error): ?>
                                        <div class="flash error"><?= h((string) $error) ?></div>
                                    <?php endforeach; ?>
                                    <form method="post" class="construction-catalog-form" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'daily'])) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="form_kind" value="catalog_group_create">
                                        <input type="hidden" name="return_sheet" value="daily">
                                        <input type="hidden" name="sheet" value="daily">

                                        <label for="quick_catalog_group_name">Nombre grupo *</label>
                                        <input id="quick_catalog_group_name" name="catalog_group_name" type="text" required maxlength="120" value="<?= h($catalogGroupName) ?>" placeholder="Ej: Empalmes, Canalizacion">

                                        <div class="inline-actions">
                                            <button class="btn btn-primary" type="submit">Guardar grupo</button>
                                        </div>
                                    </form>
                                </details>
                            </div>

                            <div>
                                <details>
                                    <summary><strong>Crear actividad</strong></summary>
                                    <?php foreach ($catalogActivityFormErrors as $error): ?>
                                        <div class="flash error"><?= h((string) $error) ?></div>
                                    <?php endforeach; ?>
                                    <form method="post" class="construction-catalog-form" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'daily'])) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="form_kind" value="catalog_activity_create">
                                        <input type="hidden" name="return_sheet" value="daily">
                                        <input type="hidden" name="sheet" value="daily">

                                        <label for="quick_catalog_activity_group_id">Grupo *</label>
                                        <select id="quick_catalog_activity_group_id" name="catalog_group_id" required>
                                            <option value="">Selecciona grupo</option>
                                            <?php foreach ($activityGroups as $group): ?>
                                                <?php
                                                if (!is_array($group)) {
                                                    continue;
                                                }
                                                $groupId = (int) ($group['id'] ?? 0);
                                                $groupName = trim((string) ($group['group_name'] ?? ''));
                                                if ($groupId <= 0 || $groupName === '') {
                                                    continue;
                                                }
                                                ?>
                                                <option value="<?= $groupId ?>" <?= $groupId === $catalogActivityGroupId ? 'selected' : '' ?>><?= h($groupName) ?></option>
                                            <?php endforeach; ?>
                                        </select>

                                        <label for="quick_catalog_activity_name">Actividad *</label>
                                        <input id="quick_catalog_activity_name" name="catalog_activity_name" type="text" required maxlength="180" value="<?= h($catalogActivityName) ?>" placeholder="Ej: Tendido de FO troncal">

                                        <label for="quick_catalog_activity_unit">Unidad sugerida</label>
                                        <input id="quick_catalog_activity_unit" name="catalog_unit_label" type="text" maxlength="20" value="<?= h($catalogUnitLabel) ?>" placeholder="und, ml, m2">

                                        <div class="inline-actions">
                                            <button class="btn btn-primary" type="submit">Guardar actividad</button>
                                        </div>
                                    </form>
                                </details>
                            </div>

                            <div>
                                <details>
                                    <summary><strong>Crear material</strong></summary>
                                    <?php foreach ($catalogMaterialFormErrors as $error): ?>
                                        <div class="flash error"><?= h((string) $error) ?></div>
                                    <?php endforeach; ?>
                                    <form method="post" class="construction-catalog-form" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'daily'])) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="form_kind" value="catalog_material_create">
                                        <input type="hidden" name="return_sheet" value="daily">
                                        <input type="hidden" name="sheet" value="daily">

                                        <label for="quick_catalog_material_group_id">Grupo *</label>
                                        <select id="quick_catalog_material_group_id" name="catalog_group_id" required>
                                            <option value="">Selecciona grupo</option>
                                            <?php foreach ($activityGroups as $group): ?>
                                                <?php
                                                if (!is_array($group)) {
                                                    continue;
                                                }
                                                $groupId = (int) ($group['id'] ?? 0);
                                                $groupName = trim((string) ($group['group_name'] ?? ''));
                                                if ($groupId <= 0 || $groupName === '') {
                                                    continue;
                                                }
                                                ?>
                                                <option value="<?= $groupId ?>" <?= $groupId === $catalogMaterialGroupId ? 'selected' : '' ?>><?= h($groupName) ?></option>
                                            <?php endforeach; ?>
                                        </select>

                                        <label for="quick_catalog_material_name">Material *</label>
                                        <input id="quick_catalog_material_name" name="catalog_material_name" type="text" required maxlength="180" value="<?= h($catalogMaterialName) ?>" placeholder="Ej: Mufa, Roseta, Cable drop">

                                        <label for="quick_catalog_material_unit">Unidad sugerida</label>
                                        <input id="quick_catalog_material_unit" name="catalog_unit_label" type="text" maxlength="20" value="<?= h($catalogMaterialUnitLabel) ?>" placeholder="und, ml, kg">

                                        <div class="inline-actions">
                                            <button class="btn btn-primary" type="submit">Guardar material</button>
                                        </div>
                                    </form>
                                </details>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="form-grid">
                        <div>
                            <h4>Grupos activos: <?= count($activityGroups) ?></h4>
                            <?php
                            $groupPreview = [];
                            foreach ($activityGroups as $groupItem) {
                                if (!is_array($groupItem)) {
                                    continue;
                                }
                                $name = trim((string) ($groupItem['group_name'] ?? ''));
                                if ($name !== '') {
                                    $groupPreview[] = $name;
                                }
                            }
                            $groupPreview = array_slice(array_values(array_unique($groupPreview)), 0, 12);
                            ?>
                            <?php if ($groupPreview === []): ?>
                                <p class="helper">Sin grupos cargados.</p>
                            <?php else: ?>
                                <p class="helper"><?= h(implode(' | ', $groupPreview)) ?></p>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h4>Actividades activas: <?= count($activityCatalog) ?></h4>
                            <?php
                            $activityPreview = [];
                            foreach ($activityCatalog as $item) {
                                if (!is_array($item)) {
                                    continue;
                                }
                                $groupName = trim((string) ($item['group_name'] ?? ''));
                                $activityName = trim((string) ($item['activity_name'] ?? ''));
                                if ($groupName !== '' && $activityName !== '') {
                                    $activityPreview[] = $groupName . ' - ' . $activityName;
                                }
                            }
                            $activityPreview = array_slice(array_values(array_unique($activityPreview)), 0, 12);
                            ?>
                            <?php if ($activityPreview === []): ?>
                                <p class="helper">Sin actividades cargadas.</p>
                            <?php else: ?>
                                <p class="helper"><?= h(implode(' | ', $activityPreview)) ?></p>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h4>Materiales activos: <?= count($materialCatalog) ?></h4>
                            <?php
                            $materialPreview = [];
                            foreach ($materialCatalog as $item) {
                                if (!is_array($item)) {
                                    continue;
                                }
                                $groupName = trim((string) ($item['group_name'] ?? ''));
                                $materialName = trim((string) ($item['material_name'] ?? ''));
                                if ($groupName !== '' && $materialName !== '') {
                                    $materialPreview[] = $groupName . ' - ' . $materialName;
                                }
                            }
                            $materialPreview = array_slice(array_values(array_unique($materialPreview)), 0, 12);
                            ?>
                            <?php if ($materialPreview === []): ?>
                                <p class="helper">Sin materiales cargados.</p>
                            <?php else: ?>
                                <p class="helper"><?= h(implode(' | ', $materialPreview)) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <form method="post" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'daily'])) ?>" id="construction-report-form">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="form_kind" value="report_create">
                <input type="hidden" name="sheet" value="daily">

                <div class="form-grid">
                    <div>
                        <label for="daily_project_id">Proyecto Zener *</label>
                        <select id="daily_project_id" name="project_id" required>
                            <option value="">Selecciona proyecto</option>
                            <?php foreach ($projects as $project): ?>
                                <?php
                                if (!is_array($project)) {
                                    continue;
                                }
                                $projectId = (int) ($project['id'] ?? 0);
                                ?>
                                <option value="<?= $projectId ?>" <?= $projectId === $formProjectId ? 'selected' : '' ?>>
                                    <?= h($projectLabel($project)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="daily_work_date">Fecha trabajo *</label>
                        <input id="daily_work_date" type="date" name="work_date" required value="<?= h($formWorkDate) ?>">
                    </div>

                    <div>
                        <label for="daily_technician_name">Tecnico</label>
                        <input id="daily_technician_name" type="text" value="<?= h($formTechnician) ?>" readonly>
                    </div>
                </div>

                <section class="construction-activities-section">
                    <div class="construction-activities-head">
                        <h3>Ubicacion georreferenciada *</h3>
                        <button type="button" class="btn" id="btn_capture_geo">Capturar ubicacion</button>
                    </div>
                    <p class="construction-activity-helper">Requisito obligatorio para guardar el trabajo diario.</p>
                    <input type="hidden" id="daily_geo_lat" name="geo_lat" value="<?= h($formGeoLat) ?>">
                    <input type="hidden" id="daily_geo_lng" name="geo_lng" value="<?= h($formGeoLng) ?>">
                    <input type="hidden" id="daily_geo_accuracy" name="geo_accuracy" value="<?= h($formGeoAccuracy) ?>">
                    <input type="hidden" id="daily_geo_source" name="geo_source" value="<?= h($formGeoSource) ?>">
                    <div class="helper" id="daily_geo_status">
                        <?php if ($formGeoLat !== '' && $formGeoLng !== ''): ?>
                            Coordenadas cargadas: <?= h($formGeoLat) ?>, <?= h($formGeoLng) ?>
                        <?php else: ?>
                            Aun no se captura ubicacion.
                        <?php endif; ?>
                    </div>
                </section>

                <section class="construction-activities-section">
                    <div class="construction-activities-head">
                        <h3>Actividades y materiales (lista por grupo)</h3>
                        <button type="button" class="btn" id="btn_add_activity_row">Agregar actividad</button>
                    </div>
                    <p class="construction-activity-helper">Selecciona grupo, luego actividades y materiales del mismo grupo (seleccion multiple).</p>

                    <div id="construction_activity_rows">
                        <?php foreach ($activityRowIndexes as $index): ?>
                            <?php
                            $rowGroup = trim((string) ($activityGroupRows[$index] ?? ''));
                            $rowActivities = is_array($activityNameRows[$index] ?? null) ? (array) $activityNameRows[$index] : [];
                            $rowMaterials = is_array($activityMaterialRows[$index] ?? null) ? (array) $activityMaterialRows[$index] : [];
                            $rowQty = trim((string) ($activityQtyRows[$index] ?? ''));
                            $rowNotes = trim((string) ($activityNoteRows[$index] ?? ''));
                            ?>
                            <div class="construction-activity-row" data-index="<?= $index ?>">
                                <div class="construction-activity-row-grid">
                                    <div>
                                        <label>Grupo *</label>
                                        <select name="activity_group[<?= $index ?>]" class="activity-group-select" required>
                                            <option value="">Selecciona grupo</option>
                                            <?php foreach ($groupNames as $groupName): ?>
                                                <option value="<?= h((string) $groupName) ?>" <?= $groupName === $rowGroup ? 'selected' : '' ?>>
                                                    <?= h((string) $groupName) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label>Actividades * (multiple)</label>
                                        <select name="activity_name[<?= $index ?>][]" class="activity-name-select" required multiple size="5">
                                            <?php foreach ($activityCatalog as $catalogItem): ?>
                                                <?php
                                                if (!is_array($catalogItem)) {
                                                    continue;
                                                }
                                                $catalogGroup = trim((string) ($catalogItem['group_name'] ?? ''));
                                                $catalogActivity = trim((string) ($catalogItem['activity_name'] ?? ''));
                                                if ($catalogGroup === '' || $catalogActivity === '') {
                                                    continue;
                                                }
                                                ?>
                                                <option
                                                    value="<?= h($catalogActivity) ?>"
                                                    data-group="<?= h($catalogGroup) ?>"
                                                    <?= in_array($catalogActivity, $rowActivities, true) ? 'selected' : '' ?>
                                                >
                                                    <?= h($catalogActivity) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label>Materiales (multiple)</label>
                                        <select name="activity_materials[<?= $index ?>][]" class="material-name-select" multiple size="5">
                                            <?php foreach ($materialCatalog as $catalogItem): ?>
                                                <?php
                                                if (!is_array($catalogItem)) {
                                                    continue;
                                                }
                                                $catalogGroup = trim((string) ($catalogItem['group_name'] ?? ''));
                                                $catalogMaterial = trim((string) ($catalogItem['material_name'] ?? ''));
                                                if ($catalogGroup === '' || $catalogMaterial === '') {
                                                    continue;
                                                }
                                                ?>
                                                <option
                                                    value="<?= h($catalogMaterial) ?>"
                                                    data-group="<?= h($catalogGroup) ?>"
                                                    <?= in_array($catalogMaterial, $rowMaterials, true) ? 'selected' : '' ?>
                                                >
                                                    <?= h($catalogMaterial) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div>
                                        <label>Cantidad *</label>
                                        <input type="number" step="0.01" min="0" name="activity_quantity[<?= $index ?>]" required value="<?= h($rowQty) ?>">
                                    </div>

                                    <div>
                                        <label>Observaciones actividad</label>
                                        <input type="text" maxlength="255" name="activity_notes[<?= $index ?>]" value="<?= h($rowNotes) ?>">
                                    </div>
                                </div>

                                <div class="inline-actions">
                                    <button type="button" class="btn btn-remove-activity-row">Quitar</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <div class="form-grid">
                    <div class="full">
                        <label for="daily_tasks_text">Observaciones del dia *</label>
                        <textarea
                            id="daily_tasks_text"
                            name="tasks_text"
                            required
                            placeholder="Resumen ejecutivo del trabajo realizado"
                        ><?= h($formTasks) ?></textarea>
                    </div>
                </div>

                <div class="inline-actions construction-submit-row">
                    <button type="submit" class="btn btn-primary">Guardar bitacora</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($sheet === 'history'): ?>
    <section class="card">
        <h2>Historial</h2>

        <?php if (!$canViewReview): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <form method="get" class="construction-filter-grid">
                <input type="hidden" name="action" value="open_module">
                <input type="hidden" name="id" value="<?= $moduleId ?>">
                <input type="hidden" name="sheet" value="history">

                <div>
                    <label for="report_filter_project">Proyecto Zener</label>
                    <select id="report_filter_project" name="project_id">
                        <option value="0">Todos los proyectos</option>
                        <?php foreach ($projects as $project): ?>
                            <?php
                            if (!is_array($project)) {
                                continue;
                            }
                            $projectId = (int) ($project['id'] ?? 0);
                            ?>
                            <option value="<?= $projectId ?>" <?= $projectId === $selectedProjectId ? 'selected' : '' ?>>
                                <?= h($projectLabel($project)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="inline-actions construction-filter-actions">
                    <button type="submit" class="btn btn-primary">Filtrar</button>
                    <a class="btn" href="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'history'])) ?>">Limpiar</a>
                </div>
            </form>

            <?php if ($reports === []): ?>
                <p>No hay registros cargados para el filtro actual.</p>
            <?php else: ?>
                <?php
                $historyRows = [];
                foreach ($reports as $report) {
                    if (!is_array($report)) {
                        continue;
                    }

                    $reportProjectId = (int) ($report['project_id'] ?? 0);
                    $reportProjectCode = trim((string) ($report['project_code'] ?? ''));
                    $reportProjectName = trim((string) ($report['project_name'] ?? ''));
                    $reportProjectLabel = $reportProjectName !== '' ? $reportProjectName : ('Proyecto ' . $reportProjectId);
                    if ($reportProjectCode !== '') {
                        $reportProjectLabel = $reportProjectCode . ' - ' . $reportProjectLabel;
                    }

                    $technicianLabel = trim((string) ($report['technician_name'] ?? '-'));
                    $technicianEmail = trim((string) ($report['technician_email'] ?? ''));
                    if ($technicianEmail !== '') {
                        $technicianLabel .= ' (' . $technicianEmail . ')';
                    }

                    $geoLatRaw = trim((string) ($report['location_lat'] ?? ''));
                    $geoLngRaw = trim((string) ($report['location_lng'] ?? ''));
                    $geoAccuracyRaw = trim((string) ($report['location_accuracy_m'] ?? ''));
                    $geoLabel = '-';
                    if ($geoLatRaw !== '' && $geoLngRaw !== '') {
                        $geoLabel = $geoLatRaw . ', ' . $geoLngRaw;
                        if ($geoAccuracyRaw !== '') {
                            $geoLabel .= ' (±' . $geoAccuracyRaw . ' m)';
                        }
                    }

                    $reportActivities = is_array($report['activities'] ?? null) ? $report['activities'] : [];
                    if ($reportActivities === []) {
                        $historyRows[] = [
                            'work_date' => (string) ($report['work_date'] ?? '-'),
                            'project_label' => $reportProjectLabel,
                            'technician_label' => $technicianLabel,
                            'group_name' => '-',
                            'activity_name' => '-',
                            'materials' => '-',
                            'quantity' => '-',
                            'activity_notes' => '',
                            'geo_label' => $geoLabel,
                            'tasks_text' => (string) ($report['tasks_text'] ?? ''),
                        ];
                        continue;
                    }

                    foreach ($reportActivities as $activity) {
                        if (!is_array($activity)) {
                            continue;
                        }

                        $activityMaterials = is_array($activity['materials'] ?? null) ? $activity['materials'] : [];
                        $materialNames = [];
                        foreach ($activityMaterials as $materialItem) {
                            if (!is_array($materialItem)) {
                                continue;
                            }
                            $materialName = trim((string) ($materialItem['material_name'] ?? ''));
                            if ($materialName !== '') {
                                $materialNames[] = $materialName;
                            }
                        }

                        $historyRows[] = [
                            'work_date' => (string) ($report['work_date'] ?? '-'),
                            'project_label' => $reportProjectLabel,
                            'technician_label' => $technicianLabel,
                            'group_name' => (string) ($activity['group_name'] ?? '-'),
                            'activity_name' => (string) ($activity['activity_name'] ?? '-'),
                            'materials' => $materialNames !== [] ? implode(', ', array_values(array_unique($materialNames))) : '-',
                            'quantity' => (string) ($activity['quantity'] ?? '0'),
                            'activity_notes' => (string) ($activity['notes'] ?? ''),
                            'geo_label' => $geoLabel,
                            'tasks_text' => (string) ($report['tasks_text'] ?? ''),
                        ];
                    }
                }
                ?>
                <div class="table-wrap">
                    <table class="construction-history-table">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Proyecto</th>
                                <th>Tecnico</th>
                                <th>Grupo</th>
                                <th>Actividades</th>
                                <th>Materiales</th>
                                <th>Cantidad</th>
                                <th>Obs. actividad</th>
                                <th>Geo</th>
                                <th>Obs. del dia</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($historyRows as $row): ?>
                                <?php if (!is_array($row)) { continue; } ?>
                                <tr>
                                    <td><?= h((string) ($row['work_date'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['project_label'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['technician_label'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['group_name'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['activity_name'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['materials'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['quantity'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['activity_notes'] ?? '')) ?></td>
                                    <td><?= h((string) ($row['geo_label'] ?? '-')) ?></td>
                                    <td class="construction-history-notes"><?= h((string) ($row['tasks_text'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<script>
(function () {
    const catalogByGroup = <?= $catalogByGroupJson ?>;
    const materialCatalogByGroup = <?= $materialCatalogByGroupJson ?>;
    const rowsContainer = document.getElementById('construction_activity_rows');
    const addRowButton = document.getElementById('btn_add_activity_row');
    const formElement = document.getElementById('construction-report-form');
    const captureGeoButton = document.getElementById('btn_capture_geo');
    const geoLatInput = document.getElementById('daily_geo_lat');
    const geoLngInput = document.getElementById('daily_geo_lng');
    const geoAccuracyInput = document.getElementById('daily_geo_accuracy');
    const geoSourceInput = document.getElementById('daily_geo_source');
    const geoStatus = document.getElementById('daily_geo_status');

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function syncSelectByGroup(selectElement, selectedGroup) {
        if (!selectElement) {
            return;
        }

        const options = Array.from(selectElement.querySelectorAll('option[data-group]'));
        options.forEach((option) => {
            const optionGroup = String(option.getAttribute('data-group') || '');
            option.hidden = selectedGroup !== '' && optionGroup !== selectedGroup;
        });

        const selectedOptions = Array.from(selectElement.selectedOptions || []);
        selectedOptions.forEach((option) => {
            if (option.hidden) {
                option.selected = false;
            }
        });
    }

    function syncRowOptionsByGroup(row) {
        if (!row) {
            return;
        }

        const groupSelect = row.querySelector('.activity-group-select');
        const activitySelect = row.querySelector('.activity-name-select');
        const materialSelect = row.querySelector('.material-name-select');
        if (!groupSelect || !activitySelect || !materialSelect) {
            return;
        }

        const selectedGroup = String(groupSelect.value || '');
        syncSelectByGroup(activitySelect, selectedGroup);
        syncSelectByGroup(materialSelect, selectedGroup);
    }

    function bindRow(row) {
        if (!row) {
            return;
        }

        const groupSelect = row.querySelector('.activity-group-select');
        if (groupSelect) {
            groupSelect.addEventListener('change', function () {
                syncRowOptionsByGroup(row);
            });
        }

        const removeButton = row.querySelector('.btn-remove-activity-row');
        if (removeButton) {
            removeButton.addEventListener('click', function () {
                if (!rowsContainer) {
                    return;
                }
                const rows = rowsContainer.querySelectorAll('.construction-activity-row');
                if (rows.length <= 1) {
                    row.querySelectorAll('input, select').forEach((field) => {
                        if (field.tagName === 'SELECT') {
                            if (field.multiple) {
                                Array.from(field.options).forEach((option) => {
                                    option.selected = false;
                                });
                            } else {
                                field.selectedIndex = 0;
                            }
                        } else {
                            field.value = '';
                        }
                    });
                    syncRowOptionsByGroup(row);
                    return;
                }
                row.remove();
            });
        }

        syncRowOptionsByGroup(row);
    }

    function nextRowIndex() {
        if (!rowsContainer) {
            return 0;
        }

        let maxIndex = -1;
        rowsContainer.querySelectorAll('.construction-activity-row').forEach((row) => {
            const rowIndex = parseInt(row.getAttribute('data-index') || '0', 10);
            if (!Number.isNaN(rowIndex) && rowIndex > maxIndex) {
                maxIndex = rowIndex;
            }
        });

        return maxIndex + 1;
    }

    function buildActivityOptionsHtml() {
        return Object.entries(catalogByGroup).flatMap(([group, activities]) => {
            if (!Array.isArray(activities)) {
                return [];
            }
            return activities.map((activity) => {
                const activityName = String((activity && activity.activity_name) || '');
                if (!activityName) {
                    return '';
                }
                return `<option value="${escapeHtml(activityName)}" data-group="${escapeHtml(group)}">${escapeHtml(activityName)}</option>`;
            });
        }).join('');
    }

    function buildMaterialOptionsHtml() {
        return Object.entries(materialCatalogByGroup).flatMap(([group, materials]) => {
            if (!Array.isArray(materials)) {
                return [];
            }
            return materials.map((material) => {
                const materialName = String((material && material.material_name) || '');
                if (!materialName) {
                    return '';
                }
                return `<option value="${escapeHtml(materialName)}" data-group="${escapeHtml(group)}">${escapeHtml(materialName)}</option>`;
            });
        }).join('');
    }

    function createActivityRow() {
        const rowIndex = nextRowIndex();
        const row = document.createElement('div');
        row.className = 'construction-activity-row';
        row.setAttribute('data-index', String(rowIndex));
        row.innerHTML = `
            <div class="construction-activity-row-grid">
                <div>
                    <label>Grupo *</label>
                    <select name="activity_group[${rowIndex}]" class="activity-group-select" required>
                        <option value="">Selecciona grupo</option>
                        ${Object.keys(catalogByGroup).sort().map((group) => `<option value="${escapeHtml(group)}">${escapeHtml(group)}</option>`).join('')}
                    </select>
                </div>
                <div>
                    <label>Actividades * (multiple)</label>
                    <select name="activity_name[${rowIndex}][]" class="activity-name-select" required multiple size="5">
                        ${buildActivityOptionsHtml()}
                    </select>
                </div>
                <div>
                    <label>Materiales (multiple)</label>
                    <select name="activity_materials[${rowIndex}][]" class="material-name-select" multiple size="5">
                        ${buildMaterialOptionsHtml()}
                    </select>
                </div>
                <div>
                    <label>Cantidad *</label>
                    <input type="number" step="0.01" min="0" name="activity_quantity[${rowIndex}]" required>
                </div>
                <div>
                    <label>Observaciones actividad</label>
                    <input type="text" maxlength="255" name="activity_notes[${rowIndex}]">
                </div>
            </div>
            <div class="inline-actions">
                <button type="button" class="btn btn-remove-activity-row">Quitar</button>
            </div>
        `;
        bindRow(row);
        return row;
    }

    function hasGeo() {
        const lat = geoLatInput ? String(geoLatInput.value || '').trim() : '';
        const lng = geoLngInput ? String(geoLngInput.value || '').trim() : '';
        return lat !== '' && lng !== '';
    }

    function setGeoStatus(message, isError) {
        if (!geoStatus) {
            return;
        }
        geoStatus.textContent = message;
        geoStatus.style.color = isError ? '#b0202f' : '#395777';
    }

    function setGeoFromPosition(position, sourceLabel) {
        if (!position || !position.coords || !geoLatInput || !geoLngInput || !geoAccuracyInput || !geoSourceInput) {
            return;
        }

        const lat = Number(position.coords.latitude);
        const lng = Number(position.coords.longitude);
        const accuracy = Number(position.coords.accuracy || 0);
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
            setGeoStatus('No se pudieron leer coordenadas validas.', true);
            return;
        }

        geoLatInput.value = lat.toFixed(7);
        geoLngInput.value = lng.toFixed(7);
        geoAccuracyInput.value = Number.isFinite(accuracy) && accuracy > 0 ? accuracy.toFixed(2) : '';
        geoSourceInput.value = sourceLabel || 'browser_gps';

        let message = `Ubicacion capturada: ${geoLatInput.value}, ${geoLngInput.value}`;
        if (geoAccuracyInput.value !== '') {
            message += ` (±${geoAccuracyInput.value} m)`;
        }
        setGeoStatus(message, false);
    }

    function captureGeolocation() {
        if (!navigator.geolocation) {
            setGeoStatus('Este dispositivo no permite geolocalizacion en navegador.', true);
            return;
        }

        if (captureGeoButton) {
            captureGeoButton.disabled = true;
        }
        setGeoStatus('Capturando ubicacion...', false);

        navigator.geolocation.getCurrentPosition(
            function (position) {
                setGeoFromPosition(position, 'browser_gps');
                if (captureGeoButton) {
                    captureGeoButton.disabled = false;
                }
            },
            function (error) {
                let detail = 'No fue posible capturar ubicacion.';
                if (error && typeof error.message === 'string' && error.message.trim() !== '') {
                    detail = `No fue posible capturar ubicacion: ${error.message}`;
                }
                setGeoStatus(detail, true);
                if (captureGeoButton) {
                    captureGeoButton.disabled = false;
                }
            },
            {
                enableHighAccuracy: true,
                timeout: 15000,
                maximumAge: 0,
            }
        );
    }

    if (rowsContainer) {
        rowsContainer.querySelectorAll('.construction-activity-row').forEach((row) => bindRow(row));
    }

    if (addRowButton && rowsContainer) {
        addRowButton.addEventListener('click', function () {
            rowsContainer.appendChild(createActivityRow());
        });
    }

    if (captureGeoButton) {
        captureGeoButton.addEventListener('click', function () {
            captureGeolocation();
        });
    }

    if (formElement) {
        formElement.addEventListener('submit', function (event) {
            if (!hasGeo()) {
                event.preventDefault();
                setGeoStatus('Debes capturar ubicacion georreferenciada antes de guardar.', true);
            }
        });
    }

    if (hasGeo()) {
        let message = `Coordenadas cargadas: ${String(geoLatInput.value).trim()}, ${String(geoLngInput.value).trim()}`;
        const accuracyValue = geoAccuracyInput ? String(geoAccuracyInput.value || '').trim() : '';
        if (accuracyValue !== '') {
            message += ` (±${accuracyValue} m)`;
        }
        setGeoStatus(message, false);
    }
})();
</script>
