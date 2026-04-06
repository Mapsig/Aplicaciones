<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class UserRepository
{
    private static bool $schemaEnsured = false;

    public function __construct(private PDO $pdo)
    {
        $this->ensureSchema();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, name, email, avatar_seed, is_admin, is_super_user, is_active, created_at
             FROM users
             ORDER BY id ASC'
        );

        $rows = $statement->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, email, avatar_seed, is_admin, is_super_user, is_active, created_at
             FROM users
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
    public function create(array $data): int
    {
        $avatarSeed = $this->normalizeAvatarSeed((string) ($data['avatar_seed'] ?? ''));
        if ($avatarSeed === '') {
            $avatarSeed = $this->generateAvatarSeed();
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, avatar_seed, is_admin, is_super_user, is_active)
             VALUES (:name, :email, :password_hash, :avatar_seed, :is_admin, :is_super_user, :is_active)'
        );

        $statement->execute([
            'name' => trim((string) ($data['name'] ?? '')),
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
            'password_hash' => password_hash((string) ($data['password'] ?? ''), PASSWORD_DEFAULT),
            'avatar_seed' => $avatarSeed,
            'is_admin' => !empty($data['is_admin']) ? 1 : 0,
            'is_super_user' => !empty($data['is_super_user']) ? 1 : 0,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $user = $this->find($id);
        if ($user === null) {
            throw new RuntimeException('Usuario no encontrado.');
        }

        $isAdminTarget = !empty($data['is_admin']) ? 1 : 0;
        $isSuperUserTarget = !empty($data['is_super_user']) ? 1 : 0;
        $isActiveTarget = !empty($data['is_active']) ? 1 : 0;

        if ((int) ($user['is_admin'] ?? 0) === 1 && $isAdminTarget === 0 && $this->countAdmins() <= 1) {
            throw new RuntimeException('No puedes quitar el rol admin al ultimo administrador.');
        }

        if ((int) ($user['is_admin'] ?? 0) === 1 && $isActiveTarget === 0 && $this->countActiveAdmins() <= 1) {
            throw new RuntimeException('No puedes desactivar al ultimo administrador activo.');
        }

        $avatarSeedTarget = $this->normalizeAvatarSeed((string) ($data['avatar_seed'] ?? ''));
        if ($avatarSeedTarget === '') {
            $avatarSeedTarget = $this->normalizeAvatarSeed((string) ($user['avatar_seed'] ?? ''));
        }
        if ($avatarSeedTarget === '') {
            $avatarSeedTarget = $this->generateAvatarSeed();
        }

        $statement = $this->pdo->prepare(
            'UPDATE users
             SET name = :name,
                 email = :email,
                 avatar_seed = :avatar_seed,
                 is_admin = :is_admin,
                 is_super_user = :is_super_user,
                 is_active = :is_active
             WHERE id = :id'
        );

        $statement->execute([
            'id' => $id,
            'name' => trim((string) ($data['name'] ?? '')),
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
            'avatar_seed' => $avatarSeedTarget,
            'is_admin' => $isAdminTarget,
            'is_super_user' => $isSuperUserTarget,
            'is_active' => $isActiveTarget,
        ]);

        $password = trim((string) ($data['password'] ?? ''));
        if ($password !== '') {
            $passwordStatement = $this->pdo->prepare(
                'UPDATE users SET password_hash = :password_hash WHERE id = :id'
            );
            $passwordStatement->execute([
                'id' => $id,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
        }
    }

    public function delete(int $id): void
    {
        $user = $this->find($id);
        if ($user === null) {
            throw new RuntimeException('Usuario no encontrado.');
        }

        if ((int) ($user['is_admin'] ?? 0) === 1 && $this->countAdmins() <= 1) {
            throw new RuntimeException('No puedes eliminar al ultimo administrador.');
        }

        $statement = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /**
     * @return array<int, int>
     */
    public function permissionModuleIds(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT module_id
             FROM user_module_permissions
             WHERE user_id = :user_id AND can_access = 1'
        );
        $statement->execute(['user_id' => $userId]);
        $rows = $statement->fetchAll(PDO::FETCH_COLUMN);

        if (!is_array($rows)) {
            return [];
        }

        return array_values(array_map('intval', $rows));
    }

    /**
     * @param array<int, int> $moduleIds
     */
    public function syncPermissions(int $userId, array $moduleIds): void
    {
        $this->pdo->beginTransaction();

        try {
            $deleteStatement = $this->pdo->prepare(
                'DELETE FROM user_module_permissions WHERE user_id = :user_id'
            );
            $deleteStatement->execute(['user_id' => $userId]);

            if ($moduleIds !== []) {
                $insertStatement = $this->pdo->prepare(
                    'INSERT INTO user_module_permissions (user_id, module_id, can_access)
                     VALUES (:user_id, :module_id, 1)'
                );

                foreach (array_unique($moduleIds) as $moduleId) {
                    $insertStatement->execute([
                        'user_id' => $userId,
                        'module_id' => (int) $moduleId,
                    ]);
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function countAdmins(): int
    {
        $statement = $this->pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1');
        return (int) $statement->fetchColumn();
    }

    private function countActiveAdmins(): int
    {
        $statement = $this->pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1 AND is_active = 1');
        return (int) $statement->fetchColumn();
    }

    private function ensureSchema(): void
    {
        if (self::$schemaEnsured) {
            return;
        }

        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND COLUMN_NAME = :column_name'
        );
        $statement->execute([
            'table_name' => 'users',
            'column_name' => 'avatar_seed',
        ]);

        if ((int) $statement->fetchColumn() === 0) {
            $this->pdo->exec(
                "ALTER TABLE users
                 ADD COLUMN avatar_seed VARCHAR(32) NOT NULL DEFAULT '' AFTER password_hash"
            );
        }

        $this->pdo->exec(
            "UPDATE users
             SET avatar_seed = SUBSTRING(SHA2(CONCAT(id, ':', email, ':', created_at), 256), 1, 16)
             WHERE TRIM(COALESCE(avatar_seed, '')) = ''"
        );

        self::$schemaEnsured = true;
    }

    private function normalizeAvatarSeed(string $value): string
    {
        $seed = strtolower(trim($value));
        $seed = preg_replace('/[^a-z0-9]/', '', $seed) ?? '';
        return substr($seed, 0, 32);
    }

    private function generateAvatarSeed(): string
    {
        try {
            return bin2hex(random_bytes(8));
        } catch (\Throwable $exception) {
            unset($exception);
            return substr(sha1((string) microtime(true) . '-' . uniqid('', true)), 0, 16);
        }
    }
}
