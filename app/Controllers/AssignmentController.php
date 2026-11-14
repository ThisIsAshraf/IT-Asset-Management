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

        $showLogo      = setting('clearance_show_logo', '1') === '1';
        $logoHeight    = max(24, min(140, (int)setting('clearance_logo_height', '56')));
        $appLogo       = trim((string)setting('app_logo', ''));
        $logoDiskPath  = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
        $hasLogoFile   = ($showLogo && $appLogo !== '' && file_exists($logoDiskPath));

        $companyHeader = trim((string)setting('clearance_company_header', '')) ?: strtoupper((string)setting('app_name', 'NOOR STAFFING GROUP'));
        $certTitle     = trim((string)setting('clearance_cert_title', 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE'));
        $accentColor   = preg_match('/^#[0-9A-Fa-f]{6}$/', (string)setting('clearance_accent_color', '#1e293b'))
            ? (string)setting('clearance_accent_color', '#1e293b')
            : '#1e293b';
        $tableHeaderBg = preg_match('/^#[0-9A-Fa-f]{6}$/', (string)setting('clearance_table_header_bg', '#f1f5f9'))
            ? (string)setting('clearance_table_header_bg', '#f1f5f9')
            : '#f1f5f9';
        $statement     = trim((string)setting('clearance_statement', SettingsController::DEFAULT_CLEARANCE_STATEMENT));
        $leftSigLabel  = trim((string)setting('clearance_left_sig_label', 'IT Administrator Signature'));
        $rightSigLabel = trim((string)setting('clearance_right_sig_label', 'Employee Signature'));
        $footerNote    = trim((string)setting('clearance_footer_note', ''));
?>
        <!doctype html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?= e($certTitle) ?> — <?= e($emp['name']) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>
                body {
                    background: #f8fafc;
                    color: #111;
                    font-family: Helvetica, Arial, sans-serif;
                    padding: 20px;
                }

                .cert-shell {
                    max-width: 880px;
                    margin: 0 auto;
                }

                .border-box {
                    background: #fff;
                    border: 2px solid <?= e($accentColor) ?>;
                    padding: 28px;
                }

                .cert-title-main {
                    color: <?= e($accentColor) ?>;
                }

                .cert-table thead th {
                    background-color: <?= e($tableHeaderBg) ?> !important;
                    color: #111;
                }

                @media (max-width: 576px) {
                    body {
                        padding: 10px;
                    }

                    .border-box {
                        padding: 16px;
                    }
                }

                @media print {
                    .no-print {
                        display: none !important;
                    }

                    body {
                        background: #fff;
                        padding: 0;
                    }

                    .cert-shell {
                        max-width: 100%;
                    }

                    .border-box {
                        padding: 24px;
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }
                }
            </style>
        </head>

        <body>
            <div class="cert-shell">
                <div class="no-print mb-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary" onclick="window.print()">Print Certificate</button>
                        <?php if (($_SESSION['user']['role'] ?? '') === 'Super Admin'): ?>
                            <a class="btn btn-outline-secondary" href="<?= url('settings') ?>#clearanceTemplateSection">Customize Template</a>
                        <?php endif; ?>
                    </div>
                    <button class="btn btn-outline-secondary" onclick="window.close()">Close</button>
                </div>

                <div class="border-box">
                    <div class="text-center mb-4 pb-3 border-bottom" style="border-color: <?= e($accentColor) ?> !important;">
                        <?php if ($hasLogoFile): ?>
                            <div class="mb-2">
                                <img src="<?= e(ltrim($appLogo, '/')) ?>" alt="Company Logo" style="max-height: <?= $logoHeight ?>px; max-width: 240px; object-fit: contain;">
                            </div>
                        <?php endif; ?>
                        <h2 class="fw-bold mb-1 cert-title-main"><?= e($companyHeader) ?></h2>
                        <h5 class="text-secondary text-uppercase mb-0" style="letter-spacing: 0.05em; font-size: 1rem;"><?= e($certTitle) ?></h5>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-12 col-sm-6">
                            <div><strong>Employee Name:</strong> <?= e($emp['name']) ?></div>
                            <div><strong>Employee Code:</strong> <span class="font-monospace"><?= e($emp['employee_code']) ?></span></div>
                            <div><strong>Designation:</strong> <?= e($emp['job_title'] ?? 'Staff') ?></div>
                        </div>
                        <div class="col-12 col-sm-6 text-sm-end">
                            <div><strong>Branch:</strong> <?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</div>
                            <div><strong>Department:</strong> <?= e($emp['department_name'] ?? '—') ?></div>
                            <div><strong>Clearance Date:</strong> <?= e(format_dt(date('Y-m-d'), false)) ?> and <?= !empty($r['returned_at']) ? e(format_dt($r['returned_at'])) : 'Handed over' ?></div>
                        </div>
                    </div>

                    <p style="line-height: 1.6;"><?= nl2br(e($statement)) ?></p>

                    <div class="table-responsive mb-4">
                        <table class="table table-bordered cert-table mb-0">
                            <thead>
                                <tr>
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
                                        <td class="font-monospace fw-bold text-nowrap"><?= e($r['asset_tag']) ?></td>
                                        <td><?= e($r['asset_name']) ?> (<?= e($r['category_name']) ?>)</td>
                                        <td class="font-monospace"><?= e($r['serial_number'] ?? '—') ?></td>
                                        <td class="text-nowrap"><?= !empty($r['returned_at']) ? e(format_dt($r['returned_at'])) : 'Handed over' ?></td>
                                        <td><?= ucfirst(e($r['condition_in'] ?? 'Good')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-4 mt-4 pt-4">
                        <div class="col-12 col-sm-6 text-center">
                            <div style="border-bottom: 1px solid #000; width: 80%; margin: 28px auto 8px auto;"></div>
                            <strong><?= e($leftSigLabel) ?></strong>
                            <div class="small text-secondary"><?= e(Auth::user()['name'] ?? '') ?></div>
                        </div>
                        <div class="col-12 col-sm-6 text-center">
                            <div style="border-bottom: 1px solid #000; width: 80%; margin: 28px auto 8px auto;"></div>
                            <strong><?= e($rightSigLabel) ?></strong>
                            <div class="small text-secondary"><?= e($emp['name']) ?></div>
                        </div>
                    </div>

                    <?php if ($footerNote !== ''): ?>
                        <div class="mt-4 pt-3 border-top text-center small text-secondary">
                            <?= e($footerNote) ?>
                        </div>
                    <?php endif; ?>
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
                            <div class="col-12 col-md-5">
                                <select class="form-select" name="asset_id" required>
                                    <option value="">Select Available Asset...</option>
                                    <?php foreach ($assets as $a): ?>
                                        <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <select class="form-select" name="employee_id" required>
                                    <option value="">Select Employee...</option>
                                    <?php foreach ($employees as $e): ?>
                                        <option value="<?= $e['id'] ?>"><?= e($e['name'] . ' (' . $e['employee_code'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-3">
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
                                    <td class="text-nowrap"><?= e($r['assigned_at']) ?></td>
                                    <td><span class="badge text-bg-light border"><?= e($r['condition_out']) ?></span></td>
                                    <td>
                                        <form method="post" action="<?= url('return-asset') ?>" class="d-flex flex-wrap gap-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="assignment_id" value="<?= $r['id'] ?>">
                                            <input type="hidden" name="asset_id" value="<?= $r['asset_id'] ?>">
                                            <select name="condition_in" class="form-select form-select-sm" style="width: auto;">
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
     * Render the Employee IT Clearance & Offboarding screen (?page=clearance or ?page=clearance&id=X).
     */
    public static function clearanceView(): void
    {
        self::requireAuth();

        $id  = (int)($_GET['id'] ?? 0);
        $pdo = self::db();

        // If accessed from sidebar without ?id=X, render the IT Clearance Directory & Employee Selector
        if ($id <= 0) {
            $allEmployees = $pdo->query('
                SELECT e.id, e.employee_code, e.name, e.job_title, e.status,
                       d.name AS department_name, b.code AS branch_code,
                       (SELECT COUNT(*) FROM asset_assignments WHERE employee_id = e.id AND returned_at IS NULL) AS active_assets
                FROM employees e
                LEFT JOIN departments d ON d.id = e.department_id
                LEFT JOIN branches b ON b.id = e.branch_id
                ORDER BY active_assets DESC, e.name ASC
            ')->fetchAll();

            Router::layout('IT Clearance & Offboarding', function () use ($allEmployees) { ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span>Select Employee for IT Clearance</span>
                        <?php if (($_SESSION['user']['role'] ?? '') === 'Super Admin'): ?>
                            <a href="<?= url('settings') ?>#clearanceTemplateSection" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-sliders me-1"></i> Customize Certificate
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <form method="get" class="row g-2 align-items-end">
                            <input type="hidden" name="page" value="clearance">
                            <div class="col-12 col-md-8">
                                <label class="form-label small fw-semibold">Employee</label>
                                <select class="form-select" name="id" required>
                                    <option value="">Choose an employee...</option>
                                    <?php foreach ($allEmployees as $empRow): ?>
                                        <option value="<?= (int)$empRow['id'] ?>">
                                            <?= e($empRow['name']) ?> (<?= e($empRow['employee_code']) ?>) — <?= (int)$empRow['active_assets'] ?> Active Device(s)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <button class="btn btn-primary w-100">Open Clearance Desk</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-bold">Employee Clearance Status Overview</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Employee</th>
                                    <th>Branch</th>
                                    <th>Custody</th>
                                    <th>Clearance Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allEmployees as $empRow): ?>
                                    <?php $cleared = ((int)$empRow['active_assets'] === 0); ?>
                                    <tr>
                                        <td><span class="badge text-bg-light border font-monospace"><?= e($empRow['employee_code']) ?></span></td>
                                        <td>
                                            <div class="fw-bold"><?= e($empRow['name']) ?></div>
                                            <div class="small text-secondary"><?= e($empRow['department_name'] ?? '—') ?></div>
                                        </td>
                                        <td><?= e($empRow['branch_code'] ?? '—') ?></td>
                                        <td>
                                            <?php if (!$cleared): ?>
                                                <span class="badge text-bg-warning"><?= (int)$empRow['active_assets'] ?> Held</span>
                                            <?php else: ?>
                                                <span class="badge text-bg-light border text-secondary">0 Devices</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge text-bg-<?= $cleared ? 'success' : 'danger' ?>">
                                                <?= $cleared ? 'Cleared' : 'Pending Return' ?>
                                            </span>
                                        </td>
                                        <td class="text-nowrap">
                                            <a href="<?= url('clearance', ['id' => $empRow['id']]) ?>" class="btn btn-sm btn-outline-primary">Manage</a>
                                            <?php if ($cleared): ?>
                                                <a href="<?= url('clearance-print', ['id' => $empRow['id']]) ?>" target="_blank" class="btn btn-sm btn-outline-success">Certificate</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
<?php });
            return;
        }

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

        Router::layout('IT Clearance: ' . $emp['name'], function () use ($emp, $activeAssets, $historyAssets, $isCleared) {
            require ROOT_PATH . '/app/Views/employees/clearance.php';
        });
    }
}
