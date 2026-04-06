<?php
declare(strict_types=1);

namespace App;

final class PermissionCatalog
{
    /**
     * @return array<string, array<string, string>>
     */
    public static function scopesForModuleSlug(string $moduleSlug): array
    {
        $canonical = self::canonicalSlug($moduleSlug);
        $scopeMap = self::moduleScopeMap();

        if (array_key_exists($canonical, $scopeMap)) {
            return $scopeMap[$canonical];
        }

        return [
            'module' => [
                'label' => 'Acceso general',
                'description' => 'Permiso general de visualizacion/edicion para el modulo.',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function scopeKeysForModuleSlug(string $moduleSlug): array
    {
        return array_keys(self::scopesForModuleSlug($moduleSlug));
    }

    public static function canonicalSlug(string $moduleSlug): string
    {
        $normalized = strtolower(trim($moduleSlug));
        if ($normalized === '') {
            return '';
        }

        foreach (self::moduleAliasMap() as $canonicalSlug => $aliases) {
            if (in_array($normalized, $aliases, true)) {
                return $canonicalSlug;
            }
        }

        return $normalized;
    }

    /**
     * @return array<int, string>
     */
    public static function aliasesForModuleSlug(string $moduleSlug): array
    {
        $canonical = self::canonicalSlug($moduleSlug);
        $aliasMap = self::moduleAliasMap();

        if (array_key_exists($canonical, $aliasMap)) {
            return $aliasMap[$canonical];
        }

        return [$canonical];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private static function moduleAliasMap(): array
    {
        return [
            'control-gastos' => [
                'control-gastos',
            ],
            'empalmes-electricos' => [
                'empalmes-electricos',
                'gestion-empalmes-electricos',
                'control-empalmes-electricos',
            ],
            'zener-ftth-pmo' => [
                'zener-ftth-pmo',
                'zener-ftth',
                'pmo-zener-ftth',
            ],
            'construccion-diaria' => [
                'construccion-diaria',
                'app-construccion',
                'construccion-obras',
            ],
            'solicitud-etiquetas' => [
                'solicitud-etiquetas',
                'solicitud-etiquetas-ims',
                'etiquetas-ims',
            ],
            'zener-ftth-fotos' => [
                'zener-ftth-fotos',
                'ftth-fotos-zener',
                'fotos-ftth-zener',
            ],
        ];
    }

    /**
     * @return array<string, array<string, array<string, string>>>
     */
    private static function moduleScopeMap(): array
    {
        return [
            'control-gastos' => [
                'module' => [
                    'label' => 'Acceso general',
                    'description' => 'Permiso general del modulo Control Gastos.',
                ],
                'dashboard' => [
                    'label' => 'Dashboard',
                    'description' => 'Panel principal e informes ejecutivos.',
                ],
                'operaciones' => [
                    'label' => 'Operaciones',
                    'description' => 'Gestion operativa de proyectos y planificacion.',
                ],
                'gastos' => [
                    'label' => 'Gastos',
                    'description' => 'Carga y mantencion de gastos.',
                ],
                'plan_ingresos' => [
                    'label' => 'Plan ingresos',
                    'description' => 'Planificacion y seguimiento de ingresos.',
                ],
                'seguimiento' => [
                    'label' => 'Seguimiento',
                    'description' => 'Tablero de seguimiento general.',
                ],
                'calendario' => [
                    'label' => 'Calendario',
                    'description' => 'Vista calendario y vencimientos.',
                ],
            ],
            'empalmes-electricos' => [
                'module' => [
                    'label' => 'Acceso general',
                    'description' => 'Permiso general del modulo de empalmes.',
                ],
                'dashboard' => [
                    'label' => 'Dashboard',
                    'description' => 'Vista de resumen y KPI.',
                ],
                'seguimiento' => [
                    'label' => 'Seguimiento',
                    'description' => 'Seguimiento de estados y trazabilidad.',
                ],
                'calendario' => [
                    'label' => 'Calendario',
                    'description' => 'Calendario de hitos y plazos.',
                ],
                'ingreso' => [
                    'label' => 'Ingreso',
                    'description' => 'Ingreso y edicion de casos.',
                ],
                'workflow' => [
                    'label' => 'Workflow',
                    'description' => 'Configuracion de reglas de flujo.',
                ],
                'reportes' => [
                    'label' => 'Reportes',
                    'description' => 'Generacion de reportes ejecutivos.',
                ],
            ],
            'zener-ftth-pmo' => [
                'module' => [
                    'label' => 'Acceso general',
                    'description' => 'Permiso general del modulo Zener FTTH PMO.',
                ],
                'projects' => [
                    'label' => 'Proyectos',
                    'description' => 'Altas y gestion de proyectos.',
                ],
                'catalogs' => [
                    'label' => 'Catalogos',
                    'description' => 'Catalogos base (etapas, cuadrillas, tarifas).',
                ],
                'master_materials' => [
                    'label' => 'Maestro materiales',
                    'description' => 'Consulta de catalogo maestro de materiales.',
                ],
                'master_mo' => [
                    'label' => 'Catalogo MO',
                    'description' => 'Consulta de catalogo de mano de obra.',
                ],
                'materials' => [
                    'label' => 'Materiales',
                    'description' => 'Gestiones de materiales, recepciones y stock.',
                ],
                'stage_progress' => [
                    'label' => 'Avance etapas',
                    'description' => 'Control de avance por etapas.',
                ],
                'monday' => [
                    'label' => 'Vista monday',
                    'description' => 'Vista tablero monday y layout.',
                ],
                'pb_calculator' => [
                    'label' => 'Calculadora PB',
                    'description' => 'Consulta de calculadora PB.',
                ],
                'final_work' => [
                    'label' => 'Obra final',
                    'description' => 'Gestion y reporte de obra final.',
                ],
                'reports' => [
                    'label' => 'Reporteria PMO',
                    'description' => 'Reportes consolidados y exportables.',
                ],
            ],
            'construccion-diaria' => [
                'module' => [
                    'label' => 'Acceso general',
                    'description' => 'Permiso general del modulo de construccion diaria.',
                ],
                'catalog' => [
                    'label' => 'Catalogo actividades',
                    'description' => 'Gestion de actividades base por grupo para los tecnicos.',
                ],
                'assignments' => [
                    'label' => 'Asignaciones',
                    'description' => 'Asignacion de proyectos a tecnicos (Supervisor -> Tecnico).',
                ],
                'daily_log' => [
                    'label' => 'Carga diaria',
                    'description' => 'Registro y edicion de trabajos diarios por tecnico.',
                ],
                'photos' => [
                    'label' => 'Fotos Drive',
                    'description' => 'Carga y consulta de enlaces de fotos en Drive compartido.',
                ],
                'review' => [
                    'label' => 'Historial',
                    'description' => 'Revision de reportes diarios consolidados.',
                ],
            ],
            'solicitud-etiquetas' => [
                'module' => [
                    'label' => 'Acceso general',
                    'description' => 'Permiso general del modulo de solicitud de etiquetas.',
                ],
                'create' => [
                    'label' => 'Crear solicitud',
                    'description' => 'Permite crear nuevas solicitudes de etiquetas IMS.',
                ],
                'history' => [
                    'label' => 'Historial',
                    'description' => 'Permite ver historial y detalle de solicitudes ya registradas.',
                ],
            ],
            'zener-ftth-fotos' => [
                'module' => [
                    'label' => 'Acceso general',
                    'description' => 'Permiso general del modulo de fotos FTTH Zener.',
                ],
                'upload' => [
                    'label' => 'Carga fotos',
                    'description' => 'Carga de fotos por proyecto FTTH hacia Drive.',
                ],
                'gallery' => [
                    'label' => 'Galeria',
                    'description' => 'Consulta y gestion del historial de fotos cargadas.',
                ],
                'assignments' => [
                    'label' => 'Asignaciones',
                    'description' => 'Asignacion de proyectos a tecnicos para limitar acceso.',
                ],
            ],
        ];
    }
}
