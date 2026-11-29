<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiResponse;
use App\Models\AssignmentModel;
use PDO;
use RuntimeException;
use Throwable;

final class AssignmentApiController extends BaseApiController
{
    public static function index(): never
    {
        self::requireAccess('assignments:read');
        $pdo    = self::db();
        $pg     = self::pagination();
        $active = ($_GET['active_only'] ?? '1') === '1';

        $where = $active ? 'WHERE aa.returned_at IS NULL' : '';
        $total = (int)$pdo->query("SELECT COUNT(*) FROM asset_assignments aa {$where}")->fetchColumn();

        $stmt = $pdo->prepare("
            SELECT aa.id, aa.asset_id, a.asset_tag, a.name AS asset_name, a.manufacturer, a.model, a.serial_number,
                   aa.employee_id, e.employee_code, e.name AS employee_name, e.email AS employee_email,
                   aa.assigned_at, aa.returned_at, aa.condition_out, aa.condition_in, aa.notes, aa.return_notes
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN employees e ON e.id = aa.employee_id
            {$where}
            ORDER BY aa.id DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->bindValue(1, $pg['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(2, $pg['offset'], PDO::PARAM_INT);
        $stmt->execute();

        self::ok($stmt->fetchAll(PDO::FETCH_ASSOC), 200, [
            'page'     => $pg['page'],
            'per_page' => $pg['per_page'],
            'total'    => $total,
        ]);
    }

    public static function assign(): never
    {
        $key = self::requireAccess('assignments:write', ['Super Admin', 'IT Administrator']);
        $in  = self::jsonBody();

        $employeeId = (int)($in['employee_id'] ?? 0);
        $assetIds   = $in['asset_ids'] ?? (isset($in['asset_id']) ? [(int)$in['asset_id']] : []);
        $assetIds   = array_values(array_filter(array_map('intval', is_array($assetIds) ? $assetIds : [])));

        if ($employeeId <= 0 || empty($assetIds)) {
            ApiResponse::error('employee_id and asset_id (or asset_ids array) are required.', 422, 'VALIDATION_ERROR');
        }

        // asset_assignments.assigned_at is DATE NOT NULL
        $rawDate    = trim((string)($in['assigned_at'] ?? ''));
        $assignedAt = $rawDate !== '' ? date('Y-m-d', strtotime($rawDate)) : date('Y-m-d');

        $condOut = strtolower(trim((string)($in['condition_out'] ?? 'good')));
        if (!in_array($condOut, ['new', 'good', 'fair', 'damaged'], true)) {
            $condOut = 'good';
        }

        $notes   = isset($in['notes']) && trim((string)$in['notes']) !== '' ? trim((string)$in['notes']) : null;
        $actorId = (int)($key['created_by'] ?? 1) ?: 1;

        $res = AssignmentModel::assignAssets(self::db(), $employeeId, $assetIds, $assignedAt, $condOut, $notes, $actorId);
        self::ok($res, 201);
    }

    public static function returnAsset(): never
    {
        $key = self::requireAccess('assignments:write', ['Super Admin', 'IT Administrator']);
        $in  = self::jsonBody();

        $assetId   = (int)($in['asset_id'] ?? 0);
        $condition = strtolower(trim((string)($in['condition_in'] ?? 'good')));
        if (!in_array($condition, ['new', 'good', 'fair', 'damaged'], true)) {
            $condition = 'good';
        }
        $returnNotes = trim((string)($in['return_notes'] ?? ($in['notes'] ?? 'Returned via REST API')));
        $actorId     = (int)($key['created_by'] ?? 1) ?: 1;

        if ($assetId <= 0) {
            ApiResponse::error('asset_id is required.', 422, 'VALIDATION_ERROR');
        }

        $pdo = self::db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id FROM asset_assignments WHERE asset_id = ? AND returned_at IS NULL FOR UPDATE');
            $stmt->execute([$assetId]);
            $assignId = (int)$stmt->fetchColumn();
            if ($assignId <= 0) {
                throw new RuntimeException("Asset #{$assetId} has no active assignment to return.");
            }

            $pdo->prepare('UPDATE asset_assignments SET returned_at = NOW(), condition_in = ?, return_notes = ?, received_by = ? WHERE id = ?')
                ->execute([$condition, $returnNotes, $actorId, $assignId]);

            $newStatus = ($condition === 'damaged') ? 'maintenance' : 'available';
            $pdo->prepare('UPDATE assets SET status = ?, condition_status = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$newStatus, $condition, $assetId]);

            $pdo->commit();

            if (function_exists('audit')) {
                audit('api_return_asset', 'asset', $assetId, [
                    'api_key_id'    => $key['id'],
                    'assignment_id' => $assignId,
                    'condition_in'  => $condition,
                ]);
            }

            self::ok(['asset_id' => $assetId, 'assignment_id' => $assignId, 'new_status' => $newStatus]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
