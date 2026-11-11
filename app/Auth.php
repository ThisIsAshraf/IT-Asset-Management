<?php

namespace App;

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
    public static function login(string $email, string $password): bool
    {
        $s = Database::pdo()->prepare('SELECT u.*,r.name role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=? AND u.is_active=1 LIMIT 1');
        $s->execute([$email]);
        $u = $s->fetch();
        if (!$u || !password_verify($password, $u['password_hash'])) return false;
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']];
        return true;
    }
    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }
}
