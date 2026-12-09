<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
/** @var string $previewLogoUri */
$allocHeadingCol   = trim((string)($settings['allocation_heading_color'] ?? '#365F91')) ?: '#365F91';
$allocLabelBg      = trim((string)($settings['allocation_label_bg'] ?? '#E7E6E6')) ?: '#E7E6E6';
$allocComputingCat = (string)($settings['allocation_computing_categories'] ?? 'Laptop, Desktop, Workstation, MacBook, Server, Mini PC');
?>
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
                            <small class="text-secondary">Customize PDF colors, logo dimensions, category rules, signatory, and email templates.</small>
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
                            <label class="form-label fw-semibold small">Computing Device Categories (Enable CPU, RAM, OS, LAN/Wi-Fi &amp; Bag Fields)</label>
                            <input class="form-control form-control-sm" name="allocation_computing_categories"
                                value="<?= e($allocComputingCat) ?>"
                                placeholder="Laptop, Desktop, Workstation, MacBook, Server, Mini PC">
                            <div class="form-text small">Comma-separated category names. Non-computing items (Monitors, Headphones, Keyboards, Mice) automatically omit LAN/Wi-Fi, CPU, RAM, OS, and Bag checkboxes.</div>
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
                            <div class="small fw-bold text-uppercase text-secondary mb-2">1. Initial E-Sign Request Email Template (Sent to Employee + CC/BCC)</div>
                            <div class="mb-2">
                                <label class="form-label fw-semibold small">Email Subject</label>
                                <input class="form-control form-control-sm" name="allocation_email_subject" value="<?= e($settings['allocation_email_subject'] ?? \App\Services\AllocationFormService::DEFAULT_EMAIL_SUBJECT) ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-semibold small">Email Body</label>
                                <textarea class="form-control form-control-sm font-monospace" name="allocation_email_body" rows="4"><?= e($settings['allocation_email_body'] ?? \App\Services\AllocationFormService::DEFAULT_EMAIL_BODY) ?></textarea>
                                <div class="form-text small">Placeholders: <code>{{employee_name}}</code>, <code>{{asset_summary}}</code>, <code>{{sign_url}}</code>, <code>{{date}}</code>, <code>{{company_name}}</code>, <code>{{signature}}</code></div>
                            </div>

                            <div class="small fw-bold text-uppercase text-secondary mb-2 pt-2 border-top">2. Signed Copy Confirmation Email Template (Threaded Reply to CC/BCC Only)</div>
                            <div class="mb-2">
                                <label class="form-label fw-semibold small">Signed Thread Subject</label>
                                <input class="form-control form-control-sm" name="allocation_signed_email_subject" value="<?= e($settings['allocation_signed_email_subject'] ?? \App\Services\AllocationEmailService::DEFAULT_SIGNED_EMAIL_SUBJECT) ?>">
                            </div>
                            <div>
                                <label class="form-label fw-semibold small">Signed Thread Body</label>
                                <textarea class="form-control form-control-sm font-monospace" name="allocation_signed_email_body" rows="5"><?= e($settings['allocation_signed_email_body'] ?? \App\Services\AllocationEmailService::DEFAULT_SIGNED_EMAIL_BODY) ?></textarea>
                                <div class="form-text small">Placeholders: <code>{{original_subject}}</code>, <code>{{employee_name}}</code>, <code>{{signed_by}}</code>, <code>{{signed_at}}</code>, <code>{{signature_hash}}</code>, <code>{{asset_summary}}</code>, <code>{{date}}</code>, <code>{{company_name}}</code>, <code>{{signature}}</code></div>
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

<script>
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
</script>