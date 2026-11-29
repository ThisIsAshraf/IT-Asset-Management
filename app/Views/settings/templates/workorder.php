<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
/** @var string $previewLogoUri */
?>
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

<script>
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
</script>