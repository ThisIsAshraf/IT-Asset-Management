<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiResponse;
use App\Models\AssetModel;
use App\Services\AssetService;
use PDO;

final class AssetApiController extends BaseApiController
{
    public static function index(): never
    {
        self::requireAccess('assets:read');
        $pdo = self::db();
        $pg  = self::pagination();

        $where  = [];
        $params = [];

        if (!empty($_GET['status'])) {
            $where[]  = 'a.status = ?';
            $params[] = trim((string)$_GET['status']);
        }
        if (!empty($_GET['branch_id'])) {
            $where[]  = 'a.branch_id = ?';
            $params[] = (int)$_GET['branch_id'];
        }
        if (!empty($_GET['category_id'])) {
            $where[]  = 'a.category_id = ?';
            $params[] = (int)$_GET['category_id'];
        }
        if (!empty($_GET['q'])) {
            $q        = '%' . trim((string)$_GET['q']) . '%';
            $where[]  = '(a.asset_tag LIKE ? OR a.previous_asset_tag LIKE ? OR a.serial_number LIKE ? OR a.name LIKE ? OR a.manufacturer LIKE ? OR a.model LIKE ?)';
            array_push($params, $q, $q, $q, $q, $q, $q);
        }

        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM assets a {$whereSql}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $sql = "
            SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, a.manufacturer, a.model, a.serial_number,
                   a.status, a.condition_status, a.unit_cost, a.currency, a.useful_life_months,
                   b.id AS branch_id, b.code AS branch_code, b.name AS branch_name,
                   c.id AS category_id, c.code AS category_code, c.name AS category_name,
                   e.id AS employee_id, e.employee_code, e.name AS assigned_to,
                   p.po_number, p.purchase_date, a.created_at, a.updated_at
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            LEFT JOIN purchases p ON p.id = a.purchase_id
            {$whereSql}
            ORDER BY a.id DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $idx => $val) {
            $stmt->bindValue($idx + 1, $val);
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
        self::requireAccess('assets:read');
        $pdo = self::db();

        if (ctype_digit($identifier)) {
            $assetId = (int)$identifier;
        } else {
            $lookup = $pdo->prepare('SELECT id FROM assets WHERE asset_tag = ? OR previous_asset_tag = ? OR serial_number = ? LIMIT 1');
            $lookup->execute([trim($identifier), trim($identifier), trim($identifier)]);
            $assetId = (int)$lookup->fetchColumn();
        }

        if ($assetId <= 0) {
            ApiResponse::error("Asset '{$identifier}' not found.", 404, 'ASSET_NOT_FOUND');
        }

        $detail = AssetModel::getAssetDetailData($pdo, $assetId);
        if (!$detail) {
            ApiResponse::error("Asset '{$identifier}' not found.", 404, 'ASSET_NOT_FOUND');
        }

        self::ok([
            'asset'        => $detail['a'],
            'depreciation' => $detail['deprec'],
            'specs'        => $detail['specs'],
            'warranties'   => $detail['warranties'],
            'transfers'    => $detail['transfers'],
        ]);
    }

    public static function store(): never
    {
        $key = self::requireAccess('assets:write', ['Super Admin', 'IT Administrator']);
        $in  = self::jsonBody();

        $branchId   = (int)($in['branch_id'] ?? 0);
        $categoryId = (int)($in['category_id'] ?? 0);
        $name       = trim((string)($in['name'] ?? ''));

        if ($branchId <= 0 || $categoryId <= 0 || $name === '') {
            ApiResponse::error('branch_id, category_id, and name are required.', 422, 'VALIDATION_ERROR');
        }

        $actorId = (int)($key['created_by'] ?? 1) ?: 1;
        $newId   = AssetService::create($in, $actorId);
        $detail  = AssetModel::getAssetDetailData(self::db(), $newId);

        self::ok($detail['a'] ?? ['id' => $newId], 201);
    }

    public static function update(int $id): never
    {
        $key = self::requireAccess('assets:write', ['Super Admin', 'IT Administrator']);
        if ($id <= 0) {
            ApiResponse::error('Valid numeric asset ID is required.', 422, 'VALIDATION_ERROR');
        }

        $pdo    = self::db();
        $exists = $pdo->prepare('SELECT * FROM assets WHERE id = ? LIMIT 1');
        $exists->execute([$id]);
        $curr = $exists->fetch(PDO::FETCH_ASSOC);
        if (!$curr) {
            ApiResponse::error("Asset #{$id} not found.", 404, 'ASSET_NOT_FOUND');
        }

        $in      = self::jsonBody();
        $allowed = ['name', 'manufacturer', 'model', 'serial_number', 'condition_status', 'unit_cost', 'currency', 'purchase_id', 'notes', 'previous_asset_tag', 'useful_life_months'];
        $sets    = [];
        $vals    = [];

        foreach ($allowed as $col) {
            if (array_key_exists($col, $in)) {
                $sets[] = "`{$col}` = ?";
                $vals[] = $in[$col] === '' ? null : $in[$col];
            }
        }

        if (empty($sets)) {
            ApiResponse::error('No updatable fields supplied.', 422, 'VALIDATION_ERROR');
        }

        $vals[] = $id;
        $pdo->prepare('UPDATE assets SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = ?')->execute($vals);

        if (function_exists('audit')) {
            audit('api_update_asset', 'asset', $id, ['api_key_id' => $key['id'], 'fields' => array_keys($in)]);
        }

        $detail = AssetModel::getAssetDetailData($pdo, $id);
        self::ok($detail['a'] ?? ['id' => $id]);
    }
}
