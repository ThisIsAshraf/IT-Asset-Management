<?php

namespace App;

use App\Services\PermissionService;

final class Auth
{
    private static ?int $verifiedUserId = null;
    private static bool $verifiedActive = false;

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
        if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
            self::$verifiedUserId = null;
            self::$verifiedActive = false;
            return null;
        }

        $sessionUserId = (int)($_SESSION['user']['id'] ?? 0);
        if ($sessionUserId <= 0) {
            self::clearSession();
            return null;
        }

        if (self::$verifiedUserId === $sessionUserId) {
            return self::$verifiedActive ? $_SESSION['user'] : null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT u.id, u.name, u.email, u.role_id, u.is_active, r.name AS role
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = ?
             LIMIT 1'
        );
        $stmt->execute([$sessionUserId]);
        $row = $stmt->fetch();

        if (!$row || (int)$row['is_active'] !== 1) {
            self::clearSession();
            return null;
        }

        $_SESSION['user'] = [
            'id'      => $row['id'],
            'name'    => $row['name'],
            'email'   => $row['email'],
            'role_id' => (int)$row['role_id'],
            'role'    => $row['role'],
        ];
        self::$verifiedUserId = $sessionUserId;
        self::$verifiedActive = true;

        return $_SESSION['user'];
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
        self::$verifiedUserId = (int)$u['id'];
        self::$verifiedActive = true;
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
        self::$verifiedUserId = (int)$u['id'];
        self::$verifiedActive = true;
        return $_SESSION['user'];
    }

    public static function logout(): void
    {
        self::clearSession();
    }

    private static function clearSession(): void
    {
        self::$verifiedUserId = null;
        self::$verifiedActive = false;
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!headers_sent() && ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?: '/',
                    'domain'   => $params['domain'] ?? '',
                    'secure'   => (bool)($params['secure'] ?? false),
                    'httponly' => (bool)($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]);
            }
            session_destroy();
        }
    }
}
