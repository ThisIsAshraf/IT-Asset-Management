<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\InventoryAuditModel;

/**
 * InventoryAuditController
 *
 * Thin HTTP controller for physical branch floor audit sessions.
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
        $id       = InventoryAuditModel::createSession(self::db(), $name, $branchId, self::userId());

        flash('success', 'Inventory session initiated.');
        redirect(url('inventory', ['session_id' => $id]));
    }
}
