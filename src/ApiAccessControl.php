<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class ApiAccessControl
{
    /**
     * @var array{id:int,name:string,email:string,avatar_seed:string,is_admin:int,is_super_user:int,is_active:int}|null
     */
    private static ?array $resolvedSessionUser = null;

    /**
     * @return array<string, mixed>
     */
    public static function requireModulePolicy(PDO $pdo, string $moduleSlug): array
    {
        $user = self::sessionUser($pdo);
        if (!is_array($user)) {
            throw new RuntimeException('Debes iniciar sesion para usar este modulo.');
        }

        $userId = (int) ($user['id'] ?? 0);
        $isAdmin = (int) ($user['is_admin'] ?? 0) === 1;
        $isSuperUser = (int) ($user['is_super_user'] ?? 0) === 1;
        $hasFullAccess = $isAdmin || $isSuperUser;
        $isActive = (int) ($user['is_active'] ?? 1) === 1;

        if ($userId <= 0 || !$isActive) {
            throw new RuntimeException('Usuario sin sesion activa.');
        }

        $permissionRepository = new PermissionRepository($pdo);
        $policy = $permissionRepository->policyForUserModule($userId, $hasFullAccess, $moduleSlug);

        if (!($policy['module_access'] ?? false)) {
            throw new RuntimeException('No tienes permisos para este modulo.');
        }

        return $policy;
    }

    public static function can(array $policy, string $scopeKey, string $ability): bool
    {
        $abilityKey = strtolower(trim($ability)) === 'edit' ? 'can_edit' : 'can_view';
        $normalizedScope = trim($scopeKey);

        $scopes = $policy['scopes'] ?? [];
        if (!is_array($scopes)) {
            return false;
        }

        if ($normalizedScope !== '' && isset($scopes[$normalizedScope]) && is_array($scopes[$normalizedScope])) {
            return !empty($scopes[$normalizedScope][$abilityKey]);
        }

        if ($normalizedScope !== 'module' && isset($scopes['module']) && is_array($scopes['module'])) {
            return !empty($scopes['module'][$abilityKey]);
        }

        return false;
    }

    public static function requireScope(array $policy, string $scopeKey, string $ability, ?string $customMessage = null): void
    {
        if (self::can($policy, $scopeKey, $ability)) {
            return;
        }

        $abilityLabel = strtolower(trim($ability)) === 'edit' ? 'edicion' : 'visualizacion';
        $message = $customMessage ?? ('Sin permiso de ' . $abilityLabel . ' para esta seccion.');
        throw new RuntimeException($message);
    }

    /**
     * @param array<int, string> $scopeKeys
     */
    public static function requireAnyScope(array $policy, array $scopeKeys, string $ability, ?string $customMessage = null): void
    {
        foreach ($scopeKeys as $scopeKey) {
            if (self::can($policy, $scopeKey, $ability)) {
                return;
            }
        }

        $abilityLabel = strtolower(trim($ability)) === 'edit' ? 'edicion' : 'visualizacion';
        $message = $customMessage ?? ('Sin permiso de ' . $abilityLabel . ' para esta vista.');
        throw new RuntimeException($message);
    }

    /**
     * @return array<string, mixed>
     */
    public static function publicPolicyPayload(array $policy): array
    {
        $scopes = $policy['scopes'] ?? [];
        if (!is_array($scopes)) {
            $scopes = [];
        }

        return [
            'ok' => true,
            'module_access' => (bool) ($policy['module_access'] ?? false),
            'module_slug' => (string) ($policy['module_slug'] ?? ''),
            'canonical_slug' => (string) ($policy['canonical_slug'] ?? ''),
            'has_full_access' => (bool) ($policy['has_full_access'] ?? false),
            'can_view_any' => (bool) ($policy['can_view_any'] ?? false),
            'can_edit_any' => (bool) ($policy['can_edit_any'] ?? false),
            'scopes' => $scopes,
        ];
    }

    private static function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    /**
     * @return array{id:int,name:string,email:string,avatar_seed:string,is_admin:int,is_super_user:int,is_active:int}|null
     */
    private static function sessionUser(PDO $pdo): ?array
    {
        if (self::$resolvedSessionUser !== null) {
            return self::$resolvedSessionUser;
        }

        self::ensureSession();
        $sessionUser = $_SESSION['auth_user'] ?? null;
        if (!is_array($sessionUser)) {
            return null;
        }

        $userId = (int) ($sessionUser['id'] ?? 0);
        if ($userId <= 0) {
            unset($_SESSION['auth_user']);
            return null;
        }

        $statement = $pdo->prepare(
            'SELECT id, name, email, avatar_seed, is_admin, is_super_user, is_active
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $dbUser = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($dbUser)) {
            unset($_SESSION['auth_user']);
            return null;
        }

        $isActive = (int) ($dbUser['is_active'] ?? 1);
        if ($isActive !== 1) {
            unset($_SESSION['auth_user']);
            return null;
        }

        $avatarSeed = strtolower(trim((string) ($dbUser['avatar_seed'] ?? '')));
        $avatarSeed = preg_replace('/[^a-z0-9]/', '', $avatarSeed) ?? '';
        $avatarSeed = substr($avatarSeed, 0, 32);
        if ($avatarSeed === '') {
            $avatarSeed = substr(sha1((string) ($dbUser['id'] ?? 0) . ':' . (string) ($dbUser['email'] ?? '')), 0, 16);
        }

        self::$resolvedSessionUser = [
            'id' => (int) ($dbUser['id'] ?? 0),
            'name' => (string) ($dbUser['name'] ?? ''),
            'email' => (string) ($dbUser['email'] ?? ''),
            'avatar_seed' => $avatarSeed,
            'is_admin' => (int) ($dbUser['is_admin'] ?? 0),
            'is_super_user' => (int) ($dbUser['is_super_user'] ?? 0),
            'is_active' => $isActive,
        ];

        $_SESSION['auth_user'] = self::$resolvedSessionUser;
        return self::$resolvedSessionUser;
    }
}
