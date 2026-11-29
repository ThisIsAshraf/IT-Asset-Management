<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
/** @var string $previewLogoUri */
$qpAccentCol = trim((string)($settings['quote_prop_accent_color'] ?? '#1e293b')) ?: '#1e293b';
$qpGroupBg   = trim((string)($settings['quote_prop_group_bg'] ?? '#f8d7da')) ?: '#f8d7da';
?>
<!-- ===================================================================== -->
<!-- 6. VENDOR QUOTE COMPARISON & APPROVAL SHEET                           -->
<!-- ===================================================================== -->
<div class="template-panel <?= $selectedForm === 'quote_prop' ? '' : 'd-none' ?>" id="panel-quote_prop">
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="quote_prop">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">Vendor Quote Comparison &amp; Approval Sheet</h6>
                            <small class="text-secondary">Customize comparison sheet logo, title, category banner color, signature labels, and footer.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Quote Template
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3 align-items-center">
                            <div class="col-7">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="quotePropShowLogo" name="quote_prop_show_logo" value="1"
                                        <?= ($settings['quote_prop_show_logo'] ?? '1') === '1' ? 'checked' : '' ?> onchange="updateQuotePropPreview()">
                                    <label class="form-check-label fw-semibold" for="quotePropShowLogo">Show Company Logo on Comparison Sheet</label>
                                </div>
                            </div>
                            <div class="col-5">
                                <label class="form-label fw-semibold small">Logo Height (px)</label>
                                <input type="number" min="24" max="120" class="form-control form-control-sm" id="inpQpLogoH" name="quote_prop_logo_height"
                                    value="<?= e($settings['quote_prop_logo_height'] ?? '52') ?>" oninput="updateQuotePropPreview()" required>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Header &amp; Accent Color</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpQpAccent" name="quote_prop_accent_color"
                                        value="<?= e($qpAccentCol) ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateQuotePropPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($qpAccentCol)) ?>" readonly>
                                </div>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Category Group Banner Bg</label>
                                <div class="input-group input-group-sm">
                                    <input type="color" class="form-control form-control-color" id="inpQpGroupBg" name="quote_prop_group_bg"
                                        value="<?= e($qpGroupBg) ?>"
                                        oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateQuotePropPreview();">
                                    <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($qpGroupBg)) ?>" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Document Title</label>
                            <input class="form-control form-control-sm" id="inpQpTitle" name="quote_prop_title"
                                value="<?= e($settings['quote_prop_title'] ?? 'VENDOR QUOTE COMPARISON & APPROVAL SHEET') ?>" oninput="updateQuotePropPreview()" required>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Left Signatory Label</label>
                                <input class="form-control form-control-sm" id="inpQpSigL" name="quote_prop_sig_left"
                                    value="<?= e($settings['quote_prop_sig_left'] ?? 'Prepared By (IT Procurement)') ?>" oninput="updateQuotePropPreview()" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small">Right Signatory Label</label>
                                <input class="form-control form-control-sm" id="inpQpSigR" name="quote_prop_sig_right"
                                    value="<?= e($settings['quote_prop_sig_right'] ?? 'Approved By (Management / Director)') ?>" oninput="updateQuotePropPreview()" required>
                            </div>
                        </div>

                        <div class="mb-1">
                            <label class="form-label fw-semibold small">Bottom Policy Footer Note</label>
                            <input class="form-control form-control-sm" id="inpQpFooter" name="quote_prop_footer_note"
                                value="<?= e($settings['quote_prop_footer_note'] ?? 'Approved items authorize Work Order issuance and Accounts Requisition processing.') ?>" oninput="updateQuotePropPreview()">
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- Live Preview: Vendor Quote Comparison Sheet -->
        <div class="col-12 col-xl-6">
            <div class="template-preview-shell">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="badge text-bg-dark"><i class="bi bi-file-earmark me-1"></i> Live Preview &middot; Quote Comparison Sheet</span>
                    <span class="small text-dark fw-medium">Landscape / Portrait Matrix</span>
                </div>
                <div class="template-a4-viewport">
                    <div class="template-paper-a4">
                        <div>
                            <div id="prevQpTopBorder" class="d-flex justify-content-between align-items-center pb-2 mb-3"
                                style="border-bottom: 3px solid <?= e($qpAccentCol) ?>;">
                                <div id="prevQpLogoWrap">
                                    <?php if ($previewLogoUri !== ''): ?>
                                        <img id="prevQpLogoImg" src="<?= $previewLogoUri ?>" alt="Logo"
                                            style="height: <?= (int)($settings['quote_prop_logo_height'] ?? 52) ?>px; object-fit: contain;">
                                    <?php else: ?>
                                        <span class="fw-bold text-secondary">[Company Logo]</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-end">
                                    <div id="prevQpTitle" class="fw-bold" style="color: <?= e($qpAccentCol) ?>; font-size: 0.88rem;">
                                        <?= e($settings['quote_prop_title'] ?? 'VENDOR QUOTE COMPARISON & APPROVAL SHEET') ?>
                                    </div>
                                    <div class="text-secondary" style="font-size: 0.64rem;">
                                        Hardware Request &middot; Ref: <strong>NSG-RFQ-<?= date('Y') ?>-0001</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="prev-qp-grp fw-bold px-2 py-1"
                                style="background: <?= e($qpGroupBg) ?>; border: 1px solid #4b5563; border-bottom: none; font-size: 0.72rem;">
                                Laptop (14" / 15.6" Developer Workstation)
                            </div>
                            <table>
                                <thead>
                                    <tr style="background: #f1f5f9;">
                                        <th style="width: 14%;">Status</th>
                                        <th style="width: 22%;">Vendor</th>
                                        <th style="width: 40%;">Model &amp; Specs</th>
                                        <th class="text-end" style="width: 24%;">Total (Local)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr style="background: #dcfce7; font-weight: 700;">
                                        <td class="text-center text-success">APPROVED</td>
                                        <td>Aim Computers</td>
                                        <td>Lenovo IdeaPad Slim 3 i7 / 16GB</td>
                                        <td class="text-end font-monospace">128,800.00</td>
                                    </tr>
                                    <tr>
                                        <td class="text-center text-secondary">Rec.</td>
                                        <td>Ryans</td>
                                        <td>Asus ExpertBook B3 Core Ultra 7</td>
                                        <td class="text-end font-monospace">146,500.00</td>
                                    </tr>
                                </tbody>
                            </table>

                            <div class="prev-qp-grp fw-bold px-2 py-1 mt-2"
                                style="background: <?= e($qpGroupBg) ?>; border: 1px solid #4b5563; border-bottom: none; font-size: 0.72rem;">
                                Online UPS (3KVA)
                            </div>
                            <table>
                                <thead>
                                    <tr style="background: #f1f5f9;">
                                        <th style="width: 14%;">Status</th>
                                        <th style="width: 22%;">Vendor</th>
                                        <th style="width: 40%;">Model &amp; Specs</th>
                                        <th class="text-end" style="width: 24%;">Total (Local)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="text-center text-secondary">—</td>
                                        <td>Star Tech</td>
                                        <td>Must EH55-H3K6 3KVA Online UPS</td>
                                        <td class="text-end font-monospace">38,830.00</td>
                                    </tr>
                                    <tr style="background: #dcfce7; font-weight: 700;">
                                        <td class="text-center text-success">APPROVED</td>
                                        <td>Ryans</td>
                                        <td>Must EH55-H3K6 3000VA w/ Battery</td>
                                        <td class="text-end font-monospace">37,900.00</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div>
                            <div class="row g-4 pt-3 mb-2">
                                <div class="col-6 text-center">
                                    <div class="fst-italic text-secondary mb-1" style="font-size: 0.65rem;">IT Procurement</div>
                                    <div class="border-top border-secondary pt-1 fw-bold" style="font-size: 0.66rem;" id="prevQpSigL">
                                        <?= e($settings['quote_prop_sig_left'] ?? 'Prepared By (IT Procurement)') ?>
                                    </div>
                                </div>
                                <div class="col-6 text-center">
                                    <div class="fst-italic text-success fw-bold mb-1" style="font-size: 0.65rem;">Management Director</div>
                                    <div class="border-top border-secondary pt-1 fw-bold" style="font-size: 0.66rem;" id="prevQpSigR">
                                        <?= e($settings['quote_prop_sig_right'] ?? 'Approved By (Management / Director)') ?>
                                    </div>
                                </div>
                            </div>

                            <div id="prevQpFooter" class="border-top pt-2 text-center text-secondary" style="font-size: 0.64rem;">
                                <?= e($settings['quote_prop_footer_note'] ?? 'Approved items authorize Work Order issuance and Accounts Requisition processing.') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function updateQuotePropPreview() {
        const showLogo = document.getElementById('quotePropShowLogo')?.checked ?? true;
        const logoH = document.getElementById('inpQpLogoH')?.value || '52';
        const accent = document.getElementById('inpQpAccent')?.value || '#1e293b';
        const grpBg = document.getElementById('inpQpGroupBg')?.value || '#f8d7da';
        const title = document.getElementById('inpQpTitle')?.value.trim() || 'VENDOR QUOTE COMPARISON & APPROVAL SHEET';
        const sigL = document.getElementById('inpQpSigL')?.value || '';
        const sigR = document.getElementById('inpQpSigR')?.value || '';
        const footer = document.getElementById('inpQpFooter')?.value || '';

        const logoWrap = document.getElementById('prevQpLogoWrap');
        const logoImg = document.getElementById('prevQpLogoImg');
        if (logoWrap) logoWrap.style.display = showLogo ? '' : 'none';
        if (logoImg) logoImg.style.height = logoH + 'px';

        const topBdr = document.getElementById('prevQpTopBorder');
        if (topBdr) topBdr.style.borderBottomColor = accent;

        const titleEl = document.getElementById('prevQpTitle');
        if (titleEl) {
            titleEl.textContent = title;
            titleEl.style.color = accent;
        }

        document.querySelectorAll('.prev-qp-grp').forEach(el => {
            el.style.background = grpBg;
        });

        const sL = document.getElementById('prevQpSigL');
        const sR = document.getElementById('prevQpSigR');
        if (sL) sL.textContent = sigL;
        if (sR) sR.textContent = sigR;

        const footEl = document.getElementById('prevQpFooter');
        if (footEl) footEl.textContent = footer;
    }
</script>