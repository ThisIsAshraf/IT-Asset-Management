<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\DepreciationService;
use PDO;
use Throwable;

final class AssetModel
{
    /**
     * Gather complete Asset Detail, straight-line depreciation, specs, warranties,
     * attachments, transfer history, audit trail, and modal dropdown lookups.
     *
     * @return array<string, mixed>|null Returns null if asset ID does not exist.
     */
    public static function getAssetDetailData(PDO $pdo, int $id): ?array
    {
        $s = $pdo->prepare('
            SELECT a.*, c.code AS category_code, b.name AS branch, b.code AS branch_code, c.name AS category,
                   e.name AS employee, e.id AS employee_id, p.po_number, p.purchase_date, v.name AS vendor_name,
                   pat.id AS po_attachment_id, pat.original_name AS po_attachment_name,
                   pat.mime_type AS po_attachment_mime, pat.file_size AS po_attachment_size,
                   pat.created_at AS po_attachment_created_at
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            LEFT JOIN purchases p ON p.id = a.purchase_id
            LEFT JOIN vendors v ON v.id = p.vendor_id
            LEFT JOIN attachments pat ON pat.id = (
                SELECT id FROM attachments
                WHERE entity_type = \'purchase\' AND entity_id = p.id
                ORDER BY id DESC LIMIT 1
            )
            WHERE a.id = ?
        ');
        $s->execute([$id]);
        $a = $s->fetch();

        if (!$a) {
            return null;
        }

        $cost       = (float)($a['unit_cost'] ?? 0);
        $startDate  = $a['purchase_date'] ?: $a['created_at'];
        $customLife = !empty($a['useful_life_months']) ? (int)$a['useful_life_months'] : null;
        $deprec     = DepreciationService::calculate(
            $cost,
            $startDate,
            (int)$a['category_code'],
            (string)($a['condition_status'] ?? 'good'),
            $customLife
        );

        $dispStmt = $pdo->prepare(
            'SELECT d.*, u.name AS user_name FROM asset_disposals d JOIN users u ON u.id = d.authorized_by WHERE d.asset_id = ?'
        );
        $dispStmt->execute([$id]);
        $disposal = $dispStmt->fetch() ?: null;

        $specStmt = $pdo->prepare('
            SELECT d.field_label, d.field_type, v.field_value
            FROM category_spec_definitions d
            LEFT JOIN asset_spec_values v ON v.spec_def_id = d.id AND v.asset_id = ?
            WHERE d.category_id = ?
            ORDER BY d.sort_order, d.id ASC
        ');
        $specStmt->execute([$id, $a['category_id']]);
        $specs = $specStmt->fetchAll();

        $wStmt = $pdo->prepare('SELECT * FROM warranties WHERE asset_id = ? ORDER BY expiry_date DESC');
        $wStmt->execute([$id]);
        $warranties = $wStmt->fetchAll();

        $attStmt = $pdo->prepare(
            'SELECT at.*, u.name AS uploader_name FROM attachments at JOIN users u ON u.id = at.uploaded_by WHERE at.entity_type = "asset" AND at.entity_id = ? ORDER BY at.id DESC'
        );
        $attStmt->execute([$id]);
        $attachments = $attStmt->fetchAll();

        $tStmt = $pdo->prepare('
            SELECT t.*, fb.name AS from_branch_name, fb.code AS from_branch_code,
                   tb.name AS to_branch_name, tb.code AS to_branch_code,
                   fe.name AS from_emp_name, te.name AS to_emp_name, u.name AS user_name
            FROM asset_transfers t
            JOIN branches fb ON fb.id = t.from_branch_id
            JOIN branches tb ON tb.id = t.to_branch_id
            LEFT JOIN employees fe ON fe.id = t.from_employee_id
            LEFT JOIN employees te ON te.id = t.to_employee_id
            JOIN users u ON u.id = t.transferred_by
            WHERE t.asset_id = ?
            ORDER BY t.transfer_date DESC
        ');
        $tStmt->execute([$id]);
        $transfers = $tStmt->fetchAll();

        $assetAuditLogs = self::getAssetAuditLogs($pdo, $id);

        $branches  = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $employees = $pdo->query('SELECT id, name, employee_code FROM employees WHERE status = "active" ORDER BY name')->fetchAll();
        $purchases = $pdo->query('
            SELECT p.id, p.po_number, p.purchase_date, v.name AS vendor_name,
                   (SELECT COUNT(*) FROM attachments pat WHERE pat.entity_type = "purchase" AND pat.entity_id = p.id) AS has_invoice
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            ORDER BY p.purchase_date DESC, p.id DESC
            LIMIT 100
        ')->fetchAll();

        return [
            'a'              => $a,
            'cost'           => $cost,
            'deprec'         => $deprec,
            'disposal'       => $disposal,
            'specs'          => $specs,
            'warranties'     => $warranties,
            'attachments'    => $attachments,
            'transfers'      => $transfers,
            'branches'       => $branches,
            'employees'      => $employees,
            'purchases'      => $purchases,
            'assetAuditLogs' => $assetAuditLogs,
        ];
    }

    /**
     * Fetch recent audit logs related to a single asset ID.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function getAssetAuditLogs(PDO $pdo, int $assetId): array
    {
        try {
            $cols    = $pdo->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
            $typeCol = in_array('entity', $cols, true) ? 'entity'
                : (in_array('entity_type', $cols, true) ? 'entity_type'
                    : (in_array('target_type', $cols, true) ? 'target_type' : null));
            $idCol   = in_array('entity_id', $cols, true) ? 'entity_id'
                : (in_array('target_id', $cols, true) ? 'target_id' : null);
            $metaCol = in_array('metadata', $cols, true) ? 'metadata'
                : (in_array('details', $cols, true) ? 'details' : null);

            $metaSelect = $metaCol ? "al.`{$metaCol}` AS details" : 'NULL AS details';

            if ($typeCol && $idCol) {
                $auditStmt = $pdo->prepare("
                    SELECT al.*, {$metaSelect}, u.name AS user_name
                    FROM audit_logs al
                    LEFT JOIN users u ON u.id = al.user_id
                    WHERE al.`{$typeCol}` = 'asset' AND al.`{$idCol}` = ?
                    ORDER BY al.id DESC
                    LIMIT 30
                ");
                $auditStmt->execute([$assetId]);
                return $auditStmt->fetchAll();
            }

            if ($metaCol) {
                $auditStmt = $pdo->prepare("
                    SELECT al.*, {$metaSelect}, u.name AS user_name
                    FROM audit_logs al
                    LEFT JOIN users u ON u.id = al.user_id
                    WHERE al.`{$metaCol}` LIKE ?
                    ORDER BY al.id DESC
                    LIMIT 30
                ");
                $auditStmt->execute(['%"asset_id":' . $assetId . '%']);
                return $auditStmt->fetchAll();
            }
        } catch (Throwable $e) {
            // Gracefully fall back if audit_logs schema differs
        }

        return [];
    }

    /**
     * Fetch paginated & filtered Asset Register rows plus dropdown filter lists.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getPaginatedRegister(PDO $pdo, array $query): array
    {
        $whereParts = ['1=1'];
        $args       = [];
        $search     = trim((string)($query['q'] ?? ''));
        $status     = trim((string)($query['status'] ?? ''));
        $branchId   = (int)($query['branch_id'] ?? 0);
        $categoryId = (int)($query['category_id'] ?? 0);

        if ($search !== '') {
            $whereParts[] = '(a.asset_tag LIKE ? OR a.previous_asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR a.manufacturer LIKE ? OR a.model LIKE ? OR e.name LIKE ?)';
            $term         = "%{$search}%";
            $args         = array_merge($args, [$term, $term, $term, $term, $term, $term, $term]);
        }

        if ($status !== '' && in_array($status, ['available', 'assigned', 'maintenance', 'retired', 'missing'], true)) {
            $whereParts[] = 'a.status = ?';
            $args[]       = $status;
        } elseif ($status === 'damaged') {
            $whereParts[] = "a.condition_status = 'damaged' AND a.status NOT IN ('retired', 'missing')";
        } elseif ($status === 'repair_damaged') {
            $whereParts[] = "(a.status = 'maintenance' OR (a.condition_status = 'damaged' AND a.status NOT IN ('retired', 'missing')))";
        } elseif ($status === 'retired_missing') {
            $whereParts[] = "a.status IN ('retired', 'missing')";
        }

        if ($branchId > 0) {
            $whereParts[] = 'a.branch_id = ?';
            $args[]       = $branchId;
        }

        if ($categoryId > 0) {
            $whereParts[] = 'a.category_id = ?';
            $args[]       = $categoryId;
        }

        $whereSql = implode(' AND ', $whereParts);

        // Pagination setup (minimum 10, selectable 10 / 20 / 50 / 100)
        $allowedPerPage = [10, 20, 50, 100];
        $rawPerPage     = (int)($query['per_page'] ?? 10);
        $perPage        = in_array($rawPerPage, $allowedPerPage, true) ? $rawPerPage : 10;
        $currentPage    = max(1, (int)($query['p'] ?? 1));

        $countStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM assets a
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            WHERE {$whereSql}
        ");
        $countStmt->execute($args);
        $totalRows  = (int)$countStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset = ($currentPage - 1) * $perPage;

        $s = $pdo->prepare("
            SELECT a.*, b.name AS branch, b.code AS branch_code, c.name AS category, e.name AS employee
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            WHERE {$whereSql}
            ORDER BY a.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ");
        $s->execute($args);
        $rows = $s->fetchAll();

        $branches   = $pdo->query('SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $categories = $pdo->query('SELECT id, code, name FROM asset_categories WHERE is_active = 1 ORDER BY name')->fetchAll();

        $baseFilterParams = array_filter([
            'q'           => $search,
            'status'      => $status,
            'branch_id'   => $branchId > 0 ? (string)$branchId : '',
            'category_id' => $categoryId > 0 ? (string)$categoryId : '',
            'per_page'    => $perPage !== 10 ? (string)$perPage : '',
        ], static fn(string $v): bool => $v !== '');

        return [
            'rows'             => $rows,
            'branches'         => $branches,
            'categories'       => $categories,
            'search'           => $search,
            'statusFilter'     => $status,
            'branchFilter'     => $branchId,
            'categoryFilter'   => $categoryId,
            'totalRows'        => $totalRows,
            'totalPages'       => $totalPages,
            'currentPage'      => $currentPage,
            'perPage'          => $perPage,
            'offset'           => $offset,
            'baseFilterParams' => $baseFilterParams,
        ];
    }

    /**
     * Fetch active branches, categories, and recent POs for the Register Asset form.
     *
     * @return array<string, mixed>
     */
    public static function getCreateFormLookups(PDO $pdo): array
    {
        $branches  = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $cats      = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active = 1 ORDER BY code')->fetchAll();
        $purchases = $pdo->query('
            SELECT p.id, p.po_number, p.purchase_date, v.name AS vendor_name
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            ORDER BY p.purchase_date DESC
            LIMIT 50
        ')->fetchAll();

        return [
            'branches'  => $branches,
            'cats'      => $cats,
            'purchases' => $purchases,
        ];
    }
}
