<?php
$projects = is_array($projects ?? null) ? $projects : [];
$photos = is_array($photos ?? null) ? $photos : [];
$photosSummary = is_array($photosSummary ?? null) ? $photosSummary : [];
$uploadForm = is_array($uploadForm ?? null) ? $uploadForm : [];
$uploadFormErrors = is_array($uploadFormErrors ?? null) ? $uploadFormErrors : [];
$galleryFormErrors = is_array($galleryFormErrors ?? null) ? $galleryFormErrors : [];
$assignmentRecords = is_array($assignmentRecords ?? null) ? $assignmentRecords : [];
$assignmentForm = is_array($assignmentForm ?? null) ? $assignmentForm : [];
$assignmentFormErrors = is_array($assignmentFormErrors ?? null) ? $assignmentFormErrors : [];
$technicians = is_array($technicians ?? null) ? $technicians : [];
$availableSheets = is_array($availableSheets ?? null) ? $availableSheets : [];
$sectionOptions = is_array($sectionOptions ?? null) ? $sectionOptions : [];

$moduleId = (int) ($module['id'] ?? 0);
$sheet = trim((string) ($sheet ?? 'upload'));
if ($sheet === '') {
    $sheet = 'upload';
}
$selectedProjectId = (int) ($selectedProjectId ?? 0);
$selectedSectionKey = trim((string) ($selectedSectionKey ?? ''));
$galleryLimit = (int) ($galleryLimit ?? 120);
if ($galleryLimit < 20) {
    $galleryLimit = 20;
}
if ($galleryLimit > 500) {
    $galleryLimit = 500;
}

$canViewUpload = !empty($canViewUpload);
$canEditUpload = !empty($canEditUpload);
$canViewGallery = !empty($canViewGallery);
$canEditGallery = !empty($canEditGallery);
$canViewAssignments = !empty($canViewAssignments);
$canEditAssignments = !empty($canEditAssignments);
$restrictProjectsToAssignments = !empty($restrictProjectsToAssignments);

$uploadProjectId = (int) ($uploadForm['project_id'] ?? $selectedProjectId);
$uploadSectionKey = trim((string) ($uploadForm['section_key'] ?? ($selectedSectionKey !== '' ? $selectedSectionKey : 'general')));
if ($uploadSectionKey === '' || !isset($sectionOptions[$uploadSectionKey])) {
    $uploadSectionKey = array_key_first($sectionOptions) ?: 'general';
}
$uploadCaption = trim((string) ($uploadForm['caption'] ?? ''));
$uploadShotAt = trim((string) ($uploadForm['shot_at'] ?? ''));
$uploadGeoLat = trim((string) ($uploadForm['geo_lat'] ?? ''));
$uploadGeoLng = trim((string) ($uploadForm['geo_lng'] ?? ''));
$uploadGeoAccuracy = trim((string) ($uploadForm['geo_accuracy'] ?? ''));
$uploadGeoSource = trim((string) ($uploadForm['geo_source'] ?? ''));

$assignmentProjectId = (int) ($assignmentForm['project_id'] ?? $selectedProjectId);
$assignmentTechnicianUserId = (int) ($assignmentForm['technician_user_id'] ?? 0);

$projectLabel = static function (array $project): string {
    $projectId = (int) ($project['id'] ?? 0);
    $projectOwnId = trim((string) ($project['id_propio'] ?? $project['custom_id'] ?? ''));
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

$thumbnailFromPhoto = static function (array $photo): string {
    $fileId = trim((string) ($photo['drive_file_id'] ?? ''));
    if ($fileId !== '') {
        return 'https://drive.google.com/thumbnail?id=' . rawurlencode($fileId) . '&sz=w480';
    }
    return trim((string) ($photo['drive_url'] ?? ''));
};
?>

<section class="page-header">
    <h1><?= h((string) ($module['name'] ?? 'Fotos FTTH Zener')) ?></h1>
    <a href="<?= h(url_for('dashboard')) ?>" class="btn">Volver al panel</a>
</section>

<section class="card construction-guide">
    <p><strong>App objetivo:</strong> carga de fotos FTTH por proyecto con respaldo en Google Drive y registro en MySQL.</p>
    <p><strong>Referencia analizada:</strong> el checklist local usa fotos embebidas en JSON; aqui se reemplaza por enlaces Drive para evitar sobrecarga del servidor.</p>
    <?php if ($restrictProjectsToAssignments): ?>
        <p><strong>Acceso restringido:</strong> solo ves proyectos asignados a tu usuario.</p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Hojas del modulo</h2>
    <div class="inline-actions">
        <?php foreach ($availableSheets as $sheetKey => $sheetLabel): ?>
            <a
                class="btn <?= $sheetKey === $sheet ? 'btn-primary' : '' ?>"
                href="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => (string) $sheetKey, 'project_id' => $selectedProjectId > 0 ? $selectedProjectId : null, 'section' => $selectedSectionKey !== '' ? $selectedSectionKey : null])) ?>"
            >
                <?= h((string) $sheetLabel) ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($sheet === 'upload'): ?>
    <section class="card">
        <h2>Subir fotos por proyecto FTTH</h2>

        <?php if (!$canViewUpload): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <?php if (!$canEditUpload): ?>
                <p class="helper">Tu perfil puede ver la hoja, pero no cargar fotos.</p>
            <?php endif; ?>

            <?php foreach ($uploadFormErrors as $error): ?>
                <div class="flash error"><?= h((string) $error) ?></div>
            <?php endforeach; ?>

            <form method="post" enctype="multipart/form-data" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'upload', 'project_id' => $uploadProjectId > 0 ? $uploadProjectId : null])) ?>" class="construction-catalog-form">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="form_kind" value="photo_upload">
                <input type="hidden" name="sheet" value="upload">

                <label for="photo_project_id">Proyecto FTTH *</label>
                <select id="photo_project_id" name="project_id" required <?= !$canEditUpload ? 'disabled' : '' ?>>
                    <option value="">Selecciona proyecto</option>
                    <?php foreach ($projects as $project): ?>
                        <?php
                        if (!is_array($project)) {
                            continue;
                        }
                        $pid = (int) ($project['id'] ?? 0);
                        if ($pid <= 0) {
                            continue;
                        }
                        ?>
                        <option value="<?= $pid ?>" <?= $pid === $uploadProjectId ? 'selected' : '' ?>><?= h($projectLabel($project)) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="photo_section_key">Seccion *</label>
                <select id="photo_section_key" name="section_key" required <?= !$canEditUpload ? 'disabled' : '' ?>>
                    <?php foreach ($sectionOptions as $sectionKey => $sectionLabel): ?>
                        <option value="<?= h((string) $sectionKey) ?>" <?= (string) $sectionKey === $uploadSectionKey ? 'selected' : '' ?>><?= h((string) $sectionLabel) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="photo_caption">Observacion general (opcional)</label>
                <input id="photo_caption" name="caption" type="text" maxlength="255" value="<?= h($uploadCaption) ?>" placeholder="Ej: Evidencia de cierre de tramo" <?= !$canEditUpload ? 'disabled' : '' ?>>

                <label for="photo_shot_at">Fecha/hora de captura (opcional)</label>
                <input id="photo_shot_at" name="shot_at" type="datetime-local" value="<?= h($uploadShotAt) ?>" <?= !$canEditUpload ? 'disabled' : '' ?>>

                <label for="photo_files">Fotos (max 10 por carga, 25MB c/u) *</label>
                <input id="photo_files" name="ftth_photos[]" type="file" accept="image/*" multiple <?= !$canEditUpload ? 'disabled' : '' ?>>

                <div class="construction-geo-panel">
                    <div class="inline-actions">
                        <button type="button" id="capture-ftth-geo" class="btn" <?= !$canEditUpload ? 'disabled' : '' ?>>Capturar ubicacion</button>
                        <span class="helper" id="ftth-geo-status">Sin georreferencia manual.</span>
                    </div>
                    <input type="hidden" id="ftth_geo_lat" name="geo_lat" value="<?= h($uploadGeoLat) ?>">
                    <input type="hidden" id="ftth_geo_lng" name="geo_lng" value="<?= h($uploadGeoLng) ?>">
                    <input type="hidden" id="ftth_geo_accuracy" name="geo_accuracy" value="<?= h($uploadGeoAccuracy) ?>">
                    <input type="hidden" id="ftth_geo_source" name="geo_source" value="<?= h($uploadGeoSource) ?>">
                    <p class="helper">Si no capturas manualmente, se intentara usar metadata EXIF de cada foto.</p>
                </div>

                <?php if ($canEditUpload): ?>
                    <div class="inline-actions">
                        <button class="btn btn-primary" type="submit">Subir a Drive y registrar</button>
                    </div>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($sheet === 'gallery'): ?>
    <section class="card">
        <h2>Galeria de fotos FTTH</h2>

        <?php if (!$canViewGallery): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <?php foreach ($galleryFormErrors as $error): ?>
                <div class="flash error"><?= h((string) $error) ?></div>
            <?php endforeach; ?>

            <form method="get" action="<?= h(url_for('open_module')) ?>" class="construction-catalog-form">
                <input type="hidden" name="action" value="open_module">
                <input type="hidden" name="id" value="<?= $moduleId ?>">
                <input type="hidden" name="sheet" value="gallery">

                <label for="gallery_project_id">Proyecto</label>
                <select id="gallery_project_id" name="project_id">
                    <option value="">Todos</option>
                    <?php foreach ($projects as $project): ?>
                        <?php
                        if (!is_array($project)) {
                            continue;
                        }
                        $pid = (int) ($project['id'] ?? 0);
                        if ($pid <= 0) {
                            continue;
                        }
                        ?>
                        <option value="<?= $pid ?>" <?= $pid === $selectedProjectId ? 'selected' : '' ?>><?= h($projectLabel($project)) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="gallery_section">Seccion</label>
                <select id="gallery_section" name="section">
                    <option value="">Todas</option>
                    <?php foreach ($sectionOptions as $sectionKey => $sectionLabel): ?>
                        <option value="<?= h((string) $sectionKey) ?>" <?= (string) $sectionKey === $selectedSectionKey ? 'selected' : '' ?>><?= h((string) $sectionLabel) ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="gallery_limit">Limite</label>
                <select id="gallery_limit" name="limit">
                    <?php foreach ([50, 100, 150, 200, 300, 500] as $limitOption): ?>
                        <option value="<?= $limitOption ?>" <?= $galleryLimit === $limitOption ? 'selected' : '' ?>><?= $limitOption ?></option>
                    <?php endforeach; ?>
                </select>

                <div class="inline-actions">
                    <button class="btn btn-primary" type="submit">Aplicar filtros</button>
                </div>
            </form>

            <div class="construction-kpi-grid">
                <div class="construction-kpi-card">
                    <div class="construction-kpi-label">Fotos registradas</div>
                    <div class="construction-kpi-value"><?= (int) ($photosSummary['total_photos'] ?? 0) ?></div>
                </div>
                <div class="construction-kpi-card">
                    <div class="construction-kpi-label">Proyectos con fotos</div>
                    <div class="construction-kpi-value"><?= (int) ($photosSummary['total_projects'] ?? 0) ?></div>
                </div>
                <div class="construction-kpi-card">
                    <div class="construction-kpi-label">Ultima carga</div>
                    <div class="construction-kpi-value"><?= h((string) ($photosSummary['last_upload_at'] ?? '-')) ?></div>
                </div>
            </div>

            <?php if ($photos === []): ?>
                <p class="helper">No hay fotos para los filtros seleccionados.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="construction-history-table">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Proyecto</th>
                                <th>Seccion</th>
                                <th>Vista</th>
                                <th>Drive</th>
                                <th>Cargado por</th>
                                <th>Ubicacion</th>
                                <th>Accion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($photos as $photo): ?>
                                <?php
                                if (!is_array($photo)) {
                                    continue;
                                }
                                $photoId = (int) ($photo['id'] ?? 0);
                                if ($photoId <= 0) {
                                    continue;
                                }
                                $thumbnail = $thumbnailFromPhoto($photo);
                                $driveUrl = trim((string) ($photo['drive_url'] ?? ''));
                                $geoText = '-';
                                $lat = trim((string) ($photo['location_lat'] ?? ''));
                                $lng = trim((string) ($photo['location_lng'] ?? ''));
                                if ($lat !== '' && $lng !== '') {
                                    $geoText = $lat . ', ' . $lng;
                                }
                                ?>
                                <tr>
                                    <td><?= h((string) ($photo['created_at'] ?? '-')) ?></td>
                                    <td>
                                        <strong><?= h((string) ($photo['project_code'] ?? '-')) ?></strong><br>
                                        <span class="helper"><?= h((string) ($photo['project_name'] ?? '')) ?></span>
                                    </td>
                                    <td>
                                        <span class="badge"><?= h((string) ($photo['section_label'] ?? '-')) ?></span>
                                        <?php if (trim((string) ($photo['caption'] ?? '')) !== ''): ?>
                                            <div class="helper"><?= h((string) ($photo['caption'] ?? '')) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($thumbnail !== ''): ?>
                                            <a href="<?= h($driveUrl !== '' ? $driveUrl : $thumbnail) ?>" target="_blank" rel="noopener">
                                                <img src="<?= h($thumbnail) ?>" alt="Foto FTTH" style="width:92px;height:62px;object-fit:cover;border-radius:8px;border:1px solid #d7e1ee;">
                                            </a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($driveUrl !== ''): ?>
                                            <a href="<?= h($driveUrl) ?>" target="_blank" rel="noopener">Abrir en Drive</a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= h((string) ($photo['uploaded_by_name'] ?? '-')) ?><br>
                                        <span class="helper"><?= h((string) ($photo['uploaded_by_email'] ?? '')) ?></span>
                                    </td>
                                    <td><?= h($geoText) ?></td>
                                    <td>
                                        <?php if ($canEditGallery): ?>
                                            <form method="post" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'gallery', 'project_id' => $selectedProjectId > 0 ? $selectedProjectId : null, 'section' => $selectedSectionKey !== '' ? $selectedSectionKey : null])) ?>" onsubmit="return confirm('Eliminar este registro de la galeria?');">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="form_kind" value="photo_delete">
                                                <input type="hidden" name="photo_id" value="<?= $photoId ?>">
                                                <button type="submit" class="btn btn-danger">Eliminar</button>
                                            </form>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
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
        <h2>Asignaciones Proyecto -> Tecnico</h2>

        <?php if (!$canViewAssignments): ?>
            <p class="helper">No tienes permisos para ver esta hoja.</p>
        <?php else: ?>
            <?php if (!$canEditAssignments): ?>
                <p class="helper">Tu perfil puede ver asignaciones, pero no modificarlas.</p>
            <?php endif; ?>

            <?php foreach ($assignmentFormErrors as $error): ?>
                <div class="flash error"><?= h((string) $error) ?></div>
            <?php endforeach; ?>

            <?php if ($canEditAssignments): ?>
                <form method="post" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'assignments'])) ?>" class="construction-catalog-form">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="form_kind" value="assignment_add">
                    <input type="hidden" name="return_sheet" value="assignments">

                    <label for="assignment_project_id">Proyecto *</label>
                    <select id="assignment_project_id" name="assignment_project_id" required>
                        <option value="">Selecciona proyecto</option>
                        <?php foreach ($projects as $project): ?>
                            <?php
                            if (!is_array($project)) {
                                continue;
                            }
                            $pid = (int) ($project['id'] ?? 0);
                            if ($pid <= 0) {
                                continue;
                            }
                            ?>
                            <option value="<?= $pid ?>" <?= $pid === $assignmentProjectId ? 'selected' : '' ?>><?= h($projectLabel($project)) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label for="assignment_technician_user_id">Tecnico *</label>
                    <select id="assignment_technician_user_id" name="assignment_technician_user_id" required>
                        <option value="">Selecciona tecnico</option>
                        <?php foreach ($technicians as $technician): ?>
                            <?php
                            if (!is_array($technician)) {
                                continue;
                            }
                            $techId = (int) ($technician['id'] ?? 0);
                            if ($techId <= 0) {
                                continue;
                            }
                            ?>
                            <option value="<?= $techId ?>" <?= $techId === $assignmentTechnicianUserId ? 'selected' : '' ?>>
                                <?= h((string) ($technician['name'] ?? 'Tecnico')) ?> (<?= h((string) ($technician['email'] ?? '')) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="inline-actions">
                        <button class="btn btn-primary" type="submit">Asignar</button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($assignmentRecords === []): ?>
                <p class="helper">Sin asignaciones registradas.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="construction-history-table">
                        <thead>
                            <tr>
                                <th>Proyecto ID</th>
                                <th>Tecnico</th>
                                <th>Asignado por</th>
                                <th>Fecha</th>
                                <th>Accion</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assignmentRecords as $row): ?>
                                <?php
                                if (!is_array($row)) {
                                    continue;
                                }
                                $assignmentProject = (int) ($row['project_id'] ?? 0);
                                $assignmentTech = (int) ($row['technician_user_id'] ?? 0);
                                if ($assignmentProject <= 0 || $assignmentTech <= 0) {
                                    continue;
                                }
                                ?>
                                <tr>
                                    <td><?= $assignmentProject ?></td>
                                    <td><?= h((string) ($row['technician_name'] ?? '-')) ?> <span class="helper">(<?= h((string) ($row['technician_email'] ?? '')) ?>)</span></td>
                                    <td><?= h((string) ($row['assigned_by_name'] ?? '-')) ?></td>
                                    <td><?= h((string) ($row['updated_at'] ?? $row['created_at'] ?? '-')) ?></td>
                                    <td>
                                        <?php if ($canEditAssignments): ?>
                                            <form method="post" action="<?= h(url_for('open_module', ['id' => $moduleId, 'sheet' => 'assignments'])) ?>" onsubmit="return confirm('Quitar asignacion?');">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="form_kind" value="assignment_remove">
                                                <input type="hidden" name="return_sheet" value="assignments">
                                                <input type="hidden" name="assignment_project_id" value="<?= $assignmentProject ?>">
                                                <input type="hidden" name="assignment_technician_user_id" value="<?= $assignmentTech ?>">
                                                <button type="submit" class="btn btn-danger">Quitar</button>
                                            </form>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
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
    const captureBtn = document.getElementById("capture-ftth-geo");
    if (!captureBtn) return;

    const statusEl = document.getElementById("ftth-geo-status");
    const latEl = document.getElementById("ftth_geo_lat");
    const lngEl = document.getElementById("ftth_geo_lng");
    const accEl = document.getElementById("ftth_geo_accuracy");
    const srcEl = document.getElementById("ftth_geo_source");

    const setStatus = (text) => {
        if (statusEl) statusEl.textContent = text;
    };

    captureBtn.addEventListener("click", () => {
        if (!("geolocation" in navigator)) {
            setStatus("Tu navegador no soporta geolocalizacion.");
            return;
        }

        setStatus("Capturando ubicacion...");
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const coords = position.coords || {};
                if (latEl) latEl.value = Number(coords.latitude || 0).toFixed(7);
                if (lngEl) lngEl.value = Number(coords.longitude || 0).toFixed(7);
                if (accEl) accEl.value = coords.accuracy ? Number(coords.accuracy).toFixed(2) : "";
                if (srcEl) srcEl.value = "browser_gps";
                setStatus("Ubicacion capturada correctamente.");
            },
            (error) => {
                setStatus("No se pudo capturar ubicacion: " + (error && error.message ? error.message : "error"));
            },
            {
                enableHighAccuracy: true,
                maximumAge: 0,
                timeout: 12000
            }
        );
    });

    if (latEl && lngEl && latEl.value !== "" && lngEl.value !== "") {
        setStatus("Ubicacion cargada en formulario.");
    }
})();
</script>
