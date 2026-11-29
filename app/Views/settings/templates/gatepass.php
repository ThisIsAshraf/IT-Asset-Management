<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
/** @var string $previewLogoUri */
?>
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

<script>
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
</script>