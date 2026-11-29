<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
/** @var string $previewLogoUri */
$reAccentCol = trim((string)($settings['req_exp_accent_color'] ?? '#8b0000')) ?: '#8b0000';
$reSectionBg = trim((string)($settings['req_exp_section_bg'] ?? '#e5e7eb')) ?: '#e5e7eb';
$reTotalBg   = trim((string)($settings['req_exp_total_bg'] ?? '#f9e6e6')) ?: '#f9e6e6';
?>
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

<script>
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
</script>