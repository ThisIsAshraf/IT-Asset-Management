<?php

declare(strict_types=1);

namespace App\Controllers;

use App\AllocationFormService;
use App\Auth;
use App\Router;
use RuntimeException;
use Throwable;

final class AllocationController extends BaseController
{
    /**
     * Render the IT Equipment Allocation & Handover Form Generator (?page=allocation-forms).
     */
    public static function index(): void
    {
        self::requireAuth();
        $pdo = self::db();

        $selectedEmpId = (int)($_GET['employee_id'] ?? 0);
        $editFormId    = (int)($_GET['form_id'] ?? 0);

        // Load employees who currently have active assigned assets (plus all active employees in dropdown)
        $employees = $pdo->query('
            SELECT e.id, e.name, e.email, e.employee_code, b.code AS branch_code,
                   COUNT(aa.id) AS active_device_count
            FROM employees e
            LEFT JOIN branches b ON b.id = e.branch_id
            LEFT JOIN asset_assignments aa ON aa.employee_id = e.id AND aa.returned_at IS NULL
            WHERE e.status = "active"
            GROUP BY e.id
            ORDER BY active_device_count DESC, e.name ASC
        ')->fetchAll();

        $selectedEmp = null;
        $devices     = [];
        $formPayload = null;
        $loadedForm  = null;

        if ($editFormId > 0) {
            $fStmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE id = ? LIMIT 1');
            $fStmt->execute([$editFormId]);
            $loadedForm = $fStmt->fetch() ?: null;
            if ($loadedForm) {
                $selectedEmpId = (int)$loadedForm['employee_id'];
                $formPayload   = json_decode((string)$loadedForm['payload_json'], true) ?: null;
            }
        }

        if ($selectedEmpId > 0) {
            $eStmt = $pdo->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
            $eStmt->execute([$selectedEmpId]);
            $selectedEmp = $eStmt->fetch() ?: null;

            if ($selectedEmp) {
                $devices = AllocationFormService::getEmployeeAssignedDevices($pdo, $selectedEmpId);
                if ($formPayload === null && !empty($devices)) {
                    $issuer      = Auth::user()['name'] ?? 'IT Administrator';
                    $formPayload = AllocationFormService::buildDefaultPayload($selectedEmp, $devices, $issuer);
                }
            }
        }

        // History of generated allocation forms
        $history = $pdo->query('
            SELECT af.*, e.name AS employee_name, e.email AS employee_email, e.employee_code, u.name AS creator_name
            FROM allocation_forms af
            JOIN employees e ON e.id = af.employee_id
            LEFT JOIN users u ON u.id = af.created_by
            ORDER BY af.id DESC
            LIMIT 25
        ')->fetchAll();

        Router::layout('IT Equipment Allocation Forms', function () use ($employees, $selectedEmpId, $selectedEmp, $devices, $formPayload, $loadedForm, $history) { ?>
            <div class="row g-4">
                <div class="col-lg-8">
                    <!-- Step 1: Select Employee -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>1. Select Employee with Assigned Equipment</span>
                            <a href="<?= url('settings') ?>#allocationTemplateSection" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-sliders me-1"></i> Manage Form & Email Templates
                            </a>
                        </div>
                        <div class="card-body">
                            <form method="get" class="row g-2 align-items-end">
                                <input type="hidden" name="page" value="allocation-forms">
                                <div class="col-md-9">
                                    <label class="form-label small fw-semibold">Employee</label>
                                    <select class="form-select" name="employee_id" onchange="this.form.submit()" required>
                                        <option value="">Choose an employee...</option>
                                        <?php foreach ($employees as $emp): ?>
                                            <option value="<?= $emp['id'] ?>" <?= (int)$emp['id'] === $selectedEmpId ? 'selected' : '' ?>>
                                                <?= e($emp['name']) ?> (<?= e($emp['employee_code']) ?>) — <?= (int)$emp['active_device_count'] ?> assigned device(s)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <button class="btn btn-primary w-100">Load Devices</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <?php if ($selectedEmp && empty($devices) && !$loadedForm): ?>
                        <div class="alert alert-warning">
                            <strong>No active assets assigned to <?= e($selectedEmp['name']) ?>.</strong>
                            Assign equipment first under <a href="<?= url('assignments') ?>">Custody / Assignments</a> to auto-populate an Allocation Form.
                        </div>
                    <?php elseif ($selectedEmp && $formPayload): ?>
                        <!-- Step 2: Review & Customize Auto-Filled Form Fields -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                                <span>2. Review Auto-Filled Handover Form (<?= $formPayload['form_type'] === 'multi' ? 'Multi-Item Bundle' : 'Single-Item Form' ?>)</span>
                                <span class="badge text-bg-primary"><?= count($formPayload['items'] ?? []) ?> Device(s)</span>
                            </div>
                            <div class="card-body">
                                <form method="post" action="<?= url('allocation-save') ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="employee_id" value="<?= (int)$selectedEmp['id'] ?>">
                                    <input type="hidden" name="form_id" value="<?= (int)($loadedForm['id'] ?? 0) ?>">

                                    <div class="row g-3 mb-3">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Form Template Layout</label>
                                            <select class="form-select form-select-sm" name="form_type" id="allocFormType" onchange="toggleFormLayout(this.value)">
                                                <option value="single" <?= ($formPayload['form_type'] ?? 'single') === 'single' ? 'selected' : '' ?>>Single-Item Allocation Form</option>
                                                <option value="multi" <?= ($formPayload['form_type'] ?? 'single') === 'multi' ? 'selected' : '' ?>>Multi-Item Allocation Form</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Assigned To (Name)</label>
                                            <input class="form-control form-control-sm" name="employee_name" value="<?= e($formPayload['employee_name'] ?? '') ?>" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Employee ID / Email on Form</label>
                                            <input class="form-control form-control-sm" name="employee_id_label" value="<?= e($formPayload['employee_id_label'] ?? '') ?>" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Recipient Email (For E-Signature)</label>
                                            <input class="form-control form-control-sm" type="email" name="employee_email" value="<?= e($formPayload['employee_email'] ?? '') ?>" placeholder="employee@noorstaffing.com">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Date of Issue</label>
                                            <input class="form-control form-control-sm" type="date" name="issue_date" value="<?= e($formPayload['issue_date'] ?? date('Y-m-d')) ?>" required>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-semibold">Assigned By (IT Issuer)</label>
                                            <input class="form-control form-control-sm" name="assigned_by_name" value="<?= e($formPayload['assigned_by_name'] ?? '') ?>">
                                        </div>
                                    </div>

                                    <!-- Assigned Devices Summary Table -->
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Included Equipment</label>
                                        <div class="table-responsive border rounded">
                                            <table class="table table-sm mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>#</th>
                                                        <th>Category</th>
                                                        <th>Brand & Model</th>
                                                        <th>Serial Number</th>
                                                        <th>Equipment ID</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach (($formPayload['items'] ?? []) as $idx => $item): ?>
                                                        <tr>
                                                            <td><?= $idx + 1 ?></td>
                                                            <td><input class="form-control form-control-sm" name="items[<?= $idx ?>][category]" value="<?= e($item['category'] ?? '') ?>"></td>
                                                            <td><input class="form-control form-control-sm" name="items[<?= $idx ?>][brand_model]" value="<?= e($item['brand_model'] ?? '') ?>"></td>
                                                            <td><input class="form-control form-control-sm font-monospace" name="items[<?= $idx ?>][serial_number]" value="<?= e($item['serial_number'] ?? '') ?>"></td>
                                                            <td><input class="form-control form-control-sm font-monospace" name="items[<?= $idx ?>][equipment_id]" value="<?= e($item['equipment_id'] ?? '') ?>"></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>

                                    <!-- Single-Item Specific Fields -->
                                    <div id="singleOnlyFields" class="<?= ($formPayload['form_type'] ?? 'single') === 'multi' ? 'd-none' : '' ?>">
                                        <div class="row g-2 mb-3">
                                            <div class="col-md-3">
                                                <label class="form-label small">Primary Category</label>
                                                <input class="form-control form-control-sm" name="category" value="<?= e($formPayload['category'] ?? '') ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small">Equipment ID</label>
                                                <input class="form-control form-control-sm font-monospace" name="equipment_id" value="<?= e($formPayload['equipment_id'] ?? '') ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small">Brand</label>
                                                <input class="form-control form-control-sm" name="brand" value="<?= e($formPayload['brand'] ?? '') ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small">Model</label>
                                                <input class="form-control form-control-sm" name="model" value="<?= e($formPayload['model'] ?? '') ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small">Serial Number</label>
                                                <input class="form-control form-control-sm font-monospace" name="serial_number" value="<?= e($formPayload['serial_number'] ?? '') ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small">Processor</label>
                                                <input class="form-control form-control-sm" name="processor" value="<?= e($formPayload['processor'] ?? '') ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small">Display (inch)</label>
                                                <input class="form-control form-control-sm" name="display" value="<?= e($formPayload['display'] ?? '') ?>">
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Technical Specifications (Both Forms) -->
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-3">
                                            <label class="form-label small">RAM</label>
                                            <input class="form-control form-control-sm" name="ram" value="<?= e($formPayload['ram'] ?? '') ?>" placeholder="e.g. 16GB">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small">Storage (SSD/SATA)</label>
                                            <input class="form-control form-control-sm" name="storage" value="<?= e($formPayload['storage'] ?? '') ?>" placeholder="e.g. 512GB">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small">Operating System</label>
                                            <input class="form-control form-control-sm" name="os" value="<?= e($formPayload['os'] ?? '') ?>" placeholder="e.g. Windows 11 Pro">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small">USB Ports</label>
                                            <input class="form-control form-control-sm" name="usb_ports" value="<?= e($formPayload['usb_ports'] ?? '') ?>" placeholder="e.g. 3">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">MAC Address (Wi-Fi)</label>
                                            <input class="form-control form-control-sm font-monospace" name="mac_wifi" value="<?= e($formPayload['mac_wifi'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">MAC Address (LAN)</label>
                                            <input class="form-control form-control-sm font-monospace" name="mac_lan" value="<?= e($formPayload['mac_lan'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-4 d-flex align-items-end gap-3 pb-1">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="acc_power" value="1" id="accPower" <?= !empty($formPayload['acc_power']) ? 'checked' : '' ?>>
                                                <label class="form-check-label small" for="accPower">Power Adapter</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="acc_bag" value="Y" id="accBag" <?= ($formPayload['acc_bag'] ?? '') === 'Y' ? 'checked' : '' ?>>
                                                <label class="form-check-label small" for="accBag">Bag Included</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Accessories Included (Other / Bundle List)</label>
                                            <input class="form-control form-control-sm" name="acc_other" value="<?= e($formPayload['acc_other'] ?? '') ?>" placeholder="e.g. HDMI Cable, Wireless Mouse">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Defect Issues (if any)</label>
                                            <input class="form-control form-control-sm" name="defects" value="<?= e($formPayload['defects'] ?? '') ?>" placeholder="Leave blank if sound condition">
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                                        <button type="submit" name="action_type" value="download_pdf" class="btn btn-primary">
                                            <i class="bi bi-file-earmark-pdf me-1"></i> Generate & Download PDF
                                        </button>
                                        <button type="submit" name="action_type" value="send_email" class="btn btn-success">
                                            <i class="bi bi-envelope-check me-1"></i> Generate & Email for E-Signature
                                        </button>
                                        <button type="submit" name="action_type" value="save_draft" class="btn btn-outline-secondary">
                                            Save Draft
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Right Column: Generated Forms & Signature Status -->
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Recent Allocation Forms</div>
                        <div class="list-group list-group-flush">
                            <?php if (empty($history)): ?>
                                <div class="list-group-item text-secondary small py-4 text-center">No allocation forms generated yet.</div>
                            <?php endif; ?>
                            <?php foreach ($history as $h): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="fw-bold"><?= e($h['employee_name']) ?></div>
                                            <div class="small text-secondary">
                                                <?= $h['form_type'] === 'multi' ? 'Multi-Item' : 'Single-Item' ?> · <?= e($h['issue_date']) ?>
                                            </div>
                                        </div>
                                        <?php if ($h['status'] === 'signed'): ?>
                                            <span class="badge text-bg-success">Signed</span>
                                        <?php elseif ($h['status'] === 'sent'): ?>
                                            <span class="badge text-bg-warning">Sent</span>
                                        <?php else: ?>
                                            <span class="badge text-bg-secondary">Draft</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($h['status'] === 'signed'): ?>
                                        <div class="small text-success mt-1">
                                            Signed by <strong><?= e($h['signed_by_name']) ?></strong> on <?= e($h['signed_at']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="d-flex gap-2 mt-2">
                                        <a href="<?= url('allocation-pdf', ['id' => $h['id']]) ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-download"></i> PDF
                                        </a>
                                        <a href="<?= url('allocation-forms', ['form_id' => $h['id']]) ?>" class="btn btn-sm btn-outline-secondary">
                                            Edit / Resend
                                        </a>
                                        <?php if ($h['status'] !== 'signed'): ?>
                                            <a href="<?= url('sign-allocation', ['token' => $h['token']]) ?>" target="_blank" class="btn btn-sm btn-outline-dark">
                                                Sign Link
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                function toggleFormLayout(val) {
                    const box = document.getElementById('singleOnlyFields');
                    if (val === 'multi') {
                        box.classList.add('d-none');
                    } else {
                        box.classList.remove('d-none');
                    }
                }
            </script>
        <?php });
    }

    /**
     * Save Allocation Form record and either stream PDF download or email it to the employee (?page=allocation-save).
     */
    public static function saveAndAction(): void
    {
        self::requireAuth();
        $pdo = self::db();
        $uid = self::userId();

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $formId     = (int)($_POST['form_id'] ?? 0);
        $actionType = (string)($_POST['action_type'] ?? 'save_draft');
        $formType   = ($_POST['form_type'] ?? 'single') === 'multi' ? 'multi' : 'single';
        $issueDate  = !empty($_POST['issue_date']) ? (string)$_POST['issue_date'] : date('Y-m-d');

        $rawItems = $_POST['items'] ?? [];
        $items    = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $it) {
                $items[] = [
                    'category'      => trim((string)($it['category'] ?? '')),
                    'brand_model'   => trim((string)($it['brand_model'] ?? '')),
                    'serial_number' => trim((string)($it['serial_number'] ?? '')),
                    'equipment_id'  => trim((string)($it['equipment_id'] ?? '')),
                ];
            }
        }

        $payload = [
            'form_type'         => $formType,
            'employee_name'     => trim((string)($_POST['employee_name'] ?? '')),
            'employee_id_label' => trim((string)($_POST['employee_id_label'] ?? '')),
            'employee_email'    => trim((string)($_POST['employee_email'] ?? '')),
            'issue_date'        => $issueDate,
            'category'          => trim((string)($_POST['category'] ?? '')),
            'equipment_id'      => trim((string)($_POST['equipment_id'] ?? '')),
            'brand'             => trim((string)($_POST['brand'] ?? '')),
            'model'             => trim((string)($_POST['model'] ?? '')),
            'serial_number'     => trim((string)($_POST['serial_number'] ?? '')),
            'processor'         => trim((string)($_POST['processor'] ?? '')),
            'ram'               => trim((string)($_POST['ram'] ?? '')),
            'storage'           => trim((string)($_POST['storage'] ?? '')),
            'display'           => trim((string)($_POST['display'] ?? '')),
            'os'                => trim((string)($_POST['os'] ?? '')),
            'mac_wifi'          => trim((string)($_POST['mac_wifi'] ?? '')),
            'mac_lan'           => trim((string)($_POST['mac_lan'] ?? '')),
            'lan_port'          => 'Y',
            'wifi'              => 'Y',
            'usb_ports'         => trim((string)($_POST['usb_ports'] ?? '')),
            'acc_power'         => !empty($_POST['acc_power']) ? '1' : '',
            'acc_bag'           => !empty($_POST['acc_bag']) ? 'Y' : 'N',
            'acc_other'         => trim((string)($_POST['acc_other'] ?? '')),
            'defects'           => trim((string)($_POST['defects'] ?? '')),
            'assigned_by_name'  => trim((string)($_POST['assigned_by_name'] ?? '')),
            'items'             => $items,
        ];

        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);

        if ($formId > 0) {
            $up = $pdo->prepare('
                UPDATE allocation_forms
                SET form_type = ?, issue_date = ?, payload_json = ?
                WHERE id = ?
            ');
            $up->execute([$formType, $issueDate, $payloadJson, $formId]);
        } else {
            $token = bin2hex(random_bytes(24));
            $ins   = $pdo->prepare('
                INSERT INTO allocation_forms (token, employee_id, form_type, issue_date, payload_json, status, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, "draft", ?, NOW())
            ');
            $ins->execute([$token, $employeeId, $formType, $issueDate, $payloadJson, $uid]);
            $formId = (int)$pdo->lastInsertId();
        }

        $recStmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE id = ? LIMIT 1');
        $recStmt->execute([$formId]);
        $record = $recStmt->fetch();

        if ($actionType === 'download_pdf' && $record) {
            self::streamPdf($record);
        }

        if ($actionType === 'send_email' && $record) {
            try {
                $recipient = $payload['employee_email'];
                $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $script    = $_SERVER['SCRIPT_NAME'] ?? '/nsg_asset/public/index.php';
                $signUrl   = "{$scheme}://{$host}{$script}?page=sign-allocation&token=" . urlencode((string)$record['token']);

                AllocationFormService::sendToEmployee($record, $recipient, $signUrl);

                $pdo->prepare('UPDATE allocation_forms SET status = IF(status="signed","signed","sent"), sent_to_email = ?, sent_at = NOW() WHERE id = ?')
                    ->execute([$recipient, $formId]);

                audit('send_allocation_form', 'employee', $employeeId, ['form_id' => $formId, 'email' => $recipient]);
                flash('success', "Allocation Form PDF & e-signature link emailed successfully to {$recipient}!");
            } catch (Throwable $e) {
                flash('danger', 'Failed to email Allocation Form: ' . $e->getMessage());
            }
            redirect(url('allocation-forms', ['employee_id' => $employeeId]));
            return;
        }

        flash('success', 'Allocation form draft saved.');
        redirect(url('allocation-forms', ['employee_id' => $employeeId]));
    }

    /**
     * Download a previously saved Allocation Form PDF (?page=allocation-pdf&id=X).
     */
    public static function downloadPdf(): never
    {
        self::requireAuth();
        $id   = (int)($_GET['id'] ?? 0);
        $stmt = self::db()->prepare('SELECT * FROM allocation_forms WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $record = $stmt->fetch();

        if (!$record) {
            http_response_code(404);
            exit('Allocation form not found.');
        }

        self::streamPdf($record);
    }

    /**
     * Public Employee Digital Signature Portal (?page=sign-allocation&token=XYZ).
     * Allows employees to review their handover form and sign electronically from their email link.
     */
    public static function publicSignView(): void
    {
        $token = trim((string)($_GET['token'] ?? ''));
        $pdo   = self::db();

        $stmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        $record = $stmt->fetch();

        if (!$record) {
            http_response_code(404);
            echo '<div style="font-family:sans-serif;padding:40px;text-align:center;"><h3>Invalid or Expired Signature Link</h3></div>';
            return;
        }

        $payload     = json_decode((string)$record['payload_json'], true) ?: [];
        $declaration = trim((string)setting('allocation_form_declaration', AllocationFormService::DEFAULT_DECLARATION));
        $appName     = setting('app_name', 'Noor Staffing Group');
        ?>
        <!doctype html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Sign IT Equipment Allocation Form — <?= e($appName) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        </head>

        <body class="bg-light">
            <div class="container py-5" style="max-width: 780px;">
                <div class="card shadow-sm">
                    <div class="card-header bg-dark text-white py-3 d-flex justify-content-between align-items-center">
                        <h5 class="mb-0 fw-bold"><?= e($appName) ?> — IT Equipment Handover</h5>
                        <span class="badge <?= $record['status'] === 'signed' ? 'bg-success' : 'bg-warning text-dark' ?>">
                            <?= strtoupper(e($record['status'])) ?>
                        </span>
                    </div>
                    <div class="card-body p-4">
                        <?php if ($msg = flash('success')): ?>
                            <div class="alert alert-success"><?= e($msg) ?></div>
                        <?php endif; ?>
                        <?php if ($msg = flash('danger')): ?>
                            <div class="alert alert-danger"><?= e($msg) ?></div>
                        <?php endif; ?>

                        <div class="row g-3 mb-4 border-bottom pb-3">
                            <div class="col-sm-6">
                                <div class="text-secondary small">Assigned Employee</div>
                                <div class="fw-bold fs-5"><?= e($payload['employee_name'] ?? '') ?></div>
                                <div class="small text-secondary"><?= e($payload['employee_id_label'] ?? '') ?></div>
                            </div>
                            <div class="col-sm-6 text-sm-end">
                                <div class="text-secondary small">Date of Issue</div>
                                <div class="fw-semibold"><?= e($payload['issue_date'] ?? '') ?></div>
                                <div class="small text-secondary">Issued by: <?= e($payload['assigned_by_name'] ?? 'IT Admin') ?></div>
                            </div>
                        </div>

                        <h6 class="fw-bold mb-2">Assigned Equipment</h6>
                        <div class="table-responsive mb-4">
                            <table class="table table-bordered table-sm">
                                <thead class="table-light">
                                    <tr>
                                        <th>Equipment ID</th>
                                        <th>Category</th>
                                        <th>Brand & Model</th>
                                        <th>Serial Number</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (($payload['items'] ?? []) as $it): ?>
                                        <tr>
                                            <td class="font-monospace fw-bold"><?= e($it['equipment_id'] ?? '') ?></td>
                                            <td><?= e($it['category'] ?? '') ?></td>
                                            <td><?= e($it['brand_model'] ?? '') ?></td>
                                            <td class="font-monospace"><?= e($it['serial_number'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <h6 class="fw-bold mb-2">Declaration & Asset Guideline Terms</h6>
                        <div class="p-3 border rounded bg-light small mb-4" style="line-height: 1.6;">
                            <?= nl2br(e($declaration)) ?>
                        </div>

                        <?php if ($record['status'] === 'signed'): ?>
                            <div class="alert alert-success mb-3">
                                <strong>Document Signed!</strong><br>
                                Electronically signed by <strong><?= e($record['signed_by_name']) ?></strong> on <?= e($record['signed_at']) ?> UTC.<br>
                                <span class="small font-monospace">Verification Hash: <?= e($record['signature_hash']) ?></span>
                            </div>
                            <a href="<?= url('sign-allocation-pdf', ['token' => $record['token']]) ?>" class="btn btn-primary">
                                Download Signed PDF Copy
                            </a>
                        <?php else: ?>
                            <form method="post" action="<?= url('sign-allocation-submit') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="token" value="<?= e($record['token']) ?>">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">Type Your Full Legal Name as Electronic Signature</label>
                                    <input class="form-control form-control-lg" name="signed_by_name" value="<?= e($payload['employee_name'] ?? '') ?>" required>
                                </div>
                                <div class="form-check mb-4">
                                    <input class="form-check-input" type="checkbox" id="agreeTerms" required>
                                    <label class="form-check-label small" for="agreeTerms">
                                        I confirm that I have received the hardware listed above and agree to the Declaration & Company Asset Guidelines.
                                    </label>
                                </div>
                                <button type="submit" class="btn btn-success btn-lg w-100">
                                    Sign & Accept IT Equipment Allocation Form
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </body>

        </html>
<?php
    }

    /**
     * Process public employee e-signature submission (?page=sign-allocation-submit).
     */
    public static function submitPublicSign(): void
    {
        $token      = trim((string)($_POST['token'] ?? ''));
        $signedName = trim((string)($_POST['signed_by_name'] ?? ''));
        $pdo        = self::db();

        $stmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        $record = $stmt->fetch();

        if (!$record) {
            http_response_code(404);
            exit('Invalid form token.');
        }

        if ($signedName === '') {
            flash('danger', 'Please enter your full name to sign the document.');
            redirect(url('sign-allocation', ['token' => $token]));
            return;
        }

        if ($record['status'] !== 'signed') {
            $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $now  = gmdate('Y-m-d H:i:s');
            $hash = strtoupper(hash('sha256', $token . '|' . $signedName . '|' . $now . '|' . $ip));

            $up = $pdo->prepare('
                UPDATE allocation_forms
                SET status = "signed", signed_by_name = ?, signed_at = ?, signed_ip = ?, signature_hash = ?
                WHERE id = ?
            ');
            $up->execute([$signedName, $now, $ip, $hash, $record['id']]);

            if (function_exists('audit')) {
                audit('sign_allocation_form', 'employee', (int)$record['employee_id'], [
                    'form_id'   => $record['id'],
                    'signed_by' => $signedName,
                    'ip'        => $ip,
                ]);
            }
        }

        flash('success', 'Thank you! Your signed IT Equipment Allocation Form has been recorded.');
        redirect(url('sign-allocation', ['token' => $token]));
    }

    /**
     * Public download of the signed PDF copy (?page=sign-allocation-pdf&token=XYZ).
     */
    public static function publicDownloadSignedPdf(): never
    {
        $token = trim((string)($_GET['token'] ?? ''));
        $stmt  = self::db()->prepare('SELECT * FROM allocation_forms WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        $record = $stmt->fetch();

        if (!$record) {
            http_response_code(404);
            exit('Document not found.');
        }

        self::streamPdf($record);
    }

    private static function streamPdf(array $record): never
    {
        $payload  = json_decode((string)$record['payload_json'], true) ?: [];
        $empSlug  = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)($payload['employee_name'] ?? 'Employee'));
        $prefix   = ($record['form_type'] === 'multi') ? 'IT_Equipment_Allocation_Form_MultiItem_' : 'IT_Equipment_Allocation_Form_';
        $suffix   = ($record['status'] === 'signed') ? '-Signed' : '';
        $filename = $prefix . $empSlug . $suffix . '.pdf';

        $pdf = AllocationFormService::renderPdfBinary($record);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $pdf;
        exit;
    }
}
