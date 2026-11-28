<?php

declare(strict_types=1);

namespace App\Models;

use App\Controllers\SettingsController;
use App\Services\UploadService;
use PDO;
use RuntimeException;
use Throwable;

final class MaintenanceModel
{
    /**
     * Record or update a physical inventory audit verification check.
     */
    public static function recordVerification(
        PDO $pdo,
        int $sessionId,
        int $assetId,
        string $result,
        string $condFound,
        ?string $notes,
        int $userId
    ): void {
        $pdo->prepare('
            INSERT INTO inventory_verifications(session_id, asset_id, result, condition_found, notes, verified_by, verified_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                result = VALUES(result),
                condition_found = VALUES(condition_found),
                notes = VALUES(notes),
                verified_by = VALUES(verified_by),
                verified_at = NOW()
        ')->execute([$sessionId, $assetId, $result, $condFound, $notes, $userId]);
    }

    /**
     * Open a new maintenance/repair ticket and transition the asset status to 'maintenance'.
     */
    public static function createTicket(PDO $pdo, array $input, int $userId): int
    {
        $assetId     = (int)($input['asset_id'] ?? 0);
        $issue       = trim((string)($input['issue'] ?? ''));
        $desc        = trim((string)($input['description'] ?? ''));
        $status      = in_array($input['status'] ?? 'open', ['open', 'in_progress'], true) ? (string)$input['status'] : 'open';
        $cost        = is_numeric($input['cost'] ?? null) && (float)$input['cost'] > 0 ? (float)$input['cost'] : null;
        $defaultCurr = SettingsController::getBaseCurrency();
        $currency    = strtoupper(trim((string)($input['currency'] ?? $defaultCurr))) ?: $defaultCurr;
        $vendorId    = (int)($input['vendor_id'] ?? 0) ?: null;
        $openedAt    = !empty($input['opened_at']) ? (string)$input['opened_at'] : date('Y-m-d');

        if ($assetId <= 0 || $issue === '') {
            throw new RuntimeException('Asset and Issue Summary are required.');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('
                INSERT INTO maintenance_records(asset_id, issue, description, status, cost, currency, vendor_id, opened_at, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $assetId,
                $issue,
                $desc !== '' ? $desc : null,
                $status,
                $cost,
                $currency,
                $vendorId,
                $openedAt,
                $userId,
            ]);
            $ticketId = (int)$pdo->lastInsertId();

            $pdo->prepare("UPDATE assets SET status = 'maintenance', updated_at = NOW() WHERE id = ?")
                ->execute([$assetId]);

            $pdo->commit();
            return $ticketId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update an active maintenance/repair ticket's status, vendor, cost, currency, or progress notes.
     */
    public static function updateTicket(
        PDO $pdo,
        int $ticketId,
        string $status,
        ?int $vendorId,
        ?float $cost,
        string $currency,
        string $notes
    ): void {
        $validStatuses = ['open', 'in_progress', 'cancelled'];
        if (!in_array($status, $validStatuses, true)) {
            $status = 'in_progress';
        }
        $curr = strtoupper(trim($currency)) ?: SettingsController::getBaseCurrency();

        $pdo->beginTransaction();
        try {
            if ($notes !== '') {
                $stamp = '[' . date('Y-m-d H:i') . '] ' . $notes;
                $stmt  = $pdo->prepare('
                    UPDATE maintenance_records
                    SET status = ?, vendor_id = ?, cost = ?, currency = ?,
                        description = TRIM(BOTH "\n" FROM CONCAT(IFNULL(description, ""), "\n", ?))
                    WHERE id = ?
                ');
                $stmt->execute([$status, $vendorId, $cost, $curr, $stamp, $ticketId]);
            } else {
                $stmt = $pdo->prepare('
                    UPDATE maintenance_records
                    SET status = ?, vendor_id = ?, cost = ?, currency = ?
                    WHERE id = ?
                ');
                $stmt->execute([$status, $vendorId, $cost, $curr, $ticketId]);
            }

            if ($status === 'cancelled') {
                $aStmt = $pdo->prepare('SELECT asset_id FROM maintenance_records WHERE id = ? LIMIT 1');
                $aStmt->execute([$ticketId]);
                $assetId = (int)$aStmt->fetchColumn();
                if ($assetId > 0) {
                    $hasActiveAssign = (int)$pdo->query("SELECT COUNT(*) FROM asset_assignments WHERE asset_id = {$assetId} AND returned_at IS NULL")->fetchColumn();
                    $restoreStatus   = $hasActiveAssign > 0 ? 'assigned' : 'available';
                    $pdo->prepare('UPDATE assets SET status = ?, updated_at = NOW() WHERE id = ?')
                        ->execute([$restoreStatus, $assetId]);
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Close and resolve a maintenance ticket inside a DB transaction,
     * either returning the asset to stock/custodian or retiring it, and storing any invoice upload.
     */
    public static function resolveTicket(
        PDO $pdo,
        int $ticketId,
        int $assetId,
        string $resolution,
        float $finalCost,
        string $notes,
        string $conditionStatus,
        ?array $invoiceFile,
        int $userId
    ): void {
        $pdo->beginTransaction();
        try {
            $closeTicket = $pdo->prepare('
                UPDATE maintenance_records
                SET status = "completed", cost = ?, closed_at = CURDATE(),
                    description = TRIM(BOTH "\n" FROM CONCAT(IFNULL(description, ""), "\n[Closed ", CURDATE(), "]: ", ?))
                WHERE id = ?
            ');
            $closeTicket->execute([$finalCost, $notes !== '' ? $notes : 'Service completed.', $ticketId]);

            if ($resolution === 'irreparable') {
                $upAsset = $pdo->prepare(
                    'UPDATE assets SET status = "retired", condition_status = "damaged", retired_at = NOW(), updated_at = NOW() WHERE id = ?'
                );
                $upAsset->execute([$assetId]);

                $tStmt = $pdo->prepare('SELECT currency FROM maintenance_records WHERE id = ? LIMIT 1');
                $tStmt->execute([$ticketId]);
                $tCurr = strtoupper(trim((string)$tStmt->fetchColumn())) ?: SettingsController::getBaseCurrency();

                $insDisp = $pdo->prepare('
                    INSERT INTO asset_disposals(asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by, created_at)
                    VALUES (?, CURDATE(), "scrapped", 0.00, ?, ?, ?, NOW())
                ');
                $insDisp->execute([$assetId, $tCurr, 'Decommissioned following failed maintenance ticket #' . $ticketId, $userId]);
            } else {
                $hasActiveAssign = (int)$pdo->query("SELECT COUNT(*) FROM asset_assignments WHERE asset_id = {$assetId} AND returned_at IS NULL")->fetchColumn();
                $nextAssetStatus = ($resolution === 'repaired_assigned' || ($resolution === 'repaired' && $hasActiveAssign > 0))
                    ? 'assigned'
                    : 'available';

                $upAsset = $pdo->prepare(
                    'UPDATE assets SET status = ?, condition_status = ?, updated_at = NOW() WHERE id = ?'
                );
                $upAsset->execute([$nextAssetStatus, $conditionStatus, $assetId]);
            }

            if ($invoiceFile !== null && ($invoiceFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                UploadService::store($invoiceFile, 'maintenance', $ticketId, 'invoice', $userId);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Fetch Maintenance & Repair Operations page data (KPIs, active/completed tickets, assets with branches, vendors).
     *
     * @return array<string, mixed>
     */
    public static function getOperationsData(PDO $pdo, string $tab): array
    {
        $assets = $pdo->query("
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.status,
                   b.code AS branch_code, b.currency_code AS branch_currency
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
            WHERE a.status NOT IN ('retired')
            ORDER BY a.asset_tag ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $vendors  = $pdo->query('SELECT id, name, branch_id FROM vendors ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        $branches = $pdo->query('SELECT id, code, name, currency_code FROM branches WHERE is_active = 1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

        $kpiRow = $pdo->query("
            SELECT
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_count,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_count,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_count
            FROM maintenance_records
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        $costRows = $pdo->query("
            SELECT currency, COALESCE(SUM(cost), 0) AS total_cost
            FROM maintenance_records
            WHERE status != 'cancelled' AND cost IS NOT NULL AND cost > 0
            GROUP BY currency
        ")->fetchAll(PDO::FETCH_ASSOC);

        $baseCurr  = SettingsController::getBaseCurrency();
        $rates     = SettingsController::getCurrencyRates();
        $totalSpendBase = 0.0;
        foreach ($costRows as $cr) {
            $cIso = strtoupper(trim((string)($cr['currency'] ?? $baseCurr))) ?: $baseCurr;
            $amt  = (float)$cr['total_cost'];
            if ($cIso === $baseCurr) {
                $totalSpendBase += $amt;
            } elseif (!empty($rates[$cIso]) && (float)$rates[$cIso] > 0) {
                $totalSpendBase += $amt / (float)$rates[$cIso];
            } else {
                $totalSpendBase += $amt;
            }
        }

        $statusWhere = ($tab === 'completed')
            ? "m.status IN ('completed', 'cancelled')"
            : "m.status IN ('open', 'in_progress')";

        $stmt = $pdo->prepare("
            SELECT m.*, a.asset_tag, a.name AS asset_name, a.serial_number,
                   a.branch_id, b.code AS branch_code, b.name AS branch_name,
                   v.name AS vendor_name, u.name AS opener_name,
                   (SELECT id FROM attachments WHERE entity_type = 'maintenance' AND entity_id = m.id ORDER BY id DESC LIMIT 1) AS invoice_att_id
            FROM maintenance_records m
            JOIN assets a ON a.id = m.asset_id
            LEFT JOIN branches b ON b.id = a.branch_id
            LEFT JOIN vendors v ON v.id = m.vendor_id
            LEFT JOIN users u ON u.id = m.created_by
            WHERE {$statusWhere}
            ORDER BY m.id DESC
        ");
        $stmt->execute();
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'assets'         => $assets,
            'vendors'        => $vendors,
            'branches'       => $branches,
            'tickets'        => $tickets,
            'tab'            => $tab,
            'baseCurrency'   => $baseCurr,
            'currencies'     => array_keys($rates),
            'kpis'           => [
                'open'        => (int)($kpiRow['open_count'] ?? 0),
                'in_progress' => (int)($kpiRow['in_progress_count'] ?? 0),
                'completed'   => (int)($kpiRow['completed_count'] ?? 0),
                'spend_base'  => round($totalSpendBase, 2),
            ],
        ];
    }
}
