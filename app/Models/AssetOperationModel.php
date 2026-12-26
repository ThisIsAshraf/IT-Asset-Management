<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class AssetOperationModel
{
    /**
     * Atomically transfer an asset between branches and/or reassign custody using FOR UPDATE locks.
     *
     * @return array{from_branch: int, to_branch: int, from_emp: ?int, to_emp: ?int}
     */
    public static function transferAsset(
        PDO $pdo,
        int $assetId,
        int $toBranchId,
        ?int $toEmployeeId,
        string $reason,
        int $userId
    ): array {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id, branch_id, status FROM assets WHERE id = ? FOR UPDATE');
            $stmt->execute([$assetId]);
            $asset = $stmt->fetch();

            if (!$asset) {
                throw new RuntimeException('Asset not found.');
            }
            if ($asset['status'] === 'retired') {
                throw new RuntimeException('Cannot transfer retired assets.');
            }

            $fromBranchId = (int)$asset['branch_id'];

            $curAssignStmt = $pdo->prepare('
                SELECT id, employee_id
                FROM asset_assignments
                WHERE asset_id = ? AND returned_at IS NULL
                LIMIT 1 FOR UPDATE
            ');
            $curAssignStmt->execute([$assetId]);
            $activeAssignment = $curAssignStmt->fetch();
            $fromEmployeeId   = $activeAssignment ? (int)$activeAssignment['employee_id'] : null;

            if ($activeAssignment && $fromEmployeeId !== $toEmployeeId) {
                $closeStmt = $pdo->prepare('
                    UPDATE asset_assignments
                    SET returned_at = NOW(),
                        condition_in = "good",
                        return_notes = CONCAT("Transferred: ", ?),
                        received_by = ?
                    WHERE id = ?
                ');
                $closeStmt->execute([$reason ?: 'Asset transfer', $userId, $activeAssignment['id']]);
            }

            $newStatus = 'available';
            if ($toEmployeeId !== null) {
                if (!$activeAssignment || $fromEmployeeId !== $toEmployeeId) {
                    $newAssign = $pdo->prepare('
                        INSERT INTO asset_assignments(asset_id, employee_id, assigned_by, assigned_at, condition_out, notes)
                        VALUES (?, ?, ?, CURDATE(), "good", ?)
                    ');
                    $newAssign->execute([$assetId, $toEmployeeId, $userId, 'Assigned via transfer: ' . $reason]);
                }
                $newStatus = 'assigned';
            }

            $updateAsset = $pdo->prepare('UPDATE assets SET branch_id = ?, status = ?, updated_at = NOW() WHERE id = ?');
            $updateAsset->execute([$toBranchId, $newStatus, $assetId]);

            $transStmt = $pdo->prepare('
                INSERT INTO asset_transfers(asset_id, from_branch_id, to_branch_id, from_employee_id, to_employee_id, transferred_by, transfer_date, reason)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)
            ');
            $transStmt->execute([$assetId, $fromBranchId, $toBranchId, $fromEmployeeId, $toEmployeeId, $userId, $reason ?: null]);

            $pdo->commit();

            return [
                'from_branch' => $fromBranchId,
                'to_branch'   => $toBranchId,
                'from_emp'    => $fromEmployeeId,
                'to_emp'      => $toEmployeeId,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Check in / return an assigned asset back to the available stock pool.
     */
    public static function returnAssetToStock(
        PDO $pdo,
        int $assignmentId,
        int $assetId,
        string $conditionIn,
        ?string $returnNotes,
        int $userId
    ): void {
        $pdo->beginTransaction();
        try {
            $s = $pdo->prepare('
                UPDATE asset_assignments
                SET returned_at = ?, condition_in = ?, return_notes = ?, received_by = ?
                WHERE id = ? AND returned_at IS NULL
            ');
            $s->execute([date('Y-m-d H:i:s'), $conditionIn, $returnNotes, $userId, $assignmentId]);

            $pdo->prepare("
                UPDATE assets
                SET status = 'available', condition_status = ?, updated_at = NOW()
                WHERE id = ?
            ")->execute([$conditionIn, $assetId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Permanently decommission, retire, or mark an asset as missing/stolen.
     */
    public static function disposeAsset(
        PDO $pdo,
        int $assetId,
        string $method,
        float $salvage,
        string $currency,
        string $reason,
        int $userId
    ): string {
        $newStatus = ($method === 'lost_stolen') ? 'missing' : 'retired';

        $pdo->beginTransaction();
        try {
            $condStmt = $pdo->prepare('SELECT condition_status FROM assets WHERE id = ? LIMIT 1');
            $condStmt->execute([$assetId]);
            $currentCond = strtolower(trim((string)($condStmt->fetchColumn() ?: 'good')));
            $conditionIn = ($method === 'scrapped')
                ? 'damaged'
                : (in_array($currentCond, ['fair', 'damaged'], true) ? $currentCond : 'good');

            $curAsn = $pdo->prepare('
                UPDATE asset_assignments
                SET returned_at = NOW(),
                    condition_in = ?,
                    return_notes = CONCAT("Decommissioned/Disposed: ", ?),
                    received_by = ?
                WHERE asset_id = ? AND returned_at IS NULL
            ');
            $curAsn->execute([$conditionIn, $reason, $userId, $assetId]);

            if ($method === 'scrapped') {
                $upAst = $pdo->prepare("UPDATE assets SET status = ?, condition_status = 'damaged', retired_at = NOW(), updated_at = NOW() WHERE id = ?");
                $upAst->execute([$newStatus, $assetId]);
            } else {
                $upAst = $pdo->prepare('UPDATE assets SET status = ?, retired_at = NOW(), updated_at = NOW() WHERE id = ?');
                $upAst->execute([$newStatus, $assetId]);
            }

            $insDisp = $pdo->prepare('
                INSERT INTO asset_disposals(asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by, created_at)
                VALUES (?, CURDATE(), ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    disposal_date = VALUES(disposal_date),
                    disposal_method = VALUES(disposal_method),
                    salvage_value = VALUES(salvage_value),
                    reason = VALUES(reason),
                    authorized_by = VALUES(authorized_by)
            ');
            $insDisp->execute([$assetId, $method, $salvage, $currency, $reason, $userId]);

            $pdo->commit();
            return $newStatus;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Register a new warranty policy for an asset and return its new ID.
     */
    public static function createWarranty(
        PDO $pdo,
        int $assetId,
        string $provider,
        string $policyNumber,
        ?string $startDate,
        string $expiryDate,
        string $notes
    ): int {
        $stmt = $pdo->prepare('
            INSERT INTO warranties(asset_id, provider, policy_number, start_date, expiry_date, notes)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $assetId,
            $provider !== '' ? $provider : null,
            $policyNumber !== '' ? $policyNumber : null,
            $startDate,
            $expiryDate,
            $notes !== '' ? $notes : null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * Update an existing warranty policy.
     */
    public static function updateWarranty(
        PDO $pdo,
        int $warrantyId,
        string $provider,
        string $policyNumber,
        ?string $startDate,
        string $expiryDate,
        string $notes
    ): void {
        $stmt = $pdo->prepare('
            UPDATE warranties
            SET provider = ?, policy_number = ?, start_date = ?, expiry_date = ?, notes = ?
            WHERE id = ?
        ');
        $stmt->execute([
            $provider !== '' ? $provider : null,
            $policyNumber !== '' ? $policyNumber : null,
            $startDate,
            $expiryDate,
            $notes !== '' ? $notes : null,
            $warrantyId,
        ]);
    }

    /**
     * Delete a warranty policy by ID.
     */
    public static function deleteWarranty(PDO $pdo, int $warrantyId): void
    {
        $stmt = $pdo->prepare('DELETE FROM warranties WHERE id = ?');
        $stmt->execute([$warrantyId]);
    }

    /**
     * Bulk import or update warranty policies from parsed CSV rows.
     * Matches assets by asset_tag, previous_asset_tag, or serial_number.
     *
     * @param array<int, array<string, string>> $rows
     * @return array{inserted: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public static function importWarrantiesFromCsv(PDO $pdo, array $rows): array
    {
        $inserted = 0;
        $updated  = 0;
        $skipped  = 0;
        $errors   = [];

        $findByTag = $pdo->prepare('SELECT id FROM assets WHERE asset_tag = ? OR previous_asset_tag = ? LIMIT 1');
        $findBySn  = $pdo->prepare('SELECT id FROM assets WHERE serial_number = ? LIMIT 1');
        $findExist = $pdo->prepare('
            SELECT id FROM warranties
            WHERE asset_id = ? AND COALESCE(policy_number, "") = ?
            LIMIT 1
        ');

        $insStmt = $pdo->prepare('
            INSERT INTO warranties(asset_id, provider, policy_number, start_date, expiry_date, notes)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $updStmt = $pdo->prepare('
            UPDATE warranties
            SET provider = ?, start_date = ?, expiry_date = ?, notes = ?
            WHERE id = ?
        ');

        foreach ($rows as $idx => $row) {
            $lineNum   = $idx + 2;
            $tag       = trim((string)($row['asset_tag'] ?? ''));
            $serial    = trim((string)($row['serial_number'] ?? ''));
            $provider  = trim((string)($row['provider'] ?? ''));
            $policyNum = trim((string)($row['policy_number'] ?? ''));
            $startRaw  = trim((string)($row['start_date'] ?? ''));
            $expiryRaw = trim((string)($row['expiry_date'] ?? ''));
            $notes     = trim((string)($row['notes'] ?? ''));

            if ($tag === '' && $serial === '') {
                $skipped++;
                continue;
            }

            if ($expiryRaw === '' || strtotime($expiryRaw) === false) {
                $errors[] = "Row {$lineNum}: Invalid or missing expiry_date ('{$expiryRaw}').";
                continue;
            }
            $expiryDate = date('Y-m-d', strtotime($expiryRaw));
            $startDate  = ($startRaw !== '' && strtotime($startRaw) !== false) ? date('Y-m-d', strtotime($startRaw)) : null;

            $assetId = 0;
            if ($tag !== '') {
                $findByTag->execute([$tag, $tag]);
                $assetId = (int)($findByTag->fetchColumn() ?: 0);
            }
            if ($assetId === 0 && $serial !== '') {
                $findBySn->execute([$serial]);
                $assetId = (int)($findBySn->fetchColumn() ?: 0);
            }

            if ($assetId === 0) {
                $ident    = $tag !== '' ? $tag : $serial;
                $errors[] = "Row {$lineNum}: Asset '{$ident}' not found.";
                continue;
            }

            $findExist->execute([$assetId, $policyNum]);
            $existingId = (int)($findExist->fetchColumn() ?: 0);

            if ($existingId > 0) {
                $updStmt->execute([
                    $provider !== '' ? $provider : null,
                    $startDate,
                    $expiryDate,
                    $notes !== '' ? $notes : null,
                    $existingId,
                ]);
                $updated++;
            } else {
                $insStmt->execute([
                    $assetId,
                    $provider !== '' ? $provider : null,
                    $policyNum !== '' ? $policyNum : null,
                    $startDate,
                    $expiryDate,
                    $notes !== '' ? $notes : null,
                ]);
                $inserted++;
            }
        }

        return [
            'inserted' => $inserted,
            'updated'  => $updated,
            'skipped'  => $skipped,
            'errors'   => $errors,
        ];
    }

    /**
     * Fetch all global asset transfer records.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getAllTransfers(PDO $pdo): array
    {
        return $pdo->query('
            SELECT t.*, a.asset_tag, a.previous_asset_tag, a.name AS asset_name, a.serial_number,
                   fb.code AS from_code, fb.name AS from_branch_name,
                   tb.code AS to_code, tb.name AS to_branch_name,
                   fe.name AS from_emp, fe.employee_code AS from_emp_code,
                   te.name AS to_emp, te.employee_code AS to_emp_code,
                   u.name AS user_name
            FROM asset_transfers t
            JOIN assets a ON a.id = t.asset_id
            JOIN branches fb ON fb.id = t.from_branch_id
            JOIN branches tb ON tb.id = t.to_branch_id
            LEFT JOIN employees fe ON fe.id = t.from_employee_id
            LEFT JOIN employees te ON te.id = t.to_employee_id
            JOIN users u ON u.id = t.transferred_by
            ORDER BY t.transfer_date DESC, t.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch transfer history along with active assets, branches, and employees for the Transfers workspace.
     *
     * @return array<string, mixed>
     */
    public static function getTransfersPageData(PDO $pdo): array
    {
        $rows      = self::getAllTransfers($pdo);
        $branches  = $pdo->query('SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);
        $employees = $pdo->query("SELECT id, employee_code, name FROM employees WHERE status = 'active' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $assets    = $pdo->query("
            SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, a.serial_number, a.branch_id, a.status,
                   b.code AS branch_code, e.name AS current_custodian
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            WHERE a.status NOT IN ('retired', 'missing')
            ORDER BY a.asset_tag ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'rows'      => $rows,
            'branches'  => $branches,
            'employees' => $employees,
            'assets'    => $assets,
        ];
    }

    /**
     * Fetch a single transfer record with full branch, asset, and custodian details for slip printing.
     *
     * @return array<string, mixed>|null
     */
    public static function getTransferById(PDO $pdo, int $transferId): ?array
    {
        $stmt = $pdo->prepare('
            SELECT t.*, a.asset_tag, a.previous_asset_tag, a.name AS asset_name,
                   a.manufacturer, a.model, a.serial_number, c.name AS category_name,
                   fb.code AS from_code, fb.name AS from_branch_name,
                   tb.code AS to_code, tb.name AS to_branch_name,
                   fe.name AS from_emp, fe.employee_code AS from_emp_code,
                   te.name AS to_emp, te.employee_code AS to_emp_code,
                   u.name AS user_name
            FROM asset_transfers t
            JOIN assets a ON a.id = t.asset_id
            LEFT JOIN asset_categories c ON c.id = a.category_id
            JOIN branches fb ON fb.id = t.from_branch_id
            JOIN branches tb ON tb.id = t.to_branch_id
            LEFT JOIN employees fe ON fe.id = t.from_employee_id
            LEFT JOIN employees te ON te.id = t.to_employee_id
            JOIN users u ON u.id = t.transferred_by
            WHERE t.id = ?
            LIMIT 1
        ');
        $stmt->execute([$transferId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Fetch warranty policies (paginated), eligible assets with PO metadata, branches, and coverage metrics.
     *
     * @return array<string, mixed>
     */
    public static function getWarrantiesData(PDO $pdo, int $page = 1, int $perPage = 20): array
    {
        $assets = $pdo->query("
            SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, a.manufacturer, a.model, a.serial_number, a.status,
                   c.name AS category_name,
                   b.code AS branch_code,
                   p.po_number, p.purchase_date AS po_purchase_date,
                   v.name AS vendor_name
            FROM assets a
            LEFT JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN branches b ON b.id = a.branch_id
            LEFT JOIN purchases p ON p.id = a.purchase_id
            LEFT JOIN vendors v ON v.id = p.vendor_id
            WHERE a.status NOT IN ('retired')
            ORDER BY a.asset_tag ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        // Compute KPI counts across all warranties before pagination
        $kpiRow = $pdo->query('
            SELECT
                COUNT(*) AS total_policies,
                SUM(CASE WHEN DATEDIFF(expiry_date, CURDATE()) >= 0 THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN DATEDIFF(expiry_date, CURDATE()) BETWEEN 0 AND 30 THEN 1 ELSE 0 END) AS expiring_count,
                SUM(CASE WHEN DATEDIFF(expiry_date, CURDATE()) < 0 THEN 1 ELSE 0 END) AS expired_count
            FROM warranties
        ')->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalPolicies = (int)($kpiRow['total_policies'] ?? 0);
        $perPage       = max(10, min(100, $perPage));
        $totalPages    = max(1, (int)ceil($totalPolicies / $perPage));
        $currentPage   = max(1, min($totalPages, $page));
        $offset        = ($currentPage - 1) * $perPage;

        $wStmt = $pdo->prepare('
            SELECT w.*, a.asset_tag, a.previous_asset_tag, a.name AS asset_name, a.serial_number,
                   c.name AS category_name,
                   b.code AS branch_code, b.name AS branch_name,
                   DATEDIFF(w.expiry_date, CURDATE()) AS days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            LEFT JOIN asset_categories c ON c.id = a.category_id
            JOIN branches b ON b.id = a.branch_id
            ORDER BY w.expiry_date ASC, w.id DESC
            LIMIT :limit OFFSET :offset
        ');
        $wStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $wStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $wStmt->execute();
        $warranties = $wStmt->fetchAll(PDO::FETCH_ASSOC);

        $branches = $pdo->query('SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);

        $uninsuredCount = (int)$pdo->query("
            SELECT COUNT(*)
            FROM assets a
            WHERE a.status NOT IN ('retired', 'missing')
              AND NOT EXISTS (
                  SELECT 1 FROM warranties w WHERE w.asset_id = a.id AND w.expiry_date >= CURDATE()
              )
        ")->fetchColumn();

        $poEligibleCount = (int)$pdo->query("
            SELECT COUNT(*)
            FROM assets a
            JOIN purchases p ON p.id = a.purchase_id
            WHERE a.status NOT IN ('retired')
              AND NOT EXISTS (
                  SELECT 1 FROM warranties w WHERE w.asset_id = a.id AND COALESCE(w.policy_number, '') = p.po_number
              )
        ")->fetchColumn();

        return [
            'warranties'      => $warranties,
            'assets'          => $assets,
            'branches'        => $branches,
            'uninsuredCount'  => $uninsuredCount,
            'poEligibleCount' => $poEligibleCount,
            'totalPolicies'   => $totalPolicies,
            'activeCount'     => (int)($kpiRow['active_count'] ?? 0),
            'expiringCount'   => (int)($kpiRow['expiring_count'] ?? 0),
            'expiredCount'    => (int)($kpiRow['expired_count'] ?? 0),
            'currentPage'     => $currentPage,
            'totalPages'      => $totalPages,
            'perPage'         => $perPage,
        ];
    }
}
