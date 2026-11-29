<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
/** @var string $previewLogoUri */
?>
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

<script>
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
</script>