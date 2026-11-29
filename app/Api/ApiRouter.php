<?php

declare(strict_types=1);

namespace App\Api;

use App\Api\Controllers\AssetApiController;
use App\Api\Controllers\AssignmentApiController;
use App\Api\Controllers\EmployeeApiController;
use App\Api\Controllers\ProcurementApiController;
use App\Api\Controllers\ReportApiController;
use PDOException;
use Throwable;

final class ApiRouter
{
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
            if ($method === 'GET' && ($route === '/v1/health' || $route === '/v1')) {
                ApiResponse::success([
                    'service' => 'NSG IT Asset Management REST API',
                    'version' => 'v1',
                    'status'  => 'operational',
                    'spec'    => '/api/v1/openapi.json',
                ]);
            }

            if ($method === 'GET' && $route === '/v1/openapi.json') {
                ApiResponse::sendCorsHeaders();
                http_response_code(200);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(self::openApiSpec(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                exit;
            }

            // Assets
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

            // Assignments
            if ($route === '/v1/assignments' && $method === 'GET') {
                AssignmentApiController::index();
            }
            if ($route === '/v1/assignments/assign' && $method === 'POST') {
                AssignmentApiController::assign();
            }
            if ($route === '/v1/assignments/return' && $method === 'POST') {
                AssignmentApiController::returnAsset();
            }

            // Employees, Branches & Departments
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

            // Procurement, Quote Comparisons, Work Orders, Requisitions & Expenses
            if ($route === '/v1/purchases' && $method === 'GET') {
                ProcurementApiController::purchases();
            }
            if ($route === '/v1/purchases' && $method === 'POST') {
                ProcurementApiController::storePurchase();
            }
            if ($route === '/v1/quote-proposals' && $method === 'GET') {
                ProcurementApiController::quoteProposals();
            }
            if (preg_match('#^/v1/quote-proposals/(\d+)$#', $route, $m) && $method === 'GET') {
                ProcurementApiController::showQuoteProposal((int)$m[1]);
            }
            if ($route === '/v1/work-orders' && $method === 'GET') {
                ProcurementApiController::workOrders();
            }
            if (preg_match('#^/v1/work-orders/(\d+)$#', $route, $m) && $method === 'GET') {
                ProcurementApiController::showWorkOrder((int)$m[1]);
            }
            if ($route === '/v1/requisitions' && $method === 'GET') {
                ProcurementApiController::requisitions();
            }
            if (preg_match('#^/v1/requisitions/(\d+)$#', $route, $m) && $method === 'GET') {
                ProcurementApiController::showRequisition((int)$m[1]);
            }
            if ($route === '/v1/expenses' && $method === 'GET') {
                ProcurementApiController::expenses();
            }
            if (preg_match('#^/v1/expenses/(\d+)$#', $route, $m) && $method === 'GET') {
                ProcurementApiController::showExpense((int)$m[1]);
            }
            if ($route === '/v1/vendors' && $method === 'GET') {
                ProcurementApiController::vendors();
            }
            if ($route === '/v1/categories' && $method === 'GET') {
                ProcurementApiController::categories();
            }

            // Reports
            if ($route === '/v1/reports/summary' && $method === 'GET') {
                ReportApiController::summary();
            }

            ApiResponse::error("Endpoint {$method} {$route} not found.", 404, 'ENDPOINT_NOT_FOUND');
        } catch (PDOException $e) {
            ApiResponse::error('Database error: ' . $e->getMessage(), 500, 'DATABASE_ERROR');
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

    /**
     * @return array<string, mixed>
     */
    private static function openApiSpec(): array
    {
        return [
            'openapi' => '3.1.0',
            'info'    => [
                'title'   => 'NSG IT Asset Management REST API',
                'version' => '1.1.0',
            ],
            'components' => [
                'securitySchemes' => [
                    'BearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
                    'ApiKeyAuth' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key'],
                ],
            ],
            'security' => [['BearerAuth' => []], ['ApiKeyAuth' => []]],
            'paths'    => [
                '/v1/health'               => ['get' => ['summary' => 'Health check', 'security' => []]],
                '/v1/assets'               => ['get' => ['summary' => 'List assets'], 'post' => ['summary' => 'Register asset']],
                '/v1/assets/{idOrTag}'     => ['get' => ['summary' => 'Get asset details'], 'patch' => ['summary' => 'Update asset']],
                '/v1/assignments'          => ['get' => ['summary' => 'List custody assignments']],
                '/v1/assignments/assign'   => ['post' => ['summary' => 'Assign assets to employee']],
                '/v1/assignments/return'   => ['post' => ['summary' => 'Return assigned asset']],
                '/v1/employees'            => ['get' => ['summary' => 'List employees'], 'post' => ['summary' => 'Create employee']],
                '/v1/employees/{idOrCode}' => ['get' => ['summary' => 'Get employee & assigned hardware']],
                '/v1/branches'             => ['get' => ['summary' => 'List branches with ISO currency codes']],
                '/v1/departments'          => ['get' => ['summary' => 'List departments']],
                '/v1/purchases'            => ['get' => ['summary' => 'List purchase orders'], 'post' => ['summary' => 'Create purchase order']],
                '/v1/quote-proposals'      => ['get' => ['summary' => 'List vendor quote comparisons']],
                '/v1/quote-proposals/{id}' => ['get' => ['summary' => 'Get quote comparison matrix & line items']],
                '/v1/work-orders'          => ['get' => ['summary' => 'List vendor work orders']],
                '/v1/work-orders/{id}'     => ['get' => ['summary' => 'Get work order & line items']],
                '/v1/requisitions'         => ['get' => ['summary' => 'List accounts requisitions']],
                '/v1/requisitions/{id}'    => ['get' => ['summary' => 'Get requisition & items']],
                '/v1/expenses'             => ['get' => ['summary' => 'List expense claims']],
                '/v1/expenses/{id}'        => ['get' => ['summary' => 'Get expense claim & items']],
                '/v1/vendors'              => ['get' => ['summary' => 'List vendors']],
                '/v1/categories'           => ['get' => ['summary' => 'List asset categories']],
                '/v1/reports/summary'      => ['get' => ['summary' => 'Executive fleet & valuation KPIs']],
            ],
        ];
    }
}
