<?php
declare(strict_types=1);

/**
 * @param array<string, mixed> $filters
 */
function zener_ftth_filter_project_id(array $filters): int
{
    return zener_ftth_safe_int($filters['project_id'] ?? 0);
}

/**
 * @param array<string, mixed> $filters
 */
function zener_ftth_filter_from(array $filters): string
{
    return zener_ftth_safe_string($filters['from'] ?? '');
}

/**
 * @param array<string, mixed> $filters
 */
function zener_ftth_filter_to(array $filters): string
{
    return zener_ftth_safe_string($filters['to'] ?? '');
}

function zener_ftth_text_key(string $value): string
{
    $clean = preg_replace('/\s+/', ' ', trim($value));
    return zener_ftth_lower($clean ?? '');
}

function zener_ftth_code_key(string $value): string
{
    return zener_ftth_upper(trim($value));
}

/**
 * @param mixed $value
 */
function zener_ftth_is_non_empty_scalar(mixed $value): bool
{
    return is_scalar($value) && trim((string) $value) !== '';
}

function zener_ftth_date_in_range(string $date, string $from = '', string $to = ''): bool
{
    $date = trim($date);
    if ($date === '') {
        return $from === '' && $to === '';
    }

    if ($from !== '' && $date < $from) {
        return false;
    }

    if ($to !== '' && $date > $to) {
        return false;
    }

    return true;
}

function zener_ftth_add_business_days(string $isoDate, int $days): string
{
    $base = trim($isoDate);
    if ($base === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $base) !== 1) {
        return '';
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d', $base);
    if (!$date instanceof DateTimeImmutable) {
        return '';
    }

    $remaining = max(0, $days);
    while ($remaining > 0) {
        $date = $date->modify('+1 day');
        if (!$date instanceof DateTimeImmutable) {
            return '';
        }

        $weekDay = (int) $date->format('N');
        if ($weekDay <= 5) {
            $remaining--;
        }
    }

    return $date->format('Y-m-d');
}

function zener_ftth_unix_time(mixed $value): int
{
    if (!is_scalar($value)) {
        return 0;
    }

    $raw = trim((string) $value);
    if ($raw === '') {
        return 0;
    }

    $timestamp = strtotime($raw);
    return $timestamp === false ? 0 : (int) $timestamp;
}

function zener_ftth_recency_weight(int $eventTimestamp, ?int $nowTimestamp = null): float
{
    if ($eventTimestamp <= 0) {
        return 1.0;
    }

    $now = $nowTimestamp ?? time();
    $ageSeconds = max(0, $now - $eventTimestamp);
    $ageDays = $ageSeconds / 86400;

    if ($ageDays <= 7) {
        return 1.8;
    }
    if ($ageDays <= 30) {
        return 1.45;
    }
    if ($ageDays <= 90) {
        return 1.25;
    }
    if ($ageDays <= 180) {
        return 1.1;
    }

    return 1.0;
}

/**
 * @param array<int, array<string, mixed>> $rows
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_sort_rows_by_id(array $rows): array
{
    usort($rows, static function (array $left, array $right): int {
        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_material_master_rows(array $state): array
{
    $rows = zener_ftth_table($state, 'material_catalog');
    $out = [];
    foreach ($rows as $row) {
        $out[] = array_merge($row, [
            'cod' => zener_ftth_safe_string($row['material_code'] ?? ''),
            'uo' => zener_ftth_safe_string($row['description'] ?? ''),
            'um' => zener_ftth_safe_string($row['unit'] ?? ''),
        ]);
    }

    usort($out, static function (array $left, array $right): int {
        return zener_ftth_code_key((string) ($left['material_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['material_code'] ?? ''));
    });

    return $out;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_mo_master_rows(array $state): array
{
    $rows = zener_ftth_table($state, 'mo_catalog');
    $out = [];
    foreach ($rows as $row) {
        $out[] = array_merge($row, [
            'cod' => zener_ftth_safe_string($row['mo_code'] ?? ''),
            'mo' => zener_ftth_safe_string($row['description'] ?? ''),
        ]);
    }

    usort($out, static function (array $left, array $right): int {
        return zener_ftth_code_key((string) ($left['mo_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['mo_code'] ?? ''));
    });

    return $out;
}

/**
 * @param array<string, mixed> $state
 * @return array<string, array<string, mixed>>
 */
function zener_ftth_material_lookup(array $state): array
{
    $lookup = [];
    foreach (zener_ftth_material_master_rows($state) as $row) {
        $code = zener_ftth_code_key((string) ($row['material_code'] ?? $row['cod'] ?? ''));
        if ($code !== '') {
            $lookup[$code] = $row;
        }
    }

    return $lookup;
}

/**
 * @param array<string, mixed> $state
 * @return array<string, array<string, mixed>>
 */
function zener_ftth_mo_lookup(array $state): array
{
    $lookup = [];
    foreach (zener_ftth_mo_master_rows($state) as $row) {
        $code = zener_ftth_code_key((string) ($row['mo_code'] ?? $row['cod'] ?? ''));
        if ($code !== '') {
            $lookup[$code] = $row;
        }
    }

    return $lookup;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_work_tariff_rows(array $state): array
{
    $rows = zener_ftth_table($state, 'work_tariff_catalog');
    usort($rows, static function (array $left, array $right): int {
        $orderCompare = zener_ftth_safe_int($left['sort_order'] ?? 0) <=> zener_ftth_safe_int($right['sort_order'] ?? 0);
        if ($orderCompare !== 0) {
            return $orderCompare;
        }

        return zener_ftth_text_key((string) ($left['work_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['work_name'] ?? ''));
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_stage_rows(array $state): array
{
    $rows = zener_ftth_table($state, 'stage_catalog');
    usort($rows, static function (array $left, array $right): int {
        $orderCompare = zener_ftth_safe_int($left['sort_order'] ?? 0) <=> zener_ftth_safe_int($right['sort_order'] ?? 0);
        if ($orderCompare !== 0) {
            return $orderCompare;
        }

        return zener_ftth_text_key((string) ($left['stage_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['stage_name'] ?? ''));
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<string, int>
 */
function zener_ftth_stage_order_map(array $state): array
{
    $map = [];
    foreach (zener_ftth_stage_rows($state) as $row) {
        $key = zener_ftth_text_key((string) ($row['stage_name'] ?? ''));
        if ($key !== '' && !array_key_exists($key, $map)) {
            $map[$key] = zener_ftth_safe_int($row['sort_order'] ?? 9999);
        }
    }

    return $map;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_crew_rows(array $state): array
{
    $rows = zener_ftth_table($state, 'crews');
    usort($rows, static function (array $left, array $right): int {
        return zener_ftth_text_key((string) ($left['crew_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['crew_name'] ?? ''));
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_crew_stage_planning_rows(
    array $state,
    int $projectId = 0,
    string $from = '',
    string $to = ''
): array {
    $projectsById = [];
    foreach (zener_ftth_project_rows($state) as $project) {
        $pid = zener_ftth_safe_int($project['id'] ?? 0);
        if ($pid > 0) {
            $projectsById[$pid] = $project;
        }
    }

    $crewsById = [];
    foreach (zener_ftth_crew_rows($state) as $crew) {
        $crewId = zener_ftth_safe_int($crew['id'] ?? 0);
        if ($crewId > 0) {
            $crewsById[$crewId] = $crew;
        }
    }

    $stageOrderMap = zener_ftth_stage_order_map($state);
    $rows = [];
    foreach (zener_ftth_table($state, 'crew_stage_planning') as $row) {
        $pid = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($pid <= 0) {
            continue;
        }
        if ($projectId > 0 && $pid !== $projectId) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        if ($stageName === '') {
            continue;
        }

        $plannedStart = zener_ftth_safe_string($row['planned_start'] ?? '');
        $plannedEnd = zener_ftth_safe_string($row['planned_end'] ?? '');
        if ($plannedStart === '' && $plannedEnd !== '') {
            $plannedStart = $plannedEnd;
        }
        if ($plannedEnd === '' && $plannedStart !== '') {
            $plannedEnd = $plannedStart;
        }
        if ($plannedStart !== '' && $plannedEnd !== '' && $plannedEnd < $plannedStart) {
            [$plannedStart, $plannedEnd] = [$plannedEnd, $plannedStart];
        }

        if ($from !== '' || $to !== '') {
            $rangeStart = $plannedStart !== '' ? $plannedStart : $plannedEnd;
            $rangeEnd = $plannedEnd !== '' ? $plannedEnd : $plannedStart;
            if ($rangeStart === '' || $rangeEnd === '') {
                continue;
            }
            if ($from !== '' && $rangeEnd < $from) {
                continue;
            }
            if ($to !== '' && $rangeStart > $to) {
                continue;
            }
        }

        $crewId = zener_ftth_safe_int($row['crew_id'] ?? 0);
        $project = $projectsById[$pid] ?? [];
        $crew = $crewsById[$crewId] ?? [];
        $stageKey = zener_ftth_text_key($stageName);
        $rows[] = array_merge($row, [
            'project_id' => $pid,
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'custom_id' => zener_ftth_safe_string($project['custom_id'] ?? ''),
            'project_planned_start' => zener_ftth_safe_string($project['planned_start'] ?? ''),
            'supervisor_zener' => zener_ftth_safe_string($project['supervisor_zener'] ?? ''),
            'stage_name' => $stageName,
            'sort_order' => zener_ftth_safe_int($row['sort_order'] ?? ($stageOrderMap[$stageKey] ?? 9999)),
            'crew_id' => $crewId > 0 ? $crewId : null,
            'crew_name' => zener_ftth_safe_string($crew['crew_name'] ?? $row['crew_name'] ?? ''),
            'crew_specialty' => zener_ftth_safe_string($crew['specialty'] ?? ''),
            'planned_start' => $plannedStart,
            'planned_end' => $plannedEnd,
            'notes' => zener_ftth_safe_string($row['notes'] ?? ''),
        ]);
    }

    usort($rows, static function (array $left, array $right): int {
        $leftProjectDate = zener_ftth_safe_string($left['planned_start_project'] ?? $left['project_planned_start'] ?? '');
        $rightProjectDate = zener_ftth_safe_string($right['planned_start_project'] ?? $right['project_planned_start'] ?? '');
        if ($leftProjectDate !== $rightProjectDate) {
            if ($leftProjectDate === '') {
                return 1;
            }
            if ($rightProjectDate === '') {
                return -1;
            }
            return $leftProjectDate <=> $rightProjectDate;
        }

        $customCompare = zener_ftth_text_key((string) ($left['custom_id'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['custom_id'] ?? ''));
        if ($customCompare !== 0) {
            return $customCompare;
        }

        $projectCompare = zener_ftth_text_key((string) ($left['project_code'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['project_code'] ?? ''));
        if ($projectCompare !== 0) {
            return $projectCompare;
        }

        $orderCompare = zener_ftth_safe_int($left['sort_order'] ?? 9999)
            <=> zener_ftth_safe_int($right['sort_order'] ?? 9999);
        if ($orderCompare !== 0) {
            return $orderCompare;
        }

        $stageCompare = zener_ftth_text_key((string) ($left['stage_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['stage_name'] ?? ''));
        if ($stageCompare !== 0) {
            return $stageCompare;
        }

        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_projects_raw(array $state): array
{
    return zener_ftth_table($state, 'projects');
}

/**
 * @param array<string, mixed> $project
 * @return array<string, float>
 */
function zener_ftth_project_pb_totals(array $project): array
{
    $pbDnTotal = zener_ftth_safe_float($project['pb_dn_qty'] ?? 0) * zener_ftth_safe_float($project['pb_dn_tariff_clp'] ?? 0);
    $pbDcTotal = zener_ftth_safe_float($project['pb_dc_qty'] ?? 0) * zener_ftth_safe_float($project['pb_dc_tariff_clp'] ?? 0);
    $pbFfTotal = zener_ftth_safe_float($project['pb_ff_qty'] ?? 0) * zener_ftth_safe_float($project['pb_ff_tariff_clp'] ?? 0);
    $pbDlTotal = zener_ftth_safe_float($project['pb_dl_qty'] ?? 0) * zener_ftth_safe_float($project['pb_dl_tariff_clp'] ?? 0);

    return [
        'pb_dn_total_clp_calc' => $pbDnTotal,
        'pb_dc_total_clp_calc' => $pbDcTotal,
        'pb_ff_total_clp_calc' => $pbFfTotal,
        'pb_dl_total_clp_calc' => $pbDlTotal,
        'pb_specs_total_clp_calc' => $pbDnTotal + $pbDcTotal + $pbFfTotal + $pbDlTotal,
    ];
}

/**
 * @param array<string, mixed> $state
 * @return array<int, float>
 */
function zener_ftth_project_final_work_pb_totals(array $state): array
{
    $totals = [];
    $moLookup = zener_ftth_mo_lookup($state);

    foreach (zener_ftth_table($state, 'project_final_work_mo') as $row) {
        $projectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectId <= 0) {
            continue;
        }

        $moCode = zener_ftth_code_key((string) ($row['mo_code'] ?? ''));
        $mo = $moLookup[$moCode] ?? [];
        $pbUnit = zener_ftth_safe_float($mo['pb'] ?? 0);
        $qty = zener_ftth_safe_float($row['quantity'] ?? 0);
        $totals[$projectId] = zener_ftth_safe_float($totals[$projectId] ?? 0) + ($pbUnit * $qty);
    }

    return $totals;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, float>>
 */
function zener_ftth_actual_qty_by_project_stage(array $state): array
{
    $actualByProjectStage = [];
    foreach (zener_ftth_table($state, 'daily_activities') as $row) {
        $projectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectId <= 0) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '') {
            continue;
        }

        $qty = zener_ftth_safe_float($row['executed_qty'] ?? 0);
        $actualByProjectStage[$projectId][$stageKey] = ($actualByProjectStage[$projectId][$stageKey] ?? 0.0) + $qty;
    }

    return $actualByProjectStage;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_project_stage_summary_map(array $state): array
{
    $actualByProjectStage = zener_ftth_actual_qty_by_project_stage($state);
    $plannedByProjectStage = [];

    foreach (zener_ftth_table($state, 'project_planned_stages') as $row) {
        $projectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectId <= 0) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '') {
            continue;
        }

        $plannedQty = zener_ftth_safe_float($row['planned_qty'] ?? 0);
        $sortOrder = zener_ftth_safe_int($row['sort_order'] ?? 9999);
        $id = zener_ftth_safe_int($row['id'] ?? 0);

        if (!isset($plannedByProjectStage[$projectId][$stageKey])) {
            $plannedByProjectStage[$projectId][$stageKey] = [
                'project_id' => $projectId,
                'stage_name' => $stageName,
                'stage_key' => $stageKey,
                'planned_qty' => 0.0,
                'sort_order' => $sortOrder,
                'id' => $id,
            ];
        }

        $plannedByProjectStage[$projectId][$stageKey]['planned_qty'] += $plannedQty;
        if (
            $sortOrder < zener_ftth_safe_int($plannedByProjectStage[$projectId][$stageKey]['sort_order'] ?? 9999)
            || (
                $sortOrder === zener_ftth_safe_int($plannedByProjectStage[$projectId][$stageKey]['sort_order'] ?? 9999)
                && $id < zener_ftth_safe_int($plannedByProjectStage[$projectId][$stageKey]['id'] ?? 0)
            )
        ) {
            $plannedByProjectStage[$projectId][$stageKey]['sort_order'] = $sortOrder;
            $plannedByProjectStage[$projectId][$stageKey]['id'] = $id;
            $plannedByProjectStage[$projectId][$stageKey]['stage_name'] = $stageName;
        }
    }

    $result = [];
    foreach ($plannedByProjectStage as $projectId => $stageMap) {
        if (!is_array($stageMap)) {
            continue;
        }
        $rows = array_values($stageMap);
        usort($rows, static function (array $left, array $right): int {
            $orderCompare = zener_ftth_safe_int($left['sort_order'] ?? 0) <=> zener_ftth_safe_int($right['sort_order'] ?? 0);
            if ($orderCompare !== 0) {
                return $orderCompare;
            }

            $idCompare = zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
            if ($idCompare !== 0) {
                return $idCompare;
            }

            return zener_ftth_text_key((string) ($left['stage_name'] ?? ''))
                <=> zener_ftth_text_key((string) ($right['stage_name'] ?? ''));
        });

        $firstZeroStageName = '';
        $firstZeroStageCompletionPct = 0.0;
        $plannedTotalQty = 0.0;
        $actualTotalQty = 0.0;
        foreach ($rows as $index => $stageRow) {
            $stageKey = zener_ftth_text_key((string) ($stageRow['stage_key'] ?? ''));
            $plannedQty = zener_ftth_safe_float($stageRow['planned_qty'] ?? 0);
            $actualQty = $stageKey !== ''
                ? zener_ftth_safe_float($actualByProjectStage[(int) $projectId][$stageKey] ?? 0)
                : 0.0;
            $completionPct = $plannedQty > 0 ? ($actualQty / $plannedQty) * 100 : 0.0;
            $plannedTotalQty += $plannedQty;
            $actualTotalQty += $actualQty;

            $rows[$index]['actual_qty'] = $actualQty;
            $rows[$index]['completion_pct'] = $completionPct;

            if ($firstZeroStageName === '' && $plannedQty > 0 && $actualQty <= 0.0000001) {
                $firstZeroStageName = zener_ftth_safe_string($stageRow['stage_name'] ?? '');
                $firstZeroStageCompletionPct = $completionPct;
            }
        }

        $result[(int) $projectId] = [
            'rows' => $rows,
            'first_zero_stage_name' => $firstZeroStageName,
            'first_zero_stage_completion_pct' => $firstZeroStageCompletionPct,
            'planned_total_qty' => $plannedTotalQty,
            'actual_total_qty' => $actualTotalQty,
            'completion_pct_total' => $plannedTotalQty > 0 ? ($actualTotalQty / $plannedTotalQty) * 100 : 0.0,
        ];
    }

    return $result;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_project_rows(array $state, string $search = ''): array
{
    $rows = [];
    $searchKey = zener_ftth_text_key($search);
    $stageSummaryMap = zener_ftth_project_stage_summary_map($state);
    $finalWorkPbTotals = zener_ftth_project_final_work_pb_totals($state);

    foreach (zener_ftth_projects_raw($state) as $project) {
        $projectId = zener_ftth_safe_int($project['id'] ?? 0);
        $stageSummary = $stageSummaryMap[$projectId] ?? [];
        $firstZeroStageName = zener_ftth_safe_string($stageSummary['first_zero_stage_name'] ?? '');
        $firstZeroStageCompletionPct = zener_ftth_safe_float($stageSummary['first_zero_stage_completion_pct'] ?? 0);
        $completionPctTotal = array_key_exists('completion_pct_total', $stageSummary)
            ? zener_ftth_safe_float($stageSummary['completion_pct_total'] ?? 0)
            : null;

        $enriched = array_merge($project, zener_ftth_project_pb_totals($project), [
            'supervisor_zener' => zener_ftth_safe_string($project['supervisor_zener'] ?? ''),
            'production_report_clp' => zener_ftth_safe_float($project['production_report_clp'] ?? 0),
            'status_stage_name' => $firstZeroStageName,
            'status_stage_completion_pct' => $firstZeroStageCompletionPct,
            'completion_pct_total' => $completionPctTotal,
            'final_work_pb_total' => zener_ftth_safe_float($finalWorkPbTotals[$projectId] ?? 0),
            'status_display' => $firstZeroStageName !== ''
                ? $firstZeroStageName
                : zener_ftth_safe_string($project['status'] ?? ''),
        ]);

        if ($searchKey !== '') {
            $haystack = zener_ftth_text_key(implode(' ', [
                zener_ftth_safe_string($enriched['project_code'] ?? ''),
                zener_ftth_safe_string($enriched['custom_id'] ?? ''),
                zener_ftth_safe_string($enriched['project_name'] ?? ''),
                zener_ftth_safe_string($enriched['building'] ?? ''),
                zener_ftth_safe_string($enriched['region'] ?? ''),
                zener_ftth_safe_string($enriched['commune'] ?? ''),
                zener_ftth_safe_string($enriched['supervisor_zener'] ?? ''),
                zener_ftth_safe_string($enriched['status_display'] ?? ''),
            ]));

            if ($haystack === '' || !str_contains($haystack, $searchKey)) {
                continue;
            }
        }

        $rows[] = $enriched;
    }

    usort($rows, static function (array $left, array $right): int {
        $codeCompare = zener_ftth_code_key((string) ($left['project_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['project_code'] ?? ''));
        if ($codeCompare !== 0) {
            return $codeCompare;
        }

        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_project_planned_stage_rows(array $state, int $projectId): array
{
    $actualByProjectStage = zener_ftth_actual_qty_by_project_stage($state);
    $actualByStage = $actualByProjectStage[$projectId] ?? [];
    $stageOrderMap = zener_ftth_stage_order_map($state);

    $rows = array_values(array_filter(
        zener_ftth_table($state, 'project_planned_stages'),
        static fn(array $row): bool => zener_ftth_safe_int($row['project_id'] ?? 0) === $projectId
    ));

    $rowsByStageKey = [];
    foreach ($rows as $row) {
        $stageKey = zener_ftth_text_key((string) ($row['stage_name'] ?? ''));
        if ($stageKey === '' || array_key_exists($stageKey, $rowsByStageKey)) {
            continue;
        }
        $rowsByStageKey[$stageKey] = true;
    }

    // Etapas asignadas automáticamente desde Obra Final > Actividad.
    foreach (zener_ftth_table($state, 'project_addresses') as $addressRow) {
        if (zener_ftth_safe_int($addressRow['project_id'] ?? 0) !== $projectId) {
            continue;
        }

        $stageName = zener_ftth_safe_string($addressRow['activity_name'] ?? $addressRow['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '' || array_key_exists($stageKey, $rowsByStageKey)) {
            continue;
        }

        $rowsByStageKey[$stageKey] = true;
        $rows[] = [
            'id' => 0,
            'project_id' => $projectId,
            'stage_name' => $stageName,
            'planned_qty' => 0,
            'notes' => '',
            'sort_order' => zener_ftth_safe_int($stageOrderMap[$stageKey] ?? 9999),
        ];
    }

    usort($rows, static function (array $left, array $right) use ($stageOrderMap): int {
        $orderCompare = zener_ftth_safe_int($left['sort_order'] ?? 0) <=> zener_ftth_safe_int($right['sort_order'] ?? 0);
        if ($orderCompare !== 0) {
            return $orderCompare;
        }

        $leftStage = zener_ftth_safe_string($left['stage_name'] ?? '');
        $rightStage = zener_ftth_safe_string($right['stage_name'] ?? '');
        $leftStageOrder = zener_ftth_safe_int($stageOrderMap[zener_ftth_text_key($leftStage)] ?? 9999);
        $rightStageOrder = zener_ftth_safe_int($stageOrderMap[zener_ftth_text_key($rightStage)] ?? 9999);
        if ($leftStageOrder !== $rightStageOrder) {
            return $leftStageOrder <=> $rightStageOrder;
        }

        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    foreach ($rows as $index => $row) {
        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        $plannedQty = zener_ftth_safe_float($row['planned_qty'] ?? 0);
        $actualQty = $stageKey !== '' ? zener_ftth_safe_float($actualByStage[$stageKey] ?? 0) : 0.0;
        $completionPct = $plannedQty > 0 ? ($actualQty / $plannedQty) * 100 : 0.0;

        $rows[$index] = array_merge($row, [
            'actual_qty' => $actualQty,
            'completion_pct' => $completionPct,
        ]);
    }

    return $rows;
}

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function zener_ftth_normalize_project_address_row(array $row): array
{
    $legacyAddress = zener_ftth_safe_string($row['address'] ?? '');
    $activityName = zener_ftth_safe_string($row['activity_name'] ?? $row['activity'] ?? $row['stage_name'] ?? '');
    $locationName = zener_ftth_safe_string($row['location_name'] ?? $row['location'] ?? '');
    $directionName = zener_ftth_safe_string($row['direction'] ?? $row['direccion'] ?? '');
    if ($locationName === '') {
        $locationName = $legacyAddress;
    }

    $locationValue = $locationName !== '' ? $locationName : 'SIN UBICACION';
    $locationWithDirection = $directionName !== ''
        ? ($locationValue . ' · ' . $directionName)
        : $locationValue;
    $addressLabel = $activityName !== ''
        ? ($activityName . ' · ' . $locationWithDirection)
        : $locationWithDirection;

    return array_merge($row, [
        'activity_name' => $activityName,
        'location_name' => $locationValue,
        'direction' => $directionName,
        // Mantiene compatibilidad con flujos existentes que consumen "address".
        'address' => $locationValue,
        'address_label' => $addressLabel,
    ]);
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_project_address_rows(array $state, int $projectId): array
{
    $rows = array_values(array_filter(
        zener_ftth_table($state, 'project_addresses'),
        static fn(array $row): bool => zener_ftth_safe_int($row['project_id'] ?? 0) === $projectId
    ));

    $rows = array_map(static fn(array $row): array => zener_ftth_normalize_project_address_row($row), $rows);

    usort($rows, static function (array $left, array $right): int {
        $activityCompare = zener_ftth_text_key((string) ($left['activity_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['activity_name'] ?? ''));
        if ($activityCompare !== 0) {
            return $activityCompare;
        }

        $locationCompare = zener_ftth_text_key((string) ($left['location_name'] ?? $left['address'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['location_name'] ?? $right['address'] ?? ''));
        if ($locationCompare !== 0) {
            return $locationCompare;
        }

        $directionCompare = zener_ftth_text_key((string) ($left['direction'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['direction'] ?? ''));
        if ($directionCompare !== 0) {
            return $directionCompare;
        }

        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_material_reception_rows(array $state, ?int $projectId = null, string $from = '', string $to = ''): array
{
    $projects = [];
    foreach (zener_ftth_project_rows($state) as $project) {
        $projects[zener_ftth_safe_int($project['id'] ?? 0)] = $project;
    }

    $materials = zener_ftth_material_lookup($state);
    $rows = [];

    foreach (zener_ftth_table($state, 'material_receptions') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectId !== null && $projectId > 0 && $rowProjectId !== $projectId) {
            continue;
        }

        $receptionDate = zener_ftth_safe_string($row['reception_date'] ?? '');
        if (!zener_ftth_date_in_range($receptionDate, $from, $to)) {
            continue;
        }

        $materialCode = zener_ftth_code_key((string) ($row['material_code'] ?? ''));
        $material = $materials[$materialCode] ?? [];
        $project = $projects[$rowProjectId] ?? [];

        $rows[] = array_merge($row, [
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'cod' => zener_ftth_safe_string($material['material_code'] ?? $row['material_code'] ?? ''),
            'uo' => zener_ftth_safe_string($material['description'] ?? ''),
            'um' => zener_ftth_safe_string($material['unit'] ?? ''),
        ]);
    }

    usort($rows, static function (array $left, array $right): int {
        $dateCompare = strcmp((string) ($right['reception_date'] ?? ''), (string) ($left['reception_date'] ?? ''));
        if ($dateCompare !== 0) {
            return $dateCompare;
        }

        $refCompare = strcmp((string) ($left['reference'] ?? ''), (string) ($right['reference'] ?? ''));
        if ($refCompare !== 0) {
            return $refCompare;
        }

        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<string, mixed>
 */
function zener_ftth_stage_default_payload(array $state, string $stageName = ''): array
{
    $stageKey = zener_ftth_text_key($stageName);
    $materials = zener_ftth_material_lookup($state);
    $moLookup = zener_ftth_mo_lookup($state);

    $materialRows = [];
    foreach (zener_ftth_table($state, 'stage_material_defaults') as $row) {
        if ($stageKey !== '' && zener_ftth_text_key((string) ($row['stage_name'] ?? '')) !== $stageKey) {
            continue;
        }

        $material = $materials[zener_ftth_code_key((string) ($row['material_code'] ?? ''))] ?? [];
        $materialRows[] = array_merge($row, [
            'material_description' => zener_ftth_safe_string($material['description'] ?? ''),
            'material_unit' => zener_ftth_safe_string($material['unit'] ?? ''),
            'cod' => zener_ftth_safe_string($material['material_code'] ?? $row['material_code'] ?? ''),
            'uo' => zener_ftth_safe_string($material['description'] ?? ''),
            'um' => zener_ftth_safe_string($material['unit'] ?? ''),
        ]);
    }

    $laborRows = [];
    foreach (zener_ftth_table($state, 'stage_labor_defaults') as $row) {
        if ($stageKey !== '' && zener_ftth_text_key((string) ($row['stage_name'] ?? '')) !== $stageKey) {
            continue;
        }

        $mo = $moLookup[zener_ftth_code_key((string) ($row['mo_code'] ?? ''))] ?? [];
        $laborRows[] = array_merge($row, [
            'mo_description' => zener_ftth_safe_string($mo['description'] ?? ''),
            'mo' => zener_ftth_safe_string($mo['description'] ?? ''),
            'pb' => zener_ftth_safe_float($mo['pb'] ?? 0),
            'espec' => zener_ftth_safe_string($mo['espec'] ?? ''),
        ]);
    }

    usort($materialRows, static function (array $left, array $right): int {
        $stageCompare = zener_ftth_text_key((string) ($left['stage_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['stage_name'] ?? ''));
        if ($stageCompare !== 0) {
            return $stageCompare;
        }

        return zener_ftth_code_key((string) ($left['material_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['material_code'] ?? ''));
    });

    usort($laborRows, static function (array $left, array $right): int {
        $stageCompare = zener_ftth_text_key((string) ($left['stage_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['stage_name'] ?? ''));
        if ($stageCompare !== 0) {
            return $stageCompare;
        }

        return zener_ftth_code_key((string) ($left['mo_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['mo_code'] ?? ''));
    });

    return [
        'materials' => $materialRows,
        'labor' => $laborRows,
    ];
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_activity_rows(array $state, ?int $projectId = null, string $from = '', string $to = ''): array
{
    $projects = [];
    foreach (zener_ftth_project_rows($state) as $project) {
        $projects[zener_ftth_safe_int($project['id'] ?? 0)] = $project;
    }

    $crews = [];
    foreach (zener_ftth_crew_rows($state) as $crew) {
        $crews[zener_ftth_safe_int($crew['id'] ?? 0)] = $crew;
    }

    $materials = zener_ftth_material_lookup($state);
    $moLookup = zener_ftth_mo_lookup($state);

    $materialByActivity = [];
    foreach (zener_ftth_table($state, 'daily_activity_materials') as $row) {
        $activityId = zener_ftth_safe_int($row['activity_id'] ?? 0);
        if ($activityId <= 0) {
            continue;
        }

        $material = $materials[zener_ftth_code_key((string) ($row['material_code'] ?? ''))] ?? [];
        $materialByActivity[$activityId][] = array_merge($row, [
            'material_uo' => zener_ftth_safe_string($material['description'] ?? ''),
            'material_um' => zener_ftth_safe_string($material['unit'] ?? ''),
        ]);
    }

    $laborByActivity = [];
    foreach (zener_ftth_table($state, 'daily_activity_labor') as $row) {
        $activityId = zener_ftth_safe_int($row['activity_id'] ?? 0);
        if ($activityId <= 0) {
            continue;
        }

        $mo = $moLookup[zener_ftth_code_key((string) ($row['mo_code'] ?? ''))] ?? [];
        $qty = zener_ftth_safe_float($row['quantity'] ?? 0);
        $pb = zener_ftth_safe_float($row['pb'] ?? ($mo['pb'] ?? 0));
        $laborByActivity[$activityId][] = array_merge($row, [
            'mo_description' => zener_ftth_safe_string($mo['description'] ?? ''),
            'pb' => $pb,
            'total_pb' => zener_ftth_safe_float($row['total_pb'] ?? ($pb * $qty)),
        ]);
    }

    $plannedTotals = [];
    foreach (zener_ftth_table($state, 'project_planned_stages') as $row) {
        $key = zener_ftth_safe_int($row['project_id'] ?? 0) . '|' . zener_ftth_text_key((string) ($row['stage_name'] ?? ''));
        $plannedTotals[$key] = ($plannedTotals[$key] ?? 0.0) + zener_ftth_safe_float($row['planned_qty'] ?? 0);
    }

    $allActivities = zener_ftth_table($state, 'daily_activities');
    usort($allActivities, static function (array $left, array $right): int {
        $dateCompare = strcmp((string) ($left['activity_date'] ?? ''), (string) ($right['activity_date'] ?? ''));
        if ($dateCompare !== 0) {
            return $dateCompare;
        }

        return zener_ftth_safe_int($left['id'] ?? 0) <=> zener_ftth_safe_int($right['id'] ?? 0);
    });

    $cumulativeByStage = [];
    $progressByActivityId = [];
    foreach ($allActivities as $row) {
        $activityId = zener_ftth_safe_int($row['id'] ?? 0);
        $key = zener_ftth_safe_int($row['project_id'] ?? 0) . '|' . zener_ftth_text_key((string) ($row['stage'] ?? ''));
        $cumulativeByStage[$key] = ($cumulativeByStage[$key] ?? 0.0) + zener_ftth_safe_float($row['executed_qty'] ?? 0);
        $planned = zener_ftth_safe_float($plannedTotals[$key] ?? 0);
        $progressByActivityId[$activityId] = $planned > 0
            ? ($cumulativeByStage[$key] / $planned) * 100
            : zener_ftth_safe_float($row['progress_pct'] ?? 0);
    }

    $rows = [];
    foreach ($allActivities as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectId !== null && $projectId > 0 && $rowProjectId !== $projectId) {
            continue;
        }

        $activityDate = zener_ftth_safe_string($row['activity_date'] ?? '');
        if (!zener_ftth_date_in_range($activityDate, $from, $to)) {
            continue;
        }

        $activityId = zener_ftth_safe_int($row['id'] ?? 0);
        $project = $projects[$rowProjectId] ?? [];
        $crew = $crews[zener_ftth_safe_int($row['crew_id'] ?? 0)] ?? [];
        $materialRows = $materialByActivity[$activityId] ?? [];
        $laborRows = $laborByActivity[$activityId] ?? [];
        $laborTotalPb = 0.0;
        foreach ($laborRows as $laborRow) {
            $laborTotalPb += zener_ftth_safe_float($laborRow['total_pb'] ?? 0);
        }

        $rows[] = array_merge($row, [
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'crew_name' => zener_ftth_safe_string($crew['crew_name'] ?? ($row['crew'] ?? '')),
            'materials' => $materialRows,
            'labor_items' => $laborRows,
            'labor_total_pb' => $laborTotalPb,
            'progress_pct' => zener_ftth_safe_float($progressByActivityId[$activityId] ?? ($row['progress_pct'] ?? 0)),
        ]);
    }

    usort($rows, static function (array $left, array $right): int {
        $dateCompare = strcmp((string) ($right['activity_date'] ?? ''), (string) ($left['activity_date'] ?? ''));
        if ($dateCompare !== 0) {
            return $dateCompare;
        }

        return zener_ftth_safe_int($right['id'] ?? 0) <=> zener_ftth_safe_int($left['id'] ?? 0);
    });

    return $rows;
}

/**
 * @param array<string, mixed> $state
 * @return array<int, array<string, mixed>>
 */
function zener_ftth_material_stock_rows(array $state): array
{
    $materials = zener_ftth_material_lookup($state);
    $receivedByCode = [];
    foreach (zener_ftth_table($state, 'material_receptions') as $row) {
        $code = zener_ftth_code_key((string) ($row['material_code'] ?? ''));
        if ($code === '') {
            continue;
        }

        $receivedByCode[$code] = ($receivedByCode[$code] ?? 0.0) + zener_ftth_safe_float($row['quantity'] ?? 0);
    }

    $usedByCode = [];
    foreach (zener_ftth_table($state, 'daily_activity_materials') as $row) {
        $code = zener_ftth_code_key((string) ($row['material_code'] ?? ''));
        if ($code === '') {
            continue;
        }

        $usedByCode[$code] = ($usedByCode[$code] ?? 0.0) + zener_ftth_safe_float($row['quantity'] ?? 0);
    }

    $allCodes = array_unique(array_merge(
        array_keys($materials),
        array_keys($receivedByCode),
        array_keys($usedByCode)
    ));

    sort($allCodes);
    $rows = [];
    foreach ($allCodes as $code) {
        $material = $materials[$code] ?? [];
        $receivedQty = zener_ftth_safe_float($receivedByCode[$code] ?? 0);
        $usedQty = zener_ftth_safe_float($usedByCode[$code] ?? 0);
        $balance = $receivedQty - $usedQty;
        $critical = zener_ftth_safe_float($material['critical_stock'] ?? 0);

        $alert = 'OK';
        if ($balance < 0) {
            $alert = 'CRITICO';
        } elseif ($critical > 0 && $balance <= $critical) {
            $alert = 'BAJO';
        }

        $rows[] = [
            'material_code' => $code,
            'cod' => $code,
            'uo' => zener_ftth_safe_string($material['description'] ?? ''),
            'um' => zener_ftth_safe_string($material['unit'] ?? ''),
            'received_qty' => $receivedQty,
            'used_qty' => $usedQty,
            'balance' => $balance,
            'critical_stock' => $critical,
            'alert' => $alert,
        ];
    }

    usort($rows, static function (array $left, array $right): int {
        $severity = ['CRITICO' => 0, 'BAJO' => 1, 'OK' => 2];
        $leftSeverity = $severity[(string) ($left['alert'] ?? 'OK')] ?? 9;
        $rightSeverity = $severity[(string) ($right['alert'] ?? 'OK')] ?? 9;
        if ($leftSeverity !== $rightSeverity) {
            return $leftSeverity <=> $rightSeverity;
        }

        return zener_ftth_code_key((string) ($left['material_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['material_code'] ?? ''));
    });

    return $rows;
}

/**
 * @param array<int, array<string, mixed>> $projects
 * @param array<string, mixed> $scope
 */
function zener_ftth_project_matches_scope(array $projects, array $scope): array
{
    $projectId = zener_ftth_safe_int($scope['project_id'] ?? 0);
    $region = zener_ftth_text_key((string) ($scope['region'] ?? ''));
    $commune = zener_ftth_text_key((string) ($scope['commune'] ?? ''));
    $workType = zener_ftth_text_key((string) ($scope['work_type'] ?? ''));

    $filtered = [];
    foreach ($projects as $project) {
        if ($projectId > 0 && zener_ftth_safe_int($project['id'] ?? 0) !== $projectId) {
            continue;
        }

        if ($region !== '' && zener_ftth_text_key((string) ($project['region'] ?? '')) !== $region) {
            continue;
        }

        if ($commune !== '' && zener_ftth_text_key((string) ($project['commune'] ?? '')) !== $commune) {
            continue;
        }

        if ($workType !== '' && zener_ftth_text_key((string) ($project['work_type'] ?? '')) !== $workType) {
            continue;
        }

        $filtered[] = $project;
    }

    if ($filtered !== []) {
        return $filtered;
    }

    if ($projectId > 0) {
        foreach ($projects as $project) {
            if (zener_ftth_safe_int($project['id'] ?? 0) === $projectId) {
                return [$project];
            }
        }
    }

    return $projects;
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $filters
 * @return array<string, mixed>
 */
function zener_ftth_report_daily_progress(array $state, array $filters): array
{
    $projectId = zener_ftth_filter_project_id($filters);
    $from = zener_ftth_filter_from($filters);
    $to = zener_ftth_filter_to($filters);

    $projects = zener_ftth_project_rows($state);
    if ($projectId > 0) {
        $projects = array_values(array_filter(
            $projects,
            static fn(array $row): bool => zener_ftth_safe_int($row['id'] ?? 0) === $projectId
        ));
    }

    if ($projectId > 0 && $projects === []) {
        return [
            'scope' => [
                'project_id' => $projectId,
                'from' => $from !== '' ? $from : null,
                'to' => $to !== '' ? $to : null,
            ],
            'summary' => [
                'projects_count' => 0,
                'planned_total_qty' => 0,
                'actual_total_qty' => 0,
                'variance_qty' => 0,
                'completion_pct' => 0,
            ],
            'by_stage' => [],
            'by_activity' => [],
            'by_day' => [],
        ];
    }

    $projectIds = array_map(static fn(array $row): int => zener_ftth_safe_int($row['id'] ?? 0), $projects);
    $projectIdSet = array_fill_keys($projectIds, true);
    $stageOrderMap = zener_ftth_stage_order_map($state);

    $plannedByStage = [];
    foreach (zener_ftth_table($state, 'project_planned_stages') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectIdSet !== [] && !isset($projectIdSet[$rowProjectId])) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        if ($stageName === '') {
            continue;
        }

        $plannedByStage[$stageName] = ($plannedByStage[$stageName] ?? 0.0) + zener_ftth_safe_float($row['planned_qty'] ?? 0);
    }

    $actualByStage = [];
    $actualByDayStage = [];
    foreach (zener_ftth_table($state, 'daily_activities') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectIdSet !== [] && !isset($projectIdSet[$rowProjectId])) {
            continue;
        }

        $activityDate = zener_ftth_safe_string($row['activity_date'] ?? '');
        if (!zener_ftth_date_in_range($activityDate, $from, $to)) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage'] ?? '');
        if ($stageName === '') {
            continue;
        }

        $qty = zener_ftth_safe_float($row['executed_qty'] ?? 0);
        $actualByStage[$stageName] = ($actualByStage[$stageName] ?? 0.0) + $qty;
        $dayKey = $activityDate . '|' . $stageName;
        $actualByDayStage[$dayKey] = ($actualByDayStage[$dayKey] ?? 0.0) + $qty;
    }

    $stageNames = array_unique(array_merge(array_keys($plannedByStage), array_keys($actualByStage)));
    usort($stageNames, static function (string $left, string $right) use ($stageOrderMap): int {
        $leftOrder = $stageOrderMap[zener_ftth_text_key($left)] ?? 9999;
        $rightOrder = $stageOrderMap[zener_ftth_text_key($right)] ?? 9999;
        if ($leftOrder !== $rightOrder) {
            return $leftOrder <=> $rightOrder;
        }

        return zener_ftth_text_key($left) <=> zener_ftth_text_key($right);
    });

    $byStage = [];
    $plannedTotalQty = 0.0;
    $actualTotalQty = 0.0;
    foreach ($stageNames as $stageName) {
        $plannedQty = zener_ftth_safe_float($plannedByStage[$stageName] ?? 0);
        $actualQty = zener_ftth_safe_float($actualByStage[$stageName] ?? 0);
        $plannedTotalQty += $plannedQty;
        $actualTotalQty += $actualQty;

        $byStage[] = [
            'stage_name' => $stageName,
            'planned_qty' => $plannedQty,
            'actual_qty' => $actualQty,
            'completion_pct' => $plannedQty > 0 ? ($actualQty / $plannedQty) * 100 : 0,
        ];
    }

    ksort($actualByDayStage);
    $cumulativeByStage = [];
    $byDay = [];
    foreach ($actualByDayStage as $key => $dailyQty) {
        [$activityDate, $stageName] = explode('|', $key, 2);
        $cumulativeByStage[$stageName] = ($cumulativeByStage[$stageName] ?? 0.0) + $dailyQty;
        $plannedQty = zener_ftth_safe_float($plannedByStage[$stageName] ?? 0);
        $byDay[] = [
            'activity_date' => $activityDate,
            'stage_name' => $stageName,
            'daily_qty' => $dailyQty,
            'cumulative_qty' => $cumulativeByStage[$stageName],
            'planned_qty' => $plannedQty,
            'daily_completion_pct' => $plannedQty > 0 ? ($dailyQty / $plannedQty) * 100 : 0,
            'cumulative_completion_pct' => $plannedQty > 0 ? ($cumulativeByStage[$stageName] / $plannedQty) * 100 : 0,
        ];
    }

    return [
        'scope' => [
            'project_id' => $projectId > 0 ? $projectId : null,
            'from' => $from !== '' ? $from : null,
            'to' => $to !== '' ? $to : null,
        ],
        'summary' => [
            'projects_count' => count($projects),
            'planned_total_qty' => $plannedTotalQty,
            'actual_total_qty' => $actualTotalQty,
            'variance_qty' => $actualTotalQty - $plannedTotalQty,
            'completion_pct' => $plannedTotalQty > 0 ? ($actualTotalQty / $plannedTotalQty) * 100 : 0,
        ],
        'by_stage' => $byStage,
        'by_activity' => $byStage,
        'by_day' => $byDay,
    ];
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $filters
 * @return array<string, mixed>
 */
function zener_ftth_report_summary(array $state, array $filters): array
{
    $projectId = zener_ftth_filter_project_id($filters);
    $from = zener_ftth_filter_from($filters);
    $to = zener_ftth_filter_to($filters);

    $projects = zener_ftth_project_rows($state);
    if ($projectId > 0) {
        $projects = array_values(array_filter(
            $projects,
            static fn(array $row): bool => zener_ftth_safe_int($row['id'] ?? 0) === $projectId
        ));
    }

    $activities = zener_ftth_activity_rows($state, $projectId > 0 ? $projectId : null, $from, $to);
    $receptions = zener_ftth_material_reception_rows($state, $projectId > 0 ? $projectId : null, $from, $to);
    $dailyProgress = zener_ftth_report_daily_progress($state, $filters);

    $filteredActivityIds = [];
    foreach ($activities as $activity) {
        $filteredActivityIds[zener_ftth_safe_int($activity['id'] ?? 0)] = true;
    }

    $materials = zener_ftth_material_lookup($state);
    $topMaterialsMap = [];
    foreach (zener_ftth_table($state, 'daily_activity_materials') as $row) {
        $activityId = zener_ftth_safe_int($row['activity_id'] ?? 0);
        if (!isset($filteredActivityIds[$activityId])) {
            continue;
        }

        $code = zener_ftth_code_key((string) ($row['material_code'] ?? ''));
        $material = $materials[$code] ?? [];
        $current = $topMaterialsMap[$code] ?? [
            'material_code' => $code,
            'cod' => $code,
            'uo' => zener_ftth_safe_string($material['description'] ?? ''),
            'description' => zener_ftth_safe_string($material['description'] ?? ''),
            'um' => zener_ftth_safe_string($material['unit'] ?? ''),
            'unit' => zener_ftth_safe_string($material['unit'] ?? ''),
            'qty_used' => 0.0,
            'qty_out' => 0.0,
        ];
        $qty = zener_ftth_safe_float($row['quantity'] ?? 0);
        $current['qty_used'] += $qty;
        $current['qty_out'] += $qty;
        $topMaterialsMap[$code] = $current;
    }

    $topMaterials = array_values($topMaterialsMap);
    usort($topMaterials, static function (array $left, array $right): int {
        return zener_ftth_safe_float($right['qty_used'] ?? 0) <=> zener_ftth_safe_float($left['qty_used'] ?? 0);
    });

    $dailyTrendMap = [];
    foreach ($activities as $activity) {
        $activityDate = zener_ftth_safe_string($activity['activity_date'] ?? '');
        if ($activityDate === '') {
            continue;
        }

        $current = $dailyTrendMap[$activityDate] ?? [
            'activity_date' => $activityDate,
            'total_hours' => 0.0,
            'total_activities' => 0,
        ];
        $current['total_hours'] += zener_ftth_safe_float($activity['hours_worked'] ?? 0);
        $current['total_activities']++;
        $dailyTrendMap[$activityDate] = $current;
    }
    ksort($dailyTrendMap);

    $receivedQty = 0.0;
    foreach ($receptions as $reception) {
        $receivedQty += zener_ftth_safe_float($reception['quantity'] ?? 0);
    }

    $usedQty = 0.0;
    $laborTotalPb = 0.0;
    foreach ($activities as $activity) {
        $laborTotalPb += zener_ftth_safe_float($activity['labor_total_pb'] ?? 0);
        foreach (($activity['materials'] ?? []) as $materialRow) {
            if (!is_array($materialRow)) {
                continue;
            }
            $usedQty += zener_ftth_safe_float($materialRow['quantity'] ?? 0);
        }
    }

    $projectIdSet = [];
    $productionReportTotalClp = 0.0;
    foreach ($projects as $project) {
        $projectIdSet[zener_ftth_safe_int($project['id'] ?? 0)] = true;
        $productionReportTotalClp += zener_ftth_safe_float($project['production_report_clp'] ?? 0);
    }

    $relevantMaterialCodes = [];
    foreach ($receptions as $reception) {
        $relevantMaterialCodes[zener_ftth_code_key((string) ($reception['material_code'] ?? ''))] = true;
    }
    foreach ($activities as $activity) {
        foreach (($activity['materials'] ?? []) as $materialRow) {
            if (!is_array($materialRow)) {
                continue;
            }
            $relevantMaterialCodes[zener_ftth_code_key((string) ($materialRow['material_code'] ?? ''))] = true;
        }
    }

    $criticalAlerts = 0;
    foreach (zener_ftth_material_stock_rows($state) as $stockRow) {
        $code = zener_ftth_code_key((string) ($stockRow['material_code'] ?? ''));
        if ($relevantMaterialCodes !== [] && !isset($relevantMaterialCodes[$code])) {
            continue;
        }

        if (zener_ftth_safe_string($stockRow['alert'] ?? 'OK') !== 'OK') {
            $criticalAlerts++;
        }
    }

    return [
        'scope' => [
            'project_id' => $projectId > 0 ? $projectId : null,
            'from' => $from !== '' ? $from : null,
            'to' => $to !== '' ? $to : null,
        ],
        'kpis' => [
            'projects_count' => count($projects),
            'activity_count' => count($activities),
            'total_hours' => array_reduce(
                $activities,
                static fn(float $sum, array $row): float => $sum + zener_ftth_safe_float($row['hours_worked'] ?? 0),
                0.0
            ),
            'avg_progress' => zener_ftth_safe_float($dailyProgress['summary']['completion_pct'] ?? 0),
            'material_received_qty' => $receivedQty,
            'material_in_qty' => $receivedQty,
            'material_used_qty' => $usedQty,
            'material_out_qty' => $usedQty,
            'labor_total_pb' => $laborTotalPb,
            'production_report_total_clp' => $productionReportTotalClp,
            'critical_alerts' => $criticalAlerts,
        ],
        'top_materials' => array_slice($topMaterials, 0, 12),
        'daily_trend' => array_values($dailyTrendMap),
    ];
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $filters
 * @return array<string, mixed>
 */
function zener_ftth_report_stage_progress(array $state, array $filters): array
{
    $projectId = zener_ftth_filter_project_id($filters);
    $supervisorFilter = zener_ftth_text_key(zener_ftth_safe_string($filters['supervisor_zener'] ?? ''));
    $from = zener_ftth_filter_from($filters);
    $to = zener_ftth_filter_to($filters);

    $projects = zener_ftth_project_rows($state);
    if ($projectId > 0) {
        $projects = array_values(array_filter(
            $projects,
            static fn(array $row): bool => zener_ftth_safe_int($row['id'] ?? 0) === $projectId
        ));
    }
    if ($supervisorFilter !== '') {
        $projects = array_values(array_filter(
            $projects,
            static fn(array $row): bool => zener_ftth_text_key((string) ($row['supervisor_zener'] ?? '')) === $supervisorFilter
        ));
    }

    $projectIdSet = [];
    foreach ($projects as $project) {
        $projectRowId = zener_ftth_safe_int($project['id'] ?? 0);
        if ($projectRowId > 0) {
            $projectIdSet[$projectRowId] = true;
        }
    }

    $stageOrderMap = zener_ftth_stage_order_map($state);
    $plannedByProjectStage = [];
    $stageNames = [];
    foreach (zener_ftth_table($state, 'project_planned_stages') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if (!isset($projectIdSet[$rowProjectId])) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        if ($stageName === '') {
            continue;
        }

        $key = $rowProjectId . '|' . $stageName;
        $plannedByProjectStage[$key] = ($plannedByProjectStage[$key] ?? 0.0) + zener_ftth_safe_float($row['planned_qty'] ?? 0);
        $stageNames[$stageName] = true;
    }

    $actualByProjectStage = [];
    foreach (zener_ftth_table($state, 'daily_activities') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if (!isset($projectIdSet[$rowProjectId])) {
            continue;
        }

        $activityDate = zener_ftth_safe_string($row['activity_date'] ?? '');
        if (!zener_ftth_date_in_range($activityDate, $from, $to)) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage'] ?? '');
        if ($stageName === '') {
            continue;
        }

        $key = $rowProjectId . '|' . $stageName;
        $actualByProjectStage[$key] = ($actualByProjectStage[$key] ?? 0.0) + zener_ftth_safe_float($row['executed_qty'] ?? 0);
        $stageNames[$stageName] = true;
    }

    $columns = array_keys($stageNames);
    usort($columns, static function (string $left, string $right) use ($stageOrderMap): int {
        $leftOrder = $stageOrderMap[zener_ftth_text_key($left)] ?? 9999;
        $rightOrder = $stageOrderMap[zener_ftth_text_key($right)] ?? 9999;
        if ($leftOrder !== $rightOrder) {
            return $leftOrder <=> $rightOrder;
        }

        return zener_ftth_text_key($left) <=> zener_ftth_text_key($right);
    });

    $projectRows = [];
    foreach ($projects as $project) {
        $rowProjectId = zener_ftth_safe_int($project['id'] ?? 0);
        $stageValues = [];
        $plannedTotal = 0.0;
        $actualTotal = 0.0;
        foreach ($columns as $stageName) {
            $key = $rowProjectId . '|' . $stageName;
            $plannedQty = zener_ftth_safe_float($plannedByProjectStage[$key] ?? 0);
            $actualQty = zener_ftth_safe_float($actualByProjectStage[$key] ?? 0);
            if ($plannedQty > 0) {
                $stageValues[$stageName] = ($actualQty / $plannedQty) * 100;
            } elseif ($actualQty > 0) {
                $stageValues[$stageName] = 0;
            } else {
                $stageValues[$stageName] = null;
            }

            $plannedTotal += $plannedQty;
            $actualTotal += $actualQty;
        }

        $projectRows[] = [
            'project_id' => $rowProjectId,
            'id' => $rowProjectId,
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'custom_id' => zener_ftth_safe_string($project['custom_id'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'project_label' => zener_ftth_safe_string($project['project_name'] ?? ($project['building'] ?? '')),
            'building' => zener_ftth_safe_string($project['building'] ?? ''),
            'supervisor_zener' => zener_ftth_safe_string($project['supervisor_zener'] ?? ''),
            'region' => zener_ftth_safe_string($project['region'] ?? ''),
            'commune' => zener_ftth_safe_string($project['commune'] ?? ''),
            'stage_values' => $stageValues,
            'completion_pct_total' => $plannedTotal > 0 ? ($actualTotal / $plannedTotal) * 100 : 0,
        ];
    }

    return [
        'scope' => [
            'project_id' => $projectId > 0 ? $projectId : null,
            'supervisor_zener' => $supervisorFilter !== '' ? $supervisorFilter : null,
            'from' => $from !== '' ? $from : null,
            'to' => $to !== '' ? $to : null,
        ],
        'columns' => $columns,
        'project_rows' => $projectRows,
    ];
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $filters
 * @return array<string, mixed>
 */
function zener_ftth_report_pb_calculator(array $state, array $filters): array
{
    $projectId = zener_ftth_filter_project_id($filters);
    $projects = zener_ftth_project_rows($state);
    if ($projectId > 0) {
        $projects = array_values(array_filter(
            $projects,
            static fn(array $row): bool => zener_ftth_safe_int($row['id'] ?? 0) === $projectId
        ));
    }

    $moLookup = zener_ftth_mo_lookup($state);
    $specialtyMeta = [];
    $projectTotals = [];
    $projectIndexMap = [];
    $projectAddressSets = [];
    $summaryRowsCount = 0;
    $summaryMoQty = 0.0;
    $summaryPb = 0.0;
    $summaryMissing = 0;
    $summaryLocations = 0;
    $summaryPbBySpecialty = [];

    foreach ($projects as $project) {
        $pid = zener_ftth_safe_int($project['id'] ?? 0);
        $projectIndexMap[$pid] = count($projectTotals);
        $projectAddressSets[$pid] = [];
        $projectTotals[] = [
            'project_id' => $pid,
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'custom_id' => zener_ftth_safe_string($project['custom_id'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'planned_stages_count' => 0,
            'mo_qty_total' => 0.0,
            'pb_total' => 0.0,
            'pb_by_specialty' => [],
            'missing_stage_mappings' => 1,
        ];
    }

    foreach (zener_ftth_table($state, 'project_final_work_mo') as $row) {
        $pid = zener_ftth_safe_int($row['project_id'] ?? 0);
        if (!array_key_exists($pid, $projectIndexMap)) {
            continue;
        }

        $rowIndex = $projectIndexMap[$pid];
        $moCode = zener_ftth_code_key((string) ($row['mo_code'] ?? ''));
        $mo = $moLookup[$moCode] ?? [];
        $qty = zener_ftth_safe_float($row['quantity'] ?? 0);
        $pb = $qty * zener_ftth_safe_float($mo['pb'] ?? 0);
        $specialty = zener_ftth_safe_string($mo['esp'] ?? '');
        $espec = zener_ftth_safe_string($mo['espec'] ?? '');
        $addressId = zener_ftth_safe_int($row['project_address_id'] ?? 0);

        if ($specialty !== '' && !isset($specialtyMeta[$specialty])) {
            $specialtyMeta[$specialty] = ['name' => $specialty, 'espec' => $espec];
        }

        $projectTotals[$rowIndex]['mo_qty_total'] = zener_ftth_safe_float($projectTotals[$rowIndex]['mo_qty_total'] ?? 0) + $qty;
        $projectTotals[$rowIndex]['pb_total'] = zener_ftth_safe_float($projectTotals[$rowIndex]['pb_total'] ?? 0) + $pb;
        if ($specialty !== '') {
            $projectPbBySpecialty = is_array($projectTotals[$rowIndex]['pb_by_specialty'] ?? null)
                ? $projectTotals[$rowIndex]['pb_by_specialty']
                : [];
            $projectPbBySpecialty[$specialty] = zener_ftth_safe_float($projectPbBySpecialty[$specialty] ?? 0) + $pb;
            $projectTotals[$rowIndex]['pb_by_specialty'] = $projectPbBySpecialty;
            $summaryPbBySpecialty[$specialty] = zener_ftth_safe_float($summaryPbBySpecialty[$specialty] ?? 0) + $pb;
        }

        if ($addressId > 0) {
            $projectAddressSets[$pid][$addressId] = true;
        }

        $projectTotals[$rowIndex]['missing_stage_mappings'] = 0;
        $summaryRowsCount++;
        $summaryMoQty += $qty;
        $summaryPb += $pb;
    }

    foreach ($projectTotals as $index => $projectRow) {
        $pid = zener_ftth_safe_int($projectRow['project_id'] ?? 0);
        $locationsCount = isset($projectAddressSets[$pid]) && is_array($projectAddressSets[$pid]) ? count($projectAddressSets[$pid]) : 0;
        $projectTotals[$index]['planned_stages_count'] = $locationsCount;
        $summaryLocations += $locationsCount;
        if (zener_ftth_safe_int($projectRow['missing_stage_mappings'] ?? 0) > 0) {
            $summaryMissing++;
        }
    }

    $specialtyColumns = array_values($specialtyMeta);
    usort($specialtyColumns, static function (array $left, array $right): int {
        return zener_ftth_text_key((string) ($left['name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['name'] ?? ''));
    });

    return [
        'summary' => [
            'projects_count' => count($projects),
            'rows_count' => $summaryRowsCount,
            'mo_qty_total' => $summaryMoQty,
            'pb_total' => $summaryPb,
            'locations_count' => $summaryLocations,
            'missing_stage_mappings' => $summaryMissing,
            'pb_by_specialty' => $summaryPbBySpecialty,
        ],
        'specialty_columns' => $specialtyColumns,
        'project_totals' => $projectTotals,
    ];
}

/**
 * Hoja de estimado PB por proyecto usando histórico cargado de MO.
 *
 * Lógica:
 * - Factor por etapa = SUM(PB real cargado) / SUM(Cantidad planificada) en proyectos con histórico.
 * - Estimado proyecto = SUM(Cantidad planificada etapa * factor etapa).
 * - Si la etapa no tiene histórico, usa factor global (si existe).
 *
 * @param array<string, mixed> $state
 * @param array<string, mixed> $filters
 * @return array<string, mixed>
 */
function zener_ftth_report_pb_historical_estimate(array $state, array $filters): array
{
    $projectId = zener_ftth_filter_project_id($filters);
    $projects = zener_ftth_project_rows($state);
    if ($projectId > 0) {
        $projects = array_values(array_filter(
            $projects,
            static fn(array $row): bool => zener_ftth_safe_int($row['id'] ?? 0) === $projectId
        ));
    }

    if ($projects === []) {
        return [
            'summary' => [
                'projects_count' => 0,
                'historical_projects_count' => 0,
                'planned_stages_count' => 0,
                'planned_qty_total' => 0.0,
                'estimated_pb_total' => 0.0,
                'actual_pb_loaded_total' => 0.0,
                'coverage_qty_pct' => 0.0,
                'global_factor_pb_per_unit' => 0.0,
            ],
            'stage_factors' => [],
            'project_totals' => [],
        ];
    }

    $projectIds = [];
    foreach ($projects as $project) {
        $pid = zener_ftth_safe_int($project['id'] ?? 0);
        if ($pid > 0) {
            $projectIds[$pid] = true;
        }
    }

    $stageOrderMap = zener_ftth_stage_order_map($state);
    $plannedByProjectStage = [];
    foreach (zener_ftth_table($state, 'project_planned_stages') as $row) {
        $pid = zener_ftth_safe_int($row['project_id'] ?? 0);
        if (!array_key_exists($pid, $projectIds)) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '') {
            continue;
        }

        $plannedQty = max(0.0, zener_ftth_safe_float($row['planned_qty'] ?? 0));
        if ($plannedQty <= 0.000001) {
            continue;
        }

        if (!isset($plannedByProjectStage[$pid])) {
            $plannedByProjectStage[$pid] = [];
        }
        if (!isset($plannedByProjectStage[$pid][$stageKey])) {
            $plannedByProjectStage[$pid][$stageKey] = [
                'stage_name' => $stageName,
                'sort_order' => zener_ftth_safe_int($stageOrderMap[$stageKey] ?? ($row['sort_order'] ?? 9999)),
                'planned_qty' => 0.0,
            ];
        }
        $plannedByProjectStage[$pid][$stageKey]['planned_qty'] = zener_ftth_safe_float($plannedByProjectStage[$pid][$stageKey]['planned_qty'] ?? 0)
            + $plannedQty;
    }

    $addressStageById = [];
    foreach (zener_ftth_table($state, 'project_addresses') as $addressRow) {
        $addressId = zener_ftth_safe_int($addressRow['id'] ?? 0);
        if ($addressId <= 0) {
            continue;
        }
        $pid = zener_ftth_safe_int($addressRow['project_id'] ?? 0);
        if (!array_key_exists($pid, $projectIds)) {
            continue;
        }

        $stageName = zener_ftth_safe_string($addressRow['activity_name'] ?? $addressRow['stage_name'] ?? '');
        $stageKey = zener_ftth_text_key($stageName);
        if ($stageKey === '') {
            continue;
        }

        $addressStageById[$addressId] = [
            'project_id' => $pid,
            'stage_key' => $stageKey,
            'stage_name' => $stageName,
            'sort_order' => zener_ftth_safe_int($stageOrderMap[$stageKey] ?? ($addressRow['sort_order'] ?? 9999)),
        ];
    }

    $moLookup = zener_ftth_mo_lookup($state);
    $actualPbByProjectStage = [];
    foreach (zener_ftth_table($state, 'project_final_work_mo') as $row) {
        $pid = zener_ftth_safe_int($row['project_id'] ?? 0);
        if (!array_key_exists($pid, $projectIds)) {
            continue;
        }

        $addressId = zener_ftth_safe_int($row['project_address_id'] ?? 0);
        $addressMeta = $addressStageById[$addressId] ?? null;
        if (!is_array($addressMeta)) {
            continue;
        }
        $addressProjectId = zener_ftth_safe_int($addressMeta['project_id'] ?? 0);
        if ($addressProjectId > 0 && $addressProjectId !== $pid) {
            continue;
        }

        $stageKey = zener_ftth_safe_string($addressMeta['stage_key'] ?? '');
        if ($stageKey === '') {
            continue;
        }

        $moCode = zener_ftth_code_key((string) ($row['mo_code'] ?? ''));
        $mo = $moLookup[$moCode] ?? [];
        $pbUnit = zener_ftth_safe_float($mo['pb'] ?? 0);
        $qty = zener_ftth_safe_float($row['quantity'] ?? 0);
        $totalPb = $pbUnit * $qty;
        if ($totalPb <= 0.000001) {
            continue;
        }

        if (!isset($actualPbByProjectStage[$pid])) {
            $actualPbByProjectStage[$pid] = [];
        }
        if (!isset($actualPbByProjectStage[$pid][$stageKey])) {
            $actualPbByProjectStage[$pid][$stageKey] = [
                'stage_name' => zener_ftth_safe_string($addressMeta['stage_name'] ?? ''),
                'sort_order' => zener_ftth_safe_int($addressMeta['sort_order'] ?? 9999),
                'actual_pb' => 0.0,
            ];
        }
        $actualPbByProjectStage[$pid][$stageKey]['actual_pb'] = zener_ftth_safe_float($actualPbByProjectStage[$pid][$stageKey]['actual_pb'] ?? 0)
            + $totalPb;
    }

    $stageHistory = [];
    foreach ($plannedByProjectStage as $pid => $plannedStageRows) {
        foreach ($plannedStageRows as $stageKey => $plannedStageRow) {
            $plannedQty = zener_ftth_safe_float($plannedStageRow['planned_qty'] ?? 0);
            if ($plannedQty <= 0.000001) {
                continue;
            }

            $actualPb = zener_ftth_safe_float($actualPbByProjectStage[$pid][$stageKey]['actual_pb'] ?? 0);
            if ($actualPb <= 0.000001) {
                continue;
            }

            if (!isset($stageHistory[$stageKey])) {
                $stageHistory[$stageKey] = [
                    'stage_name' => zener_ftth_safe_string($plannedStageRow['stage_name'] ?? ''),
                    'sort_order' => zener_ftth_safe_int($plannedStageRow['sort_order'] ?? 9999),
                    'planned_qty_sum' => 0.0,
                    'actual_pb_sum' => 0.0,
                    'sample_projects' => [],
                ];
            }
            $stageHistory[$stageKey]['planned_qty_sum'] = zener_ftth_safe_float($stageHistory[$stageKey]['planned_qty_sum'] ?? 0)
                + $plannedQty;
            $stageHistory[$stageKey]['actual_pb_sum'] = zener_ftth_safe_float($stageHistory[$stageKey]['actual_pb_sum'] ?? 0)
                + $actualPb;
            $stageHistory[$stageKey]['sample_projects'][(string) $pid] = true;
        }
    }

    $stageFactors = [];
    $stageFactorMap = [];
    $globalPlannedQty = 0.0;
    $globalActualPb = 0.0;
    $historicalProjectsSet = [];
    foreach ($stageHistory as $stageKey => $historyRow) {
        $plannedQtySum = zener_ftth_safe_float($historyRow['planned_qty_sum'] ?? 0);
        $actualPbSum = zener_ftth_safe_float($historyRow['actual_pb_sum'] ?? 0);
        if ($plannedQtySum <= 0.000001) {
            continue;
        }
        $factor = $actualPbSum / $plannedQtySum;
        $stageFactorMap[$stageKey] = $factor;
        $globalPlannedQty += $plannedQtySum;
        $globalActualPb += $actualPbSum;

        $sampleProjects = is_array($historyRow['sample_projects'] ?? null) ? $historyRow['sample_projects'] : [];
        foreach ($sampleProjects as $samplePid => $_unused) {
            $historicalProjectsSet[$samplePid] = true;
        }

        $stageFactors[] = [
            'stage_name' => zener_ftth_safe_string($historyRow['stage_name'] ?? ''),
            'sort_order' => zener_ftth_safe_int($historyRow['sort_order'] ?? 9999),
            'sample_projects' => count($sampleProjects),
            'planned_qty_sum' => $plannedQtySum,
            'actual_pb_sum' => $actualPbSum,
            'factor_pb_per_unit' => $factor,
        ];
    }
    usort($stageFactors, static function (array $left, array $right): int {
        $orderCompare = zener_ftth_safe_int($left['sort_order'] ?? 9999) <=> zener_ftth_safe_int($right['sort_order'] ?? 9999);
        if ($orderCompare !== 0) {
            return $orderCompare;
        }
        return zener_ftth_text_key((string) ($left['stage_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['stage_name'] ?? ''));
    });

    $globalFactor = $globalPlannedQty > 0.000001 ? ($globalActualPb / $globalPlannedQty) : 0.0;

    $projectTotals = [];
    $summaryPlannedStagesCount = 0;
    $summaryPlannedQtyTotal = 0.0;
    $summaryEstimatedPbTotal = 0.0;
    $summaryActualPbTotal = 0.0;
    $summaryCoveredQtyTotal = 0.0;
    foreach ($projects as $project) {
        $pid = zener_ftth_safe_int($project['id'] ?? 0);
        $plannedStageRows = $plannedByProjectStage[$pid] ?? [];
        $actualStageRows = $actualPbByProjectStage[$pid] ?? [];

        $plannedStagesCount = 0;
        $plannedQtyTotal = 0.0;
        $estimatedPb = 0.0;
        $actualPbLoaded = 0.0;
        $coveredQty = 0.0;
        $stagesWithSpecificHistory = 0;
        $stagesWithGlobalFallback = 0;
        $stagesWithoutFactor = 0;

        foreach ($actualStageRows as $actualStageRow) {
            $actualPbLoaded += zener_ftth_safe_float($actualStageRow['actual_pb'] ?? 0);
        }

        foreach ($plannedStageRows as $stageKey => $plannedStageRow) {
            $qty = zener_ftth_safe_float($plannedStageRow['planned_qty'] ?? 0);
            if ($qty <= 0.000001) {
                continue;
            }
            $plannedStagesCount++;
            $plannedQtyTotal += $qty;

            if (array_key_exists($stageKey, $stageFactorMap)) {
                $factor = zener_ftth_safe_float($stageFactorMap[$stageKey] ?? 0);
                $stagesWithSpecificHistory++;
            } elseif ($globalFactor > 0.000001) {
                $factor = $globalFactor;
                $stagesWithGlobalFallback++;
            } else {
                $factor = 0.0;
                $stagesWithoutFactor++;
            }

            if ($factor > 0.000001) {
                $estimatedPb += $qty * $factor;
                $coveredQty += $qty;
            }
        }

        $coverageStagePct = $plannedStagesCount > 0
            ? (($stagesWithSpecificHistory + $stagesWithGlobalFallback) / $plannedStagesCount) * 100
            : 0.0;
        $coverageQtyPct = $plannedQtyTotal > 0.000001
            ? ($coveredQty / $plannedQtyTotal) * 100
            : 0.0;
        $deltaVsActual = $actualPbLoaded - $estimatedPb;

        $projectTotals[] = [
            'project_id' => $pid,
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'custom_id' => zener_ftth_safe_string($project['custom_id'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'planned_stages_count' => $plannedStagesCount,
            'planned_qty_total' => $plannedQtyTotal,
            'estimated_pb_historical' => $estimatedPb,
            'actual_pb_loaded' => $actualPbLoaded,
            'delta_vs_actual_pb' => $deltaVsActual,
            'coverage_stage_pct' => $coverageStagePct,
            'coverage_qty_pct' => $coverageQtyPct,
            'stages_with_specific_history' => $stagesWithSpecificHistory,
            'stages_with_global_fallback' => $stagesWithGlobalFallback,
            'stages_without_factor' => $stagesWithoutFactor,
        ];

        $summaryPlannedStagesCount += $plannedStagesCount;
        $summaryPlannedQtyTotal += $plannedQtyTotal;
        $summaryEstimatedPbTotal += $estimatedPb;
        $summaryActualPbTotal += $actualPbLoaded;
        $summaryCoveredQtyTotal += $coveredQty;
    }

    usort($projectTotals, static function (array $left, array $right): int {
        $customCompare = zener_ftth_text_key((string) ($left['custom_id'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['custom_id'] ?? ''));
        if ($customCompare !== 0) {
            return $customCompare;
        }
        $codeCompare = zener_ftth_code_key((string) ($left['project_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['project_code'] ?? ''));
        if ($codeCompare !== 0) {
            return $codeCompare;
        }
        return zener_ftth_safe_int($left['project_id'] ?? 0) <=> zener_ftth_safe_int($right['project_id'] ?? 0);
    });

    $summaryCoverageQtyPct = $summaryPlannedQtyTotal > 0.000001
        ? ($summaryCoveredQtyTotal / $summaryPlannedQtyTotal) * 100
        : 0.0;

    return [
        'summary' => [
            'projects_count' => count($projects),
            'historical_projects_count' => count($historicalProjectsSet),
            'planned_stages_count' => $summaryPlannedStagesCount,
            'planned_qty_total' => $summaryPlannedQtyTotal,
            'estimated_pb_total' => $summaryEstimatedPbTotal,
            'actual_pb_loaded_total' => $summaryActualPbTotal,
            'coverage_qty_pct' => $summaryCoverageQtyPct,
            'global_factor_pb_per_unit' => $globalFactor,
        ],
        'stage_factors' => $stageFactors,
        'project_totals' => $projectTotals,
    ];
}

/**
 * @param array<string, mixed> $project
 * @param array<string, mixed> $mo
 */
function zener_ftth_project_tariff_for_mo(array $project, array $mo): float
{
    $espec = zener_ftth_safe_string($mo['espec'] ?? '');
    return match ($espec) {
        'D-N' => zener_ftth_safe_float($project['pb_dn_tariff_clp'] ?? 0),
        'D-C' => zener_ftth_safe_float($project['pb_dc_tariff_clp'] ?? 0),
        'F-F' => zener_ftth_safe_float($project['pb_ff_tariff_clp'] ?? 0),
        'D-L' => zener_ftth_safe_float($project['pb_dl_tariff_clp'] ?? 0),
        default => zener_ftth_safe_float($project['pb_tariff_clp'] ?? 0),
    };
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $filters
 * @return array<string, mixed>
 */
function zener_ftth_report_final_work(array $state, array $filters): array
{
    $projectId = zener_ftth_filter_project_id($filters);

    $projects = [];
    foreach (zener_ftth_project_rows($state) as $project) {
        $projects[zener_ftth_safe_int($project['id'] ?? 0)] = $project;
    }

    $moLookup = zener_ftth_mo_lookup($state);
    $addresses = [];
    foreach (zener_ftth_table($state, 'project_addresses') as $row) {
        $normalizedAddress = zener_ftth_normalize_project_address_row($row);
        $addresses[zener_ftth_safe_int($row['id'] ?? 0)] = $normalizedAddress;
    }

    $rows = [];
    $projectTotalsMap = [];
    foreach (zener_ftth_table($state, 'project_final_work_mo') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectId > 0 && $rowProjectId !== $projectId) {
            continue;
        }

        $project = $projects[$rowProjectId] ?? null;
        if ($project === null) {
            continue;
        }

        $address = $addresses[zener_ftth_safe_int($row['project_address_id'] ?? 0)] ?? [];
        $mo = $moLookup[zener_ftth_code_key((string) ($row['mo_code'] ?? ''))] ?? [];
        $qty = zener_ftth_safe_float($row['quantity'] ?? 0);
        $pb = zener_ftth_safe_float($mo['pb'] ?? 0);
        $totalPb = $pb * $qty;
        $tariff = zener_ftth_project_tariff_for_mo($project, $mo);
        $totalClp = $totalPb * $tariff;
        $activityName = zener_ftth_safe_string($address['activity_name'] ?? '');
        $locationName = zener_ftth_safe_string($address['location_name'] ?? $address['address'] ?? '');
        $directionName = zener_ftth_safe_string($address['direction'] ?? '');
        if ($locationName === '') {
            $locationName = 'SIN UBICACION';
        }
        $locationWithDirection = $directionName !== ''
            ? ($locationName . ' · ' . $directionName)
            : $locationName;
        $addressLabel = $activityName !== ''
            ? ($activityName . ' · ' . $locationWithDirection)
            : $locationWithDirection;

        $rows[] = [
            'id' => zener_ftth_safe_int($row['id'] ?? 0),
            'project_id' => $rowProjectId,
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'custom_id' => zener_ftth_safe_string($project['custom_id'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'building' => zener_ftth_safe_string($project['building'] ?? ''),
            'region' => zener_ftth_safe_string($project['region'] ?? ''),
            'commune' => zener_ftth_safe_string($project['commune'] ?? ''),
            'status' => zener_ftth_safe_string($project['status'] ?? ''),
            'address_id' => zener_ftth_safe_int($row['project_address_id'] ?? 0),
            'activity_name' => $activityName,
            'location_name' => $locationName,
            'direction' => $directionName,
            // Compatibilidad con vistas existentes.
            'address' => $locationName,
            'address_label' => $addressLabel,
            'mo_code' => zener_ftth_safe_string($row['mo_code'] ?? ''),
            'mo_description' => zener_ftth_safe_string($mo['description'] ?? ''),
            'mo_um' => zener_ftth_safe_string($mo['um'] ?? ''),
            'mo_esp' => zener_ftth_safe_string($mo['esp'] ?? ''),
            'mo_espec' => zener_ftth_safe_string($mo['espec'] ?? ''),
            'mo_espec_code' => zener_ftth_safe_string($mo['espec'] ?? ''),
            'mo_pb' => $pb,
            'mo_qty' => $qty,
            'quantity' => $qty,
            'total_pb' => $totalPb,
            'tariff_clp' => $tariff,
            'total_clp_reference' => $totalClp,
            'notes' => zener_ftth_safe_string($row['notes'] ?? ''),
        ];

        $totalKey = $rowProjectId . '|' . zener_ftth_safe_int($row['project_address_id'] ?? 0);
        $current = $projectTotalsMap[$totalKey] ?? [
            'project_id' => $rowProjectId,
            'project_code' => zener_ftth_safe_string($project['project_code'] ?? ''),
            'custom_id' => zener_ftth_safe_string($project['custom_id'] ?? ''),
            'project_name' => zener_ftth_safe_string($project['project_name'] ?? ''),
            'building' => zener_ftth_safe_string($project['building'] ?? ''),
            'region' => zener_ftth_safe_string($project['region'] ?? ''),
            'commune' => zener_ftth_safe_string($project['commune'] ?? ''),
            'status' => zener_ftth_safe_string($project['status'] ?? ''),
            'address_id' => zener_ftth_safe_int($row['project_address_id'] ?? 0),
            'activity_name' => $activityName,
            'location_name' => $locationName,
            'direction' => $directionName,
            // Compatibilidad con vistas existentes.
            'address' => $locationName,
            'address_label' => $addressLabel,
            'pb_tariff_clp' => zener_ftth_safe_float($project['pb_tariff_clp'] ?? 0),
            'pb_dn_tariff_clp' => zener_ftth_safe_float($project['pb_dn_tariff_clp'] ?? 0),
            'pb_dc_tariff_clp' => zener_ftth_safe_float($project['pb_dc_tariff_clp'] ?? 0),
            'pb_ff_tariff_clp' => zener_ftth_safe_float($project['pb_ff_tariff_clp'] ?? 0),
            'pb_dl_tariff_clp' => zener_ftth_safe_float($project['pb_dl_tariff_clp'] ?? 0),
            'mo_rows_count' => 0,
            'mo_qty_total' => 0.0,
            'pb_total' => 0.0,
            'total_clp_reference' => 0.0,
        ];
        $current['mo_rows_count']++;
        $current['mo_qty_total'] += $qty;
        $current['pb_total'] += $totalPb;
        $current['total_clp_reference'] += $totalClp;
        $projectTotalsMap[$totalKey] = $current;
    }

    $projectTotals = array_values($projectTotalsMap);
    usort($projectTotals, static function (array $left, array $right): int {
        $activityCompare = zener_ftth_text_key((string) ($left['activity_name'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['activity_name'] ?? ''));
        if ($activityCompare !== 0) {
            return $activityCompare;
        }

        $locationCompare = zener_ftth_text_key((string) ($left['location_name'] ?? $left['address'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['location_name'] ?? $right['address'] ?? ''));
        if ($locationCompare !== 0) {
            return $locationCompare;
        }

        $directionCompare = zener_ftth_text_key((string) ($left['direction'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['direction'] ?? ''));
        if ($directionCompare !== 0) {
            return $directionCompare;
        }

        $addressCompare = zener_ftth_text_key((string) ($left['address_label'] ?? ''))
            <=> zener_ftth_text_key((string) ($right['address_label'] ?? ''));
        if ($addressCompare !== 0) {
            return $addressCompare;
        }

        return zener_ftth_code_key((string) ($left['project_code'] ?? ''))
            <=> zener_ftth_code_key((string) ($right['project_code'] ?? ''));
    });

    $summaryPb = 0.0;
    $summaryClp = 0.0;
    foreach ($projectTotals as $row) {
        $summaryPb += zener_ftth_safe_float($row['pb_total'] ?? 0);
        $summaryClp += zener_ftth_safe_float($row['total_clp_reference'] ?? 0);
    }

    return [
        'scope' => [
            'project_id' => $projectId > 0 ? $projectId : null,
        ],
        'summary' => [
            'projects_count' => count(array_unique(array_map(
                static fn(array $row): int => zener_ftth_safe_int($row['project_id'] ?? 0),
                $projectTotals
            ))),
            'rows_count' => count($rows),
            'pb_total' => $summaryPb,
            'total_clp_reference' => $summaryClp,
        ],
        'project' => $projectId > 0 ? ($projects[$projectId] ?? null) : null,
        'rows' => $rows,
        'project_totals' => $projectTotals,
    ];
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $scope
 * @return array<string, mixed>
 */
function zener_ftth_predictions_most_used(array $state, array $scope): array
{
    $projects = zener_ftth_project_matches_scope(zener_ftth_project_rows($state), $scope);
    $projectIds = array_map(static fn(array $row): int => zener_ftth_safe_int($row['id'] ?? 0), $projects);
    $projectIdSet = array_fill_keys($projectIds, true);
    $limit = max(1, min(25, zener_ftth_safe_int($scope['limit'] ?? 8)));
    $stage = zener_ftth_safe_string($scope['stage'] ?? '');
    $stageKey = zener_ftth_text_key($stage);

    $stageMap = [];
    foreach (zener_ftth_table($state, 'project_planned_stages') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($projectIdSet !== [] && !isset($projectIdSet[$rowProjectId])) {
            continue;
        }

        $stageName = zener_ftth_safe_string($row['stage_name'] ?? '');
        if ($stageName === '') {
            continue;
        }

        $current = $stageMap[$stageName] ?? ['stage_name' => $stageName, 'count' => 0, 'qty_total' => 0.0];
        $current['count']++;
        $current['qty_total'] += zener_ftth_safe_float($row['planned_qty'] ?? 0);
        $stageMap[$stageName] = $current;
    }

    $stageItems = array_values(array_map(static function (array $row): array {
        return [
            'stage_name' => $row['stage_name'],
            'suggested_qty' => $row['count'] > 0 ? $row['qty_total'] / $row['count'] : 0,
            'samples' => zener_ftth_safe_int($row['count'] ?? 0),
        ];
    }, $stageMap));

    usort($stageItems, static function (array $left, array $right): int {
        $sampleCompare = zener_ftth_safe_int($right['samples'] ?? 0) <=> zener_ftth_safe_int($left['samples'] ?? 0);
        if ($sampleCompare !== 0) {
            return $sampleCompare;
        }

        return zener_ftth_safe_float($right['suggested_qty'] ?? 0) <=> zener_ftth_safe_float($left['suggested_qty'] ?? 0);
    });

    $materialsMap = [];

    if ($stageKey !== '') {
        foreach (zener_ftth_table($state, 'stage_material_defaults') as $row) {
            if (zener_ftth_text_key((string) ($row['stage_name'] ?? '')) !== $stageKey) {
                continue;
            }

            $code = zener_ftth_code_key((string) ($row['material_code'] ?? ''));
            $current = $materialsMap[$code] ?? ['material_code' => $code, 'count' => 0, 'qty_total' => 0.0];
            $current['count']++;
            $current['qty_total'] += zener_ftth_safe_float($row['default_qty'] ?? 0);
            $materialsMap[$code] = $current;
        }
    } else {
        foreach (zener_ftth_table($state, 'material_receptions') as $row) {
            $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
            if ($projectIdSet !== [] && !isset($projectIdSet[$rowProjectId])) {
                continue;
            }

            $code = zener_ftth_code_key((string) ($row['material_code'] ?? ''));
            $current = $materialsMap[$code] ?? ['material_code' => $code, 'count' => 0, 'qty_total' => 0.0];
            $current['count']++;
            $current['qty_total'] += zener_ftth_safe_float($row['quantity'] ?? 0);
            $materialsMap[$code] = $current;
        }
    }

    $materialItems = array_values(array_map(static function (array $row): array {
        return [
            'material_code' => $row['material_code'],
            'suggested_qty' => $row['count'] > 0 ? $row['qty_total'] / $row['count'] : 0,
            'samples' => zener_ftth_safe_int($row['count'] ?? 0),
        ];
    }, $materialsMap));
    usort($materialItems, static function (array $left, array $right): int {
        $sampleCompare = zener_ftth_safe_int($right['samples'] ?? 0) <=> zener_ftth_safe_int($left['samples'] ?? 0);
        if ($sampleCompare !== 0) {
            return $sampleCompare;
        }

        return zener_ftth_safe_float($right['suggested_qty'] ?? 0) <=> zener_ftth_safe_float($left['suggested_qty'] ?? 0);
    });

    return [
        'scope' => [
            'project_id' => zener_ftth_safe_int($scope['project_id'] ?? 0),
            'region' => zener_ftth_safe_string($scope['region'] ?? ''),
            'commune' => zener_ftth_safe_string($scope['commune'] ?? ''),
            'work_type' => zener_ftth_safe_string($scope['work_type'] ?? ''),
            'stage' => $stage,
        ],
        'stages' => array_slice($stageItems, 0, $limit),
        'materials' => array_slice($materialItems, 0, $limit),
    ];
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $scope
 * @return array<string, mixed>
 */
function zener_ftth_predictions_final_work_mo(array $state, array $scope): array
{
    $historyScope = zener_ftth_lower(zener_ftth_safe_string($scope['history_scope'] ?? 'global'));
    $useProjectScope = in_array($historyScope, ['project', 'current_project'], true);
    $projectId = $useProjectScope ? zener_ftth_safe_int($scope['project_id'] ?? 0) : 0;
    $addressId = $useProjectScope ? zener_ftth_safe_int($scope['address_id'] ?? 0) : 0;
    $limit = max(1, min(25, zener_ftth_safe_int($scope['limit'] ?? 8)));
    $addresses = zener_ftth_table($state, 'project_addresses');

    $activityName = zener_ftth_safe_string($scope['activity_name'] ?? $scope['stage_name'] ?? '');
    $locationName = $useProjectScope
        ? zener_ftth_safe_string($scope['location_name'] ?? $scope['location'] ?? '')
        : '';

    $matchingAddressIds = [];
    $activityKey = zener_ftth_text_key($activityName);
    $locationKey = zener_ftth_text_key($locationName);

    foreach ($addresses as $addressRowRaw) {
        $addressRow = zener_ftth_normalize_project_address_row($addressRowRaw);
        $rowProjectId = zener_ftth_safe_int($addressRow['project_id'] ?? 0);
        $rowAddressId = zener_ftth_safe_int($addressRow['id'] ?? 0);
        if ($rowAddressId <= 0) {
            continue;
        }
        if ($useProjectScope && $projectId > 0 && $rowProjectId !== $projectId) {
            continue;
        }
        if ($useProjectScope && $addressId > 0 && $rowAddressId !== $addressId) {
            continue;
        }
        if (
            $activityKey !== ''
            && zener_ftth_text_key((string) ($addressRow['activity_name'] ?? '')) !== $activityKey
        ) {
            continue;
        }
        if (
            $useProjectScope
            && $locationKey !== ''
            && zener_ftth_text_key((string) ($addressRow['location_name'] ?? $addressRow['address'] ?? '')) !== $locationKey
        ) {
            continue;
        }
        $matchingAddressIds[$rowAddressId] = true;
        if ($activityName === '') {
            $activityName = zener_ftth_safe_string($addressRow['activity_name'] ?? '');
        }
        if ($locationName === '') {
            $locationName = zener_ftth_safe_string($addressRow['location_name'] ?? $addressRow['address'] ?? '');
        }
    }

    $hasAddressFilter = $activityKey !== '' || ($useProjectScope && ($addressId > 0 || $locationKey !== ''));
    if ($hasAddressFilter && $matchingAddressIds === []) {
        return [
            'scope' => [
                'history_scope' => $useProjectScope ? 'project' : 'global',
                'project_id' => $projectId,
                'address_id' => $addressId,
                'activity_name' => $activityName,
                'location_name' => $locationName,
            ],
            'project_mo' => [],
        ];
    }

    $rows = [];
    foreach (zener_ftth_table($state, 'project_final_work_mo') as $row) {
        $rowProjectId = zener_ftth_safe_int($row['project_id'] ?? 0);
        if ($useProjectScope && $projectId > 0 && $rowProjectId !== $projectId) {
            continue;
        }
        $rowAddressId = zener_ftth_safe_int($row['project_address_id'] ?? 0);
        if ($matchingAddressIds !== [] && !isset($matchingAddressIds[$rowAddressId])) {
            continue;
        }
        $rows[] = $row;
    }

    $aggregated = [];
    $nowTs = time();
    foreach ($rows as $row) {
        $code = zener_ftth_code_key((string) ($row['mo_code'] ?? ''));
        if ($code === '') {
            continue;
        }

        $qty = zener_ftth_safe_float($row['quantity'] ?? 0);
        $eventTs = max(
            zener_ftth_unix_time($row['updated_at'] ?? ''),
            zener_ftth_unix_time($row['created_at'] ?? '')
        );
        $weight = zener_ftth_recency_weight($eventTs, $nowTs);

        $current = $aggregated[$code] ?? [
            'mo_code' => $code,
            'count' => 0,
            'qty_total' => 0.0,
            'weighted_qty_total' => 0.0,
            'weight_total' => 0.0,
            'last_ts' => 0,
        ];
        $current['count']++;
        $current['qty_total'] += $qty;
        $current['weighted_qty_total'] += ($qty * $weight);
        $current['weight_total'] += $weight;
        if ($eventTs > zener_ftth_safe_int($current['last_ts'] ?? 0)) {
            $current['last_ts'] = $eventTs;
        }
        $aggregated[$code] = $current;
    }

    $items = array_values(array_map(static function (array $row): array {
        $samples = max(1, zener_ftth_safe_int($row['count'] ?? 0));
        $weightTotal = zener_ftth_safe_float($row['weight_total'] ?? 0);
        $avgWeight = $weightTotal > 0 ? ($weightTotal / $samples) : 1.0;
        $weightedQty = zener_ftth_safe_float($row['weighted_qty_total'] ?? 0);
        $plainQty = zener_ftth_safe_float($row['qty_total'] ?? 0);
        $suggestedQty = $weightTotal > 0
            ? ($weightedQty / $weightTotal)
            : ($samples > 0 ? ($plainQty / $samples) : 0);
        $lastTs = zener_ftth_safe_int($row['last_ts'] ?? 0);

        return [
            'mo_code' => $row['mo_code'],
            'suggested_qty' => $suggestedQty,
            'samples' => zener_ftth_safe_int($row['count'] ?? 0),
            'avg_weight' => round($avgWeight, 4),
            'last_seen_at' => $lastTs > 0 ? date('Y-m-d H:i:s', $lastTs) : '',
            // Score final: frecuencia * peso promedio por recencia.
            'score' => zener_ftth_safe_float($samples * $avgWeight),
            '_last_ts' => $lastTs,
        ];
    }, $aggregated));

    usort($items, static function (array $left, array $right): int {
        $scoreCompare = zener_ftth_safe_float($right['score'] ?? 0) <=> zener_ftth_safe_float($left['score'] ?? 0);
        if ($scoreCompare !== 0) {
            return $scoreCompare;
        }

        $sampleCompare = zener_ftth_safe_int($right['samples'] ?? 0) <=> zener_ftth_safe_int($left['samples'] ?? 0);
        if ($sampleCompare !== 0) {
            return $sampleCompare;
        }

        $lastSeenCompare = zener_ftth_safe_int($right['_last_ts'] ?? 0) <=> zener_ftth_safe_int($left['_last_ts'] ?? 0);
        if ($lastSeenCompare !== 0) {
            return $lastSeenCompare;
        }

        return zener_ftth_safe_float($right['suggested_qty'] ?? 0) <=> zener_ftth_safe_float($left['suggested_qty'] ?? 0);
    });

    foreach ($items as $index => $item) {
        unset($item['_last_ts']);
        $items[$index] = $item;
    }

    return [
        'scope' => [
            'history_scope' => $useProjectScope ? 'project' : 'global',
            'project_id' => $projectId,
            'address_id' => $addressId,
            'activity_name' => $activityName,
            'location_name' => $locationName,
        ],
        'project_mo' => array_slice($items, 0, $limit),
    ];
}

/**
 * @param array<string, mixed> $scope
 */
function zener_ftth_monday_scope_key(array $scope): string
{
    return implode('|', [
        zener_ftth_safe_int($scope['project_id'] ?? 0),
        zener_ftth_safe_string($scope['from'] ?? ''),
        zener_ftth_safe_string($scope['to'] ?? ''),
    ]);
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $scope
 * @return array<string, mixed>
 */
function zener_ftth_monday_layout_get(array $state, array $scope): array
{
    $scopeKey = zener_ftth_monday_scope_key($scope);
    foreach (zener_ftth_table($state, 'monday_layout_overrides') as $row) {
        if (zener_ftth_safe_string($row['scope_key'] ?? '') !== $scopeKey) {
            continue;
        }

        $manualMap = $row['manual_lane_by_project'] ?? [];
        if (!is_array($manualMap)) {
            $manualMap = [];
        }

        return [
            'project_id' => zener_ftth_safe_int($scope['project_id'] ?? 0),
            'from' => zener_ftth_safe_string($scope['from'] ?? ''),
            'to' => zener_ftth_safe_string($scope['to'] ?? ''),
            'manual_lane_by_project' => $manualMap,
        ];
    }

    return [
        'project_id' => zener_ftth_safe_int($scope['project_id'] ?? 0),
        'from' => zener_ftth_safe_string($scope['from'] ?? ''),
        'to' => zener_ftth_safe_string($scope['to'] ?? ''),
        'manual_lane_by_project' => [],
    ];
}
