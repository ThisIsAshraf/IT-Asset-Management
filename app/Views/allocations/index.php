<?php

/** @var array<int, array<string, mixed>> $employees */
/** @var int $selectedEmpId */
/** @var array<string, mixed>|null $selectedEmp */
/** @var array<int, array<string, mixed>> $devices */
/** @var array<string, mixed>|null $formPayload */
/** @var array<string, mixed>|null $loadedForm */
/** @var array<int, array<string, mixed>> $history */
$employees     = $employees ?? [];
$selectedEmpId = $selectedEmpId ?? 0;
$selectedEmp   = $selectedEmp ?? null;
$devices       = $devices ?? [];
$formPayload   = $formPayload ?? null;
$loadedForm    = $loadedForm ?? null;
$history       = $history ?? [];
?>
<div class="row g-4">
    <div class="col-lg-8">
        <!-- Step 1: Select Employee -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>1. Select Employee with Assigned Equipment</span>
                <a href="<?= url('settings', ['tab' => 'templates']) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-sliders me-1"></i> Manage Form &amp; Email Templates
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
                                            <th>Brand &amp; Model</th>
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
                                <i class="bi bi-file-earmark-pdf me-1"></i> Generate &amp; Download PDF
                            </button>
                            <button type="submit" name="action_type" value="send_email" class="btn btn-success">
                                <i class="bi bi-envelope-check me-1"></i> Generate &amp; Email for E-Signature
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