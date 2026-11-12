<?php

declare(strict_types=1);

namespace App\Controllers;

use PDO;
use App\Router;
use App\UploadService;
use Throwable;

/**
 * MaintenanceController
 * 
 * Handles hardware repair/maintenance ticket creation (`store`) and
 * physical inventory audit verification logging (`verifyAsset`).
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
        $cost     = !empty($_POST['cost']) ? $_POST['cost'] : null;
        $currency = strtoupper(trim((string)($_POST['currency'] ?? 'USD'))) ?: 'USD';
        $openedAt = !empty($_POST['opened_at']) ? (string)$_POST['opened_at'] : date('Y-m-d');

        $pdo->prepare('
            INSERT INTO maintenance_records(asset_id, issue, description, status, cost, currency, opened_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([$assetId, $issue, $desc, $status, $cost, $currency, $openedAt, $uid]);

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
                SET status = ?, vendor_id = ?, cost = ?, notes = CONCAT(IFNULL(notes, ""), "\n", ?), updated_at = NOW()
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
                SET status = "completed", cost = ?, closed_at = NOW(), notes = CONCAT(IFNULL(notes, ""), "\n[Closed ", CURDATE(), "]: ", ?), updated_at = NOW()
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

        Router::layout('Maintenance & Repair Operations', function () use ($assets, $vendors, $tickets, $tab) { ?>
            <div class="row g-4 mb-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Open Repair Ticket</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('maintenance-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Asset to Repair</label>
                                    <select class="form-select" name="asset_id" required>
                                        <option value="">Select Asset...</option>
                                        <?php foreach ($assets as $a): ?>
                                            <option value="<?= $a['id'] ?>"><?= e($a['asset_tag']) ?> — <?= e($a['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Asset status will switch to "maintenance".</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Issue Summary</label>
                                    <input class="form-control" name="issue" placeholder="e.g. Broken screen hinge, fan noise" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Assign Repair Vendor (Optional)</label>
                                    <select class="form-select" name="vendor_id">
                                        <option value="">Internal / In-House Repair</option>
                                        <?php foreach ($vendors as $v): ?>
                                            <option value="<?= $v['id'] ?>"><?= e($v['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-8">
                                        <label class="form-label">Estimated Cost</label>
                                        <input class="form-control" type="number" step="0.01" name="cost" placeholder="0.00">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label">Currency</label>
                                        <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Detailed Notes / Symptoms</label>
                                    <textarea class="form-control" name="description" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Dispatch to Maintenance</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <ul class="nav nav-pills card-header-pills">
                                <li class="nav-item">
                                    <a class="nav-link <?= $tab === 'open' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'open']) ?>">Active Tickets</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link <?= $tab === 'completed' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'completed']) ?>">Resolved History</a>
                                </li>
                            </ul>
                            <span class="badge bg-secondary"><?= count($tickets) ?> Records</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Ticket #</th>
                                        <th>Asset</th>
                                        <th>Issue & Vendor</th>
                                        <th>Cost</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($tickets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No tickets in this view.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($tickets as $t): ?>
                                        <tr>
                                            <td class="font-monospace fw-bold">#<?= $t['id'] ?></td>
                                            <td>
                                                <a href="<?= url('asset', ['id' => $t['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($t['asset_tag']) ?></a>
                                                <div class="small text-secondary"><?= e($t['asset_name']) ?> (<?= e($t['branch_code']) ?>)</div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?= e($t['issue']) ?></div>
                                                <div class="small text-secondary">
                                                    Vendor: <?= e($t['vendor_name'] ?? 'In-House') ?> · Opened <?= e($t['opened_at']) ?>
                                                </div>
                                            </td>
                                            <td><?= $t['cost'] ? e($t['currency'] . ' ' . number_format((float)$t['cost'], 2)) : '—' ?></td>
                                            <td>
                                                <?php
                                                $badgeClass = match ($t['status']) {
                                                    'open' => 'text-bg-warning',
                                                    'in_progress' => 'text-bg-info',
                                                    'completed' => 'text-bg-success',
                                                    'cancelled' => 'text-bg-secondary',
                                                    default => 'text-bg-light',
                                                };
                                                ?>
                                                <span class="badge <?= $badgeClass ?> text-capitalize"><?= e(str_replace('_', ' ', $t['status'])) ?></span>
                                            </td>
                                            <td>
                                                <?php if ($t['status'] !== 'completed' && $t['status'] !== 'cancelled'): ?>
                                                    <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#resolveModal<?= $t['id'] ?>">Resolve</button>
                                                <?php else: ?>
                                                    <?php if ($t['invoice_att_id']): ?>
                                                        <a href="<?= url('attachment', ['id' => $t['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Invoice</a>
                                                    <?php else: ?>
                                                        <span class="text-secondary small">Closed <?= e($t['closed_at'] ?? '') ?></span>
                                                    <?php endif; ?>
                                                <?php endif; ?>

                                                <div class="modal fade" id="resolveModal<?= $t['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title fw-bold">Close Ticket #<?= $t['id'] ?> (<?= e($t['asset_tag']) ?>)</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="post" action="<?= url('maintenance-resolve') ?>" enctype="multipart/form-data">
                                                                <div class="modal-body text-start">
                                                                    <?= csrf_field() ?>
                                                                    <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                                                                    <input type="hidden" name="asset_id" value="<?= $t['asset_id'] ?>">

                                                                    <div class="mb-3">
                                                                        <label class="form-label">Service Outcome</label>
                                                                        <select class="form-select" name="resolution" required>
                                                                            <option value="repaired">Repaired & Functional (Return to Available Pool)</option>
                                                                            <option value="irreparable">Irreparable (Mark as Retired / Scrapped)</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Post-Repair Condition</label>
                                                                        <select class="form-select" name="condition_status">
                                                                            <option value="good" selected>Good</option>
                                                                            <option value="fair">Fair</option>
                                                                            <option value="damaged">Damaged / Flawed</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Final Actual Cost (<?= e($t['currency'] ?? 'USD') ?>)</label>
                                                                        <input class="form-control" type="number" step="0.01" name="final_cost" value="<?= e($t['cost'] ?? '0.00') ?>" required>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Attach Repair Invoice / Receipt (PDF or Image)</label>
                                                                        <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Completion / Work Notes</label>
                                                                        <textarea class="form-control" name="completion_notes" rows="2" placeholder="Summary of work performed..."></textarea>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button class="btn btn-success">Complete & Return Asset</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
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
