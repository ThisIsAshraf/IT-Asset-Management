<?php

/** @var array<string, string> $settings */
$selectedForm = trim((string)($_GET['form'] ?? 'allocation'));
$validForms   = ['allocation', 'clearance', 'gatepass', 'workorder', 'req_exp', 'reports_pdf'];
if (!in_array($selectedForm, $validForms, true)) {
    $selectedForm = 'allocation';
}

// Resolve uploaded organization logo as base64 Data URI for instant live preview
$previewLogoUri = '';
$rawLogoPath    = trim((string)($settings['app_logo'] ?? ''));
if ($rawLogoPath !== '') {
    $diskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($rawLogoPath, '/\\');
    if (file_exists($diskPath) && is_file($diskPath)) {
        $ext  = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            default       => 'image/png',
        };
        $bytes = @file_get_contents($diskPath);
        if ($bytes !== false) {
            $previewLogoUri = 'data:' . $mime . ';base64,' . base64_encode($bytes);
        }
    }
}

$orgFallbackName = trim((string)($settings['app_name'] ?? 'NOOR STAFFING GROUP')) ?: 'NOOR STAFFING GROUP';
$allocHeadingCol = trim((string)($settings['allocation_heading_color'] ?? '#365F91')) ?: '#365F91';
$allocLabelBg    = trim((string)($settings['allocation_label_bg'] ?? '#E7E6E6')) ?: '#E7E6E6';
$reAccentCol     = trim((string)($settings['req_exp_accent_color'] ?? '#8b0000')) ?: '#8b0000';
$reSectionBg     = trim((string)($settings['req_exp_section_bg'] ?? '#e5e7eb')) ?: '#e5e7eb';
$reTotalBg       = trim((string)($settings['req_exp_total_bg'] ?? '#f9e6e6')) ?: '#f9e6e6';
?>

<style>
    .template-preview-shell {
        background: #cbd5e1;
        border: 1px solid #94a3b8;
        border-radius: 10px;
        padding: 16px;
        position: sticky;
        top: 16px;
    }

    .template-a4-viewport {
        max-height: 820px;
        overflow-y: auto;
        padding: 4px;
        display: flex;
        justify-content: center;
    }

    /* True ISO A4 Portrait Aspect Ratio (210mm x 297mm) */
    .template-paper-a4 {
        width: 100%;
        max-width: 595px;
        aspect-ratio: 210 / 297;
        min-height: 800px;
        background: #ffffff;
        border: 1px solid #94a3b8;
        box-shadow: 0 10px 28px rgba(15, 23, 42, 0.16);
        padding: 30px 34px;
        color: #111827;
        font-family: Arial, Helvetica, sans-serif;
        font-size: 0.72rem;
        line-height: 1.4;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .template-paper-a4 table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }

    .template-paper-a4 th,
    .template-paper-a4 td {
        border: 1px solid #4b5563;
        padding: 4px 7px;
        font-size: 0.68rem;
        vertical-align: middle;
    }

    .alloc-sec-title {
        font-weight: 700;
        font-size: 0.78rem;
        margin-top: 8px;
        margin-bottom: 3px;
    }

    .alloc-sec-sub {
        font-style: italic;
        color: #374151;
        font-size: 0.65rem;
        margin-bottom: 4px;
    }
</style>

<!-- Top Form Selector Bar -->
<div class="card shadow-sm mb-4 border-primary-subtle">
    <div class="card-body py-3">
        <div class="row g-3 align-items-center">
            <div class="col-12 col-md-5">
                <label for="templateTypeSelector" class="form-label small fw-bold text-uppercase text-secondary mb-1">
                    <i class="bi bi-sliders2 text-primary me-1"></i> Select Form / Document Template to Configure
                </label>
                <select id="templateTypeSelector" class="form-select fw-semibold" onchange="switchTemplateEditor(this.value)">
                    <option value="allocation" <?= $selectedForm === 'allocation' ? 'selected' : '' ?>>
                        1. IT Equipment Allocation &amp; Handover Form (PDF + E-Sign Email)
                    </option>
                    <option value="clearance" <?= $selectedForm === 'clearance' ? 'selected' : '' ?>>
                        2. Offboarding IT Clearance &amp; Handover Certificate
                    </option>
                    <option value="gatepass" <?= $selectedForm === 'gatepass' ? 'selected' : '' ?>>
                        3. Asset Transfer Gate Pass &amp; Movement Slip
                    </option>
                    <option value="workorder" <?= $selectedForm === 'workorder' ? 'selected' : '' ?>>
                        4. Vendor Work Order &amp; Procurement Authorization
                    </option>
                    <option value="req_exp" <?= $selectedForm === 'req_exp' ? 'selected' : '' ?>>
                        5. Requisition &amp; Expense Reimbursement Forms (A4 PDF)
                    </option>
                    <option value="reports_pdf" <?= $selectedForm === 'reports_pdf' ? 'selected' : '' ?>>
                        6. Exported PDF Reports — Header, Colors &amp; Subtitles
                    </option>
                </select>
            </div>
            <div class="col-12 col-md-7">
                <div class="d-flex flex-wrap gap-1.5 justify-content-md-end pt-md-3">
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'allocation' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="allocation" onclick="switchTemplateEditor('allocation')">
                        <i class="bi bi-file-earmark-text me-1"></i> Allocation
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'clearance' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="clearance" onclick="switchTemplateEditor('clearance')">
                        <i class="bi bi-person-check me-1"></i> Clearance
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'gatepass' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="gatepass" onclick="switchTemplateEditor('gatepass')">
                        <i class="bi bi-truck me-1"></i> Gate Pass
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'workorder' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="workorder" onclick="switchTemplateEditor('workorder')">
                        <i class="bi bi-file-earmark-richtext me-1"></i> Work Order
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'req_exp' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="req_exp" onclick="switchTemplateEditor('req_exp')">
                        <i class="bi bi-receipt me-1"></i> Requisition &amp; Expense
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'reports_pdf' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="reports_pdf" onclick="switchTemplateEditor('reports_pdf')">
                        <i class="bi bi-file-earmark-pdf me-1"></i> PDF Reports
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===================================================================== -->
<!-- 1. IT EQUIPMENT ALLOCATION FORM                                       -->
<!-- ===================================================================== -->
<div class="template-panel <?= $selectedForm === 'allocation' ? '' : 'd-none' ?>" id="panel-allocation">
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="allocation">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">IT Equipment Allocation Form Settings</h6>
                            <small class="text-secondary">Customize PDF colors, logo dimensions, signatory, and e-sign email.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Allocation
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="allocationShowLogo" name="allocation_show_logo" value="1"
                                    <?= ($settings['allocation_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>
                                    onchange="updateAllocationPreview()">
                                <label class="form-check-label fw-semibold" for="allocationShowLogo">Show Company Logo on Allocation Form PDF</label>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Heading Color</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpAllocHeadingColor" name="allocation_heading_color"
                                        value="<?= e($allocHeadingCol) ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateAllocationPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($allocHeadingCol)) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Table Label Background</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpAllocLabelBg" name="allocation_label_bg"
                                        value="<?= e($allocLabelBg) ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateAllocationPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($allocLabelBg)) ?>" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6 col-md-3">
                                <label class="form-label fw-semibold small">Logo H (px)</label>
                                <input type="number" min="24" max="140" class="form-control form-control-sm" id="inpAllocLogoH" name="allocation_logo_height"
                                    value="<?= e($settings['allocation_logo_height'] ?? '56') ?>" oninput="updateAllocationPreview()" required>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label fw-semibold small">Logo W (px)</label>
                                <input type="number" min="60" max="320" class="form-control form-control-sm" id="inpAllocLogoW" name="allocation_logo_width"
                                    value="<?= e($settings['allocation_logo_width'] ?? '190') ?>" oninput="updateAllocationPreview()" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Default "Assigned By"</label>
                                <input class="form-control form-control-sm" id="inpAllocIssuer" name="allocation_default_issuer"
                                    value="<?= e($settings['allocation_default_issuer'] ?? '') ?>" placeholder="Optional signatory name" oninput="updateAllocationPreview()">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Form Declaration Text</label>
                            <textarea class="form-control form-control-sm" id="inpAllocDecl" name="allocation_form_declaration" rows="4"
                                oninput="updateAllocationPreview()"><?= e($settings['allocation_form_declaration'] ?? \App\Services\AllocationFormService::DEFAULT_DECLARATION) ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Optional PDF Footer Note</label>
                            <input class="form-control form-control-sm" id="inpAllocFooter" name="allocation_footer_note"
                                value="<?= e($settings['allocation_footer_note'] ?? '') ?>" placeholder="Optional footer note..." oninput="updateAllocationPreview()">
                        </div>

                        <div class="border-top pt-3 mt-3">
                            <div class="small fw-bold text-uppercase text-secondary mb-2">E-Sign Request Email Template</div>
                            <div class="mb-2">
                                <label class="form-label fw-semibold small">Email Subject</label>
                                <input class="form-control form-control-sm" name="allocation_email_subject" value="<?= e($settings['allocation_email_subject'] ?? \App\Services\AllocationFormService::DEFAULT_EMAIL_SUBJECT) ?>">
                            </div>
                            <div>
                                <label class="form-label fw-semibold small">Email Body</label>
                                <textarea class="form-control form-control-sm font-monospace" name="allocation_email_body" rows="4"><?= e($settings['allocation_email_body'] ?? \App\Services\AllocationFormService::DEFAULT_EMAIL_BODY) ?></textarea>
                                <div class="form-text small">Placeholders: <code>{{employee_name}}</code>, <code>{{asset_summary}}</code>, <code>{{sign_url}}</code>, <code>{{date}}</code>, <code>{{company_name}}</code></div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Live Preview: Exact Allocation Form PDF Layout (A4 Sheet) -->
        <div class="col-12 col-xl-6">
            <div class="template-preview-shell">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge text-bg-dark"><i class="bi bi-file-earmark me-1"></i> A4 Live Preview &middot; Allocation Form</span>
                    <span class="small text-dark fw-medium">210mm &times; 297mm</span>
                </div>
                <div class="template-a4-viewport">
                    <div class="template-paper-a4">
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="alloc-main-title fw-bold" style="color: <?= e($allocHeadingCol) ?>; font-size: 0.98rem; letter-spacing: 0.01em;">
                                    IT EQUIPMENT ALLOCATION FORM (MULTI-ITEM)
                                </div>
                                <div id="prevAllocLogoWrap" class="text-end">
                                    <?php if ($previewLogoUri !== ''): ?>
                                        <img id="prevAllocLogoImg" src="<?= $previewLogoUri ?>" alt="Logo"
                                            style="height: <?= (int)($settings['allocation_logo_height'] ?? 56) ?>px; max-width: <?= (int)($settings['allocation_logo_width'] ?? 190) ?>px; object-fit: contain;">
                                    <?php else: ?>
                                        <span class="fw-bold text-secondary">[Company Logo]</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="alloc-sec-title alloc-heading-el" style="color: <?= e($allocHeadingCol) ?>;">1. Employee Details</div>
                            <table>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="width: 34%; background: <?= e($allocLabelBg) ?>;">Assigned to (Name)</th>
                                    <td class="fw-bold" style="width: 66%;">John Doe</td>
                                </tr>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="background: <?= e($allocLabelBg) ?>;">Employee ID</th>
                                    <td>john.doe@company.com</td>
                                </tr>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="background: <?= e($allocLabelBg) ?>;">Date of Issue</th>
                                    <td><?= date('jS F Y') ?></td>
                                </tr>
                            </table>

                            <div class="alloc-sec-title alloc-heading-el" style="color: <?= e($allocHeadingCol) ?>;">2. Asset Inventory List</div>
                            <div class="alloc-sec-sub">Please list all equipment being assigned to the employee in this bundle (e.g., Laptop, Monitor, Keyboard, Mouse).</div>
                            <table>
                                <thead>
                                    <tr>
                                        <th class="prev-alloc-th fw-bold text-center" style="width: 7%; background: <?= e($allocLabelBg) ?>;">No.</th>
                                        <th class="prev-alloc-th fw-bold" style="width: 23%; background: <?= e($allocLabelBg) ?>;">Equipment Category</th>
                                        <th class="prev-alloc-th fw-bold" style="width: 24%; background: <?= e($allocLabelBg) ?>;">Brand &amp; Model</th>
                                        <th class="prev-alloc-th fw-bold" style="width: 24%; background: <?= e($allocLabelBg) ?>;">Serial Number</th>
                                        <th class="prev-alloc-th fw-bold" style="width: 22%; background: <?= e($allocLabelBg) ?>;">Equipment ID</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="text-center">1</td>
                                        <td>Laptop</td>
                                        <td>Enterprise Laptop 14"</td>
                                        <td class="font-monospace">SN0000000001</td>
                                        <td class="font-monospace fw-bold">TAG-000001</td>
                                    </tr>
                                    <tr>
                                        <td class="text-center">2</td>
                                        <td>Monitor</td>
                                        <td>24" Full HD Monitor</td>
                                        <td class="font-monospace">SN0000000002</td>
                                        <td class="font-monospace fw-bold">TAG-000002</td>
                                    </tr>
                                    <tr>
                                        <td class="text-center">3</td>
                                        <td>Headphone</td>
                                        <td>Business Headset</td>
                                        <td></td>
                                        <td class="font-monospace fw-bold">TAG-000003</td>
                                    </tr>
                                    <tr>
                                        <td class="text-center">4</td>
                                        <td>Keyboard&amp;Mouse</td>
                                        <td>Wireless Combo</td>
                                        <td></td>
                                        <td class="font-monospace fw-bold">TAG-000004</td>
                                    </tr>
                                    <tr>
                                        <td class="text-center">5</td>
                                        <td>&nbsp;</td>
                                        <td>&nbsp;</td>
                                        <td>&nbsp;</td>
                                        <td>&nbsp;</td>
                                    </tr>
                                </tbody>
                            </table>

                            <div class="alloc-sec-title alloc-heading-el" style="color: <?= e($allocHeadingCol) ?>;">3. Primary Device Details (If Applicable)</div>
                            <div class="alloc-sec-sub">Fill this out only for the main computing device (like the laptop or desktop) in the bundle above.</div>
                            <table>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="width: 34%; background: <?= e($allocLabelBg) ?>;">MAC Address (Wi-Fi)</th>
                                    <td style="width: 66%;">&nbsp;</td>
                                </tr>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="background: <?= e($allocLabelBg) ?>;">MAC Address (LAN)</th>
                                    <td>&nbsp;</td>
                                </tr>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="background: <?= e($allocLabelBg) ?>;">Operating System</th>
                                    <td>&nbsp;</td>
                                </tr>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="background: <?= e($allocLabelBg) ?>;">RAM / Storage</th>
                                    <td>&nbsp;</td>
                                </tr>
                            </table>

                            <div class="alloc-sec-title alloc-heading-el" style="color: <?= e($allocHeadingCol) ?>;">4. Condition &amp; Remarks</div>
                            <table>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="width: 34%; background: <?= e($allocLabelBg) ?>;">Accessories Included (Cables, Chargers, Bags)</th>
                                    <td style="width: 66%;">&nbsp;</td>
                                </tr>
                                <tr>
                                    <th class="prev-alloc-th fw-bold" style="background: <?= e($allocLabelBg) ?>;">Defects or Missing Items (if any)</th>
                                    <td>&nbsp;</td>
                                </tr>
                            </table>

                            <div class="alloc-sec-title alloc-heading-el" style="color: <?= e($allocHeadingCol) ?>;">5. Declaration</div>
                            <p id="prevAllocDecl" style="font-size: 0.66rem; line-height: 1.42; color: #1f2937; margin-bottom: 14px;">
                                <?= e($settings['allocation_form_declaration'] ?? \App\Services\AllocationFormService::DEFAULT_DECLARATION) ?>
                            </p>
                        </div>

                        <div>
                            <div class="row g-4 pt-2">
                                <div class="col-6">
                                    <div style="height: 16px;"></div>
                                    <div style="border-top: 1px solid #111827; padding-top: 4px; font-weight: 700; font-size: 0.7rem;">
                                        Signature (Employee)
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div id="prevAllocIssuer" class="fst-italic text-secondary" style="height: 16px; font-size: 0.68rem;">
                                        <?= e(($settings['allocation_default_issuer'] ?? '') !== '' ? $settings['allocation_default_issuer'] : 'IT Administrator') ?>
                                    </div>
                                    <div style="border-top: 1px solid #111827; padding-top: 4px; font-weight: 700; font-size: 0.7rem;">
                                        Assigned By (Name &amp; Signature)
                                    </div>
                                </div>
                            </div>

                            <div id="prevAllocFooter" class="mt-2 pt-1 text-secondary text-center" style="font-size: 0.64rem;">
                                <?= e($settings['allocation_footer_note'] ?? '') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===================================================================== -->
<!-- 2. OFFBOARDING IT CLEARANCE CERTIFICATE                               -->
<!-- ===================================================================== -->
<div class="template-panel <?= $selectedForm === 'clearance' ? '' : 'd-none' ?>" id="panel-clearance">
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="clearance">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">Offboarding IT Clearance Certificate Settings</h6>
                            <small class="text-secondary">Customize certificate logo, header, statement, and signature labels.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Certificate
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3 align-items-center">
                            <div class="col-7">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="clearanceShowLogo" name="clearance_show_logo" value="1"
                                        <?= ($settings['clearance_show_logo'] ?? '1') === '1' ? 'checked' : '' ?> onchange="updateClearancePreview()">
                                    <label class="form-check-label fw-semibold" for="clearanceShowLogo">Show Company Logo</label>
                                </div>
                            </div>
                            <div class="col-5">
                                <label class="form-label fw-semibold small">Logo Height (px)</label>
                                <input type="number" min="24" max="140" class="form-control form-control-sm" id="inpClrLogoH" name="clearance_logo_height"
                                    value="<?= e($settings['clearance_logo_height'] ?? '56') ?>" oninput="updateClearancePreview()" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Organization Header</label>
                                <input class="form-control form-control-sm" id="inpClrHeader" name="clearance_company_header"
                                    value="<?= e($settings['clearance_company_header'] ?? 'NOOR STAFFING GROUP') ?>" oninput="updateClearancePreview()" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Certificate Title</label>
                                <input class="form-control form-control-sm" id="inpClrTitle" name="clearance_cert_title"
                                    value="<?= e($settings['clearance_cert_title'] ?? 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE') ?>" oninput="updateClearancePreview()" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Accent &amp; Border Color</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpClrAccent" name="clearance_accent_color"
                                        value="<?= e($settings['clearance_accent_color'] ?? '#1e293b') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateClearancePreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['clearance_accent_color'] ?? '#1e293b')) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Table Header Background</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpClrThBg" name="clearance_table_header_bg"
                                        value="<?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateClearancePreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['clearance_table_header_bg'] ?? '#f1f5f9')) ?>" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Certification Statement</label>
                            <textarea class="form-control form-control-sm" id="inpClrStmt" name="clearance_statement" rows="3"
                                oninput="updateClearancePreview()" required><?= e($settings['clearance_statement'] ?? \App\Controllers\SettingsController::DEFAULT_CLEARANCE_STATEMENT) ?></textarea>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Left Signatory Label</label>
                                <input class="form-control form-control-sm" id="inpClrSigL" name="clearance_left_sig_label"
                                    value="<?= e($settings['clearance_left_sig_label'] ?? 'IT Administrator Signature') ?>" oninput="updateClearancePreview()" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Right Signatory Label</label>
                                <input class="form-control form-control-sm" id="inpClrSigR" name="clearance_right_sig_label"
                                    value="<?= e($settings['clearance_right_sig_label'] ?? 'Employee Signature') ?>" oninput="updateClearancePreview()" required>
                            </div>
                        </div>

                        <div class="mb-1">
                            <label class="form-label fw-semibold small">Optional Footer Note</label>
                            <input class="form-control form-control-sm" id="inpClrFooter" name="clearance_footer_note"
                                value="<?= e($settings['clearance_footer_note'] ?? '') ?>" oninput="updateClearancePreview()">
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Live Preview: Clearance Certificate (A4 Sheet) -->
        <div class="col-12 col-xl-6">
            <div class="template-preview-shell">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge text-bg-dark"><i class="bi bi-file-earmark me-1"></i> A4 Live Preview &middot; Clearance Certificate</span>
                    <span class="small text-dark fw-medium">210mm &times; 297mm</span>
                </div>
                <div class="template-a4-viewport">
                    <div class="template-paper-a4" id="prevClrPaper" style="border-top: 6px solid <?= e($settings['clearance_accent_color'] ?? '#1e293b') ?>;">
                        <div>
                            <div class="text-center border-bottom pb-3 mb-3">
                                <div id="prevClrLogoWrap" class="mb-2">
                                    <?php if ($previewLogoUri !== ''): ?>
                                        <img id="prevClrLogoImg" src="<?= $previewLogoUri ?>" alt="Logo"
                                            style="height: <?= (int)($settings['clearance_logo_height'] ?? 56) ?>px; object-fit: contain;">
                                    <?php endif; ?>
                                </div>
                                <div id="prevClrHeader" class="fw-bold fs-6" style="color: <?= e($settings['clearance_accent_color'] ?? '#1e293b') ?>;">
                                    <?= e($settings['clearance_company_header'] ?? 'NOOR STAFFING GROUP') ?>
                                </div>
                                <div id="prevClrTitle" class="fw-bold small text-uppercase text-dark mt-1">
                                    <?= e($settings['clearance_cert_title'] ?? 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE') ?>
                                </div>
                            </div>

                            <table>
                                <tr>
                                    <th class="prev-clr-th" style="width: 25%; background: <?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>;">Employee Name</th>
                                    <td style="width: 25%;">John Doe</td>
                                    <th class="prev-clr-th" style="width: 25%; background: <?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>;">Employee ID</th>
                                    <td style="width: 25%;">EMP-0001</td>
                                </tr>
                                <tr>
                                    <th class="prev-clr-th" style="background: <?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>;">Department</th>
                                    <td>Operations</td>
                                    <th class="prev-clr-th" style="background: <?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>;">Clearance Date</th>
                                    <td><?= date('Y-m-d') ?></td>
                                </tr>
                            </table>

                            <p id="prevClrStmt" class="small text-secondary mb-3">
                                <?= e($settings['clearance_statement'] ?? \App\Controllers\SettingsController::DEFAULT_CLEARANCE_STATEMENT) ?>
                            </p>

                            <table>
                                <thead>
                                    <tr>
                                        <th class="prev-clr-th" style="background: <?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>;">Asset Tag</th>
                                        <th class="prev-clr-th" style="background: <?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>;">Returned Hardware</th>
                                        <th class="prev-clr-th" style="background: <?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>;">Condition</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="font-monospace fw-bold">TAG-000001</td>
                                        <td>Enterprise Laptop 14"</td>
                                        <td><span class="badge text-bg-success">Good / Returned</span></td>
                                    </tr>
                                    <tr>
                                        <td class="font-monospace fw-bold">TAG-000002</td>
                                        <td>24" Full HD Monitor</td>
                                        <td><span class="badge text-bg-success">Good / Returned</span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div>
                            <div class="row g-4 pt-4 mb-3">
                                <div class="col-6 text-center">
                                    <div class="border-top border-secondary pt-1 small fw-semibold" id="prevClrSigL">
                                        <?= e($settings['clearance_left_sig_label'] ?? 'IT Administrator Signature') ?>
                                    </div>
                                </div>
                                <div class="col-6 text-center">
                                    <div class="border-top border-secondary pt-1 small fw-semibold" id="prevClrSigR">
                                        <?= e($settings['clearance_right_sig_label'] ?? 'Employee Signature') ?>
                                    </div>
                                </div>
                            </div>

                            <div id="prevClrFooter" class="border-top pt-2 small text-secondary text-center">
                                <?= e($settings['clearance_footer_note'] ?? '') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===================================================================== -->
<!-- 3. ASSET TRANSFER GATE PASS & MOVEMENT SLIP                           -->
<!-- ===================================================================== -->
<div class="template-panel <?= $selectedForm === 'gatepass' ? '' : 'd-none' ?>" id="panel-gatepass">
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="gatepass">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">Asset Transfer Gate Pass &amp; Movement Slip</h6>
                            <small class="text-secondary">Customize printable movement slip logo, QR code, colors, and 3 signature blocks.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Gate Pass
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3 align-items-end">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Organization Header</label>
                                <input class="form-control form-control-sm" id="inpGpHeader" name="gatepass_company_header"
                                    value="<?= e($settings['gatepass_company_header'] ?? 'NOOR STAFFING GROUP') ?>" oninput="updateGatepassPreview()" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Document Title</label>
                                <input class="form-control form-control-sm" id="inpGpTitle" name="gatepass_title"
                                    value="<?= e($settings['gatepass_title'] ?? 'IT ASSET MOVEMENT & GATE PASS SLIP') ?>" oninput="updateGatepassPreview()" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3 align-items-end">
                            <div class="col-4">
                                <label class="form-label fw-semibold small">Slip Ref Prefix</label>
                                <input class="form-control form-control-sm font-monospace text-uppercase" id="inpGpPrefix" name="gatepass_ref_prefix" maxlength="10"
                                    value="<?= e($settings['gatepass_ref_prefix'] ?? 'TRF') ?>" oninput="updateGatepassPreview()" required>
                            </div>
                            <div class="col-4">
                                <label class="form-label fw-semibold small">Logo Height (px)</label>
                                <input type="number" min="24" max="140" class="form-control form-control-sm" id="inpGpLogoH" name="gatepass_logo_height"
                                    value="<?= e($settings['gatepass_logo_height'] ?? '52') ?>" oninput="updateGatepassPreview()" required>
                            </div>
                            <div class="col-4">
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input" type="checkbox" role="switch" id="gatepassShowLogo" name="gatepass_show_logo" value="1"
                                        <?= ($settings['gatepass_show_logo'] ?? '1') === '1' ? 'checked' : '' ?> onchange="updateGatepassPreview()">
                                    <label class="form-check-label fw-semibold small" for="gatepassShowLogo">Logo</label>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="gatepassShowQr" name="gatepass_show_qr" value="1"
                                        <?= ($settings['gatepass_show_qr'] ?? '1') === '1' ? 'checked' : '' ?> onchange="updateGatepassPreview()">
                                    <label class="form-check-label fw-semibold small" for="gatepassShowQr">QR Code</label>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Accent &amp; Border Color</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpGpAccent" name="gatepass_accent_color"
                                        value="<?= e($settings['gatepass_accent_color'] ?? '#1e293b') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateGatepassPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['gatepass_accent_color'] ?? '#1e293b')) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Table Header Background</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpGpThBg" name="gatepass_table_header_bg"
                                        value="<?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateGatepassPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['gatepass_table_header_bg'] ?? '#f1f5f9')) ?>" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Authorization Declaration Statement</label>
                            <textarea class="form-control form-control-sm" id="inpGpStmt" name="gatepass_statement" rows="2"
                                oninput="updateGatepassPreview()" required><?= e($settings['gatepass_statement'] ?? \App\Controllers\SettingsController::DEFAULT_GATEPASS_STATEMENT) ?></textarea>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Signature 1 (Left)</label>
                                <input class="form-control form-control-sm" id="inpGpSig1" name="gatepass_sig1_label"
                                    value="<?= e($settings['gatepass_sig1_label'] ?? 'Authorized By (IT)') ?>" oninput="updateGatepassPreview()" required>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Signature 2 (Center)</label>
                                <input class="form-control form-control-sm" id="inpGpSig2" name="gatepass_sig2_label"
                                    value="<?= e($settings['gatepass_sig2_label'] ?? 'Dispatched / Security') ?>" oninput="updateGatepassPreview()" required>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Signature 3 (Right)</label>
                                <input class="form-control form-control-sm" id="inpGpSig3" name="gatepass_sig3_label"
                                    value="<?= e($settings['gatepass_sig3_label'] ?? 'Received By & Date') ?>" oninput="updateGatepassPreview()" required>
                            </div>
                        </div>

                        <div class="mb-1">
                            <label class="form-label fw-semibold small">Security / Gate Footer Notice</label>
                            <input class="form-control form-control-sm" id="inpGpFooter" name="gatepass_footer_note"
                                value="<?= e($settings['gatepass_footer_note'] ?? 'Present this signed gate pass to building security upon equipment exit or entry.') ?>" oninput="updateGatepassPreview()">
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Live Preview: Gate Pass Slip (A4 Sheet) -->
        <div class="col-12 col-xl-6">
            <div class="template-preview-shell">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge text-bg-dark"><i class="bi bi-file-earmark me-1"></i> A4 Live Preview &middot; Gate Pass Slip</span>
                    <span class="small text-dark fw-medium">210mm &times; 297mm</span>
                </div>
                <div class="template-a4-viewport">
                    <div class="template-paper-a4" id="prevGpPaper" style="border-top: 6px solid <?= e($settings['gatepass_accent_color'] ?? '#1e293b') ?>;">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-2 border-bottom pb-3 mb-3">
                                <div class="d-flex align-items-center gap-2">
                                    <div id="prevGpLogoWrap">
                                        <?php if ($previewLogoUri !== ''): ?>
                                            <img id="prevGpLogoImg" src="<?= $previewLogoUri ?>" alt="Logo"
                                                style="height: <?= (int)($settings['gatepass_logo_height'] ?? 52) ?>px; object-fit: contain;">
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div id="prevGpHeader" class="fw-bold fs-6" style="color: <?= e($settings['gatepass_accent_color'] ?? '#1e293b') ?>;">
                                            <?= e($settings['gatepass_company_header'] ?? 'NOOR STAFFING GROUP') ?>
                                        </div>
                                        <div id="prevGpTitle" class="fw-bold small text-uppercase">
                                            <?= e($settings['gatepass_title'] ?? 'IT ASSET MOVEMENT & GATE PASS SLIP') ?>
                                        </div>
                                        <span class="badge text-bg-primary mt-1" style="font-size: 0.65rem;">INTER-BRANCH RELOCATION</span>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2 text-end">
                                    <div>
                                        <div class="text-secondary" style="font-size: 0.65rem;">PASS REF</div>
                                        <div id="prevGpRef" class="font-monospace fw-bold" style="color: <?= e($settings['gatepass_accent_color'] ?? '#1e293b') ?>;">
                                            <?= e(($settings['gatepass_ref_prefix'] ?? 'TRF') . '-000001') ?>
                                        </div>
                                        <div class="text-secondary" style="font-size: 0.68rem;">Issued: <?= date('Y-m-d') ?></div>
                                    </div>
                                    <div id="prevGpQrBox" class="border rounded p-1 bg-light text-center" style="width: 48px; height: 48px;">
                                        <i class="bi bi-qr-code fs-4 text-dark"></i>
                                    </div>
                                </div>
                            </div>

                            <p id="prevGpStmt" class="small text-secondary mb-3">
                                <?= e($settings['gatepass_statement'] ?? \App\Controllers\SettingsController::DEFAULT_GATEPASS_STATEMENT) ?>
                            </p>

                            <table>
                                <tr>
                                    <th class="prev-gp-th" style="width: 24%; background: <?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>;">Asset Tag</th>
                                    <td class="font-monospace fw-bold" style="width: 26%;">TAG-000001</td>
                                    <th class="prev-gp-th" style="width: 24%; background: <?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>;">Category</th>
                                    <td style="width: 26%;">Laptop</td>
                                </tr>
                                <tr>
                                    <th class="prev-gp-th" style="background: <?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>;">Device Name</th>
                                    <td>Enterprise Laptop 14"</td>
                                    <th class="prev-gp-th" style="background: <?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>;">Serial Number</th>
                                    <td class="font-monospace">SN-00000001</td>
                                </tr>
                            </table>

                            <table>
                                <thead>
                                    <tr>
                                        <th class="prev-gp-th" style="width: 50%; background: <?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>;">Released From (Origin)</th>
                                        <th class="prev-gp-th" style="width: 50%; background: <?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>;">Transferred To (Destination)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <strong>Branch A (HQ)</strong><br>
                                            <span class="text-secondary">Custodian: IT Stock Pool</span>
                                        </td>
                                        <td>
                                            <strong>Branch B (Regional)</strong><br>
                                            <span class="text-secondary">Custodian: John Doe</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td colspan="2">
                                            <span class="text-secondary">Reason:</span> <strong>Standard operational hardware relocation</strong>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div>
                            <div class="row g-2 pt-3 mb-3">
                                <div class="col-4">
                                    <div class="border rounded p-2 bg-light text-center">
                                        <div class="border-top border-secondary mt-4 pt-1 fw-semibold" style="font-size: 0.68rem;" id="prevGpSig1">
                                            <?= e($settings['gatepass_sig1_label'] ?? 'Authorized By (IT)') ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="border rounded p-2 bg-light text-center">
                                        <div class="border-top border-secondary mt-4 pt-1 fw-semibold" style="font-size: 0.68rem;" id="prevGpSig2">
                                            <?= e($settings['gatepass_sig2_label'] ?? 'Dispatched / Security') ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="border rounded p-2 bg-light text-center">
                                        <div class="border-top border-secondary mt-4 pt-1 fw-semibold" style="font-size: 0.68rem;" id="prevGpSig3">
                                            <?= e($settings['gatepass_sig3_label'] ?? 'Received By & Date') ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="border-top pt-2 d-flex justify-content-between small text-secondary" style="font-size: 0.68rem;">
                                <span id="prevGpFooter"><?= e($settings['gatepass_footer_note'] ?? 'Present this signed gate pass to building security upon equipment exit or entry.') ?></span>
                                <span class="font-monospace" id="prevGpRefFooter"><?= e(($settings['gatepass_ref_prefix'] ?? 'TRF') . '-000001') ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===================================================================== -->
<!-- 4. VENDOR WORK ORDER & PROCUREMENT AUTHORIZATION                      -->
<!-- ===================================================================== -->
<div class="template-panel <?= $selectedForm === 'workorder' ? '' : 'd-none' ?>" id="panel-workorder">
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="workorder">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">Vendor Work Order Template &amp; Presets</h6>
                            <small class="text-secondary">Configure A4 logo layout, colors, default signatory, and preset Terms &amp; Conditions.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Work Order
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3 align-items-end">
                            <div class="col-4">
                                <div class="form-check form-switch pb-1">
                                    <input class="form-check-input" type="checkbox" role="switch" id="woShowLogo" name="wo_show_logo" value="1"
                                        <?= ($settings['wo_show_logo'] ?? '1') === '1' ? 'checked' : '' ?> onchange="updateWorkOrderPreview()">
                                    <label class="form-check-label fw-semibold small" for="woShowLogo">Show Logo</label>
                                </div>
                            </div>
                            <div class="col-4">
                                <label class="form-label fw-semibold small">Logo Alignment</label>
                                <select class="form-select form-select-sm" id="inpWoLogoAlign" name="wo_logo_align" onchange="updateWorkOrderPreview()">
                                    <?php $wa = $settings['wo_logo_align'] ?? 'center'; ?>
                                    <option value="center" <?= $wa === 'center' ? 'selected' : '' ?>>Center (Default)</option>
                                    <option value="left" <?= $wa === 'left' ? 'selected' : '' ?>>Left</option>
                                    <option value="right" <?= $wa === 'right' ? 'selected' : '' ?>>Right</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label fw-semibold small">Logo Height (px)</label>
                                <input type="number" min="24" max="140" class="form-control form-control-sm" id="inpWoLogoH" name="wo_logo_height"
                                    value="<?= e($settings['wo_logo_height'] ?? '68') ?>" oninput="updateWorkOrderPreview()" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Subject &amp; Accent Color</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpWoAccent" name="wo_accent_color"
                                        value="<?= e($settings['wo_accent_color'] ?? '#111827') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateWorkOrderPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['wo_accent_color'] ?? '#111827')) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Table Header Background</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpWoThBg" name="wo_table_header_bg"
                                        value="<?= e($settings['wo_table_header_bg'] ?? '#ffffff') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateWorkOrderPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['wo_table_header_bg'] ?? '#ffffff')) ?>" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="border-top pt-3 mb-3">
                            <div class="small fw-bold text-uppercase text-secondary mb-2">Default Authorized Signatory ("Sincerely")</div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small mb-1">Full Name</label>
                                    <input class="form-control form-control-sm" id="inpWoSigName" name="wo_default_sig_name"
                                        value="<?= e($settings['wo_default_sig_name'] ?? 'Ashraful Alam Shihab') ?>" oninput="updateWorkOrderPreview()">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1">Designation</label>
                                    <input class="form-control form-control-sm" id="inpWoSigTitle" name="wo_default_sig_title"
                                        value="<?= e($settings['wo_default_sig_title'] ?? 'Senior Desktop Support Specialist') ?>" oninput="updateWorkOrderPreview()">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1">Phone</label>
                                    <input class="form-control form-control-sm" id="inpWoSigPhone" name="wo_default_sig_phone"
                                        value="<?= e($settings['wo_default_sig_phone'] ?? '+8801982401992') ?>" oninput="updateWorkOrderPreview()">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1">Email</label>
                                    <input class="form-control form-control-sm" id="inpWoSigEmail" name="wo_default_sig_email"
                                        value="<?= e($settings['wo_default_sig_email'] ?? 'ashihab@noorstaffing.com') ?>" oninput="updateWorkOrderPreview()">
                                </div>
                            </div>
                        </div>

                        <div class="border-top pt-3 mb-3">
                            <div class="small fw-bold text-uppercase text-secondary mb-2">Preset 1: Priced Hardware Supply (Intro &amp; Terms)</div>
                            <textarea class="form-control form-control-sm mb-2" name="wo_preset_priced_intro" rows="2"><?= e($settings['wo_preset_priced_intro'] ?? \App\Services\WorkOrderService::DEFAULT_INTRO_PRICED) ?></textarea>
                            <textarea class="form-control form-control-sm" id="inpWoTermsPriced" name="wo_preset_priced_terms" rows="4" oninput="updateWorkOrderPreview()"><?= e($settings['wo_preset_priced_terms'] ?? \App\Services\WorkOrderService::DEFAULT_TERMS_PRICED) ?></textarea>
                        </div>

                        <div class="border-top pt-3 mb-3">
                            <div class="small fw-bold text-uppercase text-secondary mb-2">Preset 2: Pending Final Quote / Unpriced (Intro &amp; Terms)</div>
                            <textarea class="form-control form-control-sm mb-2" name="wo_preset_unpriced_intro" rows="2"><?= e($settings['wo_preset_unpriced_intro'] ?? \App\Services\WorkOrderService::DEFAULT_INTRO_UNPRICED) ?></textarea>
                            <textarea class="form-control form-control-sm" name="wo_preset_unpriced_terms" rows="4"><?= e($settings['wo_preset_unpriced_terms'] ?? \App\Services\WorkOrderService::DEFAULT_TERMS_UNPRICED) ?></textarea>
                        </div>

                        <div class="border-top pt-3 mb-2">
                            <div class="small fw-bold text-uppercase text-secondary mb-2">Preset 3: Service / Installation Work Order (Intro &amp; Terms)</div>
                            <textarea class="form-control form-control-sm mb-2" name="wo_preset_service_intro" rows="2"><?= e($settings['wo_preset_service_intro'] ?? \App\Services\WorkOrderService::DEFAULT_INTRO_SERVICE) ?></textarea>
                            <textarea class="form-control form-control-sm" name="wo_preset_service_terms" rows="4"><?= e($settings['wo_preset_service_terms'] ?? \App\Services\WorkOrderService::DEFAULT_TERMS_SERVICE) ?></textarea>
                        </div>

                        <div>
                            <label class="form-label fw-semibold small">Optional Bottom Footer Note</label>
                            <input class="form-control form-control-sm" id="inpWoFooter" name="wo_footer_note"
                                value="<?= e($settings['wo_footer_note'] ?? '') ?>" oninput="updateWorkOrderPreview()">
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Live Preview: Vendor Work Order (A4 Sheet) -->
        <div class="col-12 col-xl-6">
            <div class="template-preview-shell">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge text-bg-dark"><i class="bi bi-file-earmark me-1"></i> A4 Live Preview &middot; Vendor Work Order</span>
                    <span class="small text-dark fw-medium">210mm &times; 297mm</span>
                </div>
                <div class="template-a4-viewport">
                    <div class="template-paper-a4">
                        <div>
                            <div id="prevWoLogoWrap" class="mb-2" style="text-align: <?= e($settings['wo_logo_align'] ?? 'center') ?>;">
                                <?php if ($previewLogoUri !== ''): ?>
                                    <img id="prevWoLogoImg" src="<?= $previewLogoUri ?>" alt="Logo"
                                        style="height: <?= (int)($settings['wo_logo_height'] ?? 68) ?>px; object-fit: contain;">
                                <?php endif; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-start mb-3" style="font-size: 0.68rem;">
                                <div>
                                    <strong>To:</strong><br>
                                    <strong>Account Representative</strong><br>
                                    Authorized Hardware Vendor Ltd.<br>
                                    Corporate Commercial Area, Dhaka
                                </div>
                                <div class="text-end">
                                    <div><strong>Work Order No:</strong> NSG/WO/<?= date('Y-md') ?>-01</div>
                                    <div><strong>Date:</strong> <?= date('F j, Y') ?></div>
                                    <div><strong>Reference Proposal:</strong> REF/PROPOSAL/01</div>
                                    <div><strong>Proposal Date:</strong> <?= date('M j, Y') ?></div>
                                </div>
                            </div>

                            <div id="prevWoSubject" class="fw-bold mb-2" style="color: <?= e($settings['wo_accent_color'] ?? '#111827') ?>; font-size: 0.74rem;">
                                Subject: Work Order for Supply of IT Hardware &amp; Accessories
                            </div>

                            <div class="mb-1" style="font-size: 0.68rem;">Dear Representative,</div>
                            <p class="mb-2" style="font-size: 0.66rem;">
                                With reference to your quotation, we are pleased to issue this Work Order for the supply and delivery of the following IT hardware equipment:
                            </p>

                            <table>
                                <thead>
                                    <tr>
                                        <th class="prev-wo-th text-center" style="width: 8%; background: <?= e($settings['wo_table_header_bg'] ?? '#ffffff') ?>;">S/N</th>
                                        <th class="prev-wo-th text-center" style="width: 44%; background: <?= e($settings['wo_table_header_bg'] ?? '#ffffff') ?>;">Descriptions Of Items</th>
                                        <th class="prev-wo-th text-center" style="width: 14%; background: <?= e($settings['wo_table_header_bg'] ?? '#ffffff') ?>;">Quantity</th>
                                        <th class="prev-wo-th text-center" style="width: 16%; background: <?= e($settings['wo_table_header_bg'] ?? '#ffffff') ?>;">Unit Price</th>
                                        <th class="prev-wo-th text-center" style="width: 18%; background: <?= e($settings['wo_table_header_bg'] ?? '#ffffff') ?>;">Amount in BDT</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="text-center">1</td>
                                        <td class="text-center">Enterprise Laptop 14" (16GB RAM / 512GB SSD)</td>
                                        <td class="text-center">2 Units</td>
                                        <td class="text-center">100000</td>
                                        <td class="text-end">2,00,000/-</td>
                                    </tr>
                                    <tr>
                                        <td class="text-center">2</td>
                                        <td class="text-center">Thermal Barcode Label Printer</td>
                                        <td class="text-center">1 Unit</td>
                                        <td class="text-center">12000</td>
                                        <td class="text-end">12,000/-</td>
                                    </tr>
                                    <tr>
                                        <td colspan="4" class="text-end fw-bold">Total Amount BDT:</td>
                                        <td class="text-end fw-bold">2,12,000/-</td>
                                    </tr>
                                </tbody>
                            </table>

                            <div class="fw-bold fst-italic mb-2" style="font-size: 0.68rem;">
                                In Words: Two Lakh Twelve Thousand Taka Only.
                            </div>

                            <div class="fw-bold text-decoration-underline" style="font-size: 0.68rem;">Terms &amp; Conditions:</div>
                            <ol id="prevWoTermsList" style="padding-left: 16px; font-size: 0.63rem; margin-bottom: 10px;">
                                <?php
                                $sampleTerms = array_filter(array_map('trim', explode("\n", (string)($settings['wo_preset_priced_terms'] ?? \App\Services\WorkOrderService::DEFAULT_TERMS_PRICED))));
                                foreach ($sampleTerms as $st):
                                    $cPos = strpos($st, ':');
                                ?>
                                    <li>
                                        <?php if ($cPos !== false && $cPos < 45): ?>
                                            <strong><?= e(substr($st, 0, $cPos + 1)) ?></strong><?= e(substr($st, $cPos + 1)) ?>
                                        <?php else: ?>
                                            <?= e($st) ?>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        </div>

                        <div>
                            <div style="font-size: 0.66rem; line-height: 1.35;">
                                <div class="mb-1">Sincerely</div>
                                <div id="prevWoSigName"><?= e($settings['wo_default_sig_name'] ?? 'Ashraful Alam Shihab') ?></div>
                                <div id="prevWoSigTitle"><?= e($settings['wo_default_sig_title'] ?? 'Senior Desktop Support Specialist') ?></div>
                                <div id="prevWoSigPhone"><?= e($settings['wo_default_sig_phone'] ?? '+8801982401992') ?></div>
                                <div id="prevWoSigEmail"><?= e($settings['wo_default_sig_email'] ?? 'ashihab@noorstaffing.com') ?></div>
                            </div>
                            <div id="prevWoFooter" class="border-top mt-2 pt-1 text-center text-secondary" style="font-size: 0.62rem;">
                                <?= e($settings['wo_footer_note'] ?? '') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===================================================================== -->
<!-- 5. REQUISITION & EXPENSE REIMBURSEMENT FORMS                          -->
<!-- ===================================================================== -->
<div class="template-panel <?= $selectedForm === 'req_exp' ? '' : 'd-none' ?>" id="panel-req_exp">
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="req_exp">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">Requisition &amp; Expense Reimbursement A4 Form Style</h6>
                            <small class="text-secondary">Customize accent colors, section headers, form titles, signature lines, and footer notes.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Form Style
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3 align-items-center">
                            <div class="col-7">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="reqExpShowLogo" name="req_exp_show_logo" value="1"
                                        <?= ($settings['req_exp_show_logo'] ?? '1') === '1' ? 'checked' : '' ?> onchange="updateReqExpPreview()">
                                    <label class="form-check-label fw-semibold" for="reqExpShowLogo">Show Company Logo on A4 Form</label>
                                </div>
                            </div>
                            <div class="col-5">
                                <label class="form-label fw-semibold small">Logo Height (px)</label>
                                <input type="number" min="24" max="120" class="form-control form-control-sm" id="inpReLogoH" name="req_exp_logo_height"
                                    value="<?= e($settings['req_exp_logo_height'] ?? '54') ?>" oninput="updateReqExpPreview()" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-4">
                                <label class="form-label fw-semibold small">Brand Accent Color</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpReAccent" name="req_exp_accent_color"
                                        value="<?= e($reAccentCol) ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateReqExpPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($reAccentCol)) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-4">
                                <label class="form-label fw-semibold small">Section &amp; Table Bg</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpReSecBg" name="req_exp_section_bg"
                                        value="<?= e($reSectionBg) ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateReqExpPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($reSectionBg)) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-4">
                                <label class="form-label fw-semibold small">Grand Total Highlight</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpReTotalBg" name="req_exp_total_bg"
                                        value="<?= e($reTotalBg) ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateReqExpPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($reTotalBg)) ?>" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Requisition Form Title Prefix</label>
                                <input class="form-control form-control-sm" id="inpReReqTitle" name="req_exp_req_title"
                                    value="<?= e($settings['req_exp_req_title'] ?? 'REQUISITION FORM') ?>" oninput="updateReqExpPreview()" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Expense Form Title Prefix</label>
                                <input class="form-control form-control-sm" name="req_exp_exp_title"
                                    value="<?= e($settings['req_exp_exp_title'] ?? 'EXPENSE REIMBURSEMENT FORM') ?>" required>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Signature 1 (Left)</label>
                                <input class="form-control form-control-sm" id="inpReSig1" name="req_exp_sig1_label"
                                    value="<?= e($settings['req_exp_sig1_label'] ?? 'Requestor / Employee Signature & Date') ?>" oninput="updateReqExpPreview()" required>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Signature 2 (Center)</label>
                                <input class="form-control form-control-sm" id="inpReSig2" name="req_exp_sig2_label"
                                    value="<?= e($settings['req_exp_sig2_label'] ?? 'Manager Approval & Date') ?>" oninput="updateReqExpPreview()" required>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Signature 3 (Right)</label>
                                <input class="form-control form-control-sm" id="inpReSig3" name="req_exp_sig3_label"
                                    value="<?= e($settings['req_exp_sig3_label'] ?? 'Accounts Verification & Date') ?>" oninput="updateReqExpPreview()" required>
                            </div>
                        </div>

                        <div class="mb-1">
                            <label class="form-label fw-semibold small">Footer Policy Note</label>
                            <input class="form-control form-control-sm" id="inpReFooter" name="req_exp_footer_note"
                                value="<?= e($settings['req_exp_footer_note'] ?? 'Receipts & quotes required for all requisitions and expense claims') ?>" oninput="updateReqExpPreview()">
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Live Preview: Requisition & Expense A4 Sheet -->
        <div class="col-12 col-xl-6">
            <div class="template-preview-shell">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge text-bg-dark"><i class="bi bi-file-earmark me-1"></i> A4 Live Preview &middot; Requisition &amp; Expense Form</span>
                    <span class="small text-dark fw-medium">210mm &times; 297mm</span>
                </div>
                <div class="template-a4-viewport">
                    <div class="template-paper-a4">
                        <div>
                            <div id="prevReTopBorder" class="d-flex justify-content-between align-items-center pb-2 mb-2"
                                style="border-bottom: 3px solid <?= e($reAccentCol) ?>;">
                                <div id="prevReLogoWrap">
                                    <?php if ($previewLogoUri !== ''): ?>
                                        <img id="prevReLogoImg" src="<?= $previewLogoUri ?>" alt="Logo"
                                            style="height: <?= (int)($settings['req_exp_logo_height'] ?? 54) ?>px; object-fit: contain;">
                                    <?php else: ?>
                                        <span class="fw-bold text-secondary">[Company Logo]</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-end">
                                    <div id="prevReTitle" class="fw-bold" style="color: <?= e($reAccentCol) ?>; font-size: 0.96rem;">
                                        <?= e(($settings['req_exp_req_title'] ?? 'REQUISITION FORM') . ' - DHK OFFICE') ?>
                                    </div>
                                    <div class="fst-italic text-secondary" style="font-size: 0.64rem;">Ref: NSG-REQ-<?= date('Y') ?>-0001</div>
                                </div>
                            </div>

                            <div class="prev-re-sec fw-bold px-2 py-1 mb-2 text-uppercase"
                                style="background: <?= e($reSectionBg) ?>; border-left: 4px solid <?= e($reAccentCol) ?>; font-size: 0.68rem;">
                                Requestor &amp; Period Details
                            </div>

                            <table>
                                <tr>
                                    <td style="width: 22%;">Requestor Name</td>
                                    <td class="fw-bold" style="width: 28%;">Super Admin</td>
                                    <td style="width: 22%;">Date Submitted</td>
                                    <td class="fw-bold" style="width: 28%;"><?= date('Y-m-d') ?></td>
                                </tr>
                                <tr>
                                    <td>Department</td>
                                    <td class="fw-bold">IT Operations</td>
                                    <td>Conversion Rate</td>
                                    <td class="fw-bold text-end font-monospace">124.50</td>
                                </tr>
                            </table>

                            <div class="prev-re-sec fw-bold px-2 py-1 mb-2 text-uppercase"
                                style="background: <?= e($reSectionBg) ?>; border-left: 4px solid <?= e($reAccentCol) ?>; font-size: 0.68rem;">
                                Requisition Items
                            </div>

                            <table>
                                <thead>
                                    <tr>
                                        <th class="prev-re-th text-center" style="width: 7%; background: <?= e($reSectionBg) ?>;">No.</th>
                                        <th class="prev-re-th" style="width: 43%; background: <?= e($reSectionBg) ?>;">Description</th>
                                        <th class="prev-re-th" style="width: 22%; background: <?= e($reSectionBg) ?>;">Vendor</th>
                                        <th class="prev-re-th text-end" style="width: 14%; background: <?= e($reSectionBg) ?>;">Local</th>
                                        <th class="prev-re-th text-end" style="width: 14%; background: <?= e($reSectionBg) ?>;">HQ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="text-center">1</td>
                                        <td>Enterprise Laptop 14" (16GB / 512GB)</td>
                                        <td>Authorized Vendor</td>
                                        <td class="text-end font-monospace">124,500.00</td>
                                        <td class="text-end font-monospace">1,000.00</td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end fw-bold">TOTAL AMOUNT</td>
                                        <td id="prevReTotLocal" class="text-end fw-bold font-monospace"
                                            style="background: <?= e($reTotalBg) ?>; color: <?= e($reAccentCol) ?>;">124,500.00</td>
                                        <td id="prevReTotHq" class="text-end fw-bold font-monospace"
                                            style="background: <?= e($reTotalBg) ?>; color: <?= e($reAccentCol) ?>;">1,000.00</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div>
                            <div class="row g-3 pt-4 mb-3">
                                <div class="col-4 text-center">
                                    <div class="border-top border-secondary pt-1 fw-bold" style="font-size: 0.64rem;" id="prevReSig1">
                                        <?= e($settings['req_exp_sig1_label'] ?? 'Requestor / Employee Signature & Date') ?>
                                    </div>
                                </div>
                                <div class="col-4 text-center">
                                    <div class="border-top border-secondary pt-1 fw-bold" style="font-size: 0.64rem;" id="prevReSig2">
                                        <?= e($settings['req_exp_sig2_label'] ?? 'Manager Approval & Date') ?>
                                    </div>
                                </div>
                                <div class="col-4 text-center">
                                    <div class="border-top border-secondary pt-1 fw-bold" style="font-size: 0.64rem;" id="prevReSig3">
                                        <?= e($settings['req_exp_sig3_label'] ?? 'Accounts Verification & Date') ?>
                                    </div>
                                </div>
                            </div>

                            <div id="prevReFooterWrap" class="pt-2 text-center text-secondary"
                                style="font-size: 0.64rem; border-bottom: 4px solid <?= e($reAccentCol) ?>; padding-bottom: 6px;">
                                <em id="prevReFooter"><?= e($settings['req_exp_footer_note'] ?? 'Receipts & quotes required for all requisitions and expense claims') ?></em>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===================================================================== -->
<!-- 6. EXPORTED PDF REPORTS — HEADER, TITLE & SUBTITLES                   -->
<!-- ===================================================================== -->
<div class="template-panel <?= $selectedForm === 'reports_pdf' ? '' : 'd-none' ?>" id="panel-reports_pdf">
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="reports_pdf">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">Exported PDF Reports — Header, Title &amp; Subtitles</h6>
                            <small class="text-secondary">Control banner, logo, colors, footer, and subtitles across all PDF exports.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Report Headers
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3 align-items-end">
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Main Header / Org Title</label>
                                <input class="form-control form-control-sm" id="inpRepHeader" name="report_header_title"
                                    value="<?= e($settings['report_header_title'] ?? '') ?>" placeholder="Leave blank for App Title" oninput="updateReportPreview()">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-semibold small">Subtitle Prefix / Tagline</label>
                                <input class="form-control form-control-sm" id="inpRepPrefix" name="report_subtitle_prefix"
                                    value="<?= e($settings['report_subtitle_prefix'] ?? '') ?>" placeholder="e.g. IT ASSET AUDIT" oninput="updateReportPreview()">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label fw-semibold small">Logo H (px)</label>
                                <input type="number" min="24" max="110" class="form-control form-control-sm" id="inpRepLogoH" name="report_logo_height"
                                    value="<?= e($settings['report_logo_height'] ?? '46') ?>" oninput="updateReportPreview()" required>
                            </div>
                            <div class="col-6 col-md-2 pb-1">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="reportShowLogo" name="report_show_logo" value="1"
                                        <?= ($settings['report_show_logo'] ?? '1') === '1' ? 'checked' : '' ?> onchange="updateReportPreview()">
                                    <label class="form-check-label fw-semibold small" for="reportShowLogo">Logo</label>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-3">
                                <label class="form-label fw-semibold small">Accent Color</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpRepAccent" name="report_accent_color"
                                        value="<?= e($settings['report_accent_color'] ?? '#0d6efd') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateReportPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['report_accent_color'] ?? '#0d6efd')) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-12 col-md-3">
                                <label class="form-label fw-semibold small">Table Header Bg</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpRepThBg" name="report_table_header_bg"
                                        value="<?= e($settings['report_table_header_bg'] ?? '#f1f3f5') ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateReportPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['report_table_header_bg'] ?? '#f1f3f5')) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Optional PDF Footer Disclaimer / Note</label>
                                <input class="form-control form-control-sm" id="inpRepFooter" name="report_footer_note"
                                    value="<?= e($settings['report_footer_note'] ?? '') ?>" placeholder="e.g. Confidential — Internal Audit Document" oninput="updateReportPreview()">
                            </div>
                        </div>

                        <div class="border-top pt-3">
                            <div class="small fw-bold text-uppercase text-secondary mb-2">Individual Report Subtitles</div>
                            <div class="row g-2">
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1">Complete Asset Register</label>
                                    <input class="form-control form-control-sm" id="inpRepSubReg" name="report_sub_register"
                                        value="<?= e($settings['report_sub_register'] ?? 'COMPLETE ASSET REGISTER') ?>" oninput="updateReportPreview()">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1">Assigned Hardware &amp; Custody</label>
                                    <input class="form-control form-control-sm" name="report_sub_custody" value="<?= e($settings['report_sub_custody'] ?? 'ASSIGNED HARDWARE & EMPLOYEE CUSTODY') ?>">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1">Available Stock Pool</label>
                                    <input class="form-control form-control-sm" name="report_sub_available" value="<?= e($settings['report_sub_available'] ?? 'AVAILABLE STOCK POOL (UNASSIGNED)') ?>">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1">Financial Valuation &amp; Depreciation</label>
                                    <input class="form-control form-control-sm" name="report_sub_valuation" value="<?= e($settings['report_sub_valuation'] ?? 'FINANCIAL VALUATION & DEPRECIATION SCHEDULE') ?>">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1">Maintenance &amp; Watchlist</label>
                                    <input class="form-control form-control-sm" name="report_sub_maintenance" value="<?= e($settings['report_sub_maintenance'] ?? 'MAINTENANCE, REPAIR & MISSING WATCHLIST') ?>">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1">Decommissioned &amp; Retired</label>
                                    <input class="form-control form-control-sm" name="report_sub_decommission" value="<?= e($settings['report_sub_decommission'] ?? 'DECOMMISSIONED & RETIRED ASSETS') ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small mb-1">Employee &amp; Manager Directory</label>
                                    <input class="form-control form-control-sm" name="report_sub_employees" value="<?= e($settings['report_sub_employees'] ?? 'CORPORATE EMPLOYEE & REPORTING MANAGER DIRECTORY') ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Live Preview: Exported PDF Report (A4 Sheet) -->
        <div class="col-12 col-xl-6">
            <div class="template-preview-shell">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge text-bg-dark"><i class="bi bi-file-earmark me-1"></i> A4 Live Preview &middot; PDF Report</span>
                    <span class="small text-dark fw-medium">210mm &times; 297mm</span>
                </div>
                <div class="template-a4-viewport">
                    <div class="template-paper-a4">
                        <div>
                            <div id="prevRepDivider" class="d-flex justify-content-between align-items-center pb-3 mb-3"
                                style="border-bottom: 2px solid <?= e($settings['report_accent_color'] ?? '#0d6efd') ?>;">
                                <div class="d-flex align-items-center gap-2">
                                    <div id="prevRepLogoWrap">
                                        <?php if ($previewLogoUri !== ''): ?>
                                            <img id="prevRepLogoImg" src="<?= $previewLogoUri ?>" alt="Logo"
                                                style="height: <?= (int)($settings['report_logo_height'] ?? 46) ?>px; object-fit: contain;">
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div id="prevRepHeader" class="fw-bold fs-6 text-dark">
                                            <?= e(($settings['report_header_title'] ?? '') !== '' ? $settings['report_header_title'] : $orgFallbackName) ?>
                                        </div>
                                        <div id="prevRepSubtitle" class="fw-bold small" style="color: <?= e($settings['report_accent_color'] ?? '#0d6efd') ?>;">
                                            <?php
                                            $pfx = trim((string)($settings['report_subtitle_prefix'] ?? ''));
                                            $sub = trim((string)($settings['report_sub_register'] ?? 'COMPLETE ASSET REGISTER'));
                                            echo e($pfx !== '' ? "{$pfx} — {$sub}" : $sub);
                                            ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-end text-secondary" style="font-size: 0.68rem;">
                                    Generated: <?= date('Y-m-d') ?>
                                </div>
                            </div>

                            <table>
                                <thead>
                                    <tr>
                                        <th class="prev-rep-th" style="background: <?= e($settings['report_table_header_bg'] ?? '#f1f3f5') ?>;">Asset Tag</th>
                                        <th class="prev-rep-th" style="background: <?= e($settings['report_table_header_bg'] ?? '#f1f3f5') ?>;">Device</th>
                                        <th class="prev-rep-th" style="background: <?= e($settings['report_table_header_bg'] ?? '#f1f3f5') ?>;">Branch</th>
                                        <th class="prev-rep-th" style="background: <?= e($settings['report_table_header_bg'] ?? '#f1f3f5') ?>;">Custodian</th>
                                        <th class="prev-rep-th" style="background: <?= e($settings['report_table_header_bg'] ?? '#f1f3f5') ?>;">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="font-monospace fw-bold">TAG-000001</td>
                                        <td>Enterprise Laptop 14"</td>
                                        <td>HQ</td>
                                        <td>John Doe</td>
                                        <td>Assigned</td>
                                    </tr>
                                    <tr>
                                        <td class="font-monospace fw-bold">TAG-000002</td>
                                        <td>24" Full HD Monitor</td>
                                        <td>HQ</td>
                                        <td>In Stock</td>
                                        <td>Available</td>
                                    </tr>
                                    <tr>
                                        <td class="font-monospace fw-bold">TAG-000003</td>
                                        <td>Business Headset</td>
                                        <td>BR-02</td>
                                        <td>Jane Smith</td>
                                        <td>Assigned</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div id="prevRepFooter" class="border-top pt-2 small text-secondary text-center">
                            <?= e($settings['report_footer_note'] ?? '') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const defaultOrgName = <?= json_encode($orgFallbackName, JSON_UNESCAPED_UNICODE) ?>;

    function switchTemplateEditor(formKey) {
        const selector = document.getElementById('templateTypeSelector');
        if (selector && selector.value !== formKey) {
            selector.value = formKey;
        }

        document.querySelectorAll('.template-panel').forEach(panel => {
            panel.classList.toggle('d-none', panel.id !== ('panel-' + formKey));
        });

        document.querySelectorAll('.tpl-quick-pill').forEach(btn => {
            const active = (btn.dataset.target === formKey);
            btn.classList.toggle('btn-primary', active);
            btn.classList.toggle('btn-outline-secondary', !active);
        });

        const urlObj = new URL(window.location.href);
        urlObj.searchParams.set('tab', 'templates');
        urlObj.searchParams.set('form', formKey);
        window.history.replaceState({}, '', urlObj.toString());
    }

    function updateAllocationPreview() {
        const showLogo = document.getElementById('allocationShowLogo')?.checked ?? true;
        const hColor = document.getElementById('inpAllocHeadingColor')?.value || '#365F91';
        const thBg = document.getElementById('inpAllocLabelBg')?.value || '#E7E6E6';
        const logoH = document.getElementById('inpAllocLogoH')?.value || '56';
        const logoW = document.getElementById('inpAllocLogoW')?.value || '190';
        const issuer = document.getElementById('inpAllocIssuer')?.value.trim() || 'IT Administrator';
        const decl = document.getElementById('inpAllocDecl')?.value || '';
        const footer = document.getElementById('inpAllocFooter')?.value || '';

        const logoWrap = document.getElementById('prevAllocLogoWrap');
        const logoImg = document.getElementById('prevAllocLogoImg');
        if (logoWrap) logoWrap.style.display = showLogo ? '' : 'none';
        if (logoImg) {
            logoImg.style.height = logoH + 'px';
            logoImg.style.maxWidth = logoW + 'px';
        }

        document.querySelectorAll('.alloc-main-title, .alloc-heading-el').forEach(el => {
            el.style.color = hColor;
        });

        document.querySelectorAll('.prev-alloc-th').forEach(th => {
            th.style.background = thBg;
        });

        const declEl = document.getElementById('prevAllocDecl');
        if (declEl) declEl.textContent = decl;

        const issuerEl = document.getElementById('prevAllocIssuer');
        if (issuerEl) issuerEl.textContent = issuer;

        const footerEl = document.getElementById('prevAllocFooter');
        if (footerEl) footerEl.textContent = footer;
    }

    function updateClearancePreview() {
        const showLogo = document.getElementById('clearanceShowLogo')?.checked ?? true;
        const logoH = document.getElementById('inpClrLogoH')?.value || '56';
        const header = document.getElementById('inpClrHeader')?.value || '';
        const title = document.getElementById('inpClrTitle')?.value || '';
        const accent = document.getElementById('inpClrAccent')?.value || '#1e293b';
        const thBg = document.getElementById('inpClrThBg')?.value || '#f1f5f9';
        const stmt = document.getElementById('inpClrStmt')?.value || '';
        const sigL = document.getElementById('inpClrSigL')?.value || '';
        const sigR = document.getElementById('inpClrSigR')?.value || '';
        const footer = document.getElementById('inpClrFooter')?.value || '';

        const logoWrap = document.getElementById('prevClrLogoWrap');
        const logoImg = document.getElementById('prevClrLogoImg');
        if (logoWrap) logoWrap.style.display = showLogo ? '' : 'none';
        if (logoImg) logoImg.style.height = logoH + 'px';

        const paper = document.getElementById('prevClrPaper');
        if (paper) paper.style.borderTopColor = accent;

        const headerEl = document.getElementById('prevClrHeader');
        if (headerEl) {
            headerEl.textContent = header;
            headerEl.style.color = accent;
        }

        const titleEl = document.getElementById('prevClrTitle');
        if (titleEl) titleEl.textContent = title;

        document.querySelectorAll('.prev-clr-th').forEach(th => {
            th.style.background = thBg;
        });

        const stmtEl = document.getElementById('prevClrStmt');
        if (stmtEl) stmtEl.textContent = stmt;

        const sigLEl = document.getElementById('prevClrSigL');
        if (sigLEl) sigLEl.textContent = sigL;

        const sigREl = document.getElementById('prevClrSigR');
        if (sigREl) sigREl.textContent = sigR;

        const footerEl = document.getElementById('prevClrFooter');
        if (footerEl) footerEl.textContent = footer;
    }

    function updateGatepassPreview() {
        const showLogo = document.getElementById('gatepassShowLogo')?.checked ?? true;
        const showQr = document.getElementById('gatepassShowQr')?.checked ?? true;
        const logoH = document.getElementById('inpGpLogoH')?.value || '52';
        const header = document.getElementById('inpGpHeader')?.value || '';
        const title = document.getElementById('inpGpTitle')?.value || '';
        const prefix = (document.getElementById('inpGpPrefix')?.value || 'TRF').toUpperCase();
        const accent = document.getElementById('inpGpAccent')?.value || '#1e293b';
        const thBg = document.getElementById('inpGpThBg')?.value || '#f1f5f9';
        const stmt = document.getElementById('inpGpStmt')?.value || '';
        const sig1 = document.getElementById('inpGpSig1')?.value || '';
        const sig2 = document.getElementById('inpGpSig2')?.value || '';
        const sig3 = document.getElementById('inpGpSig3')?.value || '';
        const footer = document.getElementById('inpGpFooter')?.value || '';

        const logoWrap = document.getElementById('prevGpLogoWrap');
        const logoImg = document.getElementById('prevGpLogoImg');
        if (logoWrap) logoWrap.style.display = showLogo ? '' : 'none';
        if (logoImg) logoImg.style.height = logoH + 'px';

        const qrBox = document.getElementById('prevGpQrBox');
        if (qrBox) qrBox.style.display = showQr ? '' : 'none';

        const paper = document.getElementById('prevGpPaper');
        if (paper) paper.style.borderTopColor = accent;

        const headerEl = document.getElementById('prevGpHeader');
        if (headerEl) {
            headerEl.textContent = header;
            headerEl.style.color = accent;
        }

        const titleEl = document.getElementById('prevGpTitle');
        if (titleEl) titleEl.textContent = title;

        const refEl = document.getElementById('prevGpRef');
        const refFoot = document.getElementById('prevGpRefFooter');
        if (refEl) {
            refEl.textContent = prefix + '-000001';
            refEl.style.color = accent;
        }
        if (refFoot) refFoot.textContent = prefix + '-000001';

        document.querySelectorAll('.prev-gp-th').forEach(th => {
            th.style.background = thBg;
        });

        const stmtEl = document.getElementById('prevGpStmt');
        if (stmtEl) stmtEl.textContent = stmt;

        const s1 = document.getElementById('prevGpSig1');
        const s2 = document.getElementById('prevGpSig2');
        const s3 = document.getElementById('prevGpSig3');
        if (s1) s1.textContent = sig1;
        if (s2) s2.textContent = sig2;
        if (s3) s3.textContent = sig3;

        const footerEl = document.getElementById('prevGpFooter');
        if (footerEl) footerEl.textContent = footer;
    }

    function updateWorkOrderPreview() {
        const showLogo = document.getElementById('woShowLogo')?.checked ?? true;
        const align = document.getElementById('inpWoLogoAlign')?.value || 'center';
        const logoH = document.getElementById('inpWoLogoH')?.value || '68';
        const accent = document.getElementById('inpWoAccent')?.value || '#111827';
        const thBg = document.getElementById('inpWoThBg')?.value || '#ffffff';
        const sigName = document.getElementById('inpWoSigName')?.value || '';
        const sigTitle = document.getElementById('inpWoSigTitle')?.value || '';
        const sigPhone = document.getElementById('inpWoSigPhone')?.value || '';
        const sigEmail = document.getElementById('inpWoSigEmail')?.value || '';
        const footer = document.getElementById('inpWoFooter')?.value || '';

        const logoWrap = document.getElementById('prevWoLogoWrap');
        const logoImg = document.getElementById('prevWoLogoImg');
        if (logoWrap) {
            logoWrap.style.display = showLogo ? '' : 'none';
            logoWrap.style.textAlign = align;
        }
        if (logoImg) logoImg.style.height = logoH + 'px';

        const subj = document.getElementById('prevWoSubject');
        if (subj) subj.style.color = accent;

        document.querySelectorAll('.prev-wo-th').forEach(th => {
            th.style.background = thBg;
        });

        const sn = document.getElementById('prevWoSigName');
        const st = document.getElementById('prevWoSigTitle');
        const sp = document.getElementById('prevWoSigPhone');
        const se = document.getElementById('prevWoSigEmail');
        if (sn) sn.textContent = sigName;
        if (st) st.textContent = sigTitle;
        if (sp) sp.textContent = sigPhone;
        if (se) se.textContent = sigEmail;

        const footerEl = document.getElementById('prevWoFooter');
        if (footerEl) footerEl.textContent = footer;
    }

    function updateReqExpPreview() {
        const showLogo = document.getElementById('reqExpShowLogo')?.checked ?? true;
        const logoH = document.getElementById('inpReLogoH')?.value || '54';
        const accent = document.getElementById('inpReAccent')?.value || '#8b0000';
        const secBg = document.getElementById('inpReSecBg')?.value || '#e5e7eb';
        const totBg = document.getElementById('inpReTotalBg')?.value || '#f9e6e6';
        const reqTitle = document.getElementById('inpReReqTitle')?.value.trim() || 'REQUISITION FORM';
        const sig1 = document.getElementById('inpReSig1')?.value || '';
        const sig2 = document.getElementById('inpReSig2')?.value || '';
        const sig3 = document.getElementById('inpReSig3')?.value || '';
        const footer = document.getElementById('inpReFooter')?.value || '';

        const logoWrap = document.getElementById('prevReLogoWrap');
        const logoImg = document.getElementById('prevReLogoImg');
        if (logoWrap) logoWrap.style.display = showLogo ? '' : 'none';
        if (logoImg) logoImg.style.height = logoH + 'px';

        const topBdr = document.getElementById('prevReTopBorder');
        if (topBdr) topBdr.style.borderBottomColor = accent;

        const titleEl = document.getElementById('prevReTitle');
        if (titleEl) {
            titleEl.textContent = reqTitle + ' - DHK OFFICE';
            titleEl.style.color = accent;
        }

        document.querySelectorAll('.prev-re-sec').forEach(el => {
            el.style.background = secBg;
            el.style.borderLeftColor = accent;
        });
        document.querySelectorAll('.prev-re-th').forEach(th => {
            th.style.background = secBg;
        });

        ['prevReTotLocal', 'prevReTotHq'].forEach(id => {
            const cell = document.getElementById(id);
            if (cell) {
                cell.style.background = totBg;
                cell.style.color = accent;
            }
        });

        const s1 = document.getElementById('prevReSig1');
        const s2 = document.getElementById('prevReSig2');
        const s3 = document.getElementById('prevReSig3');
        if (s1) s1.textContent = sig1;
        if (s2) s2.textContent = sig2;
        if (s3) s3.textContent = sig3;

        const footEl = document.getElementById('prevReFooter');
        const footWrap = document.getElementById('prevReFooterWrap');
        if (footEl) footEl.textContent = footer;
        if (footWrap) footWrap.style.borderBottomColor = accent;
    }

    function updateReportPreview() {
        const showLogo = document.getElementById('reportShowLogo')?.checked ?? true;
        const logoH = document.getElementById('inpRepLogoH')?.value || '46';
        const header = document.getElementById('inpRepHeader')?.value.trim() || defaultOrgName;
        const prefix = document.getElementById('inpRepPrefix')?.value.trim() || '';
        const subReg = document.getElementById('inpRepSubReg')?.value.trim() || 'COMPLETE ASSET REGISTER';
        const accent = document.getElementById('inpRepAccent')?.value || '#0d6efd';
        const thBg = document.getElementById('inpRepThBg')?.value || '#f1f3f5';
        const footer = document.getElementById('inpRepFooter')?.value || '';

        const logoWrap = document.getElementById('prevRepLogoWrap');
        const logoImg = document.getElementById('prevRepLogoImg');
        if (logoWrap) logoWrap.style.display = showLogo ? '' : 'none';
        if (logoImg) logoImg.style.height = logoH + 'px';

        const divider = document.getElementById('prevRepDivider');
        if (divider) divider.style.borderBottomColor = accent;

        const headerEl = document.getElementById('prevRepHeader');
        if (headerEl) headerEl.textContent = header;

        const subEl = document.getElementById('prevRepSubtitle');
        if (subEl) {
            subEl.textContent = prefix !== '' ? (prefix + ' — ' + subReg) : subReg;
            subEl.style.color = accent;
        }

        document.querySelectorAll('.prev-rep-th').forEach(th => {
            th.style.background = thBg;
        });

        const footerEl = document.getElementById('prevRepFooter');
        if (footerEl) footerEl.textContent = footer;
    }
</script>