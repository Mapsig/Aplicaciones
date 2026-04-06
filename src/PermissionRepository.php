<?php
declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

final class PermissionRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function ensureSchema(): void
    {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS user_module_scope_permissions (
                user_id INT UNSIGNED NOT NULL,
                module_id INT UNSIGNED NOT NULL,
                scope_key VARCHAR(80) NOT NULL,
                can_view TINYINT(1) NOT NULL DEFAULT 1,
                can_edit TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, module_id, scope_key),
                KEY idx_umsp_user_module (user_id, module_id),
                CONSTRAINT fk_umsp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT fk_umsp_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /**
     * @return array<int, array<string, array{can_view:int,can_edit:int}>>
     */
    public function scopePermissionsByModule(int $userId): array
    {
        $this->ensureSchema();

        $statement = $this->pdo->prepare(
            'SELECT module_id, scope_key, can_view, can_edit
             FROM user_module_scope_permissions
             WHERE user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $moduleId = (int) ($row['module_id'] ?? 0);
            $scopeKey = trim((string) ($row['scope_key'] ?? ''));
            if ($moduleId <= 0 || $scopeKey === '') {
                continue;
            }

            if (!isset($result[$moduleId])) {
                $result[$moduleId] = [];
            }

            $result[$moduleId][$scopeKey] = [
                'can_view' => (int) ($row['can_view'] ?? 0) === 1 ? 1 : 0,
                'can_edit' => (int) ($row['can_edit'] ?? 0) === 1 ? 1 : 0,
            ];
        }

        return $result;
    }

    /**
     * @param array<int, array<string, array{can_view:int,can_edit:int}>> $scopePermissionsByModule
     */
    public function syncScopePermissions(int $userId, array $scopePermissionsByModule): void
    {
        $this->ensureSchema();
        $this->pdo->beginTransaction();

        try {
            $deleteStatement = $this->pdo->prepare(
                'DELETE FROM user_module_scope_permissions WHERE user_id = :user_id'
            );
            $deleteStatement->execute(['user_id' => $userId]);

            $insertStatement = $this->pdo->prepare(
                'INSERT INTO user_module_scope_permissions
                    (user_id, module_id, scope_key, can_view, can_edit)
                 VALUES
                    (:user_id, :module_id, :scope_key, :can_view, :can_edit)'
            );

            foreach ($scopePermissionsByModule as $moduleId => $scopePermissions) {
                $safeModuleId = (int) $moduleId;
                if ($safeModuleId <= 0 || !is_array($scopePermissions)) {
                    continue;
                }

                foreach ($scopePermissions as $scopeKey => $scopePermission) {
                    $safeScopeKey = trim((string) $scopeKey);
                    if ($safeScopeKey === '' || !is_array($scopePermission)) {
                        continue;
                    }

                    $canView = (int) ($scopePermission['can_view'] ?? 0) === 1 ? 1 : 0;
                    $canEdit = (int) ($scopePermission['can_edit'] ?? 0) === 1 ? 1 : 0;
                    if ($canEdit === 1) {
                        $canView = 1;
                    }

                    if ($canView === 0 && $canEdit === 0) {
                        continue;
                    }

                    $insertStatement->execute([
                        'user_id' => $userId,
                        'module_id' => $safeModuleId,
                        'scope_key' => $safeScopeKey,
                        'can_view' => $canView,
                        'can_edit' => $canEdit,
                    ]);
                }
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function policyForUserModule(int $userId, bool $hasFullAccess, string $moduleSlug): array
    {
        $this->ensureSchema();

        $canonical = PermissionCatalog::canonicalSlug($moduleSlug);
        $scopeDefinitions = PermissionCatalog::scopesForModuleSlug($canonical);
        $scopeRows = [];
        foreach ($scopeDefinitions as $scopeKey => $scopeInfo) {
            $scopeRows[$scopeKey] = [
                'key' => $scopeKey,
                'label' => (string) ($scopeInfo['label'] ?? $scopeKey),
                'description' => (string) ($scopeInfo['description'] ?? ''),
                'can_view' => false,
                'can_edit' => false,
            ];
        }

        $aliases = PermissionCatalog::aliasesForModuleSlug($canonical);
        $module = $this->findFirstModuleBySlugs($aliases);
        $moduleId = (int) ($module['id'] ?? 0);
        $resolvedSlug = trim((string) ($module['slug'] ?? $canonical));

        $moduleAccess = $hasFullAccess;
        if (!$moduleAccess && $moduleId > 0) {
            $moduleAccess = $this->userHasModuleAccess($userId, $moduleId);
        }

        if ($moduleAccess) {
            if ($hasFullAccess) {
                foreach ($scopeRows as $scopeKey => $scopeData) {
                    $scopeRows[$scopeKey]['can_view'] = true;
                    $scopeRows[$scopeKey]['can_edit'] = true;
                }
            } else {
                $savedPermissions = $moduleId > 0
                    ? $this->scopePermissionsForUserAndModule($userId, $moduleId)
                    : [];

                if ($savedPermissions === []) {
                    // Backward compatibility for users existentes con solo permiso por modulo.
                    foreach ($scopeRows as $scopeKey => $scopeData) {
                        $scopeRows[$scopeKey]['can_view'] = true;
                        $scopeRows[$scopeKey]['can_edit'] = true;
                    }
                } else {
                    $moduleFallback = $savedPermissions['module'] ?? null;
                    foreach ($scopeRows as $scopeKey => $scopeData) {
                        $permission = $savedPermissions[$scopeKey] ?? $moduleFallback;
                        if (!is_array($permission)) {
                            continue;
                        }

                        $canView = (int) ($permission['can_view'] ?? 0) === 1;
                        $canEdit = (int) ($permission['can_edit'] ?? 0) === 1;
                        if ($canEdit) {
                            $canView = true;
                        }

                        $scopeRows[$scopeKey]['can_view'] = $canView;
                        $scopeRows[$scopeKey]['can_edit'] = $canEdit;
                    }
                }
            }
        }

        $viewAny = false;
        $editAny = false;
        foreach ($scopeRows as $scopeData) {
            if (!empty($scopeData['can_view'])) {
                $viewAny = true;
            }
            if (!empty($scopeData['can_edit'])) {
                $editAny = true;
            }
        }

        return [
            'module_id' => $moduleId,
            'module_slug' => $resolvedSlug,
            'canonical_slug' => $canonical,
            'module_access' => $moduleAccess,
            'has_full_access' => $hasFullAccess,
            'scopes' => $scopeRows,
            'can_view_any' => $viewAny,
            'can_edit_any' => $editAny,
        ];
    }

    /**
     * @param array<int, string> $slugs
     * @return array<string, mixed>|null
     */
    private function findFirstModuleBySlugs(array $slugs): ?array
    {
        $safeSlugs = array_values(array_filter(array_map(
            static fn(string $slug): string => strtolower(trim($slug)),
            $slugs
        ), static fn(string $slug): bool => $slug !== ''));

        if ($safeSlugs === []) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($safeSlugs), '?'));
        $statement = $this->pdo->prepare(
            "SELECT id, slug
             FROM modules
             WHERE slug IN ($placeholders)
             ORDER BY FIELD(slug, $placeholders)
             LIMIT 1"
        );
        $statement->execute([...$safeSlugs, ...$safeSlugs]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function userHasModuleAccess(int $userId, int $moduleId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM user_module_permissions
             WHERE user_id = :user_id
               AND module_id = :module_id
               AND can_access = 1
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $userId,
            'module_id' => $moduleId,
        ]);

        return (bool) $statement->fetchColumn();
    }

    /**
     * @return array<string, array{can_view:int,can_edit:int}>
     */
    private function scopePermissionsForUserAndModule(int $userId, int $moduleId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT scope_key, can_view, can_edit
             FROM user_module_scope_permissions
             WHERE user_id = :user_id
               AND module_id = :module_id'
        );
        $statement->execute([
            'user_id' => $userId,
            'module_id' => $moduleId,
        ]);

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $scopeKey = trim((string) ($row['scope_key'] ?? ''));
            if ($scopeKey === '') {
                continue;
            }

            $result[$scopeKey] = [
                'can_view' => (int) ($row['can_view'] ?? 0) === 1 ? 1 : 0,
                'can_edit' => (int) ($row['can_edit'] ?? 0) === 1 ? 1 : 0,
            ];
        }

        return $result;
    }
}
