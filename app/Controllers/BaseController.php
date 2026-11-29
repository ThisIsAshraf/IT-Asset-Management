<?php

namespace App\Controllers;

use App\Auth;
use App\Database;
use PDO;

/**
 * BaseController
 *
 * Core foundation class for all domain controllers in NSG IT Asset Management.
 * Centralizes database access, authentication guards, view rendering, and JSON API responses
 * to eliminate repetitive boilerplate across modular controllers.
 */
abstract class BaseController
{
    /**
     * Retrieve the active PDO database connection.
     */
    protected static function db(): PDO
    {
        return Database::pdo();
    }

    /**
     * Retrieve the currently logged-in user's integer ID.
     */
    protected static function userId(): int
    {
        $user = Auth::user();
        return $user ? (int)($user['id'] ?? 0) : 0;
    }

    /**
     * Enforce that a user is authenticated before executing an action.
     */
    protected static function requireAuth(): void
    {
        Auth::requireLogin();
    }

    /**
     * Enforce role-based access control (RBAC) for restricted actions.
     *
     * @param array<string> $roles Allowed role names (e.g., ['Super Admin', 'IT Administrator'])
     */
    protected static function requireRoles(array $roles): void
    {
        Auth::requireRole($roles);
    }

    /**
     * Enforce granular permission check backed by `permissions` & `role_permissions`.
     */
    protected static function requirePermission(string $permissionKey): void
    {
        Auth::requireLogin();
        if (!Auth::can($permissionKey)) {
            http_response_code(403);
            exit('Access denied: missing permission [' . htmlspecialchars($permissionKey) . ']');
        }
    }

    /**
     * Render a view template wrapped inside the main application layout (`app/Views/layout.php`).
     *
     * @param string $viewPath Relative path inside app/Views/ without .php (e.g., 'settings/index')
     * @param array<string, mixed> $data Associative array of variables extracted into the view scope
     * @param string $pageTitle Browser/Header title for the layout
     */
    protected static function view(string $viewPath, array $data = [], string $pageTitle = ''): void
    {
        $viewFile = ROOT_PATH . '/app/Views/' . ltrim($viewPath, '/') . '.php';
        if (!file_exists($viewFile)) {
            http_response_code(500);
            exit("View template not found: {$viewPath}");
        }

        \App\Router::layout($pageTitle, static function () use ($viewFile, $data): void {
            extract($data, EXTR_SKIP);
            require $viewFile;
        });
    }

    /**
     * Send a standardized JSON response and terminate execution.
     */
    protected static function json(array $payload, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}
