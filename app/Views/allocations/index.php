<?php

/** @var array<int, array<string, mixed>> $employees */
/** @var int $selectedEmpId */
/** @var array<string, mixed>|null $selectedEmp */
/** @var array<int, array<string, mixed>> $devices */
/** @var array<string, mixed>|null $formPayload */
/** @var array<string, mixed>|null $loadedForm */
/** @var array<int, array<string, mixed>> $history */
/** @var int $totalHistory */
/** @var int $totalPages */
/** @var int $currentPage */
$employees     = $employees ?? [];
$selectedEmpId = $selectedEmpId ?? 0;
$selectedEmp   = $selectedEmp ?? null;
$devices       = $devices ?? [];
$formPayload   = $formPayload ?? null;
$loadedForm    = $loadedForm ?? null;
$history       = $history ?? [];
$totalHistory  = (int)($totalHistory ?? count($history));
$totalPages    = max(1, (int)($totalPages ?? 1));
$currentPage   = max(1, (int)($currentPage ?? 1));
$isSuperAdmin  = (string)(\App\Auth::user()['role'] ?? '') === 'Super Admin';
$sigModeVal    = (string)($formPayload['signature_mode'] ?? 'default');

$primaryCat    = (string)($formPayload['category'] ?? '');
$isComputing   = \App\Services\AllocationFormService::isComputingCategory($primaryCat);
if (($formPayload['form_type'] ?? 'single') === 'multi') {
    foreach (($formPayload['items'] ?? []) as $it) {
        if (\App\Services\AllocationFormService::isComputingCategory((string)($it['category'] ?? ''))) {
            $isComputing = true;
            break;
        }
    }
}
$isDisplay = \App\Services\AllocationFormService::isDisplayCategory($primaryCat);

$computingKeywordsJson = json_encode(
    array_values(array_filter(array_map(
        static fn(string $v): string => strtolower(trim($v)),
        explode(',', (string)setting('allocation_computing_categories', 'Laptop, Desktop, Workstation, MacBook, Server, Mini PC'))
    )))
);

$selectedEmpLabel = '';
foreach ($employees as $empOpt) {
    if ((int)$empOpt['id'] === (int)$selectedEmpId) {
        $selectedEmpLabel = $empOpt['name'] . ' (' . $empOpt['employee_code'] . ') — ' . (int)$empOpt['active_device_count'] . ' assigned device(s)';
        break;
    }
}
?>
<div class="row g-4">
    <div class="col-lg-8">
        <!-- Step 1: Search & Select Employee -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>1. Select Employee with Assigned Equipment</span>
                <a href="<?= url('settings', ['tab' => 'templates']) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-sliders me-1"></i> Manage Form &amp; Email Templates
                </a>
            </div>
            <div class="card-body">
                <form method="get" id="allocEmployeeSelectForm" class="row g-2 align-items-end">
                    <input type="hidden" name="page" value="allocation-forms">
                    <input type="hidden" name="employee_id" id="allocEmployeeIdInput" value="<?= (int)$selectedEmpId ?>">

                    <div class="col-md-9 position-relative">
                        <label for="allocEmployeeSearchInput" class="form-label small fw-semibold d-flex justify-content-between">
                            <span>Search Employee or Room Custodian</span>
                            <span class="text-secondary fw-normal"><?= count($employees) ?> available</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-secondary"></i></span>
                            <input type="text"
                                class="form-control"
                                id="allocEmployeeSearchInput"
                                value="<?= e($selectedEmpLabel) ?>"
                                placeholder="Type name, employee code (e.g. NSG-HQ-GEN-002), or room..."
                                autocomplete="off">
                            <?php if ($selectedEmpId > 0): ?>
                                <a href="<?= url('allocation-forms') ?>" class="btn btn-outline-secondary" title="Clear selection">
                                    <i class="bi bi-x-lg"></i>
                                </a>
                            <?php endif; ?>
                        </div>

                        <!-- Live Filtered Dropdown Results -->
                        <div id="allocEmployeeDropdown"
                            class="list-group shadow position-absolute w-100 mt-1 d-none"
                            style="z-index: 1050; max-height: 280px; overflow-y: auto;">
                            <?php foreach ($employees as $emp): ?>
                                <?php
                                $empId      = (int)$emp['id'];
                                $empName    = (string)($emp['name'] ?? '');
                                $empCode    = (string)($emp['employee_code'] ?? '');
                                $devCnt     = (int)($emp['active_device_count'] ?? 0);
                                $deptName   = (string)($emp['department_name'] ?? '');
                                $branchCode = (string)($emp['branch_code'] ?? '');
                                $searchBlob = strtolower(trim($empName . ' ' . $empCode . ' ' . $deptName . ' ' . $branchCode));
                                ?>
                                <button type="button"
                                    class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 alloc-emp-option <?= $empId === (int)$selectedEmpId ? 'active' : '' ?>"
                                    data-id="<?= $empId ?>"
                                    data-search="<?= e($searchBlob) ?>">
                                    <div class="me-2 text-truncate">
                                        <div class="fw-semibold text-truncate"><?= e($empName) ?></div>
                                        <div class="small <?= $empId === (int)$selectedEmpId ? 'text-white-50' : 'text-secondary' ?>">
                                            <span class="font-monospace"><?= e($empCode) ?></span>
                                            <?php if ($branchCode !== ''): ?> · <?= e($branchCode) ?><?php endif; ?>
                                                <?php if ($deptName !== ''): ?> · <?= e($deptName) ?><?php endif; ?>
                                        </div>
                                    </div>
                                    <span class="badge <?= $empId === (int)$selectedEmpId ? 'bg-light text-dark' : ($devCnt > 0 ? 'text-bg-primary' : 'text-bg-light border text-secondary') ?> flex-shrink-0">
                                        <?= $devCnt ?> device<?= $devCnt === 1 ? '' : 's' ?>
                                    </span>
                                </button>
                            <?php endforeach; ?>
                            <div id="allocEmployeeNoMatch" class="list-group-item text-secondary small text-center py-3 d-none">
                                No matching employees or room custodians found.
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary w-100" id="allocLoadDevicesBtn" <?= $selectedEmpId <= 0 ? 'disabled' : '' ?>>
                            Load Devices
                        </button>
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
                    <form method="post" action="<?= url('allocation-save') ?>" enctype="multipart/form-data">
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
                                <label class="form-label small fw-semibold">Recipient Email (To)</label>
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
                                    <input class="form-control form-control-sm" name="category" id="allocCategoryInput" value="<?= e($formPayload['category'] ?? '') ?>" oninput="syncCategoryFields()">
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
                                <div class="col-md-4 alloc-computing-field <?= $isComputing ? '' : 'd-none' ?>">
                                    <label class="form-label small">Processor</label>
                                    <input class="form-control form-control-sm" name="processor" value="<?= e($formPayload['processor'] ?? '') ?>">
                                </div>
                                <div class="col-md-4 alloc-display-field <?= ($isComputing || $isDisplay) ? '' : 'd-none' ?>">
                                    <label class="form-label small">Display (inch)</label>
                                    <input class="form-control form-control-sm" name="display" value="<?= e($formPayload['display'] ?? '') ?>">
                                </div>
                            </div>
                        </div>

                        <!-- Computing Technical Specifications (Shown Only for Computing Devices) -->
                        <div id="allocComputingSpecsBlock" class="<?= $isComputing ? '' : 'd-none' ?>">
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
                                        <input class="form-check-input" type="checkbox" name="lan_port" value="Y" id="accLan" <?= ($formPayload['lan_port'] ?? '') === 'Y' ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="accLan">LAN Port</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="wifi" value="Y" id="accWifi" <?= ($formPayload['wifi'] ?? '') === 'Y' ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="accWifi">Wi-Fi</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Accessories & Condition (All Categories) -->
                        <div class="row g-2 mb-3 align-items-end">
                            <div class="col-md-4 d-flex flex-wrap gap-3 pb-1">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="acc_power" value="1" id="accPower" <?= !empty($formPayload['acc_power']) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="accPower">Power Adapter / Cable</label>
                                </div>
                                <div class="form-check alloc-computing-field <?= $isComputing ? '' : 'd-none' ?>">
                                    <input class="form-check-input" type="checkbox" name="acc_bag" value="Y" id="accBag" <?= ($formPayload['acc_bag'] ?? '') === 'Y' ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="accBag">Bag Included</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Accessories Included (Other / Cables)</label>
                                <input class="form-control form-control-sm" name="acc_other" value="<?= e($formPayload['acc_other'] ?? '') ?>" placeholder="e.g. HDMI Cable, Wireless Mouse">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Defect Issues (if any)</label>
                                <input class="form-control form-control-sm" name="defects" value="<?= e($formPayload['defects'] ?? '') ?>" placeholder="Leave blank if sound condition">
                            </div>
                        </div>

                        <!-- Email Dispatch Options (CC, BCC, Signature Mode & Extra Attachments) -->
                        <div class="p-3 border rounded bg-light mb-3">
                            <div class="small fw-bold text-dark mb-2">
                                <i class="bi bi-envelope-paper text-primary me-1"></i> E-Signature Email Options (CC, BCC, Signature &amp; Extra Attachments)
                            </div>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">CC Emails (Optional — Also receives Signed PDF automatically)</label>
                                    <input class="form-control form-control-sm" name="email_cc" value="<?= e($formPayload['email_cc'] ?? '') ?>" placeholder="Type name or email...">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">BCC Emails (Optional — Also receives Signed PDF automatically)</label>
                                    <input class="form-control form-control-sm" name="email_bcc" value="<?= e($formPayload['email_bcc'] ?? '') ?>" placeholder="Type name or email...">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Email Signature Behavior</label>
                                    <select class="form-select form-select-sm" name="signature_mode">
                                        <option value="default" <?= $sigModeVal === 'default' ? 'selected' : '' ?>>Use Admin Panel Default (SMTP Settings)</option>
                                        <option value="include" <?= $sigModeVal === 'include' ? 'selected' : '' ?>>Append Corporate Signature</option>
                                        <option value="exclude" <?= $sigModeVal === 'exclude' ? 'selected' : '' ?>>Template Sign-Off Only (No Extra Signature)</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Additional Attachments (Optional)</label>
                                    <input class="form-control form-control-sm" type="file" name="extra_attachments[]" multiple>
                                    <div class="form-text small mb-0">Handover PDF attaches automatically; select any extra policy/checklist files here.</div>
                                </div>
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
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Recent Allocation Forms</span>
                <span class="badge text-bg-light border text-secondary"><?= $totalHistory ?></span>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($history)): ?>
                    <div class="list-group-item text-secondary small py-4 text-center">No allocation forms generated yet.</div>
                <?php endif; ?>
                <?php foreach ($history as $h): ?>
                    <?php
                    $hPayload        = json_decode((string)($h['payload_json'] ?? ''), true) ?: [];
                    $signedEmailedAt = trim((string)($hPayload['signed_copy_emailed_at'] ?? ''));
                    $signedRecips    = trim((string)($hPayload['signed_copy_recipients'] ?? ''));
                    $savedCc         = trim((string)($hPayload['email_cc'] ?? ''));
                    $savedBcc        = trim((string)($hPayload['email_bcc'] ?? ''));
                    ?>
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="fw-bold"><?= e($h['employee_name']) ?></div>
                                <div class="small text-secondary">
                                    <?= $h['form_type'] === 'multi' ? 'Multi-Item' : 'Single-Item' ?> · <?= e($h['issue_date']) ?>
                                </div>
                            </div>
                            <div class="text-end">
                                <?php if ($h['status'] === 'signed'): ?>
                                    <span class="badge text-bg-success">Signed</span>
                                    <?php if ($signedEmailedAt !== ''): ?>
                                        <div class="mt-1">
                                            <span class="badge text-bg-light border text-success" title="Emailed to: <?= e($signedRecips) ?>">
                                                <i class="bi bi-check2-all"></i> Signed Copy Sent
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <div class="mt-1">
                                            <span class="badge text-bg-light border text-warning-emphasis">
                                                Not Emailed Yet
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                <?php elseif ($h['status'] === 'sent'): ?>
                                    <span class="badge text-bg-warning">Sent</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Draft</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($h['status'] === 'signed'): ?>
                            <div class="small text-success mt-1">
                                Signed by <strong><?= e($h['signed_by_name']) ?></strong> on <?= e($h['signed_at']) ?>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex flex-wrap align-items-center gap-1.5 mt-2">
                            <a href="<?= url('allocation-pdf', ['id' => $h['id']]) ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-download"></i> PDF
                            </a>
                            <a href="<?= url('allocation-forms', ['form_id' => $h['id']]) ?>" class="btn btn-sm btn-outline-secondary">
                                Edit / Resend
                            </a>
                            <?php if ($h['status'] === 'signed'): ?>
                                <button type="button"
                                    class="btn btn-sm <?= $signedEmailedAt === '' ? 'btn-success' : 'btn-outline-success' ?>"
                                    title="Email Signed PDF on Thread (CC/BCC only, excluding employee TO)"
                                    onclick='openSendSignedCopyModal(<?= json_encode([
                                                                            "id"            => (int)$h["id"],
                                                                            "employee_name" => (string)$h["employee_name"],
                                                                            "employee_email" => (string)($hPayload["employee_email"] ?? ($h["sent_to_email"] ?? "")),
                                                                            "email_cc"      => $savedCc,
                                                                            "email_bcc"     => $savedBcc,
                                                                            "already_sent"  => $signedEmailedAt !== "",
                                                                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-send-check me-1"></i><?= $signedEmailedAt === '' ? 'Email Signed Copy' : 'Resend Signed' ?>
                                </button>
                            <?php else: ?>
                                <a href="<?= url('sign-allocation', ['token' => $h['token']]) ?>" target="_blank" class="btn btn-sm btn-outline-dark">
                                    Sign Link
                                </a>
                            <?php endif; ?>
                            <?php if ($isSuperAdmin): ?>
                                <form method="post" action="<?= url('allocation-delete') ?>" class="ms-auto" onsubmit="return confirm('Delete this allocation form record permanently?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
                                    <input type="hidden" name="employee_id" value="<?= (int)$selectedEmpId ?>">
                                    <input type="hidden" name="hp" value="<?= (int)$currentPage ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Allocation Form (Super Admin Only)">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="small text-secondary">Page <?= $currentPage ?> of <?= $totalPages ?></span>
                    <div class="btn-group btn-group-sm">
                        <?php
                        $prevParams = array_filter(['employee_id' => $selectedEmpId ?: null, 'hp' => $currentPage > 2 ? $currentPage - 1 : null]);
                        $nextParams = array_filter(['employee_id' => $selectedEmpId ?: null, 'hp' => $currentPage + 1]);
                        ?>
                        <a href="<?= url('allocation-forms', $prevParams) ?>" class="btn btn-outline-secondary <?= $currentPage <= 1 ? 'disabled' : '' ?>">Prev</a>
                        <a href="<?= url('allocation-forms', $nextParams) ?>" class="btn btn-outline-secondary <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">Next</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal: Email Signed Allocation Form on Original Thread (CC/BCC Only) -->
<div class="modal fade" id="sendSignedCopyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="sendSignedModalTitle">
                    <i class="bi bi-send-check text-success me-2"></i>Email Signed Allocation Form
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('allocation-send-signed') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="sendSignedFormId">
                    <input type="hidden" name="employee_id" value="<?= (int)$selectedEmpId ?>">
                    <input type="hidden" name="hp" value="<?= (int)$currentPage ?>">

                    <div class="alert alert-info py-2 px-3 small mb-3">
                        <i class="bi bi-reply-all me-1"></i>
                        Sends the final <strong>Signed PDF</strong> in the <strong>same email thread</strong> (<code>Re:</code>) to CC/BCC recipients only. The employee (<span id="sendSignedExcludedEmp" class="font-monospace"></span>) is automatically excluded from <code>TO</code>.
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">CC Recipients</label>
                        <input type="text" class="form-control form-control-sm" name="email_cc" id="sendSignedCcInput" placeholder="Type name or email...">
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">BCC Recipients</label>
                        <input type="text" class="form-control form-control-sm" name="email_bcc" id="sendSignedBccInput" placeholder="Type name or email...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success fw-semibold">
                        <i class="bi bi-send me-1"></i> Send Signed PDF on Thread
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const ALLOC_COMPUTING_KEYWORDS = <?= $computingKeywordsJson ?: '["laptop","desktop","workstation","macbook","server","mini pc"]' ?>;

    function isComputingCategoryJs(cat) {
        const c = (cat || '').trim().toLowerCase();
        if (!c) return true;
        return ALLOC_COMPUTING_KEYWORDS.some(kw => c === kw || c.includes(kw));
    }

    function isDisplayCategoryJs(cat) {
        const c = (cat || '').trim().toLowerCase();
        return ['monitor', 'display', 'screen', 'tv', 'projector'].some(kw => c === kw || c.includes(kw));
    }

    function syncCategoryFields() {
        const formType = document.getElementById('allocFormType')?.value || 'single';
        const catVal = document.getElementById('allocCategoryInput')?.value || '';
        const isComp = formType === 'multi' ? true : isComputingCategoryJs(catVal);
        const isDisp = isDisplayCategoryJs(catVal);

        const specsBlock = document.getElementById('allocComputingSpecsBlock');
        if (specsBlock) specsBlock.classList.toggle('d-none', !isComp);

        document.querySelectorAll('.alloc-computing-field').forEach(el => {
            el.classList.toggle('d-none', !isComp);
        });
        document.querySelectorAll('.alloc-display-field').forEach(el => {
            el.classList.toggle('d-none', !(isComp || isDisp));
        });
    }

    function toggleFormLayout(val) {
        const box = document.getElementById('singleOnlyFields');
        if (val === 'multi') {
            box.classList.add('d-none');
        } else {
            box.classList.remove('d-none');
        }
        syncCategoryFields();
    }

    function openSendSignedCopyModal(data) {
        document.getElementById('sendSignedModalTitle').innerHTML =
            '<i class="bi bi-send-check text-success me-2"></i>Email Signed PDF — ' + (data.employee_name || 'Employee');
        document.getElementById('sendSignedFormId').value = data.id;
        document.getElementById('sendSignedExcludedEmp').textContent = data.employee_email || 'Employee TO';

        const ccInp = document.getElementById('sendSignedCcInput');
        const bccInp = document.getElementById('sendSignedBccInput');
        if (ccInp) ccInp.value = data.email_cc || '';
        if (bccInp) bccInp.value = data.email_bcc || '';

        bootstrap.Modal.getOrCreateInstance(document.getElementById('sendSignedCopyModal')).show();
    }

    // Live searchable employee selector
    (function() {
        const searchInput = document.getElementById('allocEmployeeSearchInput');
        const dropdown = document.getElementById('allocEmployeeDropdown');
        const hiddenId = document.getElementById('allocEmployeeIdInput');
        const form = document.getElementById('allocEmployeeSelectForm');
        const loadBtn = document.getElementById('allocLoadDevicesBtn');
        const noMatchRow = document.getElementById('allocEmployeeNoMatch');
        const options = dropdown ? Array.from(dropdown.querySelectorAll('.alloc-emp-option')) : [];

        if (!searchInput || !dropdown || !hiddenId || !form) return;

        function filterOptions(query) {
            const q = query.trim().toLowerCase();
            let visibleCount = 0;

            options.forEach(btn => {
                const hay = btn.dataset.search || '';
                const match = (q === '' || hay.includes(q));
                btn.classList.toggle('d-none', !match);
                if (match) visibleCount++;
            });

            if (noMatchRow) {
                noMatchRow.classList.toggle('d-none', visibleCount > 0);
            }
        }

        searchInput.addEventListener('focus', function() {
            searchInput.select();
            filterOptions('');
            dropdown.classList.remove('d-none');
        });

        searchInput.addEventListener('input', function() {
            filterOptions(searchInput.value);
            dropdown.classList.remove('d-none');
        });

        options.forEach(btn => {
            btn.addEventListener('click', function() {
                hiddenId.value = btn.dataset.id;
                if (loadBtn) loadBtn.disabled = false;
                dropdown.classList.add('d-none');
                form.submit();
            });
        });

        document.addEventListener('click', function(e) {
            if (!dropdown.contains(e.target) && e.target !== searchInput) {
                dropdown.classList.add('d-none');
            }
        });
    })();
</script>