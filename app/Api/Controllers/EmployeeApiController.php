<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiResponse;
use App\Models\OrganizationModel;
use PDO;

final class EmployeeApiController extends BaseApiController
{
    public static function index(): never
    {
        self::requireAccess('employees:read');
        $pdo = self::db();
        $pg  = self::pagination();

        $where  = [];
        $params = [];

        if (!empty($_GET['status'])) {
            $where[]  = 'e.status = ?';
            $params[] = trim((string)$_GET['status']);
        }
        if (!empty($_GET['branch_id'])) {
            $where[]  = 'e.branch_id = ?';
            $params[] = (int)$_GET['branch_id'];
        }
        if (!empty($_GET['q'])) {
            $q        = '%' . trim((string)$_GET['q']) . '%';
            $where[]  = '(e.employee_code LIKE ? OR e.name LIKE ? OR e.email LIKE ?)';
            array_push($params, $q, $q, $q);
        }

        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
        $cStmt    = $pdo->prepare("SELECT COUNT(*) FROM employees e {$whereSql}");
        $cStmt->execute($params);
        $total = (int)$cStmt->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT e.id, e.employee_code, e.name, e.email, e.phone, e.job_title, e.work_mode,
                   e.status, e.is_manager, e.manager_id,
                   b.id AS branch_id, b.code AS branch_code, b.name AS branch_name,
                   d.id AS department_id, d.name AS department_name,
                   (SELECT COUNT(*) FROM asset_assignments aa WHERE aa.employee_id = e.id AND aa.returned_at IS NULL) AS active_assets_count
            FROM employees e
            LEFT JOIN branches b ON b.id = e.branch_id
            LEFT JOIN departments d ON d.id = e.department_id
            {$whereSql}
            ORDER BY e.name ASC
            LIMIT ? OFFSET ?
        ");
        foreach ($params as $i => $v) {
            $stmt->bindValue($i + 1, $v);
        }
        $stmt->bindValue(count($params) + 1, $pg['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $pg['offset'], PDO::PARAM_INT);
        $stmt->execute();

        self::ok($stmt->fetchAll(PDO::FETCH_ASSOC), 200, [
            'page'     => $pg['page'],
            'per_page' => $pg['per_page'],
            'total'    => $total,
        ]);
    }

    public static function show(string $identifier): never
    {
        self::requireAccess('employees:read');
        $pdo = self::db();

        $sql = ctype_digit($identifier)
            ? 'SELECT * FROM employees WHERE id = ? LIMIT 1'
            : 'SELECT * FROM employees WHERE employee_code = ? OR email = ? LIMIT 1';
        $stmt = $pdo->prepare($sql);
        ctype_digit($identifier)
            ? $stmt->execute([(int)$identifier])
            : $stmt->execute([trim($identifier), trim($identifier)]);

        $emp = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$emp) {
            ApiResponse::error("Employee '{$identifier}' not found.", 404, 'EMPLOYEE_NOT_FOUND');
        }

        $aStmt = $pdo->prepare('
            SELECT a.id, a.asset_tag, a.name AS asset_name, a.manufacturer, a.model, a.serial_number,
                   aa.assigned_at, aa.condition_out
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NULL
        ');
        $aStmt->execute([(int)$emp['id']]);
        $emp['assigned_assets'] = $aStmt->fetchAll(PDO::FETCH_ASSOC);

        self::ok($emp);
    }

    public static function store(): never
    {
        $key = self::requireAccess('employees:write', ['Super Admin', 'IT Administrator']);
        $in  = self::jsonBody();

        if (trim((string)($in['name'] ?? '')) === '') {
            ApiResponse::error('Employee name is required.', 422, 'VALIDATION_ERROR');
        }

        $created = OrganizationModel::createEmployee(self::db(), $in);
        if (function_exists('audit')) {
            audit('api_create_employee', 'employee', (int)($created['id'] ?? 0), ['api_key_id' => $key['id']]);
        }

        self::ok($created, 201);
    }

    public static function branches(): never
    {
        self::requireAccess('employees:read');
        $rows = self::db()->query('SELECT id, code, name, country, city, currency_code, address, is_active FROM branches ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        self::ok($rows);
    }

    public static function departments(): never
    {
        self::requireAccess('employees:read');
        $rows = self::db()->query('SELECT id, name, is_active FROM departments ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        self::ok($rows);
    }
}
