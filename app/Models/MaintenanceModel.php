<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\UploadService;
use PDO;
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
    public static function createTicket(PDO $pdo, array $input, int $userId): void
    {
        $assetId  = (int)($input['asset_id'] ?? 0);
        $issue    = trim((string)($input['issue'] ?? ''));
        $desc     = !empty($input['description']) ? (string)$input['description'] : null;
        $status   = (string)($input['status'] ?? 'open');
        $cost     = is_numeric($input['cost'] ?? null) ? (float)$input['cost'] : null;
        $currency = strtoupper(trim((string)($input['currency'] ?? 'USD'))) ?: 'USD';
        $vendorId = (int)($input['vendor_id'] ?? 0) ?: null;
        $openedAt = !empty($input['opened_at']) ? (string)$input['opened_at'] : date('Y-m-d');

        $pdo->prepare('
            INSERT INTO maintenance_records(asset_id, issue, description, status, cost, currency, vendor_id, opened_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([$assetId, $issue, $desc, $status, $cost, $currency, $vendorId, $openedAt, $userId]);

        $pdo->prepare("UPDATE assets SET status = 'maintenance', updated_at = NOW() WHERE id = ?")
            ->execute([$assetId]);
    }

    /**
     * Update an active maintenance/repair ticket.
     */
    public static function updateTicket(
        PDO $pdo,
        int $ticketId,
        string $status,
        ?int $vendorId,
        ?float $cost,
        string $notes
    ): void {
        $stmt = $pdo->prepare('
            UPDATE maintenance_records
            SET status = ?, vendor_id = ?, cost = ?, description = CONCAT(IFNULL(description, ""), "\n", ?)
            WHERE id = ?
        ');
        $stmt->execute([
            $status,
            $vendorId,
            $cost,
            $notes !== '' ? date('Y-m-d H:i') . ": {$notes}" : '',
            $ticketId,
        ]);
    }

    /**
     * Close and resolve a maintenance ticket inside a DB transaction,
     * either returning the asset to stock or retiring it, and storing any invoice upload.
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
                SET status = "completed", cost = ?, closed_at = CURDATE(), description = CONCAT(IFNULL(description, ""), "\n[Closed ", CURDATE(), "]: ", ?)
                WHERE id = ?
            ');
            $closeTicket->execute([$finalCost, $notes !== '' ? $notes : 'Service completed.', $ticketId]);

            if ($resolution === 'irreparable') {
                $upAsset = $pdo->prepare(
                    'UPDATE assets SET status = "retired", condition_status = "damaged", retired_at = NOW(), updated_at = NOW() WHERE id = ?'
                );
                $upAsset->execute([$assetId]);

                $insDisp = $pdo->prepare('
                    INSERT INTO asset_disposals(asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by, created_at)
                    VALUES (?, CURDATE(), "scrapped", 0.00, "USD", ?, ?, NOW())
                ');
                $insDisp->execute([$assetId, 'Decommissioned following failed maintenance ticket #' . $ticketId, $userId]);
            } else {
                $upAsset = $pdo->prepare(
                    'UPDATE assets SET status = "available", condition_status = ?, updated_at = NOW() WHERE id = ?'
                );
                $upAsset->execute([$conditionStatus, $assetId]);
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
     * Fetch Maintenance & Repair Operations page data (active/completed tickets, assets, vendors).
     *
     * @return array<string, mixed>
     */
    public static function getOperationsData(PDO $pdo, string $tab): array
    {
        $assets      = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $vendors     = $pdo->query('SELECT id, name FROM vendors ORDER BY name ASC')->fetchAll();
        $statusWhere = ($tab === 'completed') ? "m.status IN ('completed', 'cancelled')" : "m.status IN ('open', 'in_progress')";

        $stmt = $pdo->prepare("
            SELECT m.*, a.asset_tag, a.name AS asset_name, b.code AS branch_code, v.name AS vendor_name, u.name AS opener_name,
                   (SELECT id FROM attachments WHERE entity_type = 'maintenance' AND entity_id = m.id LIMIT 1) AS invoice_att_id
            FROM maintenance_records m
            JOIN assets a ON a.id = m.asset_id
            JOIN branches b ON b.id = a.branch_id
            LEFT JOIN vendors v ON v.id = m.vendor_id
            LEFT JOIN users u ON u.id = m.created_by
            WHERE {$statusWhere}
            ORDER BY m.id DESC
        ");
        $stmt->execute();
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'assets'  => $assets,
            'vendors' => $vendors,
            'tickets' => $tickets,
            'tab'     => $tab,
        ];
    }
}
