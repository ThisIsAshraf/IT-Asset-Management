<?php

declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Services\UploadService;
use Throwable;

/**
 * MaintenanceController
 * 
 * Handles hardware repair/maintenance ticket lifecycle (`index`, `store`, `update`, `resolve`)
 * and physical inventory audit verification logging (`verifyAsset`).
 */
final class MaintenanceController extends BaseController
{
    /**
     * Record a physical inventory audit verification check for an asset (?page=verify-asset).
     */
    public static function verifyAsset(): void
    {
        self::requireAuth();

        $pdo       = self::db();
        $uid       = self::userId();
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $assetId   = (int)($_POST['asset_id'] ?? 0);
        $result    = (string)($_POST['result'] ?? 'verified');
        $condFound = (string)($_POST['condition_found'] ?? 'good');
        $notes     = !empty($_POST['notes']) ? (string)$_POST['notes'] : null;

        $pdo->prepare('
            INSERT INTO inventory_verifications(session_id, asset_id, result, condition_found, notes, verified_by, verified_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                result = VALUES(result),
                condition_found = VALUES(condition_found),
                notes = VALUES(notes),
                verified_by = VALUES(verified_by),
                verified_at = NOW()
        ')->execute([$sessionId, $assetId, $result, $condFound, $notes, $uid]);

        flash('success', 'Verification record updated.');
        redirect(url('inventory', ['session_id' => $sessionId]));
    }

    /**
     * Open a new maintenance/repair ticket and transition asset status to 'maintenance' (?page=maintenance-create).
     */
    public static function store(): void
    {
        self::requireAuth();

        $pdo      = self::db();
        $uid      = self::userId();
        $assetId  = (int)($_POST['asset_id'] ?? 0);
        $issue    = trim((string)($_POST['issue'] ?? ''));
        $desc     = !empty($_POST['description']) ? (string)$_POST['description'] : null;
        $status   = (string)($_POST['status'] ?? 'open');
        $cost     = is_numeric($_POST['cost'] ?? null) ? (float)$_POST['cost'] : null;
        $currency = strtoupper(trim((string)($_POST['currency'] ?? 'USD'))) ?: 'USD';
        $vendorId = (int)($_POST['vendor_id'] ?? 0) ?: null;
        $openedAt = !empty($_POST['opened_at']) ? (string)$_POST['opened_at'] : date('Y-m-d');

        $pdo->prepare('
            INSERT INTO maintenance_records(asset_id, issue, description, status, cost, currency, vendor_id, opened_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([$assetId, $issue, $desc, $status, $cost, $currency, $vendorId, $openedAt, $uid]);

        $pdo->prepare("UPDATE assets SET status = 'maintenance', updated_at = NOW() WHERE id = ?")
            ->execute([$assetId]);

        flash('success', 'Maintenance record created.');
        redirect(url('maintenance'));
    }

    /**
     * Update an active maintenance/repair ticket (?page=maintenance-update).
     */
    public static function update(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo      = self::db();
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $status   = (string)($_POST['status'] ?? 'in_progress');
        $vendorId = (int)($_POST['vendor_id'] ?? 0) ?: null;
        $cost     = is_numeric($_POST['cost'] ?? null) ? (float)$_POST['cost'] : null;
        $notes    = trim((string)($_POST['notes'] ?? ''));

        if ($ticketId <= 0) {
            flash('danger', 'Invalid maintenance record.');
            redirect(url('maintenance'));
            return;
        }

        try {
            $stmt = $pdo->prepare('
                UPDATE maintenance_records
                SET status = ?, vendor_id = ?, cost = ?, description = CONCAT(IFNULL(description, ""), "\n", ?)
                WHERE id = ?
            ');
            $stmt->execute([$status, $vendorId, $cost, $notes !== '' ? date('Y-m-d H:i') . ": {$notes}" : '', $ticketId]);

            audit('update_maintenance', 'maintenance', $ticketId, ['status' => $status, 'cost' => $cost]);
            flash('success', 'Maintenance ticket updated.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to update ticket: ' . $e->getMessage());
        }

        redirect(url('maintenance'));
    }

    /**
     * Close and resolve a maintenance ticket, either returning the asset to stock or decommissioning it (?page=maintenance-resolve).
     */
    public static function resolve(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo        = self::db();
        $uid        = self::userId();
        $ticketId   = (int)($_POST['ticket_id'] ?? 0);
        $assetId    = (int)($_POST['asset_id'] ?? 0);
        $resolution = (string)($_POST['resolution'] ?? 'repaired');
        $finalCost  = is_numeric($_POST['final_cost'] ?? null) ? (float)$_POST['final_cost'] : 0.00;
        $notes      = trim((string)($_POST['completion_notes'] ?? ''));

        if ($ticketId <= 0 || $assetId <= 0) {
            flash('danger', 'Invalid ticket or asset ID.');
            redirect(url('maintenance'));
            return;
        }

        $pdo->beginTransaction();
        try {
            $closeTicket = $pdo->prepare('
                UPDATE maintenance_records
                SET status = "completed", cost = ?, closed_at = CURDATE(), description = CONCAT(IFNULL(description, ""), "\n[Closed ", CURDATE(), "]: ", ?)
                WHERE id = ?
            ');
            $closeTicket->execute([$finalCost, $notes !== '' ? $notes : 'Service completed.', $ticketId]);

            if ($resolution === 'irreparable') {
                $upAsset = $pdo->prepare('UPDATE assets SET status = "retired", condition_status = "damaged", retired_at = NOW(), updated_at = NOW() WHERE id = ?');
                $upAsset->execute([$assetId]);

                $insDisp = $pdo->prepare('
                    INSERT INTO asset_disposals(asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by, created_at)
                    VALUES (?, CURDATE(), "scrapped", 0.00, "USD", ?, ?, NOW())
                ');
                $insDisp->execute([$assetId, 'Decommissioned following failed maintenance ticket #' . $ticketId, $uid]);
            } else {
                $newCondition = (string)($_POST['condition_status'] ?? 'good');
                $upAsset      = $pdo->prepare('UPDATE assets SET status = "available", condition_status = ?, updated_at = NOW() WHERE id = ?');
                $upAsset->execute([$newCondition, $assetId]);
            }

            if (isset($_FILES['invoice']) && $_FILES['invoice']['error'] === UPLOAD_ERR_OK) {
                UploadService::store($_FILES['invoice'], 'maintenance', $ticketId, 'invoice', $uid);
            }

            $pdo->commit();
            audit('resolve_maintenance', 'maintenance', $ticketId, ['resolution' => $resolution, 'final_cost' => $finalCost]);
            flash('success', 'Ticket closed. Asset returned to ' . ($resolution === 'irreparable' ? 'retired' : 'available') . ' pool.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', 'Failed to close ticket: ' . $e->getMessage());
        }

        redirect(url('maintenance'));
    }

    /**
     * Render the Maintenance & Repair Operations screen (?page=maintenance).
     */
    public static function index(): void
    {
        self::requireAuth();

        $pdo         = self::db();
        $assets      = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $vendors     = $pdo->query('SELECT id, name FROM vendors ORDER BY name ASC')->fetchAll();
        $tab         = (string)($_GET['tab'] ?? 'open');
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

        self::view('maintenance/index', [
            'assets'  => $assets,
            'vendors' => $vendors,
            'tickets' => $tickets,
            'tab'     => $tab,
        ], 'Maintenance & Repair Operations');
    }
}
