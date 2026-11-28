<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\MaintenanceModel;
use Throwable;

/**
 * MaintenanceController
 *
 * Thin HTTP controller for hardware repair/maintenance ticket lifecycle
 * and physical inventory audit verification logging.
 */
final class MaintenanceController extends BaseController
{
    /**
     * Record a physical inventory audit verification check for an asset (?page=verify-asset).
     */
    public static function verifyAsset(): void
    {
        self::requireAuth();

        $sessionId = (int)($_POST['session_id'] ?? 0);
        $assetId   = (int)($_POST['asset_id'] ?? 0);
        $result    = (string)($_POST['result'] ?? 'verified');
        $condFound = (string)($_POST['condition_found'] ?? 'good');
        $notes     = !empty($_POST['notes']) ? (string)$_POST['notes'] : null;

        MaintenanceModel::recordVerification(
            self::db(),
            $sessionId,
            $assetId,
            $result,
            $condFound,
            $notes,
            self::userId()
        );

        flash('success', 'Verification record updated.');
        redirect(url('inventory', ['session_id' => $sessionId]));
    }

    /**
     * Open a new maintenance/repair ticket and transition asset status to 'maintenance' (?page=maintenance-create).
     */
    public static function store(): void
    {
        self::requireAuth();

        try {
            $ticketId = MaintenanceModel::createTicket(self::db(), $_POST, self::userId());
            audit('create_maintenance', 'maintenance', $ticketId, ['asset_id' => (int)($_POST['asset_id'] ?? 0)]);
            flash('success', "Maintenance ticket #{$ticketId} created and asset moved to maintenance.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create maintenance ticket: ' . $e->getMessage());
        }

        redirect(url('maintenance'));
    }

    /**
     * Update an active maintenance/repair ticket (?page=maintenance-update).
     */
    public static function update(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $status   = (string)($_POST['status'] ?? 'in_progress');
        $vendorId = (int)($_POST['vendor_id'] ?? 0) ?: null;
        $cost     = is_numeric($_POST['cost'] ?? null) && $_POST['cost'] !== '' ? (float)$_POST['cost'] : null;
        $currency = strtoupper(trim((string)($_POST['currency'] ?? SettingsController::getBaseCurrency())));
        $notes    = trim((string)($_POST['notes'] ?? ''));

        if ($ticketId <= 0) {
            flash('danger', 'Invalid maintenance record.');
            redirect(url('maintenance'));
            return;
        }

        try {
            MaintenanceModel::updateTicket(self::db(), $ticketId, $status, $vendorId, $cost, $currency, $notes);

            audit('update_maintenance', 'maintenance', $ticketId, ['status' => $status, 'cost' => $cost, 'currency' => $currency]);
            flash('success', "Maintenance ticket #{$ticketId} updated.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to update ticket: ' . $e->getMessage());
        }

        redirect(url('maintenance'));
    }

    /**
     * Close and resolve a maintenance ticket (?page=maintenance-resolve).
     */
    public static function resolve(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $ticketId   = (int)($_POST['ticket_id'] ?? 0);
        $assetId    = (int)($_POST['asset_id'] ?? 0);
        $resolution = (string)($_POST['resolution'] ?? 'repaired');
        $finalCost  = is_numeric($_POST['final_cost'] ?? null) ? (float)$_POST['final_cost'] : 0.00;
        $notes      = trim((string)($_POST['completion_notes'] ?? ''));
        $condition  = (string)($_POST['condition_status'] ?? 'good');

        if ($ticketId <= 0 || $assetId <= 0) {
            flash('danger', 'Invalid ticket or asset ID.');
            redirect(url('maintenance'));
            return;
        }

        try {
            MaintenanceModel::resolveTicket(
                self::db(),
                $ticketId,
                $assetId,
                $resolution,
                $finalCost,
                $notes,
                $condition,
                $_FILES['invoice'] ?? null,
                self::userId()
            );

            audit('resolve_maintenance', 'maintenance', $ticketId, ['resolution' => $resolution, 'final_cost' => $finalCost]);
            flash('success', 'Ticket closed. Asset status updated.');
        } catch (Throwable $e) {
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

        $tab  = (string)($_GET['tab'] ?? 'open');
        $data = MaintenanceModel::getOperationsData(self::db(), $tab);

        self::view('maintenance/index', $data, 'Maintenance & Repair Operations');
    }
}
