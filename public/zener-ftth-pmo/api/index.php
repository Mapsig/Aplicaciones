<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/state-store.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/xlsx.php';

zener_ftth_handle_options();

function zener_ftth_permission_scope_for_path(string $path): string
{
    if (preg_match('#^/projects/\d+/addresses(?:/\d+)?$#', $path) === 1) {
        return 'final_work';
    }

    if ($path === '/projects' || $path === '/projects.xlsx' || preg_match('#^/projects/\d+($|/)#', $path) === 1) {
        return 'projects';
    }

    if ($path === '/crew-planning') {
        return 'projects';
    }

    if ($path === '/work-tariffs' || $path === '/stages' || $path === '/crews' || preg_match('#^/stages/\d+$#', $path) === 1) {
        return 'catalogs';
    }

    if ($path === '/materials/master') {
        return 'master_materials';
    }

    if ($path === '/mo/master') {
        return 'master_mo';
    }

    if (
        $path === '/activities'
        || preg_match('#^/activities/\d+$#', $path) === 1
        || $path === '/materials/receptions'
        || $path === '/materials/receptions/document'
        || $path === '/materials/stock'
        || $path === '/stage-defaults'
        || $path === '/stage-defaults/materials'
        || $path === '/stage-defaults/labor'
        || preg_match('#^/stage-defaults/materials/\d+$#', $path) === 1
        || preg_match('#^/stage-defaults/labor/\d+$#', $path) === 1
    ) {
        return 'materials';
    }

    if ($path === '/reports/summary' || $path === '/reports/daily-progress' || $path === '/reports/stage-progress' || $path === '/reports/stage-progress.xlsx') {
        return 'stage_progress';
    }

    if ($path === '/monday/layout') {
        return 'monday';
    }

    if ($path === '/reports/pb-calculator' || $path === '/reports/pb-estimate') {
        return 'pb_calculator';
    }

    if ($path === '/predictions/most-used') {
        return 'projects';
    }

    if (
        $path === '/reports/final-work'
        || $path === '/reports/final-work.xlsx'
        || $path === '/final-work/rows'
        || preg_match('#^/final-work/rows/\d+$#', $path) === 1
        || $path === '/predictions/final-work-mo'
    ) {
        return 'final_work';
    }

    if (str_starts_with($path, '/reports/')) {
        return 'reports';
    }

    return 'module';
}

function zener_ftth_permission_ability_for_method(string $method): string
{
    $safeMethod = strtoupper(trim($method));
    return in_array($safeMethod, ['GET', 'HEAD'], true) ? 'view' : 'edit';
}

/**
 * @param array<string, mixed> $storage
 */
function zener_ftth_require_admin_maintenance(array $storage): void
{
    $policy = zener_ftth_policy($storage);
    if (!((bool) ($policy['has_full_access'] ?? false))) {
        throw new RuntimeException('Solo admin/super usuario puede ejecutar mantenimiento de base.');
    }
}

zener_ftth_run_guarded(static function (): void {
    $storage = zener_ftth_open_storage();
    if (!($storage['ok'] ?? false)) {
        zener_ftth_send_error(zener_ftth_safe_string($storage['message'] ?? 'No se pudo abrir almacenamiento de Zener FTTH.'), 500);
    }

    $method = zener_ftth_request_method();
    $path = zener_ftth_resolve_request_path();

    if ($path === '/policy' && $method === 'GET') {
        zener_ftth_send_json(zener_ftth_policy_payload($storage));
    }

    if ($path === '/' || $path === '/health' || $path === '/db/status') {
        zener_ftth_require_any_scope(
            $storage,
            ['module', 'projects', 'catalogs', 'master_materials', 'master_mo', 'materials', 'stage_progress', 'monday', 'pb_calculator', 'final_work', 'reports'],
            'view'
        );
    } else {
        $scopeKey = zener_ftth_permission_scope_for_path($path);
        $ability = zener_ftth_permission_ability_for_method($method);
        zener_ftth_require_scope($storage, $scopeKey, $ability);
    }

    if ($path === '/' || $path === '/health') {
        $state = zener_ftth_read_state($storage);
        $tableCounts = [];
        foreach (zener_ftth_known_tables() as $tableName) {
            $tableCounts[$tableName] = count(zener_ftth_table($state, $tableName));
        }
        zener_ftth_send_json([
            'ok' => true,
            'provider' => zener_ftth_safe_string($storage['provider'] ?? ''),
            'requested_provider' => zener_ftth_safe_string($storage['requested_provider'] ?? ''),
            'fallback_reason' => zener_ftth_safe_string($storage['fallback_reason'] ?? ''),
            'message' => zener_ftth_safe_string($storage['message'] ?? ''),
            'tables' => $tableCounts,
        ]);
    }

    if ($path === '/db/status') {
        $historyStats = [];
        if (($storage['pdo'] ?? null) instanceof PDO) {
            /** @var PDO $pdo */
            $pdo = $storage['pdo'];
            $historyStats = zener_ftth_state_history_stats($pdo);
        }
        zener_ftth_send_json([
            'ok' => (bool) ($storage['ok'] ?? false),
            'provider' => zener_ftth_safe_string($storage['provider'] ?? ''),
            'requested_provider' => zener_ftth_safe_string($storage['requested_provider'] ?? ''),
            'fallback_reason' => zener_ftth_safe_string($storage['fallback_reason'] ?? ''),
            'message' => zener_ftth_safe_string($storage['message'] ?? ''),
            'database' => zener_ftth_safe_string($storage['database'] ?? ''),
            'history_keep_rows' => zener_ftth_history_keep_rows($storage),
            'history_min_interval_seconds' => zener_ftth_history_min_interval_seconds($storage),
            'history' => $historyStats,
            'structure' => zener_ftth_structure_conflicts(),
        ]);
    }

    if ($path === '/db/maintenance' && $method === 'GET') {
        zener_ftth_require_admin_maintenance($storage);
        zener_ftth_send_json(zener_ftth_run_state_maintenance($storage, false));
    }

    if ($path === '/db/maintenance' && $method === 'POST') {
        zener_ftth_require_admin_maintenance($storage);
        $body = zener_ftth_read_json_input();
        $optimize = zener_ftth_bool_flag($body['optimize'] ?? false, false);
        zener_ftth_send_json(zener_ftth_run_state_maintenance($storage, $optimize));
    }

    if ($path === '/projects' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        $search = zener_ftth_safe_string($_GET['q'] ?? '');
        zener_ftth_send_json(zener_ftth_project_rows($state, $search));
    }

    if ($path === '/projects.xlsx' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        $search = zener_ftth_safe_string($_GET['q'] ?? '');
        $projects = zener_ftth_project_rows($state, $search);
        $rows = [[
            'N°',
            'Codigo',
            'ID Propia',
            'Proyecto',
            'Edificio',
            'Direccion',
            'Region',
            'Comuna',
            'Supervisor Zener',
            'Asignado Genoxx',
            'Estado',
            'Fecha Asignacion',
            'Plan (+7 habiles)',
            'Avance Proyecto (%)',
        ]];

        $index = 1;
        foreach ($projects as $project) {
            if (!is_array($project)) {
                continue;
            }

            $assignmentDate = zener_ftth_safe_string($project['planned_start'] ?? '');
            $planDate = zener_ftth_add_business_days($assignmentDate, 7);
            $assigned = zener_ftth_safe_int($project['assigned_genoxx'] ?? 0);
            $status = zener_ftth_safe_string($project['status_stage_name'] ?? '');
            if ($status === '') {
                $status = zener_ftth_safe_string($project['status'] ?? '');
            }

            $rows[] = [
                $index++,
                zener_ftth_safe_string($project['project_code'] ?? ''),
                zener_ftth_safe_string($project['custom_id'] ?? ''),
                zener_ftth_safe_string($project['project_name'] ?? ''),
                zener_ftth_safe_string($project['building'] ?? ''),
                zener_ftth_safe_string($project['address'] ?? ''),
                zener_ftth_safe_string($project['region'] ?? ''),
                zener_ftth_safe_string($project['commune'] ?? ''),
                zener_ftth_safe_string($project['supervisor_zener'] ?? ''),
                $assigned > 0 ? 'SI' : 'NO',
                $status,
                $assignmentDate,
                $planDate,
                round((float) zener_ftth_safe_float($project['completion_pct_total'] ?? 0), 1),
            ];
        }

        $workbook = zener_ftth_build_spreadsheet([
            ['name' => 'Resumen Proyectos', 'rows' => $rows],
        ]);
        $filename = 'zener_resumen_proyectos_' . date('Ymd_His') . '.' . $workbook['extension'];
        zener_ftth_send_binary($workbook['content_type'], $filename, $workbook['data']);
    }

    if ($path === '/materials/master' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_material_master_rows($state));
    }

    if ($path === '/mo/master' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_mo_master_rows($state));
    }

    if ($path === '/work-tariffs' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_work_tariff_rows($state));
    }

    if ($path === '/stages' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_stage_rows($state));
    }

    if ($path === '/crews' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_crew_rows($state));
    }

    if ($path === '/crew-planning' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        $projectId = zener_ftth_safe_int($_GET['project_id'] ?? 0);
        $from = zener_ftth_safe_string($_GET['from'] ?? '');
        $to = zener_ftth_safe_string($_GET['to'] ?? '');
        zener_ftth_send_json(zener_ftth_crew_stage_planning_rows($state, $projectId, $from, $to));
    }

    if ($path === '/activities' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_activity_rows($state));
    }

    if ($path === '/materials/receptions' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_material_reception_rows($state));
    }

    if ($path === '/materials/stock' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_material_stock_rows($state));
    }

    if ($path === '/stage-defaults' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        $stageName = zener_ftth_safe_string($_GET['stage_name'] ?? '');
        zener_ftth_send_json(zener_ftth_stage_default_payload($state, $stageName));
    }

    if ($path === '/reports/summary' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_report_summary($state, $_GET));
    }

    if ($path === '/reports/daily-progress' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_report_daily_progress($state, $_GET));
    }

    if ($path === '/reports/stage-progress' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_report_stage_progress($state, $_GET));
    }

    if ($path === '/reports/pb-calculator' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_report_pb_calculator($state, $_GET));
    }

    if ($path === '/reports/pb-estimate' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_report_pb_historical_estimate($state, $_GET));
    }

    if ($path === '/reports/final-work' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_report_final_work($state, $_GET));
    }

    if ($path === '/predictions/most-used' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_predictions_most_used($state, $_GET));
    }

    if ($path === '/predictions/final-work-mo' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_predictions_final_work_mo($state, $_GET));
    }

    if ($path === '/monday/layout' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_monday_layout_get($state, $_GET));
    }

    if ($path === '/monday/layout' && $method === 'PUT') {
        $body = zener_ftth_read_json_input();
        $manualMap = zener_ftth_normalize_manual_lane_map($body['manual_lane_by_project'] ?? []);
        $scope = [
            'project_id' => zener_ftth_safe_int($body['project_id'] ?? 0),
            'from' => zener_ftth_safe_string($body['from'] ?? ''),
            'to' => zener_ftth_safe_string($body['to'] ?? ''),
        ];

        $savedLayout = [];
        zener_ftth_mutate_state($storage, static function (array $state) use ($scope, $manualMap, &$savedLayout): array {
            $rows = zener_ftth_table($state, 'monday_layout_overrides');
            $scopeKey = zener_ftth_monday_scope_key($scope);
            $now = zener_ftth_now_iso();
            $index = -1;
            foreach ($rows as $rowIndex => $row) {
                if (zener_ftth_safe_string($row['scope_key'] ?? '') === $scopeKey) {
                    $index = $rowIndex;
                    break;
                }
            }

            if ($index >= 0) {
                $existing = $rows[$index];
                $rows[$index] = array_merge($existing, [
                    'scope_key' => $scopeKey,
                    'project_id' => zener_ftth_safe_int($scope['project_id'] ?? 0),
                    'from_date' => zener_ftth_safe_string($scope['from'] ?? ''),
                    'to_date' => zener_ftth_safe_string($scope['to'] ?? ''),
                    'manual_lane_by_project' => $manualMap,
                    'updated_at' => $now,
                ]);
            } else {
                $rows[] = [
                    'id' => zener_ftth_next_id($rows),
                    'scope_key' => $scopeKey,
                    'project_id' => zener_ftth_safe_int($scope['project_id'] ?? 0),
                    'from_date' => zener_ftth_safe_string($scope['from'] ?? ''),
                    'to_date' => zener_ftth_safe_string($scope['to'] ?? ''),
                    'manual_lane_by_project' => $manualMap,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $state = zener_ftth_set_table($state, 'monday_layout_overrides', $rows);
            $savedLayout = zener_ftth_monday_layout_get($state, $scope);
            return $state;
        }, 'monday_layout');

        zener_ftth_send_json($savedLayout);
    }

    if ($path === '/projects' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedProject = zener_ftth_save_project($storage, null, $body);
        zener_ftth_send_json($savedProject, 201);
    }

    if ($path === '/activities' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedActivity = zener_ftth_save_activity($storage, null, $body);
        zener_ftth_send_json($savedActivity, 201);
    }

    if ($path === '/stages' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedStage = zener_ftth_save_stage($storage, null, $body);
        zener_ftth_send_json($savedStage, 201);
    }

    if ($path === '/crews' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedCrew = zener_ftth_create_crew($storage, $body);
        zener_ftth_send_json($savedCrew, 201);
    }

    if ($path === '/materials/receptions' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedReception = zener_ftth_save_reception_document($storage, null, $body);
        zener_ftth_send_json($savedReception, 201);
    }

    if ($path === '/materials/receptions/document' && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $savedReception = zener_ftth_save_reception_document($storage, [
            'project_id' => zener_ftth_safe_int($body['old_project_id'] ?? 0),
            'reception_date' => zener_ftth_safe_string($body['old_reception_date'] ?? ''),
            'reference' => zener_ftth_safe_string($body['old_reference'] ?? ''),
        ], $body);
        zener_ftth_send_json($savedReception);
    }

    if ($path === '/final-work/rows' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedRows = zener_ftth_save_final_work_rows($storage, $body);
        zener_ftth_send_json($savedRows);
    }

    if ($path === '/final-work/rows' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        $projectId = zener_ftth_safe_int($_GET['project_id'] ?? 0);
        $addressId = zener_ftth_safe_int($_GET['address_id'] ?? 0);
        zener_ftth_send_json(zener_ftth_get_final_work_rows($state, $projectId, $addressId));
    }

    if (preg_match('#^/final-work/rows/(\d+)$#', $path, $matches) === 1 && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $updatedRow = zener_ftth_update_final_work_row($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($updatedRow);
    }

    if (preg_match('#^/final-work/rows/(\d+)$#', $path, $matches) === 1 && $method === 'DELETE') {
        $deletedRow = zener_ftth_delete_final_work_row($storage, zener_ftth_safe_int($matches[1]));
        zener_ftth_send_json([
            'ok' => true,
            'deleted' => $deletedRow,
        ]);
    }

    if ($path === '/reports/stage-progress.xlsx' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        $matrix = zener_ftth_report_stage_progress($state, $_GET);
        $daily = zener_ftth_report_daily_progress($state, $_GET);

        $rows = [];
        $header = ['ID Propia', 'Proyecto', 'Supervisor Zener'];
        foreach (($matrix['columns'] ?? []) as $column) {
            $header[] = $column;
        }
        $rows[] = $header;
        foreach (($matrix['project_rows'] ?? []) as $projectRow) {
            if (!is_array($projectRow)) {
                continue;
            }
            $line = [
                zener_ftth_safe_string($projectRow['custom_id'] ?? ''),
                zener_ftth_safe_string($projectRow['project_name'] ?? ''),
                zener_ftth_safe_string($projectRow['supervisor_zener'] ?? ''),
            ];
            foreach (($matrix['columns'] ?? []) as $column) {
                $value = $projectRow['stage_values'][$column] ?? null;
                $line[] = $value === null ? '' : round((float) $value, 2);
            }
            $rows[] = $line;
        }

        $summaryRows = [['Etapa', 'Planificado', 'Real', 'Cumplimiento %']];
        foreach (($daily['by_stage'] ?? []) as $stageRow) {
            if (!is_array($stageRow)) {
                continue;
            }
            $summaryRows[] = [
                zener_ftth_safe_string($stageRow['stage_name'] ?? ''),
                round((float) ($stageRow['planned_qty'] ?? 0), 3),
                round((float) ($stageRow['actual_qty'] ?? 0), 3),
                round((float) ($stageRow['completion_pct'] ?? 0), 2),
            ];
        }

        $workbook = zener_ftth_build_spreadsheet([
            ['name' => 'Matriz Etapas', 'rows' => $rows],
            ['name' => 'Resumen Etapas', 'rows' => $summaryRows],
        ]);
        $filename = 'zener_avance_etapas_' . date('Ymd_His') . '.' . $workbook['extension'];
        zener_ftth_send_binary($workbook['content_type'], $filename, $workbook['data']);
    }

    if ($path === '/reports/final-work.xlsx' && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        $report = zener_ftth_report_final_work($state, $_GET);

        $detailRows = [[
            'Proyecto',
            'ID Propia',
            'Actividad',
            'Ubicación/Recinto',
            'Dirección',
            'Código MO',
            'MO',
            'UM',
            'ESP',
            'ESPEC',
            'PB',
            'Cantidad',
            'PB Total',
            'Tarifa CLP',
            'CLP Referencia',
        ]];
        foreach (($report['rows'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $detailRows[] = [
                zener_ftth_safe_string($row['project_name'] ?? ''),
                zener_ftth_safe_string($row['custom_id'] ?? ''),
                zener_ftth_safe_string($row['activity_name'] ?? ''),
                zener_ftth_safe_string($row['address'] ?? ''),
                zener_ftth_safe_string($row['direction'] ?? ''),
                zener_ftth_safe_string($row['mo_code'] ?? ''),
                zener_ftth_safe_string($row['mo_description'] ?? ''),
                zener_ftth_safe_string($row['mo_um'] ?? ''),
                zener_ftth_safe_string($row['mo_esp'] ?? ''),
                zener_ftth_safe_string($row['mo_espec'] ?? ''),
                round((float) ($row['mo_pb'] ?? 0), 3),
                round((float) ($row['mo_qty'] ?? 0), 3),
                round((float) ($row['total_pb'] ?? 0), 3),
                round((float) ($row['tariff_clp'] ?? 0), 0),
                round((float) ($row['total_clp_reference'] ?? 0), 0),
            ];
        }

        $totalRows = [[
            'Proyecto',
            'ID Propia',
            'Actividad',
            'Ubicación/Recinto',
            'Dirección',
            'Líneas MO',
            'Cantidad MO',
            'PB Total',
            'CLP Referencia',
        ]];
        foreach (($report['project_totals'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $totalRows[] = [
                zener_ftth_safe_string($row['project_name'] ?? ''),
                zener_ftth_safe_string($row['custom_id'] ?? ''),
                zener_ftth_safe_string($row['activity_name'] ?? ''),
                zener_ftth_safe_string($row['address'] ?? ''),
                zener_ftth_safe_string($row['direction'] ?? ''),
                zener_ftth_safe_int($row['mo_rows_count'] ?? 0),
                round((float) ($row['mo_qty_total'] ?? 0), 3),
                round((float) ($row['pb_total'] ?? 0), 3),
                round((float) ($row['total_clp_reference'] ?? 0), 0),
            ];
        }

        $workbook = zener_ftth_build_spreadsheet([
            ['name' => 'Detalle Obra Final', 'rows' => $detailRows],
            ['name' => 'Totales Proyecto', 'rows' => $totalRows],
        ]);
        $filename = 'zener_obra_final_' . date('Ymd_His') . '.' . $workbook['extension'];
        zener_ftth_send_binary($workbook['content_type'], $filename, $workbook['data']);
    }

    if (preg_match('#^/projects/(\d+)$#', $path, $matches) === 1 && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $savedProject = zener_ftth_save_project($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($savedProject);
    }

    if (preg_match('#^/projects/(\d+)/planned-stages$#', $path, $matches) === 1 && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_project_planned_stage_rows($state, zener_ftth_safe_int($matches[1])));
    }

    if (preg_match('#^/projects/(\d+)/crew-planning$#', $path, $matches) === 1 && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $savedRows = zener_ftth_save_project_crew_planning($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($savedRows);
    }

    if (preg_match('#^/projects/(\d+)/addresses$#', $path, $matches) === 1 && $method === 'GET') {
        $state = zener_ftth_read_state($storage);
        zener_ftth_send_json(zener_ftth_project_address_rows($state, zener_ftth_safe_int($matches[1])));
    }

    if (preg_match('#^/projects/(\d+)/addresses$#', $path, $matches) === 1 && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedAddress = zener_ftth_create_project_address($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($savedAddress, 201);
    }

    if (preg_match('#^/projects/(\d+)/addresses/(\d+)$#', $path, $matches) === 1 && $method === 'DELETE') {
        $deletedAddress = zener_ftth_delete_project_address(
            $storage,
            zener_ftth_safe_int($matches[1]),
            zener_ftth_safe_int($matches[2])
        );
        zener_ftth_send_json([
            'ok' => true,
            'deleted' => $deletedAddress,
        ]);
    }

    if (preg_match('#^/activities/(\d+)$#', $path, $matches) === 1 && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $savedActivity = zener_ftth_save_activity($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($savedActivity);
    }

    if (preg_match('#^/activities/(\d+)$#', $path, $matches) === 1 && $method === 'DELETE') {
        zener_ftth_delete_activity($storage, zener_ftth_safe_int($matches[1]));
        zener_ftth_send_json(['ok' => true]);
    }

    if (preg_match('#^/stages/(\d+)$#', $path, $matches) === 1 && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $savedStage = zener_ftth_save_stage($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($savedStage);
    }

    if (preg_match('#^/stages/(\d+)$#', $path, $matches) === 1 && $method === 'DELETE') {
        $deletedStage = zener_ftth_delete_stage($storage, zener_ftth_safe_int($matches[1]));
        zener_ftth_send_json([
            'ok' => true,
            'deleted' => $deletedStage,
        ]);
    }

    if ($path === '/stage-defaults/materials' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedRow = zener_ftth_save_stage_default_material($storage, null, $body);
        zener_ftth_send_json($savedRow, 201);
    }

    if (preg_match('#^/stage-defaults/materials/(\d+)$#', $path, $matches) === 1 && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $savedRow = zener_ftth_save_stage_default_material($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($savedRow);
    }

    if ($path === '/stage-defaults/labor' && $method === 'POST') {
        $body = zener_ftth_read_json_input();
        $savedRow = zener_ftth_save_stage_default_labor($storage, null, $body);
        zener_ftth_send_json($savedRow, 201);
    }

    if (preg_match('#^/stage-defaults/labor/(\d+)$#', $path, $matches) === 1 && $method === 'PATCH') {
        $body = zener_ftth_read_json_input();
        $savedRow = zener_ftth_save_stage_default_labor($storage, zener_ftth_safe_int($matches[1]), $body);
        zener_ftth_send_json($savedRow);
    }

    zener_ftth_send_error('Ruta no encontrada.', 404);
});

function zener_ftth_find_row_index_by_id(array $rows, int $id): int
{
    foreach ($rows as $index => $row) {
        if (zener_ftth_safe_int($row['id'] ?? 0) === $id) {
            return $index;
        }
    }

    return -1;
}

function zener_ftth_require_project(array $state, int $projectId): array
{
    foreach (zener_ftth_projects_raw($state) as $project) {
        if (zener_ftth_safe_int($project['id'] ?? 0) === $projectId) {
            return $project;
        }
    }

    throw new RuntimeException('Proyecto no encontrado.');
}

function zener_ftth_normalize_material_items(array $items): array
{
    $normalized = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $code = zener_ftth_code_key((string) ($item['material_code'] ?? ''));
        $qty = zener_ftth_safe_float($item['quantity'] ?? 0);
        $notes = zener_ftth_safe_string($item['notes'] ?? '');
        if ($code === '' && $qty <= 0 && $notes === '') {
            continue;
        }
        if ($code === '' || $qty <= 0) {
            throw new RuntimeException('Cada material debe incluir código y cantidad mayor a 0.');
        }

        $normalized[] = [
            'material_code' => $code,
            'quantity' => $qty,
            'notes' => $notes,
        ];
    }

    return $normalized;
}

function zener_ftth_normalize_labor_items(array $items): array
{
    $normalized = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $code = zener_ftth_code_key((string) ($item['mo_code'] ?? ''));
        $qty = zener_ftth_safe_float($item['quantity'] ?? 0);
        $notes = zener_ftth_safe_string($item['notes'] ?? '');
        if ($code === '' && $qty <= 0 && $notes === '') {
            continue;
        }
        if ($code === '' || $qty <= 0) {
            throw new RuntimeException('Cada línea de MO debe incluir código y cantidad mayor a 0.');
        }

        $normalized[] = [
            'mo_code' => $code,
            'quantity' => $qty,
            'notes' => $notes,
        ];
    }

    return $normalized;
}

function zener_ftth_normalize_manual_lane_map(mixed $rawMap): array
{
    $normalized = [];
    if (!is_array($rawMap)) {
        return $normalized;
    }

    foreach ($rawMap as $projectKey => $laneKey) {
        $project = trim((string) $projectKey);
        $lane = trim((string) $laneKey);
        if ($project === '' || $lane === '') {
            continue;
        }
        $normalized[$project] = $lane;
    }

    return $normalized;
}

function zener_ftth_max_project_code_sequence(array $projectRows): int
{
    $max = 0;
    foreach ($projectRows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $code = zener_ftth_safe_string($row['project_code'] ?? '');
        if ($code !== '' && preg_match('/(\d+)$/', $code, $matches) === 1) {
            $max = max($max, zener_ftth_safe_int($matches[1] ?? 0));
        }
    }

    return $max;
}

function zener_ftth_next_project_code(array $counterRows, array $projectRows): array
{
    $counterRows = zener_ftth_sort_rows_by_id($counterRows);
    $current = 0;
    if ($counterRows !== []) {
        $current = zener_ftth_safe_int($counterRows[0]['last_value'] ?? 0);
    }
    $derivedCurrent = zener_ftth_max_project_code_sequence($projectRows);
    $current = max($current, $derivedCurrent);

    $nextValue = $current + 1;
    $counterRows = [[
        'id' => 1,
        'last_value' => $nextValue,
    ]];

    return [$counterRows, sprintf('PRJ-%05d', $nextValue)];
}

function zener_ftth_save_project(array $storage, ?int $projectId, array $body): array
{
    $savedProject = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($projectId, $body, &$savedProject): array {
        $projects = zener_ftth_projects_raw($state);
        $projectRows = $projects;
        $now = zener_ftth_now_iso();
        $index = $projectId !== null ? zener_ftth_find_row_index_by_id($projectRows, $projectId) : -1;
        $isEditing = $projectId !== null;
        if ($isEditing && $index < 0) {
            throw new RuntimeException('Proyecto no encontrado.');
        }

        if ($isEditing) {
            $project = $projectRows[$index];
        } else {
            $counterRows = zener_ftth_table($state, 'project_counter');
            [$counterRows, $projectCode] = zener_ftth_next_project_code($counterRows, $projectRows);
            $state = zener_ftth_set_table($state, 'project_counter', $counterRows);
            $project = [
                'id' => zener_ftth_next_id($projectRows),
                'project_code' => $projectCode,
                'created_at' => $now,
            ];
            $index = count($projectRows);
        }

        $project = array_merge($project, [
            'custom_id' => zener_ftth_safe_string($body['custom_id'] ?? ($project['custom_id'] ?? '')),
            'project_name' => zener_ftth_safe_string($body['project_name'] ?? ($project['project_name'] ?? '')),
            'building' => zener_ftth_safe_string($body['building'] ?? ($project['building'] ?? '')),
            'address' => zener_ftth_safe_string($body['address'] ?? ($project['address'] ?? '')),
            'commune' => zener_ftth_safe_string($body['commune'] ?? ($project['commune'] ?? '')),
            'city' => zener_ftth_safe_string($body['city'] ?? ($project['city'] ?? '')),
            'client_name' => 'Zener Austral',
            'supervisor_zener' => zener_ftth_safe_string($body['supervisor_zener'] ?? ($project['supervisor_zener'] ?? '')),
            'assigned_genoxx' => zener_ftth_safe_int($body['assigned_genoxx'] ?? ($project['assigned_genoxx'] ?? 0)),
            'production_report_clp' => zener_ftth_safe_float($body['production_report_clp'] ?? ($project['production_report_clp'] ?? 0)),
            'status' => zener_ftth_safe_string($body['status'] ?? ($project['status'] ?? 'PLANIFICADO')),
            'planned_start' => zener_ftth_safe_string($body['planned_start'] ?? ($project['planned_start'] ?? '')),
            'planned_end' => zener_ftth_safe_string($body['planned_end'] ?? ($project['planned_end'] ?? '')),
            'actual_start' => zener_ftth_safe_string($body['actual_start'] ?? ($project['actual_start'] ?? '')),
            'actual_end' => zener_ftth_safe_string($body['actual_end'] ?? ($project['actual_end'] ?? '')),
            'region' => zener_ftth_safe_string($body['region'] ?? ($project['region'] ?? '')),
            'work_type' => zener_ftth_safe_string($body['work_type'] ?? ($project['work_type'] ?? '')),
            'pb_estimated_qty' => zener_ftth_safe_float($body['pb_estimated_qty'] ?? ($project['pb_estimated_qty'] ?? 0)),
            'pb_tariff_clp' => zener_ftth_safe_float($body['pb_tariff_clp'] ?? ($project['pb_tariff_clp'] ?? 0)),
            'pb_dn_qty' => zener_ftth_safe_float($body['pb_dn_qty'] ?? ($project['pb_dn_qty'] ?? 0)),
            'pb_dn_tariff_clp' => zener_ftth_safe_float($body['pb_dn_tariff_clp'] ?? ($project['pb_dn_tariff_clp'] ?? 0)),
            'pb_dc_qty' => zener_ftth_safe_float($body['pb_dc_qty'] ?? ($project['pb_dc_qty'] ?? 0)),
            'pb_dc_tariff_clp' => zener_ftth_safe_float($body['pb_dc_tariff_clp'] ?? ($project['pb_dc_tariff_clp'] ?? 0)),
            'pb_ff_qty' => zener_ftth_safe_float($body['pb_ff_qty'] ?? ($project['pb_ff_qty'] ?? 0)),
            'pb_ff_tariff_clp' => zener_ftth_safe_float($body['pb_ff_tariff_clp'] ?? ($project['pb_ff_tariff_clp'] ?? 0)),
            'pb_dl_qty' => zener_ftth_safe_float($body['pb_dl_qty'] ?? ($project['pb_dl_qty'] ?? 0)),
            'pb_dl_tariff_clp' => zener_ftth_safe_float($body['pb_dl_tariff_clp'] ?? ($project['pb_dl_tariff_clp'] ?? 0)),
            'updated_at' => $now,
        ]);

        $projectRows[$index] = $project;
        $state = zener_ftth_set_table($state, 'projects', array_values($projectRows));

        if (!$isEditing || array_key_exists('planned_stages', $body)) {
            $plannedStages = is_array($body['planned_stages'] ?? null) ? $body['planned_stages'] : [];
            $allowedStageKeys = [];
            foreach (zener_ftth_table($state, 'project_addresses') as $addressRow) {
                if (zener_ftth_safe_int($addressRow['project_id'] ?? 0) !== zener_ftth_safe_int($project['id'] ?? 0)) {
                    continue;
                }
                $activityName = zener_ftth_safe_string($addressRow['activity_name'] ?? $addressRow['stage_name'] ?? '');
                $activityKey = zener_ftth_text_key($activityName);
                if ($activityKey === '') {
                    continue;
                }
                $allowedStageKeys[$activityKey] = true;
            }

            // Permite planificar etapas directamente desde la hoja Excel usando el catálogo activo,
            // incluso cuando el proyecto todavía no tiene actividades en Obra Final.
            $catalogStageKeys = [];
            foreach (zener_ftth_table($state, 'stage_catalog') as $stageRow) {
                if (zener_ftth_safe_int($stageRow['active'] ?? 1) === 0) {
                    continue;
                }
                $stageNameFromCatalog = zener_ftth_safe_string($stageRow['stage_name'] ?? '');
                $stageKeyFromCatalog = zener_ftth_text_key($stageNameFromCatalog);
                if ($stageKeyFromCatalog === '') {
                    continue;
                }
                $catalogStageKeys[$stageKeyFromCatalog] = true;
            }

            $plannedRows = array_values(array_filter(
                zener_ftth_table($state, 'project_planned_stages'),
                static fn(array $row): bool => zener_ftth_safe_int($row['project_id'] ?? 0) !== zener_ftth_safe_int($project['id'] ?? 0)
            ));
            $nextPlannedId = zener_ftth_next_id($plannedRows);
            foreach ($plannedStages as $sortOrder => $plannedStage) {
                if (!is_array($plannedStage)) {
                    continue;
                }

                $stageName = zener_ftth_safe_string($plannedStage['stage_name'] ?? '');
                $plannedQty = max(0.0, zener_ftth_safe_float($plannedStage['planned_qty'] ?? 0));
                if ($stageName === '') {
                    continue;
                }
                $stageKey = zener_ftth_text_key($stageName);
                if ($stageKey === '') {
                    continue;
                }
                $hasRestrictions = $allowedStageKeys !== [] || $catalogStageKeys !== [];
                if (
                    $hasRestrictions
                    && !array_key_exists($stageKey, $allowedStageKeys)
                    && !array_key_exists($stageKey, $catalogStageKeys)
                ) {
                    continue;
                }

                $plannedRows[] = [
                    'id' => $nextPlannedId++,
                    'project_id' => zener_ftth_safe_int($project['id'] ?? 0),
                    'stage_name' => $stageName,
                    'planned_qty' => $plannedQty,
                    'notes' => zener_ftth_safe_string($plannedStage['notes'] ?? ''),
                    'sort_order' => $sortOrder + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $state = zener_ftth_set_table($state, 'project_planned_stages', $plannedRows);
        }

        foreach (zener_ftth_project_rows($state) as $projectRow) {
            if (zener_ftth_safe_int($projectRow['id'] ?? 0) === zener_ftth_safe_int($project['id'] ?? 0)) {
                $savedProject = $projectRow;
                break;
            }
        }

        return $state;
    }, $projectId === null ? 'project_create' : 'project_update');

    return $savedProject;
}

/**
 * @param array<string, mixed> $storage
 * @param array<string, mixed> $body
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_save_project_crew_planning(array $storage, int $projectId, array $body): array
{
    $savedRows = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($projectId, $body, &$savedRows): array {
        $pid = zener_ftth_safe_int($projectId);
        if ($pid <= 0) {
            throw new RuntimeException('Proyecto inválido para planificación de cuadrillas.');
        }
        zener_ftth_require_project($state, $pid);

        $inputRows = is_array($body['rows'] ?? null) ? $body['rows'] : [];
        $now = zener_ftth_now_iso();

        $stageNameMap = [];
        foreach (zener_ftth_stage_rows($state) as $stageRow) {
            $name = zener_ftth_safe_string($stageRow['stage_name'] ?? '');
            $key = zener_ftth_text_key($name);
            if ($key !== '' && !array_key_exists($key, $stageNameMap)) {
                $stageNameMap[$key] = $name;
            }
        }
        foreach (zener_ftth_project_planned_stage_rows($state, $pid) as $stageRow) {
            $name = zener_ftth_safe_string($stageRow['stage_name'] ?? '');
            $key = zener_ftth_text_key($name);
            if ($key !== '' && !array_key_exists($key, $stageNameMap)) {
                $stageNameMap[$key] = $name;
            }
        }
        $blockedStageKeys = [];
        $preserveLockedStageKeys = [];
        foreach (zener_ftth_project_planned_stage_rows($state, $pid) as $stageRow) {
            $name = zener_ftth_safe_string($stageRow['stage_name'] ?? '');
            $key = zener_ftth_text_key($name);
            if ($key === '') {
                continue;
            }
            $plannedQty = zener_ftth_safe_float($stageRow['planned_qty'] ?? 0);
            $completionPct = zener_ftth_safe_float($stageRow['completion_pct'] ?? 0);
            if ($plannedQty <= 0.000001) {
                $blockedStageKeys[$key] = 'zero_planned_qty';
                continue;
            }
            if ($completionPct >= 99.999) {
                $blockedStageKeys[$key] = 'completed';
                $preserveLockedStageKeys[$key] = true;
            }
        }

        $validCrewIds = [];
        foreach (zener_ftth_crew_rows($state) as $crewRow) {
            $crewId = zener_ftth_safe_int($crewRow['id'] ?? 0);
            if ($crewId > 0) {
                $validCrewIds[$crewId] = true;
            }
        }

        $allRows = zener_ftth_table($state, 'crew_stage_planning');
        $existingByStage = [];
        $otherRows = [];
        foreach ($allRows as $row) {
            $rowPid = zener_ftth_safe_int($row['project_id'] ?? 0);
            if ($rowPid !== $pid) {
                $otherRows[] = $row;
                continue;
            }

            $stageKey = zener_ftth_text_key(zener_ftth_safe_string($row['stage_name'] ?? ''));
            if ($stageKey === '' || array_key_exists($stageKey, $existingByStage)) {
                continue;
            }
            if (array_key_exists($stageKey, $preserveLockedStageKeys)) {
                $otherRows[] = $row;
                continue;
            }
            if (array_key_exists($stageKey, $blockedStageKeys)) {
                continue;
            }
            $existingByStage[$stageKey] = $row;
        }

        $normalizedByStage = [];
        $sortIndex = 1;
        foreach ($inputRows as $inputRow) {
            if (!is_array($inputRow)) {
                continue;
            }

            $rawStageName = zener_ftth_safe_string($inputRow['stage_name'] ?? $inputRow['stage'] ?? '');
            $stageKey = zener_ftth_text_key($rawStageName);
            if ($stageKey === '') {
                continue;
            }
            if (array_key_exists($stageKey, $blockedStageKeys)) {
                continue;
            }
            $stageName = zener_ftth_safe_string($stageNameMap[$stageKey] ?? $rawStageName);

            $crewId = zener_ftth_safe_int($inputRow['crew_id'] ?? 0);
            if ($crewId <= 0 || !array_key_exists($crewId, $validCrewIds)) {
                $crewId = 0;
            }

            $plannedStart = zener_ftth_safe_string($inputRow['planned_start'] ?? $inputRow['plan_start'] ?? '');
            $plannedEnd = zener_ftth_safe_string($inputRow['planned_end'] ?? $inputRow['plan_end'] ?? '');
            if ($plannedStart !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $plannedStart) !== 1) {
                $plannedStart = '';
            }
            if ($plannedEnd !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $plannedEnd) !== 1) {
                $plannedEnd = '';
            }
            if ($plannedStart === '' && $plannedEnd !== '') {
                $plannedStart = $plannedEnd;
            }
            if ($plannedEnd === '' && $plannedStart !== '') {
                $plannedEnd = $plannedStart;
            }
            if ($plannedStart !== '' && $plannedEnd !== '' && $plannedEnd < $plannedStart) {
                [$plannedStart, $plannedEnd] = [$plannedEnd, $plannedStart];
            }

            $notes = zener_ftth_safe_string($inputRow['notes'] ?? '');
            if ($crewId <= 0 && $plannedStart === '' && $plannedEnd === '' && $notes === '') {
                continue;
            }

            $normalizedByStage[$stageKey] = [
                'stage_key' => $stageKey,
                'stage_name' => $stageName,
                'crew_id' => $crewId > 0 ? $crewId : null,
                'planned_start' => $plannedStart,
                'planned_end' => $plannedEnd,
                'notes' => $notes,
                'sort_order' => $sortIndex++,
            ];
        }

        $nextId = zener_ftth_next_id($allRows);
        foreach ($normalizedByStage as $stageKey => $entry) {
            $current = $existingByStage[$stageKey] ?? [];
            $rowId = zener_ftth_safe_int($current['id'] ?? 0);
            if ($rowId <= 0) {
                $rowId = $nextId++;
            }

            $otherRows[] = [
                'id' => $rowId,
                'project_id' => $pid,
                'stage_name' => zener_ftth_safe_string($entry['stage_name'] ?? ''),
                'crew_id' => array_key_exists('crew_id', $entry) ? $entry['crew_id'] : null,
                'planned_start' => zener_ftth_safe_string($entry['planned_start'] ?? ''),
                'planned_end' => zener_ftth_safe_string($entry['planned_end'] ?? ''),
                'notes' => zener_ftth_safe_string($entry['notes'] ?? ''),
                'sort_order' => zener_ftth_safe_int($entry['sort_order'] ?? 9999),
                'created_at' => zener_ftth_safe_string($current['created_at'] ?? $now),
                'updated_at' => $now,
            ];
        }

        $state = zener_ftth_set_table($state, 'crew_stage_planning', array_values($otherRows));
        $savedRows = zener_ftth_crew_stage_planning_rows($state, $pid);
        return $state;
    }, 'crew_planning_update');

    return $savedRows;
}

function zener_ftth_save_stage(array $storage, ?int $stageId, array $body): array
{
    $savedStage = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($stageId, $body, &$savedStage): array {
        $rows = zener_ftth_table($state, 'stage_catalog');
        $now = zener_ftth_now_iso();
        $stageName = zener_ftth_safe_string($body['stage_name'] ?? '');
        if ($stageName === '') {
            throw new RuntimeException('Debes indicar el nombre de la etapa.');
        }

        $sortOrder = zener_ftth_safe_int($body['sort_order'] ?? 100);
        $index = $stageId !== null ? zener_ftth_find_row_index_by_id($rows, $stageId) : -1;
        $oldStageName = '';
        if ($stageId !== null && $index < 0) {
            throw new RuntimeException('Etapa no encontrada.');
        }

        if ($index >= 0) {
            $oldStageName = zener_ftth_safe_string($rows[$index]['stage_name'] ?? '');
            $rows[$index] = array_merge($rows[$index], [
                'stage_name' => $stageName,
                'sort_order' => $sortOrder,
                'active' => 1,
                'updated_at' => $now,
            ]);
            $savedStage = $rows[$index];
        } else {
            $savedStage = [
                'id' => zener_ftth_next_id($rows),
                'stage_name' => $stageName,
                'sort_order' => $sortOrder,
                'active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $rows[] = $savedStage;
        }
        $savedOldId = zener_ftth_safe_int($savedStage['id'] ?? 0);

        if ($oldStageName !== '' && zener_ftth_text_key($oldStageName) !== zener_ftth_text_key($stageName)) {
            foreach (['project_planned_stages', 'crew_stage_planning', 'stage_material_defaults', 'stage_labor_defaults', 'daily_activities'] as $tableName) {
                $tableRows = zener_ftth_table($state, $tableName);
                foreach ($tableRows as $rowIndex => $row) {
                    $field = $tableName === 'daily_activities' ? 'stage' : 'stage_name';
                    if (zener_ftth_text_key((string) ($row[$field] ?? '')) !== zener_ftth_text_key($oldStageName)) {
                        continue;
                    }
                    $tableRows[$rowIndex][$field] = $stageName;
                    if (array_key_exists('updated_at', $tableRows[$rowIndex])) {
                        $tableRows[$rowIndex]['updated_at'] = $now;
                    }
                }
                $state = zener_ftth_set_table($state, $tableName, $tableRows);
            }
        }

        $normalized = zener_ftth_normalize_stage_catalog_rows($rows);
        $rows = $normalized['rows'];
        $state = zener_ftth_set_table($state, 'stage_catalog', $rows);
        $savedNewId = zener_ftth_safe_int($normalized['id_map'][$savedOldId] ?? 0);
        foreach ($rows as $row) {
            if (zener_ftth_safe_int($row['id'] ?? 0) === $savedNewId) {
                $savedStage = $row;
                break;
            }
        }

        return $state;
    }, $stageId === null ? 'stage_create' : 'stage_update');

    return $savedStage;
}

/**
 * @param array<int, array<string, mixed>> $rows
 * @return array{rows: array<int, array<string, mixed>>, id_map: array<int, int>}
 */
function zener_ftth_normalize_stage_catalog_rows(array $rows): array
{
    usort($rows, static function (array $left, array $right): int {
        $orderCompare = zener_ftth_safe_int($left['sort_order'] ?? 0) <=> zener_ftth_safe_int($right['sort_order'] ?? 0);
        if ($orderCompare !== 0) {
            return $orderCompare;
        }

        $nameCompare = zener_ftth_text_key((string) ($left['stage_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['stage_name'] ?? ''));
        if ($nameCompare !== 0) {
            return $nameCompare;
        }

        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    $normalized = [];
    $idMap = [];
    $nextId = 1;
    foreach ($rows as $row) {
        $oldId = zener_ftth_safe_int($row['id'] ?? 0);
        $row['id'] = $nextId;
        $normalized[] = $row;
        if ($oldId > 0) {
            $idMap[$oldId] = $nextId;
        }
        $nextId++;
    }

    return [
        'rows' => $normalized,
        'id_map' => $idMap,
    ];
}

function zener_ftth_delete_stage(array $storage, int $stageId): array
{
    $deletedStage = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($stageId, &$deletedStage): array {
        $rows = zener_ftth_table($state, 'stage_catalog');
        $index = zener_ftth_find_row_index_by_id($rows, $stageId);
        if ($index < 0) {
            throw new RuntimeException('Etapa no encontrada.');
        }

        $target = $rows[$index];
        $stageName = zener_ftth_safe_string($target['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '') {
            throw new RuntimeException('La etapa no tiene un nombre válido para eliminar.');
        }

        $plannedRows = zener_ftth_table($state, 'project_planned_stages');
        $plannedBefore = count($plannedRows);
        $plannedRows = array_values(array_filter(
            $plannedRows,
            static fn(array $row): bool => zener_ftth_text_key((string) ($row['stage_name'] ?? '')) !== $stageKey
        ));
        $plannedRemoved = $plannedBefore - count($plannedRows);
        $state = zener_ftth_set_table($state, 'project_planned_stages', $plannedRows);

        unset($rows[$index]);
        $rows = array_values($rows);
        $normalized = zener_ftth_normalize_stage_catalog_rows($rows);
        $state = zener_ftth_set_table($state, 'stage_catalog', $normalized['rows']);

        foreach (['crew_stage_planning', 'stage_material_defaults', 'stage_labor_defaults'] as $tableName) {
            $tableRows = array_values(array_filter(
                zener_ftth_table($state, $tableName),
                static fn(array $row): bool => zener_ftth_text_key((string) ($row['stage_name'] ?? '')) !== $stageKey
            ));
            $state = zener_ftth_set_table($state, $tableName, $tableRows);
        }

        $deletedStage = [
            'id' => $stageId,
            'stage_name' => $stageName,
            'planned_removed' => $plannedRemoved,
        ];

        return $state;
    }, 'stage_delete');

    return $deletedStage;
}

function zener_ftth_create_crew(array $storage, array $body): array
{
    $savedCrew = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($body, &$savedCrew): array {
        $rows = zener_ftth_table($state, 'crews');
        $now = zener_ftth_now_iso();
        $crewName = zener_ftth_safe_string($body['crew_name'] ?? '');
        if ($crewName === '') {
            throw new RuntimeException('Debes indicar el nombre de la cuadrilla.');
        }

        $specialty = zener_ftth_safe_string($body['specialty'] ?? '');
        if ($specialty === '') {
            throw new RuntimeException('Debes indicar la especialidad de la cuadrilla.');
        }

        $savedCrew = [
            'id' => zener_ftth_next_id($rows),
            'crew_name' => $crewName,
            'specialty' => $specialty,
            'responsible' => zener_ftth_safe_string($body['responsible'] ?? ''),
            'phone' => zener_ftth_safe_string($body['phone'] ?? ''),
            'active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $rows[] = $savedCrew;

        return zener_ftth_set_table($state, 'crews', $rows);
    }, 'crew_create');

    return $savedCrew;
}

function zener_ftth_save_activity(array $storage, ?int $activityId, array $body): array
{
    $savedActivity = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($activityId, $body, &$savedActivity): array {
        $projects = zener_ftth_project_rows($state);
        $projectMap = [];
        foreach ($projects as $project) {
            $projectMap[zener_ftth_safe_int($project['id'] ?? 0)] = $project;
        }

        $crewMap = [];
        foreach (zener_ftth_crew_rows($state) as $crew) {
            $crewMap[zener_ftth_safe_int($crew['id'] ?? 0)] = $crew;
        }

        $moLookup = zener_ftth_mo_lookup($state);
        $activityRows = zener_ftth_table($state, 'daily_activities');
        $now = zener_ftth_now_iso();
        $index = $activityId !== null ? zener_ftth_find_row_index_by_id($activityRows, $activityId) : -1;
        if ($activityId !== null && $index < 0) {
            throw new RuntimeException('Actividad no encontrada.');
        }

        $activity = $index >= 0 ? $activityRows[$index] : [
            'id' => zener_ftth_next_id($activityRows),
            'created_at' => $now,
            'activity_code' => '',
        ];

        $projectId = array_key_exists('project_id', $body)
            ? zener_ftth_safe_int($body['project_id'] ?? 0)
            : zener_ftth_safe_int($activity['project_id'] ?? 0);
        if ($projectId <= 0 || !isset($projectMap[$projectId])) {
            throw new RuntimeException('Proyecto de actividad no encontrado.');
        }

        $stage = array_key_exists('stage', $body)
            ? zener_ftth_safe_string($body['stage'] ?? '')
            : zener_ftth_safe_string($activity['stage'] ?? '');
        if ($stage === '') {
            throw new RuntimeException('Debes indicar la etapa de la actividad.');
        }

        $activityDate = array_key_exists('activity_date', $body)
            ? zener_ftth_safe_string($body['activity_date'] ?? '')
            : zener_ftth_safe_string($activity['activity_date'] ?? '');
        if ($activityDate === '') {
            throw new RuntimeException('Debes indicar la fecha de la actividad.');
        }

        $description = array_key_exists('description', $body)
            ? zener_ftth_safe_string($body['description'] ?? '')
            : zener_ftth_safe_string($activity['description'] ?? '');
        if ($description === '') {
            throw new RuntimeException('Debes indicar la descripción de la actividad.');
        }

        $crewId = array_key_exists('crew_id', $body)
            ? zener_ftth_safe_int($body['crew_id'] ?? 0)
            : zener_ftth_safe_int($activity['crew_id'] ?? 0);
        $crew = $crewId > 0 ? ($crewMap[$crewId] ?? null) : null;

        $activity = array_merge($activity, [
            'project_id' => $projectId,
            'activity_date' => $activityDate,
            'stage' => $stage,
            'description' => $description,
            'crew_id' => $crewId > 0 ? $crewId : null,
            'crew' => zener_ftth_safe_string($crew['crew_name'] ?? ''),
            'zone' => array_key_exists('zone', $body) ? zener_ftth_safe_string($body['zone'] ?? '') : zener_ftth_safe_string($activity['zone'] ?? ''),
            'progress_pct' => array_key_exists('progress_pct', $body) ? zener_ftth_safe_float($body['progress_pct'] ?? 0) : zener_ftth_safe_float($activity['progress_pct'] ?? 0),
            'hours_worked' => array_key_exists('hours_worked', $body) ? zener_ftth_safe_float($body['hours_worked'] ?? 0) : zener_ftth_safe_float($activity['hours_worked'] ?? 0),
            'executed_qty' => array_key_exists('executed_qty', $body) ? zener_ftth_safe_float($body['executed_qty'] ?? 0) : zener_ftth_safe_float($activity['executed_qty'] ?? 0),
            'notes' => array_key_exists('notes', $body) ? zener_ftth_safe_string($body['notes'] ?? '') : zener_ftth_safe_string($activity['notes'] ?? ''),
        ]);

        if ($index >= 0) {
            $activityRows[$index] = $activity;
        } else {
            $activityRows[] = $activity;
        }
        $state = zener_ftth_set_table($state, 'daily_activities', $activityRows);

        if (array_key_exists('materials', $body)) {
            $materials = is_array($body['materials'] ?? null) ? $body['materials'] : [];
            $normalizedMaterials = zener_ftth_normalize_material_items($materials);
            $materialRows = array_values(array_filter(
                zener_ftth_table($state, 'daily_activity_materials'),
                static fn(array $row): bool => zener_ftth_safe_int($row['activity_id'] ?? 0) !== zener_ftth_safe_int($activity['id'] ?? 0)
            ));
            $nextMaterialId = zener_ftth_next_id($materialRows);
            foreach ($normalizedMaterials as $material) {
                $materialRows[] = [
                    'id' => $nextMaterialId++,
                    'activity_id' => zener_ftth_safe_int($activity['id'] ?? 0),
                    'material_code' => $material['material_code'],
                    'quantity' => $material['quantity'],
                    'notes' => $material['notes'],
                    'created_at' => $now,
                ];
            }
            $state = zener_ftth_set_table($state, 'daily_activity_materials', $materialRows);
        }

        if (array_key_exists('labor_items', $body)) {
            $laborItems = is_array($body['labor_items'] ?? null) ? $body['labor_items'] : [];
            $normalizedLabor = zener_ftth_normalize_labor_items($laborItems);
            $laborRows = array_values(array_filter(
                zener_ftth_table($state, 'daily_activity_labor'),
                static fn(array $row): bool => zener_ftth_safe_int($row['activity_id'] ?? 0) !== zener_ftth_safe_int($activity['id'] ?? 0)
            ));
            $nextLaborId = zener_ftth_next_id($laborRows);
            foreach ($normalizedLabor as $laborItem) {
                $mo = $moLookup[$laborItem['mo_code']] ?? [];
                $pb = zener_ftth_safe_float($mo['pb'] ?? 0);
                $laborRows[] = [
                    'id' => $nextLaborId++,
                    'activity_id' => zener_ftth_safe_int($activity['id'] ?? 0),
                    'mo_code' => $laborItem['mo_code'],
                    'quantity' => $laborItem['quantity'],
                    'pb' => $pb,
                    'total_pb' => $pb * $laborItem['quantity'],
                    'notes' => $laborItem['notes'],
                    'created_at' => $now,
                ];
            }
            $state = zener_ftth_set_table($state, 'daily_activity_labor', $laborRows);
        }

        foreach (zener_ftth_activity_rows($state) as $activityRow) {
            if (zener_ftth_safe_int($activityRow['id'] ?? 0) === zener_ftth_safe_int($activity['id'] ?? 0)) {
                $savedActivity = $activityRow;
                break;
            }
        }

        return $state;
    }, $activityId === null ? 'activity_create' : 'activity_update');

    return $savedActivity;
}

function zener_ftth_delete_activity(array $storage, int $activityId): void
{
    zener_ftth_mutate_state($storage, static function (array $state) use ($activityId): array {
        $activityRows = zener_ftth_table($state, 'daily_activities');
        $index = zener_ftth_find_row_index_by_id($activityRows, $activityId);
        if ($index < 0) {
            throw new RuntimeException('Actividad no encontrada.');
        }
        unset($activityRows[$index]);
        $state = zener_ftth_set_table($state, 'daily_activities', array_values($activityRows));

        foreach (['daily_activity_materials', 'daily_activity_labor'] as $tableName) {
            $rows = array_values(array_filter(
                zener_ftth_table($state, $tableName),
                static fn(array $row): bool => zener_ftth_safe_int($row['activity_id'] ?? 0) !== $activityId
            ));
            $state = zener_ftth_set_table($state, $tableName, $rows);
        }

        return $state;
    }, 'activity_delete');
}

function zener_ftth_normalize_reception_items(array $items): array
{
    return zener_ftth_normalize_material_items($items);
}

function zener_ftth_save_reception_document(array $storage, ?array $previousDocument, array $body): array
{
    $saved = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($previousDocument, $body, &$saved): array {
        $projectId = zener_ftth_safe_int($body['project_id'] ?? 0);
        zener_ftth_require_project($state, $projectId);

        $receptionDate = zener_ftth_safe_string($body['reception_date'] ?? '');
        $reference = zener_ftth_safe_string($body['reference'] ?? '');
        if ($receptionDate === '' || $reference === '') {
            throw new RuntimeException('Debes indicar fecha y documento de recepción.');
        }

        $items = is_array($body['items'] ?? null) ? $body['items'] : [];
        $normalizedItems = zener_ftth_normalize_reception_items($items);
        if ($normalizedItems === []) {
            throw new RuntimeException('Debes agregar al menos un material en la recepción.');
        }

        $rows = zener_ftth_table($state, 'material_receptions');
        $rows = array_values(array_filter($rows, static function (array $row) use ($previousDocument): bool {
            if ($previousDocument === null) {
                return true;
            }

            return !(
                zener_ftth_safe_int($row['project_id'] ?? 0) === zener_ftth_safe_int($previousDocument['project_id'] ?? 0)
                && zener_ftth_safe_string($row['reception_date'] ?? '') === zener_ftth_safe_string($previousDocument['reception_date'] ?? '')
                && zener_ftth_safe_string($row['reference'] ?? '') === zener_ftth_safe_string($previousDocument['reference'] ?? '')
            );
        }));

        $nextId = zener_ftth_next_id($rows);
        $now = zener_ftth_now_iso();
        $generalNotes = zener_ftth_safe_string($body['notes'] ?? '');
        foreach ($normalizedItems as $item) {
            $rows[] = [
                'id' => $nextId++,
                'project_id' => $projectId,
                'reception_date' => $receptionDate,
                'material_code' => $item['material_code'],
                'quantity' => $item['quantity'],
                'reference' => $reference,
                'notes' => $item['notes'] !== '' ? $item['notes'] : $generalNotes,
                'created_at' => $now,
            ];
        }

        $state = zener_ftth_set_table($state, 'material_receptions', $rows);

        $saved = [
            'project_id' => $projectId,
            'reception_date' => $receptionDate,
            'reference' => $reference,
            'items_count' => count($normalizedItems),
        ];

        return $state;
    }, $previousDocument === null ? 'reception_create' : 'reception_update');

    return $saved;
}

function zener_ftth_get_final_work_rows(array $state, int $projectId, int $addressId): array
{
    $rows = [];
    foreach (zener_ftth_table($state, 'project_final_work_mo') as $row) {
        if ($projectId > 0 && zener_ftth_safe_int($row['project_id'] ?? 0) !== $projectId) {
            continue;
        }
        if ($addressId > 0 && zener_ftth_safe_int($row['project_address_id'] ?? 0) !== $addressId) {
            continue;
        }
        $rows[] = $row;
    }

    usort($rows, static function (array $left, array $right): int {
        return zener_ftth_code_key((string) ($left['mo_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['mo_code'] ?? ''));
    });

    return $rows;
}

function zener_ftth_save_final_work_rows(array $storage, array $body): array
{
    $savedRows = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($body, &$savedRows): array {
        $projectId = zener_ftth_safe_int($body['project_id'] ?? 0);
        $addressId = zener_ftth_safe_int($body['address_id'] ?? 0);
        if ($projectId <= 0 || $addressId <= 0) {
            throw new RuntimeException('Debes seleccionar proyecto y ubicación/recinto.');
        }

        zener_ftth_require_project($state, $projectId);
        $addressExists = false;
        foreach (zener_ftth_table($state, 'project_addresses') as $addressRow) {
            if (
                zener_ftth_safe_int($addressRow['id'] ?? 0) === $addressId
                && zener_ftth_safe_int($addressRow['project_id'] ?? 0) === $projectId
            ) {
                $addressExists = true;
                break;
            }
        }
        if (!$addressExists) {
            throw new RuntimeException('Ubicación/recinto no encontrada en el proyecto.');
        }

        $items = is_array($body['items'] ?? null) ? $body['items'] : [];
        $normalizedItems = zener_ftth_normalize_labor_items($items);
        if ($normalizedItems === []) {
            throw new RuntimeException('Debes agregar al menos una línea MO para guardar.');
        }
        $rows = array_values(array_filter(
            zener_ftth_table($state, 'project_final_work_mo'),
            static fn(array $row): bool => !(
                zener_ftth_safe_int($row['project_id'] ?? 0) === $projectId
                && zener_ftth_safe_int($row['project_address_id'] ?? 0) === $addressId
            )
        ));

        $nextId = zener_ftth_next_id($rows);
        $now = zener_ftth_now_iso();
        foreach ($normalizedItems as $item) {
            $rows[] = [
                'id' => $nextId++,
                'project_id' => $projectId,
                'project_address_id' => $addressId,
                'mo_code' => $item['mo_code'],
                'quantity' => $item['quantity'],
                'notes' => $item['notes'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $state = zener_ftth_set_table($state, 'project_final_work_mo', $rows);
        $savedRows = zener_ftth_get_final_work_rows($state, $projectId, $addressId);
        return $state;
    }, 'final_work_rows');

    return $savedRows;
}

function zener_ftth_update_final_work_row(array $storage, int $rowId, array $body): array
{
    $updatedRow = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($rowId, $body, &$updatedRow): array {
        $rows = zener_ftth_table($state, 'project_final_work_mo');
        $index = zener_ftth_find_row_index_by_id($rows, $rowId);
        if ($index < 0) {
            throw new RuntimeException('Linea MO no encontrada.');
        }

        $current = $rows[$index];
        $projectId = zener_ftth_safe_int($current['project_id'] ?? 0);
        if ($projectId <= 0) {
            throw new RuntimeException('Proyecto asociado a la linea MO no es valido.');
        }
        zener_ftth_require_project($state, $projectId);

        $moCode = array_key_exists('mo_code', $body)
            ? zener_ftth_code_key((string) ($body['mo_code'] ?? ''))
            : zener_ftth_code_key((string) ($current['mo_code'] ?? ''));
        if ($moCode === '') {
            throw new RuntimeException('Debes indicar el codigo MO.');
        }

        $quantity = array_key_exists('quantity', $body)
            ? zener_ftth_safe_float($body['quantity'] ?? 0)
            : zener_ftth_safe_float($current['quantity'] ?? 0);
        if ($quantity <= 0) {
            throw new RuntimeException('La cantidad debe ser mayor a 0.');
        }

        $notes = array_key_exists('notes', $body)
            ? zener_ftth_safe_string($body['notes'] ?? '')
            : zener_ftth_safe_string($current['notes'] ?? '');

        $rows[$index] = array_merge($current, [
            'mo_code' => $moCode,
            'quantity' => $quantity,
            'notes' => $notes,
            'updated_at' => zener_ftth_now_iso(),
        ]);

        $updatedRow = $rows[$index];
        return zener_ftth_set_table($state, 'project_final_work_mo', $rows);
    }, 'final_work_row_update');

    return $updatedRow;
}

function zener_ftth_delete_final_work_row(array $storage, int $rowId): array
{
    $deletedRow = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($rowId, &$deletedRow): array {
        $rows = zener_ftth_table($state, 'project_final_work_mo');
        $index = zener_ftth_find_row_index_by_id($rows, $rowId);
        if ($index < 0) {
            throw new RuntimeException('Linea MO no encontrada.');
        }

        $deletedRow = $rows[$index];
        unset($rows[$index]);
        return zener_ftth_set_table($state, 'project_final_work_mo', array_values($rows));
    }, 'final_work_row_delete');

    return $deletedRow;
}

/**
 * Devuelve la lista de actividades habilitadas para Obra Final.
 * Prioriza etapas activas con orden 1..9 y completa hasta 9 con etapas activas restantes.
 *
 * @param array<string, mixed> $state
 * @return array<int, string>
 */
function zener_ftth_final_work_activity_stage_names(array $state): array
{
    $rows = zener_ftth_stage_rows($state);
    $allActiveUnique = [];
    $seenKeys = [];
    $byOrder = [];

    foreach ($rows as $row) {
        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        if ($stageName === '') {
            continue;
        }

        if (zener_ftth_safe_int($row['active'] ?? 1) === 0) {
            continue;
        }

        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '' || array_key_exists($stageKey, $seenKeys)) {
            continue;
        }

        $seenKeys[$stageKey] = true;
        $allActiveUnique[] = $stageName;

        $sortOrder = zener_ftth_safe_int($row['sort_order'] ?? 0);
        if ($sortOrder >= 1 && $sortOrder <= 9 && !array_key_exists($sortOrder, $byOrder)) {
            $byOrder[$sortOrder] = $stageName;
        }
    }

    ksort($byOrder);
    $ordered = array_values($byOrder);
    if (count($ordered) >= 9) {
        return array_slice($ordered, 0, 9);
    }

    $used = [];
    foreach ($ordered as $name) {
        $used[zener_ftth_text_key($name)] = true;
    }

    foreach ($allActiveUnique as $name) {
        if (count($ordered) >= 9) {
            break;
        }

        $key = zener_ftth_text_key($name);
        if ($key === '' || array_key_exists($key, $used)) {
            continue;
        }

        $used[$key] = true;
        $ordered[] = $name;
    }

    return array_slice($ordered, 0, 9);
}

/**
 * Sincroniza etapas planificadas del proyecto desde las actividades cargadas en Obra Final.
 * Mantiene la estimación (planned_qty) existente por etapa cuando corresponde.
 *
 * @param array<string, mixed> $state
 * @return array<string, mixed>
 */
function zener_ftth_sync_project_planned_stages_from_final_work(array $state, int $projectId, string $now = ''): array
{
    $pid = zener_ftth_safe_int($projectId);
    if ($pid <= 0) {
        return $state;
    }

    $timestamp = $now !== '' ? $now : zener_ftth_now_iso();

    $stageByKey = [];
    foreach (zener_ftth_table($state, 'project_addresses') as $row) {
        if (zener_ftth_safe_int($row['project_id'] ?? 0) !== $pid) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['activity_name'] ?? $row['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageName === '' || $stageKey === '' || array_key_exists($stageKey, $stageByKey)) {
            continue;
        }
        $stageByKey[$stageKey] = $stageName;
    }

    $allRows = zener_ftth_table($state, 'project_planned_stages');
    $existingByStage = [];
    $otherRows = [];
    foreach ($allRows as $row) {
        $rowPid = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($rowPid !== $pid) {
            $otherRows[] = $row;
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '') {
            continue;
        }

        if (!array_key_exists($stageKey, $existingByStage)) {
            $existingByStage[$stageKey] = $row;
            continue;
        }

        // Si existían duplicadas, conserva una sola acumulando su estimación.
        $existingByStage[$stageKey]['planned_qty'] = zener_ftth_safe_float($existingByStage[$stageKey]['planned_qty'] ?? 0)
            + zener_ftth_safe_float($row['planned_qty'] ?? 0);
    }

    if ($stageByKey === []) {
        return zener_ftth_set_table($state, 'project_planned_stages', array_values($otherRows));
    }

    $stageOrderMap = zener_ftth_stage_order_map($state);
    $orderedStageNames = array_values($stageByKey);
    usort($orderedStageNames, static function (string $left, string $right) use ($stageOrderMap): int {
        $leftOrder = $stageOrderMap[zener_ftth_text_key($left)] ?? 9999;
        $rightOrder = $stageOrderMap[zener_ftth_text_key($right)] ?? 9999;
        if ($leftOrder !== $rightOrder) {
            return $leftOrder <=> $rightOrder;
        }

        return zener_ftth_text_key($left) <=> zener_ftth_text_key($right);
    });

    $nextId = zener_ftth_next_id($allRows);
    $syncedRows = [];
    foreach ($orderedStageNames as $index => $stageName) {
        $stageKey = zener_ftth_text_key($stageName);
        $current = $existingByStage[$stageKey] ?? [];

        $rowId = zener_ftth_safe_int($current['id'] ?? 0);
        if ($rowId <= 0) {
            $rowId = $nextId++;
        }

        $syncedRows[] = [
            'id' => $rowId,
            'project_id' => $pid,
            'stage_name' => $stageName,
            'planned_qty' => max(0.0, zener_ftth_safe_float($current['planned_qty'] ?? 0)),
            'notes' => zener_ftth_safe_string($current['notes'] ?? ''),
            'sort_order' => $index + 1,
            'created_at' => zener_ftth_safe_string($current['created_at'] ?? $timestamp),
            'updated_at' => $timestamp,
        ];
    }

    return zener_ftth_set_table(
        $state,
        'project_planned_stages',
        array_values(array_merge($otherRows, $syncedRows))
    );
}

function zener_ftth_create_project_address(array $storage, int $projectId, array $body): array
{
    $savedAddress = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($projectId, $body, &$savedAddress): array {
        $project = zener_ftth_require_project($state, $projectId);
        $locationName = zener_ftth_safe_string($body['location_name'] ?? $body['location'] ?? $body['address'] ?? '');
        $directionName = zener_ftth_safe_string($body['direction'] ?? $body['direccion'] ?? '');
        $activityName = zener_ftth_safe_string($body['activity_name'] ?? $body['activity'] ?? $body['stage_name'] ?? '');
        $activityAllowed = false;

        if ($activityName !== '') {
            foreach (zener_ftth_final_work_activity_stage_names($state) as $allowedStageName) {
                if (zener_ftth_text_key($allowedStageName) !== zener_ftth_text_key($activityName)) {
                    continue;
                }

                $activityName = $allowedStageName;
                $activityAllowed = true;
                break;
            }
        }

        if ($activityName === '') {
            throw new RuntimeException('Debes indicar la actividad (etapa 1 a 9).');
        }
        if (!$activityAllowed) {
            throw new RuntimeException('La actividad debe existir en el catálogo de etapas habilitadas para Obra Final.');
        }
        if ($locationName === '') {
            throw new RuntimeException('Debes indicar la ubicación/recinto.');
        }

        $rows = zener_ftth_table($state, 'project_addresses');
        $now = zener_ftth_now_iso();
        $addressId = zener_ftth_safe_int($body['address_id'] ?? 0);
        if ($addressId > 0) {
            $index = -1;
            foreach ($rows as $rowIndex => $row) {
                if (
                    zener_ftth_safe_int($row['id'] ?? 0) === $addressId
                    && zener_ftth_safe_int($row['project_id'] ?? 0) === $projectId
                ) {
                    $index = $rowIndex;
                    break;
                }
            }
            if ($index < 0) {
                throw new RuntimeException('Registro de actividad/ubicación no encontrado para este proyecto.');
            }

            $current = $rows[$index];
            if ($directionName === '') {
                $directionName = zener_ftth_safe_string($current['direction'] ?? $current['direccion'] ?? '');
            }
            if ($directionName === '') {
                $directionName = $locationName;
            }
            $rows[$index] = array_merge($current, [
                'project_id' => $projectId,
                'activity_name' => $activityName,
                'stage_name' => $activityName,
                'location_name' => $locationName,
                'address' => $locationName,
                'direction' => $directionName,
                'commune' => zener_ftth_safe_string($project['commune'] ?? ''),
                'notes' => array_key_exists('notes', $body)
                    ? zener_ftth_safe_string($body['notes'] ?? '')
                    : zener_ftth_safe_string($current['notes'] ?? ''),
                'active' => 1,
                'updated_at' => $now,
            ]);
            $savedAddress = $rows[$index];
        } else {
            if ($directionName === '') {
                $directionName = $locationName;
            }
            $savedAddress = [
                'id' => zener_ftth_next_id($rows),
                'project_id' => $projectId,
                'activity_name' => $activityName,
                'stage_name' => $activityName,
                'location_name' => $locationName,
                'address' => $locationName,
                'direction' => $directionName,
                'commune' => zener_ftth_safe_string($project['commune'] ?? ''),
                'notes' => zener_ftth_safe_string($body['notes'] ?? ''),
                'active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $rows[] = $savedAddress;
        }

        $state = zener_ftth_set_table($state, 'project_addresses', $rows);
        $state = zener_ftth_sync_project_planned_stages_from_final_work($state, $projectId, $now);
        return $state;
    }, 'project_address_upsert');

    return $savedAddress;
}

function zener_ftth_delete_project_address(array $storage, int $projectId, int $addressId): array
{
    $deletedAddress = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($projectId, $addressId, &$deletedAddress): array {
        if ($projectId <= 0 || $addressId <= 0) {
            throw new RuntimeException('Proyecto o actividad/ubicacion invalida.');
        }
        zener_ftth_require_project($state, $projectId);

        $now = zener_ftth_now_iso();
        $addressRows = zener_ftth_table($state, 'project_addresses');
        $addressIndex = -1;
        foreach ($addressRows as $index => $row) {
            if (
                zener_ftth_safe_int($row['id'] ?? 0) === $addressId
                && zener_ftth_safe_int($row['project_id'] ?? 0) === $projectId
            ) {
                $addressIndex = $index;
                break;
            }
        }
        if ($addressIndex < 0) {
            throw new RuntimeException('Actividad/ubicacion no encontrada para el proyecto.');
        }

        $deletedAddress = $addressRows[$addressIndex];
        unset($addressRows[$addressIndex]);
        $state = zener_ftth_set_table($state, 'project_addresses', array_values($addressRows));

        $finalRows = zener_ftth_table($state, 'project_final_work_mo');
        $beforeCount = count($finalRows);
        $finalRows = array_values(array_filter(
            $finalRows,
            static fn(array $row): bool => !(
                zener_ftth_safe_int($row['project_id'] ?? 0) === $projectId
                && zener_ftth_safe_int($row['project_address_id'] ?? 0) === $addressId
            )
        ));
        $removedRows = $beforeCount - count($finalRows);
        $state = zener_ftth_set_table($state, 'project_final_work_mo', $finalRows);

        $state = zener_ftth_sync_project_planned_stages_from_final_work($state, $projectId, $now);

        $deletedAddress['removed_final_work_rows'] = max(0, $removedRows);
        return $state;
    }, 'project_address_delete');

    return $deletedAddress;
}

function zener_ftth_save_stage_default_material(array $storage, ?int $rowId, array $body): array
{
    $savedRow = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($rowId, $body, &$savedRow): array {
        $rows = zener_ftth_table($state, 'stage_material_defaults');
        $now = zener_ftth_now_iso();
        $stageName = zener_ftth_safe_string($body['stage_name'] ?? '');
        $materialCode = zener_ftth_code_key((string) ($body['material_code'] ?? ''));
        $defaultQty = zener_ftth_safe_float($body['default_qty'] ?? 0);
        if ($stageName === '' || $materialCode === '') {
            throw new RuntimeException('Debes indicar etapa y material.');
        }

        $index = $rowId !== null ? zener_ftth_find_row_index_by_id($rows, $rowId) : -1;
        if ($rowId !== null && $index < 0) {
            throw new RuntimeException('Material predefinido no encontrado.');
        }

        if ($index >= 0) {
            $rows[$index] = array_merge($rows[$index], [
                'stage_name' => $stageName,
                'material_code' => $materialCode,
                'default_qty' => $defaultQty,
                'notes' => zener_ftth_safe_string($body['notes'] ?? ''),
                'active' => 1,
                'updated_at' => $now,
            ]);
            $savedRow = $rows[$index];
        } else {
            $savedRow = [
                'id' => zener_ftth_next_id($rows),
                'stage_name' => $stageName,
                'material_code' => $materialCode,
                'default_qty' => $defaultQty,
                'notes' => zener_ftth_safe_string($body['notes'] ?? ''),
                'active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $rows[] = $savedRow;
        }

        return zener_ftth_set_table($state, 'stage_material_defaults', $rows);
    }, $rowId === null ? 'stage_default_material_create' : 'stage_default_material_update');

    return $savedRow;
}

function zener_ftth_save_stage_default_labor(array $storage, ?int $rowId, array $body): array
{
    $savedRow = [];

    zener_ftth_mutate_state($storage, static function (array $state) use ($rowId, $body, &$savedRow): array {
        $rows = zener_ftth_table($state, 'stage_labor_defaults');
        $now = zener_ftth_now_iso();
        $stageName = zener_ftth_safe_string($body['stage_name'] ?? '');
        $moCode = zener_ftth_code_key((string) ($body['mo_code'] ?? ''));
        $defaultQty = zener_ftth_safe_float($body['default_qty'] ?? 0);
        if ($stageName === '' || $moCode === '') {
            throw new RuntimeException('Debes indicar etapa y código MO.');
        }

        $index = $rowId !== null ? zener_ftth_find_row_index_by_id($rows, $rowId) : -1;
        if ($rowId !== null && $index < 0) {
            throw new RuntimeException('MO predefinida no encontrada.');
        }

        if ($index >= 0) {
            $rows[$index] = array_merge($rows[$index], [
                'stage_name' => $stageName,
                'mo_code' => $moCode,
                'default_qty' => $defaultQty,
                'notes' => zener_ftth_safe_string($body['notes'] ?? ''),
                'active' => 1,
                'updated_at' => $now,
            ]);
            $savedRow = $rows[$index];
        } else {
            $savedRow = [
                'id' => zener_ftth_next_id($rows),
                'stage_name' => $stageName,
                'mo_code' => $moCode,
                'default_qty' => $defaultQty,
                'notes' => zener_ftth_safe_string($body['notes'] ?? ''),
                'active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $rows[] = $savedRow;
        }

        return zener_ftth_set_table($state, 'stage_labor_defaults', $rows);
    }, $rowId === null ? 'stage_default_labor_create' : 'stage_default_labor_update');

    return $savedRow;
}
