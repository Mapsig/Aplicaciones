<?php
declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

final class Auth
{
    private const SESSION_USER_KEY = 'auth_user';
    private AccessLogRepository $accessLogRepository;
    /**
     * @var array{id:int,name:string,email:string,avatar_seed:string,is_admin:int,is_super_user:int,is_active:int}|null
     */
    private ?array $resolvedSessionUser = null;

    public function __construct(private PDO $pdo)
    {
        $this->accessLogRepository = new AccessLogRepository($pdo);
        $this->accessLogRepository->ensureSchema();
    }

    public function attempt(string $email, string $password): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => strtolower(trim($email))]);
        $user = $statement->fetch();

        if (!is_array($user)) {
            $this->safeRecordAccess(null, $email, 'login_failed');
            return false;
        }

        $isActive = isset($user['is_active']) ? (int) $user['is_active'] : 1;
        if ($isActive !== 1) {
            $this->safeRecordAccess((int) ($user['id'] ?? 0), (string) ($user['email'] ?? $email), 'login_inactive');
            return false;
        }

        $storedHash = (string) ($user['password_hash'] ?? '');
        if ($storedHash === '' || !password_verify($password, $storedHash)) {
            $this->safeRecordAccess((int) ($user['id'] ?? 0), (string) ($user['email'] ?? $email), 'login_failed');
            return false;
        }

        $this->login([
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'avatar_seed' => $this->resolveAvatarSeed($user),
            'is_admin' => isset($user['is_admin']) ? (int) $user['is_admin'] : (((int) ($user['id'] ?? 0) === 1) ? 1 : 0),
            'is_super_user' => isset($user['is_super_user']) ? (int) $user['is_super_user'] : 0,
            'is_active' => $isActive,
        ]);
        $this->safeRecordAccess((int) $user['id'], (string) $user['email'], 'login_success');

        return true;
    }

    /**
     * @param array{id:int,name:string,email:string,avatar_seed:string,is_admin:int,is_super_user:int,is_active:int} $user
     */
    private function login(array $user): void
    {
        $_SESSION[self::SESSION_USER_KEY] = $user;
        $this->resolvedSessionUser = $user;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array{id:int,name:string,email:string,avatar_seed:string,is_admin:int,is_super_user:int,is_active:int}|null
     */
    public function user(): ?array
    {
        if ($this->resolvedSessionUser !== null) {
            return $this->resolvedSessionUser;
        }

        $sessionUser = $_SESSION[self::SESSION_USER_KEY] ?? null;
        if (!is_array($sessionUser)) {
            return null;
        }

        $userId = (int) ($sessionUser['id'] ?? 0);
        if ($userId <= 0) {
            unset($_SESSION[self::SESSION_USER_KEY]);
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT id, name, email, avatar_seed, is_admin, is_super_user, is_active
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $freshUser = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($freshUser)) {
            unset($_SESSION[self::SESSION_USER_KEY]);
            return null;
        }

        $isActive = isset($freshUser['is_active']) ? (int) $freshUser['is_active'] : 1;
        if ($isActive !== 1) {
            unset($_SESSION[self::SESSION_USER_KEY]);
            return null;
        }

        $user = [
            'id' => (int) ($freshUser['id'] ?? 0),
            'name' => (string) ($freshUser['name'] ?? ''),
            'email' => (string) ($freshUser['email'] ?? ''),
            'avatar_seed' => $this->resolveAvatarSeed($freshUser),
            'is_admin' => isset($freshUser['is_admin']) ? (int) $freshUser['is_admin'] : (((int) ($freshUser['id'] ?? 0) === 1) ? 1 : 0),
            'is_super_user' => isset($freshUser['is_super_user']) ? (int) $freshUser['is_super_user'] : 0,
            'is_active' => $isActive,
        ];

        $_SESSION[self::SESSION_USER_KEY] = $user;
        $this->resolvedSessionUser = $user;
        return $this->resolvedSessionUser;
    }

    public function logout(): void
    {
        $user = $this->user();
        if (is_array($user)) {
            $this->safeRecordAccess(
                (int) ($user['id'] ?? 0),
                (string) ($user['email'] ?? ''),
                'logout'
            );
        }

        unset($_SESSION[self::SESSION_USER_KEY]);
        $this->resolvedSessionUser = null;
    }

    private function safeRecordAccess(?int $userId, string $email, string $eventKey): void
    {
        try {
            $this->accessLogRepository->record($userId, $email, $eventKey);
        } catch (Throwable $exception) {
            unset($exception);
        }
    }

    /**
     * @param array<string, mixed> $user
     */
    private function resolveAvatarSeed(array $user): string
    {
        $seed = strtolower(trim((string) ($user['avatar_seed'] ?? '')));
        $seed = preg_replace('/[^a-z0-9]/', '', $seed) ?? '';
        $seed = substr($seed, 0, 32);
        if ($seed !== '') {
            return $seed;
        }

        return substr(
            sha1((string) ($user['id'] ?? 0) . ':' . (string) ($user['email'] ?? '')),
            0,
            16
        );
    }
}
