<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\AssetOperationModel;
use App\Services\UploadService;
use App\Services\WarrantySyncService;
use RuntimeException;
use Throwable;

/**
 * AssetOperationController
 *
 * Thin HTTP controller for asset lifecycle operations (transfers, returns, disposals,
 * warranties, and file attachments).
 */
final class AssetOperationController extends BaseController
{
    /**
     * Transfer one or multiple assets between branches and/or reassign custody (?page=transfer-asset).
     */
    public static function transfer(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $redirectTo   = (string)($_POST['redirect_to'] ?? 'asset');
        $toBranchId   = (int)($_POST['to_branch_id'] ?? 0);
        $toEmployeeId = (int)($_POST['to_employee_id'] ?? 0) ?: null;
        $reason       = trim((string)($_POST['reason'] ?? ''));

        $rawIds = $_POST['asset_ids'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = [];
        }
        $singleId = (int)($_POST['asset_id'] ?? 0);
        if ($singleId > 0) {
            $rawIds[] = $singleId;
        }
        $assetIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn(int $v): bool => $v > 0)));

        if (empty($assetIds) || $toBranchId <= 0) {
            flash('danger', 'Valid asset(s) and destination branch are required.');
            redirect($redirectTo === 'transfers' ? url('transfers') : url('asset', ['id' => $singleId]));
            return;
        }

        $done = 0;
        $errs = [];

        foreach ($assetIds as $aid) {
            try {
                $move = AssetOperationModel::transferAsset(
                    self::db(),
                    $aid,
                    $toBranchId,
                    $toEmployeeId,
                    $reason,
                    self::userId()
                );

                audit('transfer', 'asset', $aid, array_merge($move, ['reason' => $reason]));
                $done++;
            } catch (Throwable $e) {
                $errs[] = "Asset #{$aid}: " . $e->getMessage();
            }
        }

        if ($done > 0 && empty($errs)) {
            flash('success', $done === 1 ? 'Asset transferred successfully.' : "{$done} assets transferred successfully.");
        } elseif ($done > 0) {
            flash('warning', "{$done} transferred, " . count($errs) . ' failed: ' . implode(' | ', $errs));
        } else {
            flash('danger', 'Transfer failed: ' . implode(' | ', $errs));
        }

        if ($redirectTo === 'transfers') {
            redirect(url('transfers'));
            return;
        }

        redirect(url('asset', ['id' => $assetIds[0]]));
    }

    /**
     * Check in / return an assigned asset back to the available stock pool (?page=return-asset).
     */
    public static function returnAsset(): void
    {
        self::requireAuth();

        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $assetId      = (int)($_POST['asset_id'] ?? 0);
        $conditionIn  = (string)($_POST['condition_in'] ?? 'good');
        $returnNotes  = !empty($_POST['return_notes']) ? (string)$_POST['return_notes'] : null;

        try {
            AssetOperationModel::returnAssetToStock(
                self::db(),
                $assignmentId,
                $assetId,
                $conditionIn,
                $returnNotes,
                self::userId()
            );

            audit('return', 'asset', $assetId);
            flash('success', 'Asset returned to available pool.');
        } catch (Throwable $e) {
            flash('danger', 'Return failed: ' . $e->getMessage());
        }

        redirect(url('assignments'));
    }

    /**
     * Permanently decommission, retire, or mark an asset as missing/stolen (?page=asset-dispose).
     */
    public static function dispose(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $assetId  = (int)($_POST['asset_id'] ?? 0);
        $method   = (string)($_POST['disposal_method'] ?? 'scrapped');
        $salvage  = is_numeric($_POST['salvage_value'] ?? null) ? (float)$_POST['salvage_value'] : 0.00;
        $currency = strtoupper(trim((string)($_POST['currency'] ?? 'USD'))) ?: 'USD';
        $reason   = trim((string)($_POST['reason'] ?? ''));

        if ($assetId <= 0 || $reason === '') {
            flash('danger', 'Valid asset and disposal justification reason are required.');
            redirect(url('asset', ['id' => $assetId]));
            return;
        }

        try {
            $newStatus = AssetOperationModel::disposeAsset(
                self::db(),
                $assetId,
                $method,
                $salvage,
                $currency,
                $reason,
                self::userId()
            );

            audit('dispose_asset', 'asset', $assetId, ['method' => $method, 'salvage' => $salvage]);
            flash('success', "Asset successfully marked as {$newStatus}.");
        } catch (Throwable $e) {
            flash('danger', 'Disposal failed: ' . $e->getMessage());
        }

        redirect(url('asset', ['id' => $assetId]));
    }

    /**
     * Register a new OEM or extended warranty policy for an asset (?page=warranty-create).
     */
    public static function createWarranty(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $assetId      = (int)($_POST['asset_id'] ?? 0);
        $provider     = trim((string)($_POST['provider'] ?? ''));
        $policyNumber = trim((string)($_POST['policy_number'] ?? ''));
        $startDate    = !empty($_POST['start_date']) ? (string)$_POST['start_date'] : null;
        $expiryDate   = (string)($_POST['expiry_date'] ?? '');
        $notes        = trim((string)($_POST['notes'] ?? ''));

        if ($assetId <= 0 || $expiryDate === '') {
            flash('danger', 'Valid asset and warranty expiry date are required.');
            redirect(url('warranties'));
            return;
        }

        try {
            $wId = AssetOperationModel::createWarranty(
                self::db(),
                $assetId,
                $provider,
                $policyNumber,
                $startDate,
                $expiryDate,
                $notes
            );

            audit('create', 'warranty', $wId, ['asset_id' => $assetId, 'expiry_date' => $expiryDate]);
            flash('success', 'Warranty policy added successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to add warranty: ' . $e->getMessage());
        }

        if (isset($_POST['redirect_to_asset'])) {
            redirect(url('asset', ['id' => $assetId]));
            return;
        }

        redirect(url('warranties'));
    }

    /**
     * Update an existing warranty policy (?page=warranty-update).
     */
    public static function updateWarranty(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $warrantyId   = (int)($_POST['warranty_id'] ?? 0);
        $provider     = trim((string)($_POST['provider'] ?? ''));
        $policyNumber = trim((string)($_POST['policy_number'] ?? ''));
        $startDate    = !empty($_POST['start_date']) ? (string)$_POST['start_date'] : null;
        $expiryDate   = trim((string)($_POST['expiry_date'] ?? ''));
        $notes        = trim((string)($_POST['notes'] ?? ''));

        if ($warrantyId <= 0 || $expiryDate === '') {
            flash('danger', 'Valid warranty record and expiry date are required.');
            redirect(url('warranties'));
            return;
        }

        try {
            AssetOperationModel::updateWarranty(
                self::db(),
                $warrantyId,
                $provider,
                $policyNumber,
                $startDate,
                $expiryDate,
                $notes
            );

            audit('update', 'warranty', $warrantyId, ['expiry_date' => $expiryDate]);
            flash('success', 'Warranty policy updated successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to update warranty: ' . $e->getMessage());
        }

        redirect(url('warranties'));
    }

    /**
     * Delete a warranty policy (?page=warranty-delete).
     */
    public static function deleteWarranty(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $warrantyId = (int)($_POST['warranty_id'] ?? 0);
        if ($warrantyId > 0) {
            try {
                AssetOperationModel::deleteWarranty(self::db(), $warrantyId);
                audit('delete', 'warranty', $warrantyId);
                flash('success', 'Warranty policy removed.');
            } catch (Throwable $e) {
                flash('danger', 'Could not delete warranty: ' . $e->getMessage());
            }
        }

        redirect(url('warranties'));
    }

    /**
     * Export all tracked warranty policies as CSV (?page=warranties-export-csv).
     */
    public static function exportWarrantiesCsv(): void
    {
        self::requireAuth();

        $data       = AssetOperationModel::getWarrantiesData(self::db());
        $warranties = $data['warranties'] ?? [];

        audit('export_warranties_csv', 'warranty', null, ['exported_rows' => count($warranties)]);

        $filename = 'nsg_warranties_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Asset Tag',
            'Legacy Tag',
            'Device Name',
            'Serial Number',
            'Branch',
            'Warranty Provider / OEM',
            'Policy / Contract #',
            'Start Date',
            'Expiry Date',
            'Days Remaining',
            'Coverage Status',
            'Notes',
        ]);

        foreach ($warranties as $w) {
            $days   = (int)($w['days_left'] ?? 0);
            $status = $days < 0 ? 'Expired' : ($days <= 30 ? 'Expiring Soon' : 'Active');

            fputcsv($out, [
                $w['asset_tag'] ?? '',
                $w['previous_asset_tag'] ?? '',
                $w['asset_name'] ?? '',
                $w['serial_number'] ?? '',
                $w['branch_code'] ?? '',
                $w['provider'] ?? 'OEM',
                $w['policy_number'] ?? '',
                $w['start_date'] ?? '',
                $w['expiry_date'] ?? '',
                $days,
                $status,
                $w['notes'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Download sample CSV import template for Warranties (?page=warranties-template).
     */
    public static function downloadWarrantyCsvTemplate(): void
    {
        self::requireAuth();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nsg_warranty_import_template.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['asset_tag', 'serial_number', 'provider', 'policy_number', 'start_date', 'expiry_date', 'notes']);
        fputcsv($out, ['NSG-DHK-100001', '', 'Lenovo Premier Support', 'LEN-PS-88412', '2026-01-15', '2029-01-14', '3-Year On-Site NBD Support']);
        fputcsv($out, ['', 'SN123456789', 'Dell ProSupport', 'DEL-PS-99214', '2026-03-01', '2028-02-28', 'Accidental Damage + Battery Coverage']);
        fclose($out);
        exit;
    }

    /**
     * Process bulk CSV import of warranty policies (?page=warranties-import).
     */
    public static function importWarrantiesCsv(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            flash('danger', 'Please select a valid CSV file to import.');
            redirect(url('warranties'));
            return;
        }

        $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
        if ($handle === false) {
            flash('danger', 'Unable to read uploaded CSV file.');
            redirect(url('warranties'));
            return;
        }

        $rawHeaders = fgetcsv($handle);
        if (!is_array($rawHeaders)) {
            fclose($handle);
            flash('danger', 'Uploaded CSV file is empty.');
            redirect(url('warranties'));
            return;
        }

        $headers = array_map(static function ($h): string {
            $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string)$h) ?? (string)$h;
            return strtolower(trim(str_replace([' ', '-', '#'], ['_', '_', ''], $clean)));
        }, $rawHeaders);

        $parsedRows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if (count(array_filter($line, static fn($v): bool => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $i => $key) {
                if ($key !== '') {
                    $assoc[$key] = trim((string)($line[$i] ?? ''));
                }
            }
            $parsedRows[] = $assoc;
        }
        fclose($handle);

        try {
            $res = AssetOperationModel::importWarrantiesFromCsv(self::db(), $parsedRows);
            audit('import_warranties_csv', 'warranty', null, [
                'inserted' => $res['inserted'],
                'updated'  => $res['updated'],
                'errors'   => count($res['errors']),
            ]);

            $msg = "Warranty import complete: {$res['inserted']} added, {$res['updated']} updated.";
            if (!empty($res['errors'])) {
                $preview = implode(' | ', array_slice($res['errors'], 0, 4));
                flash('warning', $msg . ' Issues: ' . $preview);
            } else {
                flash('success', $msg);
            }
        } catch (Throwable $e) {
            flash('danger', 'Warranty CSV import failed: ' . $e->getMessage());
        }

        redirect(url('warranties'));
    }

    /**
     * Upload a photo, invoice, or supporting document (?page=attachment-upload).
     */
    public static function uploadAttachment(): void
    {
        self::requireAuth();

        $uid        = self::userId();
        $entityType = (string)($_POST['entity_type'] ?? '');
        $entityId   = (int)($_POST['entity_id'] ?? 0);
        $role       = (string)($_POST['file_role'] ?? 'document');

        if (!in_array($entityType, ['asset', 'purchase', 'maintenance'], true) || $entityId <= 0) {
            flash('danger', 'Invalid target entity for attachment.');
            redirect(url('dashboard'));
            return;
        }

        try {
            if (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Please choose a valid file to upload.');
            }

            UploadService::store($_FILES['attachment'], $entityType, $entityId, $role, $uid);
            flash('success', 'File attached successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Upload failed: ' . $e->getMessage());
        }

        if ($entityType === 'asset') {
            redirect(url('asset', ['id' => $entityId]));
            return;
        }
        if ($entityType === 'purchase') {
            redirect(url('purchases'));
            return;
        }

        redirect(url('dashboard'));
    }

    /**
     * Permanently delete an uploaded attachment file and database record (?page=attachment-delete).
     */
    public static function deleteAttachment(): void
    {
        self::requireAuth();

        $uid     = self::userId();
        $attId   = (int)($_POST['attachment_id'] ?? 0);
        $assetId = (int)($_POST['asset_id'] ?? 0);

        try {
            UploadService::delete($attId, $uid);
            flash('success', 'Attachment removed.');
        } catch (Throwable $e) {
            flash('danger', 'Could not delete attachment.');
        }

        redirect(url('asset', ['id' => $assetId]));
    }

    /**
     * Render the Global Asset Transfers Log (?page=transfers).
     */
    public static function transfersView(): void
    {
        self::requireAuth();

        $data = AssetOperationModel::getTransfersPageData(self::db());

        self::view('operations/transfers', $data, 'Global Asset Transfers Log');
    }

    /**
     * Export all inter-branch and custody transfer logs as CSV (?page=transfers-export-csv).
     */
    public static function exportTransfersCsv(): void
    {
        self::requireAuth();

        $rows = AssetOperationModel::getAllTransfers(self::db());
        audit('export_transfers_csv', 'asset_transfer', null, ['exported_rows' => count($rows)]);

        $filename = 'nsg_asset_transfers_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Transfer ID',
            'Date & Time',
            'Asset Tag',
            'Device Name',
            'Serial Number',
            'From Branch',
            'To Branch',
            'Move Type',
            'From Custodian',
            'To Custodian',
            'Reason / Notes',
            'Authorized By',
        ]);

        foreach ($rows as $r) {
            $isInterBranch = (($r['from_code'] ?? '') !== ($r['to_code'] ?? ''));
            fputcsv($out, [
                $r['id'] ?? '',
                $r['transfer_date'] ?? '',
                $r['asset_tag'] ?? '',
                $r['asset_name'] ?? '',
                $r['serial_number'] ?? '',
                $r['from_code'] ?? '',
                $r['to_code'] ?? '',
                $isInterBranch ? 'Inter-Branch Relocation' : 'Custody / Stock Reassignment',
                $r['from_emp'] ?? 'In Stock',
                $r['to_emp'] ?? 'In Stock',
                $r['reason'] ?? '',
                $r['user_name'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Render a printable Hardware Transfer Gate Pass / Movement Slip (?page=transfer-slip&id=X).
     */
    public static function transferSlip(): void
    {
        self::requireAuth();

        $id       = (int)($_GET['id'] ?? 0);
        $transfer = AssetOperationModel::getTransferById(self::db(), $id);

        if (!$transfer) {
            http_response_code(404);
            exit('Transfer record not found.');
        }

        $companyName = (string)setting('app_name', 'Noor Staffing Group');
        require ROOT_PATH . '/app/Views/operations/transfer_slip.php';
        exit;
    }

    /**
     * Auto-fetch PO-linked assets (Laptops, Monitors, Headphones, Keyboards/Mice)
     * and create/sync warranty policies using Admin Panel category durations (?page=warranties-sync-po).
     */
    public static function syncWarrantiesFromPo(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $overwrite      = !empty($_POST['overwrite_existing']);
        $includeAdapter = !empty($_POST['include_laptop_adapter']);

        try {
            $res = WarrantySyncService::syncFromPurchaseOrders(self::db(), $overwrite, $includeAdapter);

            audit('sync_warranties_po', 'warranty', null, $res);

            $msg = "PO Warranty Sync complete ({$res['scanned']} PO-linked assets scanned): "
                . "{$res['inserted']} device warrant" . ($res['inserted'] === 1 ? 'y' : 'ies') . " created";
            if ($res['adapters_created'] > 0) {
                $msg .= ", {$res['adapters_created']} Laptop Charging Adapter warrant" . ($res['adapters_created'] === 1 ? 'y' : 'ies') . " created";
            }
            if ($res['updated'] > 0) {
                $msg .= ", {$res['updated']} updated";
            }
            if ($res['skipped'] > 0) {
                $msg .= " ({$res['skipped']} already synced / skipped)";
            }
            flash('success', $msg . '.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to sync warranties from POs: ' . $e->getMessage());
        }

        redirect(url('warranties'));
    }

    /**
     * Render the Warranty Policies & Expirations view (?page=warranties).
     */
    public static function warrantiesView(): void
    {
        self::requireAuth();

        $activeTab    = trim((string)($_GET['wtab'] ?? 'all'));
        $search       = trim((string)($_GET['q'] ?? ''));
        $branchFilter = trim((string)($_GET['branch'] ?? ''));
        $statusFilter = trim((string)($_GET['status'] ?? ''));
        $page         = max(1, (int)($_GET['wp'] ?? 1));
        $perPage      = max(10, min(100, (int)($_GET['per_page'] ?? 20)));

        $data = WarrantySyncService::getCategorizedWarrantiesData(
            self::db(),
            $activeTab,
            $search,
            $branchFilter,
            $statusFilter,
            $page,
            $perPage
        );

        self::view('operations/warranties', $data, 'Warranty Policies & Expirations');
    }
}
