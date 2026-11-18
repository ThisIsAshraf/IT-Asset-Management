<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\AssetOperationModel;
use App\Services\UploadService;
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
     * Transfer an asset between branches and/or reassign custody (?page=transfer-asset).
     */
    public static function transfer(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $assetId      = (int)($_POST['asset_id'] ?? 0);
        $toBranchId   = (int)($_POST['to_branch_id'] ?? 0);
        $toEmployeeId = (int)($_POST['to_employee_id'] ?? 0) ?: null;
        $reason       = trim((string)($_POST['reason'] ?? ''));

        if ($assetId <= 0 || $toBranchId <= 0) {
            flash('danger', 'Valid asset and destination branch are required.');
            redirect(url('asset', ['id' => $assetId]));
            return;
        }

        try {
            $move = AssetOperationModel::transferAsset(
                self::db(),
                $assetId,
                $toBranchId,
                $toEmployeeId,
                $reason,
                self::userId()
            );

            audit('transfer', 'asset', $assetId, array_merge($move, ['reason' => $reason]));
            flash('success', 'Asset transferred successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Transfer failed: ' . $e->getMessage());
        }

        redirect(url('asset', ['id' => $assetId]));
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

        self::view('operations/transfers', [
            'rows' => AssetOperationModel::getAllTransfers(self::db()),
        ], 'Global Asset Transfers Log');
    }

    /**
     * Render the Warranty Policies & Expirations view (?page=warranties).
     */
    public static function warrantiesView(): void
    {
        self::requireAuth();

        $data = AssetOperationModel::getWarrantiesData(self::db());

        self::view('operations/warranties', $data, 'Warranty Policies & Expirations');
    }
}
