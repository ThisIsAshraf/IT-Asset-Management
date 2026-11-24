<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\InventoryAuditModel;
use Throwable;

/**
 * InventoryAuditController
 *
 * Thin HTTP controller for physical branch floor audit sessions, rapid barcode scanning,
 * reconciliation closeout, and CSV compliance exports.
 */
final class InventoryAuditController extends BaseController
{
    /**
     * Render the Daily Inventory Verification view (?page=inventory).
     */
    public static function index(): void
    {
        self::requireAuth();

        $sid  = (int)($_GET['session_id'] ?? 0);
        $data = InventoryAuditModel::getSessionData(self::db(), $sid);

        self::view('inventory/index', $data, 'Daily Inventory Verification');
    }

    /**
     * Initiate a new physical inventory verification session for a branch (?page=inventory-create).
     */
    public static function createSession(): void
    {
        self::requireAuth();

        $name     = trim((string)($_POST['name'] ?? ''));
        $branchId = (int)($_POST['branch_id'] ?? 0);

        if ($name === '' || $branchId <= 0) {
            flash('danger', 'Session title and branch location are required.');
            redirect(url('inventory'));
            return;
        }

        $id = InventoryAuditModel::createSession(self::db(), $name, $branchId, self::userId());
        audit('create_inventory_session', 'inventory_session', $id, ['name' => $name, 'branch_id' => $branchId]);

        flash('success', 'Inventory audit session initiated.');
        redirect(url('inventory', ['session_id' => $id]));
    }

    /**
     * Rapidly verify an asset inside a session by scanning its tag or serial number (?page=inventory-scan).
     */
    public static function quickScan(): void
    {
        self::requireAuth();

        $sessionId = (int)($_POST['session_id'] ?? 0);
        $code      = trim((string)($_POST['scan_code'] ?? ''));
        $condFound = (string)($_POST['condition_found'] ?? 'good');

        if ($sessionId <= 0 || $code === '') {
            flash('danger', 'Please scan or enter an asset tag or serial number.');
            redirect(url('inventory', ['session_id' => $sessionId]));
            return;
        }

        try {
            $res = InventoryAuditModel::scanAndVerify(self::db(), $sessionId, $code, $condFound, self::userId());
            if ($res['result'] === 'location_mismatch') {
                flash('warning', "Location Mismatch logged: {$res['asset_tag']} ({$res['asset_name']}) belongs to branch {$res['branch_code']}.");
            } else {
                flash('success', "Verified: {$res['asset_tag']} — {$res['asset_name']}.");
            }
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
        }

        redirect(url('inventory', ['session_id' => $sessionId]));
    }

    /**
     * Complete & lock an audit session (?page=inventory-complete).
     */
    public static function completeSession(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $sessionId     = (int)($_POST['session_id'] ?? 0);
        $markMissing   = !empty($_POST['mark_unchecked_missing']);
        $syncAssetStat = !empty($_POST['sync_asset_status_missing']);

        try {
            $marked = InventoryAuditModel::completeSession(
                self::db(),
                $sessionId,
                $markMissing,
                $syncAssetStat,
                self::userId()
            );

            audit('complete_inventory_session', 'inventory_session', $sessionId, [
                'marked_missing' => $marked,
                'synced_assets'  => $syncAssetStat,
            ]);

            $extra = $markMissing ? " ({$marked} unchecked device(s) logged as Missing)" : '';
            flash('success', 'Inventory audit session completed and locked.' . $extra);
        } catch (Throwable $e) {
            flash('danger', 'Could not complete session: ' . $e->getMessage());
        }

        redirect(url('inventory', ['session_id' => $sessionId]));
    }

    /**
     * Export an inventory audit session report as CSV (?page=inventory-export-csv&session_id=X).
     */
    public static function exportCsv(): void
    {
        self::requireAuth();

        $sid     = (int)($_GET['session_id'] ?? 0);
        $data    = InventoryAuditModel::getSessionData(self::db(), $sid);
        $session = $data['session'] ?? null;
        $devices = $data['devices'] ?? [];

        if (!$session) {
            flash('danger', 'Audit session not found.');
            redirect(url('inventory'));
            return;
        }

        audit('export_inventory_csv', 'inventory_session', $sid, ['rows' => count($devices)]);

        $slug     = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$session['name']) ?: 'audit';
        $filename = "nsg_audit_{$slug}_" . date('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Session Name',
            'Branch',
            'Asset Tag',
            'Legacy Tag',
            'Device Name',
            'Category',
            'Serial Number',
            'System Status',
            'Assigned Custodian',
            'Audit Result',
            'Condition Found',
            'Auditor Notes',
            'Verified By',
            'Verified At',
        ]);

        foreach ($devices as $d) {
            fputcsv($out, [
                $session['name'],
                $session['branch_code'] . ' - ' . $session['branch_name'],
                $d['asset_tag'] ?? '',
                $d['previous_asset_tag'] ?? '',
                $d['name'] ?? '',
                $d['category_name'] ?? '',
                $d['serial_number'] ?? '',
                $d['asset_status'] ?? '',
                $d['assigned_to'] ?? 'In Stock',
                $d['result'] ?: 'unchecked',
                $d['condition_found'] ?? '',
                $d['notes'] ?? '',
                $d['verified_by_name'] ?? '',
                $d['verified_at'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }
}