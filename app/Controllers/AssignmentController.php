<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use App\Auth;
use RuntimeException;
use Throwable;

/**
 * AssignmentController
 * 
 * Manages corporate hardware custody assignments (`assign`) and printable
 * employee offboarding IT clearance certificates (`clearancePrint`).
 */
final class AssignmentController extends BaseController
{
    /**
     * Check out / assign an available asset to an employee (?page=assign).
     * Uses row-level pessimistic locking (`FOR UPDATE`) to prevent double-assignment.
     */
    public static function assign(): void
    {
        self::requireAuth();

        $pdo        = self::db();
        $uid        = self::userId();
        $assetId    = (int)($_POST['asset_id'] ?? 0);
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $assignedAt = !empty($_POST['assigned_at']) ? (string)$_POST['assigned_at'] : date('Y-m-d');
        $condOut    = (string)($_POST['condition_out'] ?? 'good');
        $notes      = !empty($_POST['notes']) ? (string)$_POST['notes'] : null;

        $pdo->beginTransaction();
        try {
            $a = $pdo->prepare('SELECT status FROM assets WHERE id = ? FOR UPDATE');
            $a->execute([$assetId]);
            $st = $a->fetchColumn();

            if (!$st || $st !== 'available') {
                throw new RuntimeException('Asset is not available.');
            }

            $s = $pdo->prepare('
                INSERT INTO asset_assignments(asset_id, employee_id, assigned_by, assigned_at, condition_out, notes)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $s->execute([$assetId, $employeeId, $uid, $assignedAt, $condOut, $notes]);

            $pdo->prepare("UPDATE assets SET status = 'assigned', updated_at = NOW() WHERE id = ?")
                ->execute([$assetId]);

            $pdo->commit();

            audit('assign', 'asset', $assetId, ['employee_id' => $employeeId]);
            flash('success', 'Asset assigned successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', $e->getMessage());
        }

        redirect(url('assignments'));
    }

    /**
     * Process an employee offboarding batch return and deactivate employee (?page=clearance-batch-return).
     */
    public static function clearanceBatchReturn(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo   = self::db();
        $uid   = self::userId();
        $empId = (int)($_POST['employee_id'] ?? 0);
        $notes = trim((string)($_POST['clearance_notes'] ?? ''));

        if ($empId <= 0) {
            flash('danger', 'Invalid employee specified for clearance.');
            redirect(url('employees'));
            return;
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id, asset_id FROM asset_assignments WHERE employee_id = ? AND returned_at IS NULL FOR UPDATE');
            $stmt->execute([$empId]);
            $assignments = $stmt->fetchAll();

            foreach ($assignments as $asn) {
                $upAsn = $pdo->prepare('
                    UPDATE asset_assignments
                    SET returned_at = NOW(), condition_in = "good", return_notes = CONCAT("Employee clearance: ", ?), received_by = ?
                    WHERE id = ?
                ');
                $upAsn->execute([$notes !== '' ? $notes : 'Offboarding', $uid, $asn['id']]);

                $upAst = $pdo->prepare('UPDATE assets SET status = "available", updated_at = NOW() WHERE id = ?');
                $upAst->execute([$asn['asset_id']]);

                audit('clearance_return', 'asset', (int)$asn['asset_id'], ['employee_id' => $empId]);
            }

            $upEmp = $pdo->prepare('UPDATE employees SET status = "inactive", updated_at = NOW() WHERE id = ?');
            $upEmp->execute([$empId]);

            $pdo->commit();
            audit('employee_clearance_completed', 'employee', $empId, ['returned_count' => count($assignments)]);
            flash('success', 'Clearance complete: ' . count($assignments) . ' devices returned to stock pool.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', 'Clearance failed: ' . $e->getMessage());
        }

        redirect(url('clearance', ['id' => $empId]));
    }

    /**
     * Render the printable IT Asset Clearance & Handover Certificate (?page=clearance-print&id=X).
     */
    public static function clearancePrint(): void
    {
        self::requireAuth();

        $id  = (int)($_GET['id'] ?? 0);
        $pdo = self::db();

        $stmt = $pdo->prepare('
            SELECT e.*, d.name AS department_name, b.name AS branch_name, b.code AS branch_code
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN branches b ON b.id = e.branch_id
            WHERE e.id = ?
        ');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            exit('Employee not found.');
        }

        $hStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, c.name AS category_name, a.serial_number
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            WHERE aa.employee_id = ?
            ORDER BY aa.returned_at DESC
        ');
        $hStmt->execute([$id]);
        $returns = $hStmt->fetchAll();

        $companyName = strtoupper(setting('app_name', 'NOOR STAFFING GROUP'));
?>
        <!doctype html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <title>IT Clearance Certificate — <?= e($emp['name']) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                body {
                    background: #fff;
                    color: #111;
                    font-family: Helvetica, Arial, sans-serif;
                    padding: 40px;
                }

                .border-box {
                    border: 2px solid #222;
                    padding: 30px;
                }

                @media print {
                    .no-print {
                        display: none !important;
                    }

                    body {
                        padding: 0;
                    }
                }
            </style>
        </head>

        <body>
            <div class="no-print mb-4 d-flex justify-content-between">
                <button class="btn btn-primary" onclick="window.print()">Print Certificate</button>
                <button class="btn btn-outline-secondary" onclick="window.close()">Close</button>
            </div>

            <div class="border-box">
                <div class="text-center mb-4">
                    <h2 class="fw-bold mb-1"><?= e($companyName) ?></h2>
                    <h5 class="text-secondary text-uppercase tracking-wide">IT Asset Clearance & Handover Certificate</h5>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6">
                        <div><strong>Employee Name:</strong> <?= e($emp['name']) ?></div>
                        <div><strong>Employee Code:</strong> <span class="font-monospace"><?= e($emp['employee_code']) ?></span></div>
                        <div><strong>Designation:</strong> <?= e($emp['job_title'] ?? 'Staff') ?></div>
                    </div>
                    <div class="col-6 text-end">
                        <div><strong>Branch:</strong> <?= e($emp['branch_name']) ?> (<?= e($emp['branch_code']) ?>)</div>
                        <div><strong>Department:</strong> <?= e($emp['department_name'] ?? '—') ?></div>
                        <div><strong>Clearance Date:</strong> <?= date('F d, Y') ?></div>
                    </div>
                </div>

                <p>
                    This document certifies that the aforementioned employee has surrendered all assigned corporate IT equipment, mobile devices, computing hardware, and accessories listed below. The equipment has been physically verified and logged into company inventory.
                </p>

                <table class="table table-bordered mb-4">
                    <thead>
                        <tr class="table-light">
                            <th>Asset ID</th>
                            <th>Description</th>
                            <th>Serial Number</th>
                            <th>Return Date</th>
                            <th>Condition</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($returns)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary">No recorded company devices were assigned to this employee.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($returns as $r): ?>
                            <tr>
                                <td class="font-monospace fw-bold"><?= e($r['asset_tag']) ?></td>
                                <td><?= e($r['asset_name']) ?> (<?= e($r['category_name']) ?>)</td>
                                <td class="font-monospace"><?= e($r['serial_number'] ?? '—') ?></td>
                                <td><?= e($r['returned_at'] ?? 'Handed over') ?></td>
                                <td><?= ucfirst(e($r['condition_in'] ?? 'Good')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="row mt-5 pt-4">
                    <div class="col-6 text-center">
                        <div style="border-bottom: 1px solid #000; width: 80%; margin: 0 auto 8px auto;"></div>
                        <strong>IT Administrator Signature</strong>
                        <div class="small text-secondary"><?= e(Auth::user()['name'] ?? '') ?></div>
                    </div>
                    <div class="col-6 text-center">
                        <div style="border-bottom: 1px solid #000; width: 80%; margin: 0 auto 8px auto;"></div>
                        <strong>Employee Signature</strong>
                        <div class="small text-secondary"><?= e($emp['name']) ?></div>
                    </div>
                </div>
            </div>
        </body>

        </html>
        <?php
        exit;
    }

    /**
     * Render the Device Assignments view (?page=assignments).
     */
    public static function assignments(): void
    {
        self::requireAuth();

        $pdo       = self::db();
        $assets    = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status = 'available' ORDER BY asset_tag")->fetchAll();
        $employees = $pdo->query("SELECT id, name, employee_code FROM employees WHERE status = 'active' ORDER BY name")->fetchAll();
        $rows      = $pdo->query('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, e.name AS employee, e.id AS employee_id
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN employees e ON e.id = aa.employee_id
            WHERE aa.returned_at IS NULL
            ORDER BY aa.assigned_at DESC
        ')->fetchAll();

        Router::layout('Device Assignments', function () use ($assets, $employees, $rows) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold">Assign Asset to Employee</div>
                <div class="card-body">
                    <form method="post" action="<?= url('assign') ?>">
                        <?= csrf_field() ?>
                        <div class="row g-2">
                            <div class="col-md-5">
                                <select class="form-select" name="asset_id" required>
                                    <option value="">Select Available Asset...</option>
                                    <?php foreach ($assets as $a): ?>
                                        <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <select class="form-select" name="employee_id" required>
                                    <option value="">Select Employee...</option>
                                    <?php foreach ($employees as $e): ?>
                                        <option value="<?= $e['id'] ?>"><?= e($e['name'] . ' (' . $e['employee_code'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button class="btn btn-primary w-100">Assign Device</button>
                            </div>
                        </div>
                        <input type="hidden" name="assigned_at" value="<?= date('Y-m-d') ?>">
                    </form>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold">Active Device Assignments</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Asset</th>
                                <th>Employee</th>
                                <th>Assigned Date</th>
                                <th>Condition</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a> — <?= e($r['asset_name']) ?></td>
                                    <td><a href="<?= url('employee', ['id' => $r['employee_id']]) ?>"><?= e($r['employee']) ?></a></td>
                                    <td><?= e($r['assigned_at']) ?></td>
                                    <td><span class="badge text-bg-light border"><?= e($r['condition_out']) ?></span></td>
                                    <td>
                                        <form method="post" action="<?= url('return-asset') ?>" class="d-flex gap-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="assignment_id" value="<?= $r['id'] ?>">
                                            <input type="hidden" name="asset_id" value="<?= $r['asset_id'] ?>">
                                            <select name="condition_in" class="form-select form-select-sm">
                                                <option value="good">Good</option>
                                                <option value="fair">Fair</option>
                                                <option value="damaged">Damaged</option>
                                            </select>
                                            <button class="btn btn-sm btn-outline-danger">Return</button>
                                            <a href="<?= url('allocation-forms', ['employee_id' => $r['employee_id']]) ?>" class="btn btn-sm btn-outline-primary">
                                                Handover Form
                                            </a>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    /**
     * Render the Employee IT Clearance & Offboarding screen (?page=clearance&id=X).
     */
    public static function clearanceView(): void
    {
        self::requireAuth();

        $id  = (int)($_GET['id'] ?? 0);
        $pdo = self::db();

        $stmt = $pdo->prepare('
            SELECT e.*, d.name AS department_name, b.name AS branch_name, b.code AS branch_code
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN branches b ON b.id = e.branch_id
            WHERE e.id = ?
        ');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            http_response_code(404);
            Router::layout('Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        $aStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, c.name AS category_name, a.serial_number
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NULL
        ');
        $aStmt->execute([$id]);
        $activeAssets = $aStmt->fetchAll();

        $hStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NOT NULL
            ORDER BY aa.returned_at DESC
        ');
        $hStmt->execute([$id]);
        $historyAssets = $hStmt->fetchAll();

        $isCleared = empty($activeAssets);

        Router::layout('IT Clearance: ' . $emp['name'], function () use ($emp, $activeAssets, $historyAssets, $isCleared) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <span class="badge text-bg-<?= $isCleared ? 'success' : 'danger' ?> float-end fs-6">
                                <?= $isCleared ? 'CLEARED' : 'ASSETS OUTSTANDING' ?>
                            </span>
                            <h4 class="card-title fw-bold"><?= e($emp['name']) ?></h4>
                            <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                            <ul class="list-group list-group-flush small">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Employee Code</span>
                                    <strong class="font-monospace"><?= e($emp['employee_code']) ?></strong>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Branch</span>
                                    <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Department</span>
                                    <span><?= e($emp['department_name'] ?? '—') ?></span>
                                </li>
                            </ul>

                            <hr>
                            <?php if ($isCleared): ?>
                                <a class="btn btn-outline-success w-100" href="<?= url('clearance-print', ['id' => $emp['id']]) ?>" target="_blank">
                                    Print Official Clearance Certificate
                                </a>
                            <?php else: ?>
                                <button class="btn btn-secondary w-100" disabled>Clear All Devices First</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Outstanding Devices In Custody (<?= count($activeAssets) ?>)</span>
                            <?php if (!$isCleared): ?>
                                <span class="badge text-bg-danger">Return Required</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php if (empty($activeAssets)): ?>
                                <div class="alert alert-success mb-0">
                                    <strong>No outstanding assets!</strong> This employee has returned all company IT equipment and is cleared from an IT perspective.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive mb-3">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Asset ID</th>
                                                <th>Device</th>
                                                <th>Category</th>
                                                <th>Serial Number</th>
                                                <th>Assigned On</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($activeAssets as $a): ?>
                                                <tr>
                                                    <td><span class="font-monospace fw-bold"><?= e($a['asset_tag']) ?></span></td>
                                                    <td><?= e($a['asset_name']) ?></td>
                                                    <td><?= e($a['category_name']) ?></td>
                                                    <td class="font-monospace small"><?= e($a['serial_number'] ?? 'N/A') ?></td>
                                                    <td><?= e($a['assigned_at']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <form method="post" action="<?= url('clearance-batch-return') ?>" onsubmit="return confirm('Confirm batch return of all remaining assets? This will mark the employee as offboarded.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="employee_id" value="<?= $emp['id'] ?>">
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Clearance Handover Notes</label>
                                        <textarea class="form-control form-control-sm" name="clearance_notes" rows="2" placeholder="e.g. Returned in good condition with charger and bag." required></textarea>
                                    </div>
                                    <button class="btn btn-danger w-100">Process Complete Equipment Handover</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Handover & Return History</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset Tag</th>
                                        <th>Device</th>
                                        <th>Returned Date</th>
                                        <th>Condition</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($historyAssets)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-secondary py-3">No historical returns.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($historyAssets as $h): ?>
                                        <tr>
                                            <td><span class="font-monospace"><?= e($h['asset_tag']) ?></span></td>
                                            <td><?= e($h['asset_name']) ?></td>
                                            <td><?= e($h['returned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                                            <td class="small text-secondary"><?= e($h['return_notes'] ?? '—') ?></td>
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
