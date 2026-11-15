<?php

declare(strict_types=1);

namespace App\Controllers;

use PDO;

/**
 * InventoryAuditController
 * 
 * Manages physical branch floor audit sessions (`index`, `createSession`).
 */
final class InventoryAuditController extends BaseController
{
    /**
     * Render the Daily Inventory Verification view (?page=inventory).
     */
    public static function index(): void
    {
        self::requireAuth();

        $pdo      = self::db();
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $sid      = (int)($_GET['session_id'] ?? 0);
        $devices  = [];

        if ($sid > 0) {
            $q = $pdo->prepare('
                SELECT a.id, a.asset_tag, a.name, v.result, v.condition_found
                FROM assets a
                LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.session_id = ?
                WHERE a.branch_id = (SELECT branch_id FROM inventory_sessions WHERE id = ?)
                ORDER BY a.asset_tag
            ');
            $q->execute([$sid, $sid]);
            $devices = $q->fetchAll(PDO::FETCH_ASSOC);
        }

        self::view('inventory/index', [
            'branches' => $branches,
            'sid'      => $sid,
            'devices'  => $devices,
        ], 'Daily Inventory Verification');
    }

    /**
     * Initiate a new physical inventory verification session for a branch (?page=inventory-create).
     */
    public static function createSession(): void
    {
        self::requireAuth();

        $pdo      = self::db();
        $uid      = self::userId();
        $name     = trim((string)($_POST['name'] ?? ''));
        $branchId = (int)($_POST['branch_id'] ?? 0);

        $pdo->prepare("
            INSERT INTO inventory_sessions(name, branch_id, started_by, status, started_at)
            VALUES (?, ?, ?, 'in_progress', NOW())
        ")->execute([$name, $branchId, $uid]);

        $id = (int)$pdo->lastInsertId();
        flash('success', 'Inventory session initiated.');
        redirect(url('inventory', ['session_id' => $id]));
    }
}
