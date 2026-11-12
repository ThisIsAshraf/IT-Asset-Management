<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;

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

        Router::layout('Daily Inventory Verification', function () use ($pdo, $branches, $sid) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold">Create Inventory Session</div>
                <div class="card-body">
                    <form method="post" action="<?= url('inventory-create') ?>" class="row g-2">
                        <?= csrf_field() ?>
                        <div class="col-md-5">
                            <input class="form-control" name="name" placeholder="e.g. Dhaka Office - Weekly Floor Audit" required>
                        </div>
                        <div class="col-md-4">
                            <select class="form-select" name="branch_id" required>
                                <option value="">Select Branch...</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-primary w-100">Start Session</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php if ($sid):
                $q = $pdo->prepare('
                    SELECT a.id, a.asset_tag, a.name, v.result, v.condition_found
                    FROM assets a
                    LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.session_id = ?
                    WHERE a.branch_id = (SELECT branch_id FROM inventory_sessions WHERE id = ?)
                    ORDER BY a.asset_tag
                ');
                $q->execute([$sid, $sid]);
            ?>
                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-bold">Floor Devices Verification</div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Asset Tag</th>
                                    <th>Device Name</th>
                                    <th>Current Result</th>
                                    <th>Verify Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($q as $r): ?>
                                    <tr>
                                        <td class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></td>
                                        <td><?= e($r['name']) ?></td>
                                        <td>
                                            <?php if ($r['result']): ?>
                                                <span class="badge text-bg-success text-capitalize"><?= e($r['result']) ?></span>
                                            <?php else: ?>
                                                <span class="badge text-bg-secondary">Unchecked</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form method="post" action="<?= url('verify-asset') ?>" class="d-flex gap-2">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="session_id" value="<?= $sid ?>">
                                                <input type="hidden" name="asset_id" value="<?= $r['id'] ?>">
                                                <select name="result" class="form-select form-select-sm">
                                                    <option value="verified">Verified</option>
                                                    <option value="missing">Missing</option>
                                                    <option value="damaged">Damaged</option>
                                                    <option value="location_mismatch">Location Mismatch</option>
                                                    <option value="assignment_mismatch">Assignment Mismatch</option>
                                                </select>
                                                <button class="btn btn-sm btn-primary">Save</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
<?php });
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
