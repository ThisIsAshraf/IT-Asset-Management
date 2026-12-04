<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
/** @var string $previewLogoUri */
/** @var string $orgFallbackName */
?>
<!-- ===================================================================== -->
<!-- 7. EXPORTED PDF REPORTS — HEADER, TITLE & SUBTITLES                   -->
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
                            <small class="text-secondary">Control banner, logo, colors, footer, default period, and subtitles across all PDF exports.</small>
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
                            <div class="small fw-bold text-uppercase text-secondary mb-2">Individual Report Subtitles &amp; Management Defaults</div>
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
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1">Employee &amp; Manager Directory</label>
                                    <input class="form-control form-control-sm" name="report_sub_employees" value="<?= e($settings['report_sub_employees'] ?? 'CORPORATE EMPLOYEE & REPORTING MANAGER DIRECTORY') ?>">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label small mb-1 fw-semibold text-primary">Default Management Report Frequency</label>
                                    <?php $curMgmtPeriod = $settings['default_management_period'] ?? 'monthly'; ?>
                                    <select class="form-select form-select-sm" name="default_management_period">
                                        <option value="weekly" <?= $curMgmtPeriod === 'weekly' ? 'selected' : '' ?>>Weekly (7 Days)</option>
                                        <option value="bimonthly" <?= $curMgmtPeriod === 'bimonthly' ? 'selected' : '' ?>>Bi-Monthly (15 Days)</option>
                                        <option value="monthly" <?= $curMgmtPeriod === 'monthly' ? 'selected' : '' ?>>Monthly (Calendar Month)</option>
                                        <option value="quarterly" <?= $curMgmtPeriod === 'quarterly' ? 'selected' : '' ?>>Quarterly (3 Months)</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small mb-1 fw-semibold text-primary">Periodic Management Executive Report Subtitle</label>
                                    <input class="form-control form-control-sm" name="report_sub_management"
                                        value="<?= e($settings['report_sub_management'] ?? 'EXECUTIVE IT ASSET MANAGEMENT REPORT') ?>"
                                        placeholder="EXECUTIVE IT ASSET MANAGEMENT REPORT">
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