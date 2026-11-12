<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use App\UploadService;
use RuntimeException;
use Throwable;

/**
 * AssetOperationController
 * 
 * Manages transactional asset lifecycle operations and supporting attachments:
 * - Inter-branch relocation & custody transfer (`transfer`)
 * - Custody return & check-in to available pool (`returnAsset`)
 * - Decommissioning, retirement & write-off (`dispose`)
 * - Warranty coverage policy creation (`createWarranty`)
 * - File, photo & invoice attachment management (`uploadAttachment`, `deleteAttachment`)
 */
final class AssetOperationController extends BaseController
{
    /**
     * Transfer an asset between branches and/or reassign custody (?page=transfer-asset).
     * Uses pessimistic row locking (`FOR UPDATE`) to prevent race conditions during moves.
     */
    public static function transfer(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo          = self::db();
        $uid          = self::userId();
        $assetId      = (int)($_POST['asset_id'] ?? 0);
        $toBranchId   = (int)($_POST['to_branch_id'] ?? 0);
        $toEmployeeId = (int)($_POST['to_employee_id'] ?? 0) ?: null;
        $reason       = trim((string)($_POST['reason'] ?? ''));

        if ($assetId <= 0 || $toBranchId <= 0) {
            flash('danger', 'Valid asset and destination branch are required.');
            redirect(url('asset', ['id' => $assetId]));
            return;
        }

        $pdo->beginTransaction();
        try {
            // 1. Lock the asset record and verify it is eligible for transfer
            $stmt = $pdo->prepare('SELECT id, branch_id, status FROM assets WHERE id = ? FOR UPDATE');
            $stmt->execute([$assetId]);
            $asset = $stmt->fetch();

            if (!$asset) {
                throw new RuntimeException('Asset not found.');
            }
            if ($asset['status'] === 'retired') {
                throw new RuntimeException('Cannot transfer retired assets.');
            }

            $fromBranchId = (int)$asset['branch_id'];

            // 2. Check for an active employee custody assignment
            $curAssignStmt = $pdo->prepare('
                SELECT id, employee_id
                FROM asset_assignments
                WHERE asset_id = ? AND returned_at IS NULL
                LIMIT 1 FOR UPDATE
            ');
            $curAssignStmt->execute([$assetId]);
            $activeAssignment = $curAssignStmt->fetch();
            $fromEmployeeId   = $activeAssignment ? (int)$activeAssignment['employee_id'] : null;

            // 3. Close previous assignment if custody is changing or returning to stock
            if ($activeAssignment && $fromEmployeeId !== $toEmployeeId) {
                $closeStmt = $pdo->prepare('
                    UPDATE asset_assignments
                    SET returned_at = NOW(),
                        condition_in = "good",
                        return_notes = CONCAT("Transferred: ", ?),
                        received_by = ?
                    WHERE id = ?
                ');
                $closeStmt->execute([$reason ?: 'Asset transfer', $uid, $activeAssignment['id']]);
            }

            // 4. Open a new custody assignment if transferred directly to an employee
            $newStatus = 'available';
            if ($toEmployeeId !== null) {
                if (!$activeAssignment || $fromEmployeeId !== $toEmployeeId) {
                    $newAssign = $pdo->prepare('
                        INSERT INTO asset_assignments(asset_id, employee_id, assigned_by, assigned_at, condition_out, notes)
                        VALUES (?, ?, ?, CURDATE(), "good", ?)
                    ');
                    $newAssign->execute([$assetId, $toEmployeeId, $uid, 'Assigned via transfer: ' . $reason]);
                }
                $newStatus = 'assigned';
            }

            // 5. Update asset location/status and record immutable transfer history
            $updateAsset = $pdo->prepare('UPDATE assets SET branch_id = ?, status = ?, updated_at = NOW() WHERE id = ?');
            $updateAsset->execute([$toBranchId, $newStatus, $assetId]);

            $transStmt = $pdo->prepare('
                INSERT INTO asset_transfers(asset_id, from_branch_id, to_branch_id, from_employee_id, to_employee_id, transferred_by, transfer_date, reason)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)
            ');
            $transStmt->execute([$assetId, $fromBranchId, $toBranchId, $fromEmployeeId, $toEmployeeId, $uid, $reason ?: null]);

            $pdo->commit();

            audit('transfer', 'asset', $assetId, [
                'from_branch' => $fromBranchId,
                'to_branch'   => $toBranchId,
                'from_emp'    => $fromEmployeeId,
                'to_emp'      => $toEmployeeId,
                'reason'      => $reason,
            ]);

            flash('success', 'Asset transferred successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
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

        $pdo          = self::db();
        $uid          = self::userId();
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        $assetId      = (int)($_POST['asset_id'] ?? 0);
        $conditionIn  = (string)($_POST['condition_in'] ?? 'good');
        $returnNotes  = !empty($_POST['return_notes']) ? (string)$_POST['return_notes'] : null;

        $pdo->beginTransaction();
        try {
            $s = $pdo->prepare('
                UPDATE asset_assignments
                SET returned_at = ?, condition_in = ?, return_notes = ?, received_by = ?
                WHERE id = ? AND returned_at IS NULL
            ');
            $s->execute([date('Y-m-d H:i:s'), $conditionIn, $returnNotes, $uid, $assignmentId]);

            $pdo->prepare("
                UPDATE assets
                SET status = 'available', condition_status = ?, updated_at = NOW()
                WHERE id = ?
            ")->execute([$conditionIn, $assetId]);

            $pdo->commit();

            audit('return', 'asset', $assetId);
            flash('success', 'Asset returned to available pool.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', 'Return failed: ' . $e->getMessage());
        }

        redirect(url('assignments'));
    }

    /**
     * Permanently decommission, retire, or mark an asset as missing/stolen (?page=asset-dispose).
     * Automatically releases any active employee custody assignment.
     */
    public static function dispose(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo       = self::db();
        $uid       = self::userId();
        $assetId   = (int)($_POST['asset_id'] ?? 0);
        $method    = (string)($_POST['disposal_method'] ?? 'scrapped');
        $salvage   = is_numeric($_POST['salvage_value'] ?? null) ? (float)$_POST['salvage_value'] : 0.00;
        $currency  = strtoupper(trim((string)($_POST['currency'] ?? 'USD'))) ?: 'USD';
        $reason    = trim((string)($_POST['reason'] ?? ''));
        $newStatus = ($method === 'lost_stolen') ? 'missing' : 'retired';

        if ($assetId <= 0 || $reason === '') {
            flash('danger', 'Valid asset and disposal justification reason are required.');
            redirect(url('asset', ['id' => $assetId]));
            return;
        }

        $pdo->beginTransaction();
        try {
            // 1. Force-close any active custody assignment
            $curAsn = $pdo->prepare('
                UPDATE asset_assignments
                SET returned_at = NOW(),
                    condition_in = "damaged",
                    return_notes = CONCAT("Decommissioned/Disposed: ", ?),
                    received_by = ?
                WHERE asset_id = ? AND returned_at IS NULL
            ');
            $curAsn->execute([$reason, $uid, $assetId]);

            // 2. Seal the asset status as retired or missing
            $upAst = $pdo->prepare('UPDATE assets SET status = ?, retired_at = NOW(), updated_at = NOW() WHERE id = ?');
            $upAst->execute([$newStatus, $assetId]);

            // 3. Upsert the formal disposal authorization record
            $insDisp = $pdo->prepare('
                INSERT INTO asset_disposals(asset_id, disposal_date, disposal_method, salvage_value, currency, reason, authorized_by, created_at)
                VALUES (?, CURDATE(), ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE
                    disposal_date = VALUES(disposal_date),
                    disposal_method = VALUES(disposal_method),
                    salvage_value = VALUES(salvage_value),
                    reason = VALUES(reason),
                    authorized_by = VALUES(authorized_by)
            ');
            $insDisp->execute([$assetId, $method, $salvage, $currency, $reason, $uid]);

            $pdo->commit();

            audit('dispose_asset', 'asset', $assetId, ['method' => $method, 'salvage' => $salvage]);
            flash('success', "Asset successfully marked as {$newStatus}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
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

        $pdo          = self::db();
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
            $stmt = $pdo->prepare('
                INSERT INTO warranties(asset_id, provider, policy_number, start_date, expiry_date, notes)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $assetId,
                $provider !== '' ? $provider : null,
                $policyNumber !== '' ? $policyNumber : null,
                $startDate,
                $expiryDate,
                $notes !== '' ? $notes : null,
            ]);

            $wId = (int)$pdo->lastInsertId();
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
     * Upload a photo, invoice, or supporting document to an asset, purchase, or maintenance log (?page=attachment-upload).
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

        $pdo  = self::db();
        $rows = $pdo->query('
            SELECT t.*, a.asset_tag, a.name AS asset_name, fb.code AS from_code, tb.code AS to_code,
                   fe.name AS from_emp, te.name AS to_emp, u.name AS user_name
            FROM asset_transfers t
            JOIN assets a ON a.id = t.asset_id
            JOIN branches fb ON fb.id = t.from_branch_id
            JOIN branches tb ON tb.id = t.to_branch_id
            LEFT JOIN employees fe ON fe.id = t.from_employee_id
            LEFT JOIN employees te ON te.id = t.to_employee_id
            JOIN users u ON u.id = t.transferred_by
            ORDER BY t.transfer_date DESC
        ')->fetchAll();

        Router::layout('Global Asset Transfers Log', function () use ($rows) { ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>All Inter-Branch & Custody Transfers</span>
                    <span class="badge bg-secondary"><?= count($rows) ?> Transfers</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Asset Tag & Device</th>
                                <th>Branch Route</th>
                                <th>Custody Route</th>
                                <th>Reason</th>
                                <th>Transferred By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-4">No transfer activity recorded yet.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><?= e($r['transfer_date']) ?></td>
                                    <td>
                                        <a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a>
                                        <div class="small text-secondary"><?= e($r['asset_name']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-light border font-monospace"><?= e($r['from_code']) ?></span>
                                        →
                                        <span class="badge text-bg-dark font-monospace"><?= e($r['to_code']) ?></span>
                                    </td>
                                    <td>
                                        <?= e($r['from_emp'] ?? 'In Stock') ?>
                                        →
                                        <strong><?= e($r['to_emp'] ?? 'In Stock') ?></strong>
                                    </td>
                                    <td><?= e($r['reason'] ?? '—') ?></td>
                                    <td><?= e($r['user_name']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    /**
     * Render the Warranty Policies & Expirations view (?page=warranties).
     */
    public static function warrantiesView(): void
    {
        self::requireAuth();

        $pdo        = self::db();
        $assets     = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $warranties = $pdo->query('
            SELECT w.*, a.asset_tag, a.name AS asset_name, b.code AS branch_code,
                   DATEDIFF(w.expiry_date, CURDATE()) AS days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            JOIN branches b ON b.id = a.branch_id
            ORDER BY w.expiry_date ASC
        ')->fetchAll();

        Router::layout('Warranty Policies & Expirations', function () use ($warranties, $assets) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register Asset Warranty</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('warranty-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Asset</label>
                                    <select class="form-select" name="asset_id" required>
                                        <option value="">Select Asset...</option>
                                        <?php foreach ($assets as $a): ?>
                                            <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Warranty Provider / OEM</label>
                                    <input class="form-control" name="provider" placeholder="e.g. Dell ProSupport, AppleCare">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Policy / Service Contract #</label>
                                    <input class="form-control font-monospace" name="policy_number" placeholder="e.g. DEL-PS-99214">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Start Date</label>
                                    <input class="form-control" type="date" name="start_date">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Expiry Date</label>
                                    <input class="form-control" type="date" name="expiry_date" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Coverage Terms & Notes</label>
                                    <textarea class="form-control" name="notes" rows="2" placeholder="e.g. Next business day on-site repair."></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Warranty Policy</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Tracked Hardware Warranties</span>
                            <span class="badge bg-secondary"><?= count($warranties) ?> Policies</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset Tag</th>
                                        <th>Device</th>
                                        <th>Provider</th>
                                        <th>Policy #</th>
                                        <th>Expiry Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($warranties)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No warranty contracts logged yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($warranties as $w): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $w['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($w['asset_tag']) ?></a></td>
                                            <td><?= e($w['asset_name']) ?> <span class="badge text-bg-light border font-monospace"><?= e($w['branch_code']) ?></span></td>
                                            <td><?= e($w['provider'] ?? 'OEM') ?></td>
                                            <td class="font-monospace small"><?= e($w['policy_number'] ?? '—') ?></td>
                                            <td><?= e($w['expiry_date']) ?></td>
                                            <td>
                                                <?php
                                                $days = (int)$w['days_left'];
                                                if ($days < 0) {
                                                    echo '<span class="badge text-bg-danger">Expired</span>';
                                                } elseif ($days <= 30) {
                                                    echo "<span class=\"badge text-bg-warning\">{$days}d Left</span>";
                                                } else {
                                                    echo '<span class="badge text-bg-success">Active</span>';
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
<?php });
    }
}
