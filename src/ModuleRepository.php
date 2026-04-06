<?php
declare(strict_types=1);

namespace App;

use PDO;

final class ModuleRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, name, slug, description, type, external_url, icon, position, is_active
             FROM modules
             ORDER BY position ASC, name ASC'
        );

        $rows = $statement->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function active(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, name, slug, description, type, external_url, icon, position
             FROM modules
             WHERE is_active = 1
             ORDER BY position ASC, name ASC'
        );

        $rows = $statement->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeForUser(int $userId, bool $isAdmin): array
    {
        if ($isAdmin) {
            return $this->active();
        }

        try {
            $statement = $this->pdo->prepare(
                'SELECT m.id, m.name, m.slug, m.description, m.type, m.external_url, m.icon, m.position
                 FROM modules m
                 INNER JOIN user_module_permissions ump ON ump.module_id = m.id
                 WHERE m.is_active = 1
                   AND ump.user_id = :user_id
                   AND ump.can_access = 1
                 ORDER BY m.position ASC, m.name ASC'
            );
            $statement->execute(['user_id' => $userId]);
            $rows = $statement->fetchAll();
            return is_array($rows) ? $rows : [];
        } catch (\Throwable $exception) {
            // Backward compatibility if migration has not run yet.
            return $this->active();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, slug, description, type, external_url, icon, position, is_active
             FROM modules
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): void
    {
        $payload = $this->normalize($data);

        $statement = $this->pdo->prepare(
            'INSERT INTO modules (name, slug, description, type, external_url, icon, position, is_active)
             VALUES (:name, :slug, :description, :type, :external_url, :icon, :position, :is_active)'
        );

        $statement->execute($payload);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $payload = $this->normalize($data);
        $payload['id'] = $id;

        $statement = $this->pdo->prepare(
            'UPDATE modules
             SET name = :name,
                 slug = :slug,
                 description = :description,
                 type = :type,
                 external_url = :external_url,
                 icon = :icon,
                 position = :position,
                 is_active = :is_active,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );

        $statement->execute($payload);
    }

    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM modules WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public function userCanAccess(int $moduleId, int $userId, bool $isAdmin): bool
    {
        $module = $this->find($moduleId);
        if ($module === null || (int) ($module['is_active'] ?? 0) !== 1) {
            return false;
        }

        if ($isAdmin) {
            return true;
        }

        try {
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
        } catch (\Throwable $exception) {
            // Backward compatibility if migration has not run yet.
            return true;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $type = (string) ($data['type'] ?? 'internal');

        return [
            'name' => trim((string) ($data['name'] ?? '')),
            'slug' => trim((string) ($data['slug'] ?? '')),
            'description' => trim((string) ($data['description'] ?? '')),
            'type' => $type === 'external' ? 'external' : 'internal',
            'external_url' => trim((string) ($data['external_url'] ?? '')) ?: null,
            'icon' => trim((string) ($data['icon'] ?? '')),
            'position' => (int) ($data['position'] ?? 0),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];
    }
}
