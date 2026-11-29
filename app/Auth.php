<?php

namespace App;

use App\Services\PermissionService;

final class Auth
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name('NSGASID');
            session_set_cookie_params(['httponly' => true, 'secure' => isset($_SERVER['HTTPS']), 'samesite' => 'Lax']);
            session_start();
        }
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: ' . APP_URL . '/?page=login');
            exit;
        }
    }

    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        if (!in_array(self::user()['role'] ?? '', $roles, true)) {
            http_response_code(403);
            exit('Access denied');
        }
    }

    public static function can(string $permissionKey): bool
    {
        $u = self::user();
        if (!$u) {
            return false;
        }

        $roleName = (string)($u['role'] ?? '');
        if ($roleName === 'Super Admin') {
            return true;
        }

        $pdo    = Database::pdo();
        $roleId = (int)($u['role_id'] ?? 0);

        if ($roleId <= 0 && !empty($u['id'])) {
            $stmt = $pdo->prepare('SELECT role_id FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$u['id']]);
            $roleId = (int)$stmt->fetchColumn();
            if ($roleId > 0) {
                $_SESSION['user']['role_id'] = $roleId;
            }
        }

        return PermissionService::roleHasPermission($pdo, $roleId, $roleName, $permissionKey);
    }

    public static function login(string $email, string $password): bool
    {
        $s = Database::pdo()->prepare('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? AND u.is_active = 1 LIMIT 1');
        $s->execute([$email]);
        $u = $s->fetch();
        if (!$u || empty($u['password_hash']) || !password_verify($password, $u['password_hash'])) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'      => $u['id'],
            'name'    => $u['name'],
            'email'   => $u['email'],
            'role_id' => (int)$u['role_id'],
            'role'    => $u['role'],
        ];
        return true;
    }

    /**
     * Establish session for an OAuth-verified email ONLY if pre-registered & active in `users`.
     */
    public static function loginByVerifiedEmail(string $email, string $provider = ''): ?array
    {
        $s = Database::pdo()->prepare('SELECT u.*, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE LOWER(u.email) = LOWER(?) LIMIT 1');
        $s->execute([trim($email)]);
        $u = $s->fetch();

        if (!$u || (int)$u['is_active'] !== 1) {
            return null;
        }

        $allowedMode = \App\Controllers\OrganizationController::getUserAuthMode((int)$u['id']);
        if ($allowedMode === 'password') {
            return null;
        }
        if ($provider !== '' && $allowedMode !== 'both' && $allowedMode !== $provider) {
            return null;
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'      => $u['id'],
            'name'    => $u['name'],
            'email'   => $u['email'],
            'role_id' => (int)$u['role_id'],
            'role'    => $u['role'],
        ];
        return $_SESSION['user'];
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }
}
