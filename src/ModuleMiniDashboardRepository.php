<?php
declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

final class ModuleMiniDashboardRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $modules
     * @return array<int, array<string, mixed>>
     */
    public function summariesForModules(array $modules): array
    {
        $result = [];
        foreach ($modules as $module) {
            $moduleId = (int) ($module['id'] ?? 0);
            if ($moduleId <= 0) {
                continue;
            }

            $result[$moduleId] = $this->summaryForModule($module);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $module
     * @return array<string, mixed>
     */
    private function summaryForModule(array $module): array
    {
        $slug = strtolower(trim((string) ($module['slug'] ?? '')));
        $type = strtolower(trim((string) ($module['type'] ?? 'internal')));

        if ($type === 'external') {
            return $this->externalSummary($module);
        }

        if ($slug === 'control-gastos') {
            return $this->controlGastosSummary();
        }

        if (in_array($slug, ['gestion-empalmes-electricos', 'empalmes-electricos', 'control-empalmes-electricos'], true)) {
            return $this->empalmesSummary();
        }

        if (in_array($slug, ['zener-ftth-pmo', 'zener-ftth', 'pmo-zener-ftth'], true)) {
            return $this->zenerSummary();
        }

        if (in_array($slug, ['construccion-diaria', 'app-construccion', 'construccion-obras'], true)) {
            return $this->constructionDailySummary();
        }

        if (in_array($slug, ['solicitud-etiquetas', 'solicitud-etiquetas-ims', 'etiquetas-ims'], true)) {
            return $this->labelRequestsSummary();
        }

        if (in_array($slug, ['zener-ftth-fotos', 'ftth-fotos-zener', 'fotos-ftth-zener'], true)) {
            return $this->zenerFtthPhotosSummary();
        }

        return [
            'status_label' => 'Interno',
            'status_tone' => 'neutral',
            'updated_at' => null,
            'items' => [
                ['label' => 'Tipo', 'value' => 'Modulo interno'],
                ['label' => 'Estado', 'value' => 'Disponible'],
            ],
            'note' => 'Este modulo no tiene KPI definidos todavia.',
        ];
    }

    /**
     * @param array<string, mixed> $module
     * @return array<string, mixed>
     */
    private function externalSummary(array $module): array
    {
        $url = trim((string) ($module['external_url'] ?? ''));
        $host = '';
        if ($url !== '') {
            $parsed = parse_url($url, PHP_URL_HOST);
            if (is_string($parsed)) {
                $host = $parsed;
            }
        }

        return [
            'status_label' => 'Externo',
            'status_tone' => 'neutral',
            'updated_at' => null,
            'items' => [
                ['label' => 'Origen', 'value' => $host !== '' ? $host : 'URL externa'],
                ['label' => 'Integracion', 'value' => 'Enlace directo'],
            ],
            'note' => 'Se abre fuera de la app unificada.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function controlGastosSummary(): array
    {
        try {
            $counts = [
                'projects' => 0,
                'expenses' => 0,
                'incomes' => 0,
                'incomePlans' => 0,
                'expensePlans' => 0,
            ];

            $statement = $this->pdo->query(
                "SELECT entity_type, COUNT(*) AS total
                 FROM control_gastos_entities
                 WHERE entity_type IN ('projects', 'expenses', 'incomes', 'incomePlans', 'expensePlans')
                 GROUP BY entity_type"
            );
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $entityType = (string) ($row['entity_type'] ?? '');
                    if (!array_key_exists($entityType, $counts)) {
                        continue;
                    }
                    $counts[$entityType] = (int) ($row['total'] ?? 0);
                }
            }

            $updatedAt = $this->maxTimestamp([
                $this->scalarQuery('SELECT MAX(updated_at) FROM control_gastos_entities'),
                $this->scalarQuery('SELECT updated_at FROM control_gastos_state WHERE id = 1 LIMIT 1'),
            ]);

            $total = $counts['projects'] + $counts['expenses'] + $counts['incomes'];
            return [
                'status_label' => $total > 0 ? 'Con datos' : 'Sin datos',
                'status_tone' => $total > 0 ? 'ok' : 'warn',
                'updated_at' => $updatedAt,
                'items' => [
                    ['label' => 'Proyectos', 'value' => (string) $counts['projects']],
                    ['label' => 'Gastos', 'value' => (string) $counts['expenses']],
                    ['label' => 'Ingresos', 'value' => (string) $counts['incomes']],
                    ['label' => 'Planes', 'value' => (string) ($counts['incomePlans'] + $counts['expensePlans'])],
                ],
                'note' => 'Resumen en tiempo real desde MySQL.',
            ];
        } catch (Throwable $exception) {
            return $this->errorSummary('Control Gastos pendiente de migracion.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function empalmesSummary(): array
    {
        try {
            $cases = 0;
            $workflowRules = 0;
            $updatedAtCandidates = [];

            $statement = $this->pdo->query(
                "SELECT state_key, COALESCE(JSON_LENGTH(data), 0) AS total, updated_at
                 FROM empalmes_state
                 WHERE state_key IN ('cases', 'workflowRules')"
            );
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $key = (string) ($row['state_key'] ?? '');
                    $total = (int) ($row['total'] ?? 0);
                    if ($key === 'cases') {
                        $cases = $total;
                    } elseif ($key === 'workflowRules') {
                        $workflowRules = $total;
                    }

                    $updated = $row['updated_at'] ?? null;
                    if (is_string($updated) && $updated !== '') {
                        $updatedAtCandidates[] = $updated;
                    }
                }
            }

            $updatedAt = $this->maxTimestamp($updatedAtCandidates);
            $total = $cases + $workflowRules;

            return [
                'status_label' => $total > 0 ? 'Con datos' : 'Sin datos',
                'status_tone' => $total > 0 ? 'ok' : 'warn',
                'updated_at' => $updatedAt,
                'items' => [
                    ['label' => 'Casos', 'value' => (string) $cases],
                    ['label' => 'Reglas flujo', 'value' => (string) $workflowRules],
                    ['label' => 'Total', 'value' => (string) $total],
                ],
                'note' => 'Estado sincronizado en tabla empalmes_state.',
            ];
        } catch (Throwable $exception) {
            return $this->errorSummary('Empalmes pendiente de migracion.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function zenerSummary(): array
    {
        try {
            $statement = $this->pdo->query(
                "SELECT
                    COALESCE(JSON_LENGTH(payload, '$.tables.projects'), 0) AS projects,
                    COALESCE(JSON_LENGTH(payload, '$.tables.daily_activities'), 0) AS activities,
                    COALESCE(JSON_LENGTH(payload, '$.tables.crews'), 0) AS crews,
                    COALESCE(JSON_LENGTH(payload, '$.tables.material_receptions'), 0) AS receptions,
                    updated_at
                 FROM zener_ftth_state
                 WHERE id = 1
                 LIMIT 1"
            );
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return [
                    'status_label' => 'Sin datos',
                    'status_tone' => 'warn',
                    'updated_at' => null,
                    'items' => [
                        ['label' => 'Proyectos', 'value' => '0'],
                        ['label' => 'Actividades', 'value' => '0'],
                        ['label' => 'Cuadrillas', 'value' => '0'],
                    ],
                    'note' => 'No hay estado cargado todavia.',
                ];
            }

            $projects = (int) ($row['projects'] ?? 0);
            $activities = (int) ($row['activities'] ?? 0);
            $crews = (int) ($row['crews'] ?? 0);
            $receptions = (int) ($row['receptions'] ?? 0);
            $total = $projects + $activities + $crews + $receptions;

            return [
                'status_label' => $total > 0 ? 'Con datos' : 'Sin datos',
                'status_tone' => $total > 0 ? 'ok' : 'warn',
                'updated_at' => is_string($row['updated_at'] ?? null) ? $row['updated_at'] : null,
                'items' => [
                    ['label' => 'Proyectos', 'value' => (string) $projects],
                    ['label' => 'Actividades', 'value' => (string) $activities],
                    ['label' => 'Cuadrillas', 'value' => (string) $crews],
                    ['label' => 'Recepciones', 'value' => (string) $receptions],
                ],
                'note' => 'Resumen en vivo desde zener_ftth_state.',
            ];
        } catch (Throwable $exception) {
            return $this->errorSummary('Zener pendiente de migracion.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function zenerFtthPhotosSummary(): array
    {
        try {
            $statement = $this->pdo->query(
                "SELECT
                    COUNT(*) AS total_photos,
                    COUNT(DISTINCT project_id) AS total_projects,
                    MAX(created_at) AS updated_at
                 FROM zener_ftth_project_photos"
            );
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return [
                    'status_label' => 'Sin datos',
                    'status_tone' => 'warn',
                    'updated_at' => null,
                    'items' => [
                        ['label' => 'Fotos', 'value' => '0'],
                        ['label' => 'Proyectos', 'value' => '0'],
                    ],
                    'note' => 'Aun no hay fotos FTTH cargadas.',
                ];
            }

            $totalPhotos = (int) ($row['total_photos'] ?? 0);
            $totalProjects = (int) ($row['total_projects'] ?? 0);
            $updatedAt = is_string($row['updated_at'] ?? null) ? $row['updated_at'] : null;
            return [
                'status_label' => $totalPhotos > 0 ? 'Con datos' : 'Sin datos',
                'status_tone' => $totalPhotos > 0 ? 'ok' : 'warn',
                'updated_at' => $updatedAt,
                'items' => [
                    ['label' => 'Fotos', 'value' => (string) $totalPhotos],
                    ['label' => 'Proyectos', 'value' => (string) $totalProjects],
                    ['label' => 'Drive', 'value' => 'Activo'],
                ],
                'note' => 'Evidencias fotograficas FTTH por proyecto.',
            ];
        } catch (Throwable $exception) {
            return $this->errorSummary('Modulo fotos FTTH pendiente de inicializar.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function constructionDailySummary(): array
    {
        try {
            $reports = 0;
            $projects = 0;
            $lastWorkDate = null;
            $updatedAt = null;

            $statement = $this->pdo->query(
                "SELECT
                    COUNT(*) AS reports,
                    COUNT(DISTINCT project_id) AS projects,
                    MAX(work_date) AS last_work_date,
                    MAX(updated_at) AS updated_at
                 FROM construction_daily_reports"
            );
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $reports = (int) ($row['reports'] ?? 0);
                $projects = (int) ($row['projects'] ?? 0);
                $lastWorkDate = is_string($row['last_work_date'] ?? null) ? trim((string) $row['last_work_date']) : null;
                $updatedAt = is_string($row['updated_at'] ?? null) ? trim((string) $row['updated_at']) : null;
            }

            $photos = (int) ($this->scalarQuery('SELECT COUNT(*) FROM construction_daily_photos') ?? '0');
            $activities = (int) ($this->scalarQuery('SELECT COUNT(*) FROM construction_daily_report_activities') ?? '0');
            $materials = (int) ($this->scalarQuery('SELECT COUNT(*) FROM construction_daily_activity_materials') ?? '0');
            $statusTone = $reports > 0 ? 'ok' : 'warn';
            $statusLabel = $reports > 0 ? 'Con datos' : 'Sin datos';
            $safeUpdatedAt = $this->maxTimestamp([
                $updatedAt,
                $lastWorkDate !== null && $lastWorkDate !== '' ? $lastWorkDate . ' 00:00:00' : null,
            ]);

            return [
                'status_label' => $statusLabel,
                'status_tone' => $statusTone,
                'updated_at' => $safeUpdatedAt,
                'items' => [
                    ['label' => 'Bitacoras', 'value' => (string) $reports],
                    ['label' => 'Proyectos', 'value' => (string) $projects],
                    ['label' => 'Fotos Drive', 'value' => (string) $photos],
                    ['label' => 'Actividades', 'value' => (string) $activities],
                    ['label' => 'Materiales', 'value' => (string) $materials],
                ],
                'note' => 'Registros diarios asociados a proyectos Zener.',
            ];
        } catch (Throwable $exception) {
            return $this->errorSummary('Construccion diaria pendiente de carga inicial.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function labelRequestsSummary(): array
    {
        try {
            $requests = (int) ($this->scalarQuery('SELECT COUNT(*) FROM ims_label_requests') ?? '0');
            $lines = (int) ($this->scalarQuery('SELECT COUNT(*) FROM ims_label_request_items') ?? '0');
            $labels = (int) ($this->scalarQuery('SELECT COALESCE(SUM(quantity), 0) FROM ims_label_request_items') ?? '0');
            $lastOrder = $this->scalarQuery('SELECT order_number FROM ims_label_requests ORDER BY id DESC LIMIT 1');
            $updatedAt = $this->scalarQuery('SELECT MAX(updated_at) FROM ims_label_requests');

            return [
                'status_label' => $requests > 0 ? 'Con datos' : 'Sin datos',
                'status_tone' => $requests > 0 ? 'ok' : 'warn',
                'updated_at' => $updatedAt,
                'items' => [
                    ['label' => 'Solicitudes', 'value' => (string) $requests],
                    ['label' => 'Lineas', 'value' => (string) $lines],
                    ['label' => 'Etiquetas', 'value' => (string) $labels],
                    ['label' => 'Ult. orden', 'value' => $lastOrder !== null ? $lastOrder : '-'],
                ],
                'note' => 'Solicitudes IMS registradas en MySQL.',
            ];
        } catch (Throwable $exception) {
            return $this->errorSummary('Solicitud de etiquetas aun sin datos iniciales.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function errorSummary(string $note): array
    {
        return [
            'status_label' => 'Pendiente',
            'status_tone' => 'warn',
            'updated_at' => null,
            'items' => [
                ['label' => 'Estado', 'value' => 'Sin datos'],
            ],
            'note' => $note,
        ];
    }

    private function scalarQuery(string $sql): ?string
    {
        $statement = $this->pdo->query($sql);
        $value = $statement->fetchColumn();
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    /**
     * @param array<int, string|null> $timestamps
     */
    private function maxTimestamp(array $timestamps): ?string
    {
        $valid = [];
        foreach ($timestamps as $value) {
            if (!is_string($value) || trim($value) === '') {
                continue;
            }
            $valid[] = trim($value);
        }

        if ($valid === []) {
            return null;
        }

        sort($valid);
        return $valid[count($valid) - 1];
    }
}
