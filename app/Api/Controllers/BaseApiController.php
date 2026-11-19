<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiAuthMiddleware;
use App\Api\ApiResponse;
use App\Database;
use PDO;

abstract class BaseApiController
{
    protected static function db(): PDO
    {
        return Database::pdo();
    }

    /**
     * Enforce RBAC role & scope for the API request.
     *
     * @param array<int, string> $allowedRoles
     * @return array<string, mixed>
     */
    protected static function requireAccess(string $scope, array $allowedRoles = []): array
    {
        return ApiAuthMiddleware::authorize($scope, $allowedRoles);
    }

    /**
     * Parse JSON request body (or fallback to $_POST).
     *
     * @return array<string, mixed>
     */
    protected static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                ApiResponse::error('Malformed JSON request body.', 400, 'INVALID_JSON');
            }
            return $decoded;
        }
        return $_POST;
    }

    /**
     * @return array{page: int, per_page: int, offset: int}
     */
    protected static function pagination(): array
    {
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(200, (int)($_GET['per_page'] ?? 50)));
        return [
            'page'     => $page,
            'per_page' => $perPage,
            'offset'   => ($page - 1) * $perPage,
        ];
    }

    /**
     * @param mixed $data
     * @param array<string, mixed> $meta
     */
    protected static function ok($data, int $status = 200, array $meta = []): never
    {
        ApiAuthMiddleware::recordSuccess($status);
        ApiResponse::success($data, $status, $meta);
    }
}
