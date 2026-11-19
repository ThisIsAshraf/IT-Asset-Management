<?php

declare(strict_types=1);

namespace App\Api;

use App\Api\Controllers\AssetApiController;
use App\Api\Controllers\AssignmentApiController;
use App\Api\Controllers\EmployeeApiController;
use App\Api\Controllers\ProcurementApiController;
use App\Api\Controllers\ReportApiController;
use Throwable;

final class ApiRouter
{
    /**
     * Detect if the incoming HTTP request targets /api/v1/* or ?api=/v1/*.
     */
    public static function isApiRequest(): bool
    {
        if (!empty($_GET['api'])) {
            return true;
        }
        $uriPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
        return (bool)preg_match('#/api/v1(?:/|$)#i', $uriPath);
    }

    public static function dispatch(): never
    {
        ApiAuthMiddleware::beginRequest();

        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
            ApiResponse::sendCorsHeaders();
            http_response_code(204);
            exit;
        }

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $route  = self::resolveRoutePath();

        try {
            // Public Health & API Metadata endpoint
            if ($method === 'GET' && ($route === '/v1/health' || $route === '/v1')) {
                ApiResponse::success([
                    'service' => 'NSG IT Asset Management REST API',
                    'version' => 'v1',
                    'status'  => 'operational',
                ]);
            }

            // Assets Endpoints
            if ($route === '/v1/assets' && $method === 'GET') {
                AssetApiController::index();
            }
            if ($route === '/v1/assets' && $method === 'POST') {
                AssetApiController::store();
            }
            if (preg_match('#^/v1/assets/([^/]+)$#', $route, $m)) {
                $identifier = urldecode($m[1]);
                if ($method === 'GET') {
                    AssetApiController::show($identifier);
                }
                if ($method === 'PATCH' || $method === 'PUT') {
                    AssetApiController::update((int)$identifier);
                }
            }

            // Assignments & Custody Endpoints
            if ($route === '/v1/assignments' && $method === 'GET') {
                AssignmentApiController::index();
            }
            if ($route === '/v1/assignments/assign' && $method === 'POST') {
                AssignmentApiController::assign();
            }
            if ($route === '/v1/assignments/return' && $method === 'POST') {
                AssignmentApiController::returnAsset();
            }

            // Employees, Branches & Departments Endpoints
            if ($route === '/v1/employees' && $method === 'GET') {
                EmployeeApiController::index();
            }
            if ($route === '/v1/employees' && $method === 'POST') {
                EmployeeApiController::store();
            }
            if (preg_match('#^/v1/employees/([^/]+)$#', $route, $m) && $method === 'GET') {
                EmployeeApiController::show(urldecode($m[1]));
            }
            if ($route === '/v1/branches' && $method === 'GET') {
                EmployeeApiController::branches();
            }
            if ($route === '/v1/departments' && $method === 'GET') {
                EmployeeApiController::departments();
            }

            // Procurement, Categories & Vendors Endpoints
            if ($route === '/v1/purchases' && $method === 'GET') {
                ProcurementApiController::purchases();
            }
            if ($route === '/v1/vendors' && $method === 'GET') {
                ProcurementApiController::vendors();
            }
            if ($route === '/v1/categories' && $method === 'GET') {
                ProcurementApiController::categories();
            }

            // Reports & Dashboard KPIs
            if ($route === '/v1/reports/summary' && $method === 'GET') {
                ReportApiController::summary();
            }

            ApiResponse::error("Endpoint {$method} {$route} not found.", 404, 'ENDPOINT_NOT_FOUND');
        } catch (Throwable $e) {
            ApiResponse::error($e->getMessage(), 422, 'API_EXCEPTION');
        }
    }

    private static function resolveRoutePath(): string
    {
        if (!empty($_GET['api'])) {
            $raw = '/' . ltrim((string)$_GET['api'], '/');
            return rtrim($raw, '/') ?: '/v1';
        }

        $uriPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
        if (preg_match('#/api(/v1.*)$#i', $uriPath, $m)) {
            return rtrim($m[1], '/') ?: '/v1';
        }

        return '/v1';
    }
}
