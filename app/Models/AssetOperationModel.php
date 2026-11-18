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
            $curAsn = $pdo->prepare('
                UPDATE asset_assignments
                SET returned_at = NOW(),
                    condition_in = "damaged",
                    return_notes = CONCAT("Decommissioned/Disposed: ", ?),
                    received_by = ?
                WHERE asset_id = ? AND returned_at IS NULL
            ');
            $curAsn->execute([$reason, $userId, $assetId]);

            $upAst = $pdo->prepare('UPDATE assets SET status = ?, retired_at = NOW(), updated_at = NOW() WHERE id = ?');
            $upAst->execute([$newStatus, $assetId]);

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
     * Fetch all global asset transfer records.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getAllTransfers(PDO $pdo): array
    {
        return $pdo->query('
            SELECT t.*, a.asset_tag, a.name AS asset_name, fb.code AS from_code, tb.code AS to_code,
                   fe.name AS from_emp, te.name AS to_emp, u.name AS user_name
            FROM asset_transfers t
            JOIN assets a ON a.id = t.asset_id
            JOIN branches fb ON fb.id = t.from_branch_id
            JOIN branches tb ON tb.id = t.to_branch_id
            LEFT JOIN employees fe ON fe.id = t.from_employee_id
            LEFT JOIN employees te ON te.id = t.to_employee_id
            JOIN users u ON u.id = t.transferred_by
            ORDER BY t.transfer_date DESC
        ')->fetchAll();
    }

    /**
     * Fetch warranty policies and eligible active assets for the Warranties view.
     *
     * @return array{warranties: array<int, array<string, mixed>>, assets: array<int, array<string, mixed>>}
     */
    public static function getWarrantiesData(PDO $pdo): array
    {
        $assets     = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $warranties = $pdo->query('
            SELECT w.*, a.asset_tag, a.name AS asset_name, b.code AS branch_code,
                   DATEDIFF(w.expiry_date, CURDATE()) AS days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            JOIN branches b ON b.id = a.branch_id
            ORDER BY w.expiry_date ASC
        ')->fetchAll();

        return [
            'warranties' => $warranties,
            'assets'     => $assets,
        ];
    }
}
