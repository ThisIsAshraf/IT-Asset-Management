<div class="row g-4">
    <!-- Full-Width Card: Exported PDF Reports Header, Title & Subtitles -->
    <div class="col-12">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="reports_pdf">
            <input type="hidden" name="return_tab" value="templates">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold"><i class="bi bi-file-earmark-pdf text-primary me-1"></i> Exported PDF Reports — Header, Title &amp; Subtitles</h6>
                        <small class="text-secondary">Control the organization banner, logo, colors, footer, and custom subtitles across all Asset &amp; Employee Directory PDF exports.</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Report Headers
                    </button>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Main Header / Organization Title</label>
                            <input class="form-control" name="report_header_title" value="<?= e($settings['report_header_title'] ?? '') ?>" placeholder="Leave blank to inherit Application Title">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Optional Subtitle Prefix / Tagline</label>
                            <input class="form-control" name="report_subtitle_prefix" value="<?= e($settings['report_subtitle_prefix'] ?? '') ?>" placeholder="e.g. IT ASSET AUDIT">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label fw-semibold">Logo Height (px)</label>
                            <input type="number" min="24" max="110" class="form-control" name="report_logo_height" value="<?= e($settings['report_logo_height'] ?? '46') ?>" required>
                        </div>
                        <div class="col-6 col-md-2 pb-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="reportShowLogo" name="report_show_logo" value="1" <?= ($settings['report_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="reportShowLogo">Show Logo</label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-3">
                            <label class="form-label fw-semibold">Subtitle &amp; Divider Color</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="report_accent_color" value="<?= e($settings['report_accent_color'] ?? '#0d6efd') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['report_accent_color'] ?? '#0d6efd')) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label fw-semibold">Table Header Background</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="report_table_header_bg" value="<?= e($settings['report_table_header_bg'] ?? '#f1f3f5') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['report_table_header_bg'] ?? '#f1f3f5')) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Optional PDF Footer Disclaimer / Note</label>
                            <input class="form-control" name="report_footer_note" value="<?= e($settings['report_footer_note'] ?? '') ?>" placeholder="e.g. Confidential — Internal Noor Staffing Group Audit Document">
                        </div>
                    </div>

                    <div class="border-top pt-3">
                        <div class="small fw-bold text-uppercase text-secondary mb-2">Individual Report Subtitles</div>
                        <div class="row g-2">
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small mb-1">Complete Asset Register</label>
                                <input class="form-control form-control-sm" name="report_sub_register" value="<?= e($settings['report_sub_register'] ?? 'COMPLETE ASSET REGISTER') ?>">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small mb-1">Assigned Hardware &amp; Custody</label>
                                <input class="form-control form-control-sm" name="report_sub_custody" value="<?= e($settings['report_sub_custody'] ?? 'ASSIGNED HARDWARE & EMPLOYEE CUSTODY') ?>">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small mb-1">Available Stock Pool</label>
                                <input class="form-control form-control-sm" name="report_sub_available" value="<?= e($settings['report_sub_available'] ?? 'AVAILABLE STOCK POOL (UNASSIGNED)') ?>">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small mb-1">Financial Valuation &amp; Depreciation</label>
                                <input class="form-control form-control-sm" name="report_sub_valuation" value="<?= e($settings['report_sub_valuation'] ?? 'FINANCIAL VALUATION & DEPRECIATION SCHEDULE') ?>">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small mb-1">Maintenance &amp; Watchlist</label>
                                <input class="form-control form-control-sm" name="report_sub_maintenance" value="<?= e($settings['report_sub_maintenance'] ?? 'MAINTENANCE, REPAIR & MISSING WATCHLIST') ?>">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small mb-1">Decommissioned &amp; Retired</label>
                                <input class="form-control form-control-sm" name="report_sub_decommission" value="<?= e($settings['report_sub_decommission'] ?? 'DECOMMISSIONED & RETIRED ASSETS') ?>">
                            </div>
                            <div class="col-12 col-md-6 col-xl-4">
                                <label class="form-label small mb-1">Employee &amp; Manager Directory</label>
                                <input class="form-control form-control-sm" name="report_sub_employees" value="<?= e($settings['report_sub_employees'] ?? 'CORPORATE EMPLOYEE & REPORTING MANAGER DIRECTORY') ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="col-12 col-lg-6">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="allocation">
            <input type="hidden" name="return_tab" value="templates">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">IT Equipment Allocation Form</h6>
                        <small class="text-secondary">Customize PDF colors, logo dimensions, signatory, and e-sign email.</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Allocation
                    </button>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="allocationShowLogo" name="allocation_show_logo" value="1" <?= ($settings['allocation_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="allocationShowLogo">Show Company Logo on Allocation Form PDF</label>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Heading Color</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="allocation_heading_color" value="<?= e($settings['allocation_heading_color'] ?? '#365F91') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['allocation_heading_color'] ?? '#365F91')) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Table Label Background</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="allocation_label_bg" value="<?= e($settings['allocation_label_bg'] ?? '#E7E6E6') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['allocation_label_bg'] ?? '#E7E6E6')) ?>" readonly>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Logo H (px)</label>
                            <input type="number" min="24" max="140" class="form-control" name="allocation_logo_height" value="<?= e($settings['allocation_logo_height'] ?? '56') ?>" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Logo W (px)</label>
                            <input type="number" min="60" max="320" class="form-control" name="allocation_logo_width" value="<?= e($settings['allocation_logo_width'] ?? '190') ?>" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Default "Assigned By"</label>
                            <input class="form-control" name="allocation_default_issuer" value="<?= e($settings['allocation_default_issuer'] ?? '') ?>" placeholder="Optional signatory name">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Form Declaration Text</label>
                        <textarea class="form-control" name="allocation_form_declaration" rows="3"><?= e($settings['allocation_form_declaration'] ?? \App\Services\AllocationFormService::DEFAULT_DECLARATION) ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Optional PDF Footer Note</label>
                        <input class="form-control" name="allocation_footer_note" value="<?= e($settings['allocation_footer_note'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Subject</label>
                        <input class="form-control" name="allocation_email_subject" value="<?= e($settings['allocation_email_subject'] ?? \App\Services\AllocationFormService::DEFAULT_EMAIL_SUBJECT) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Email Body</label>
                        <textarea class="form-control font-monospace small" name="allocation_email_body" rows="4"><?= e($settings['allocation_email_body'] ?? \App\Services\AllocationFormService::DEFAULT_EMAIL_BODY) ?></textarea>
                        <div class="form-text">Placeholders: <code>{{employee_name}}</code>, <code>{{asset_summary}}</code>, <code>{{sign_url}}</code>, <code>{{date}}</code>, <code>{{company_name}}</code></div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="col-12 col-lg-6">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="clearance">
            <input type="hidden" name="return_tab" value="templates">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Offboarding IT Clearance Certificate</h6>
                        <small class="text-secondary">Customize certificate logo, header, statement, and signature labels.</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Certificate
                    </button>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3 align-items-center">
                        <div class="col-12 col-md-7">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="clearanceShowLogo" name="clearance_show_logo" value="1" <?= ($settings['clearance_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="clearanceShowLogo">Show Company Logo</label>
                            </div>
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label fw-semibold">Logo Height (px)</label>
                            <input type="number" min="24" max="140" class="form-control" name="clearance_logo_height" value="<?= e($settings['clearance_logo_height'] ?? '56') ?>" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Organization Header</label>
                            <input class="form-control" name="clearance_company_header" value="<?= e($settings['clearance_company_header'] ?? 'NOOR STAFFING GROUP') ?>" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Certificate Title</label>
                            <input class="form-control" name="clearance_cert_title" value="<?= e($settings['clearance_cert_title'] ?? 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE') ?>" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Accent &amp; Border Color</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="clearance_accent_color" value="<?= e($settings['clearance_accent_color'] ?? '#1e293b') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['clearance_accent_color'] ?? '#1e293b')) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Table Header Background</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="clearance_table_header_bg" value="<?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['clearance_table_header_bg'] ?? '#f1f5f9')) ?>" readonly>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Certification Statement</label>
                        <textarea class="form-control" name="clearance_statement" rows="3" required><?= e($settings['clearance_statement'] ?? \App\Controllers\SettingsController::DEFAULT_CLEARANCE_STATEMENT) ?></textarea>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Left Signatory Label</label>
                            <input class="form-control" name="clearance_left_sig_label" value="<?= e($settings['clearance_left_sig_label'] ?? 'IT Administrator Signature') ?>" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Right Signatory Label</label>
                            <input class="form-control" name="clearance_right_sig_label" value="<?= e($settings['clearance_right_sig_label'] ?? 'Employee Signature') ?>" required>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold">Optional Footer Note</label>
                        <input class="form-control" name="clearance_footer_note" value="<?= e($settings['clearance_footer_note'] ?? '') ?>">
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Full-Width Card: Asset Transfer Gate Pass / Movement Slip -->
    <div class="col-12">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="gatepass">
            <input type="hidden" name="return_tab" value="templates">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold"><i class="bi bi-truck text-primary me-1"></i> Asset Transfer Gate Pass &amp; Movement Slip</h6>
                        <small class="text-secondary">Customize the printable inter-branch &amp; custody transfer gate pass slip (logo, QR verification code, colors, authorization text, and 3 signature blocks).</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Gate Pass Template
                    </button>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Organization Header</label>
                            <input class="form-control" name="gatepass_company_header" value="<?= e($settings['gatepass_company_header'] ?? 'NOOR STAFFING GROUP') ?>" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Document Title</label>
                            <input class="form-control" name="gatepass_title" value="<?= e($settings['gatepass_title'] ?? 'IT ASSET MOVEMENT & GATE PASS SLIP') ?>" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label fw-semibold">Slip Ref Prefix</label>
                            <input class="form-control font-monospace text-uppercase" name="gatepass_ref_prefix" maxlength="10" value="<?= e($settings['gatepass_ref_prefix'] ?? 'TRF') ?>" required>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label fw-semibold">Logo Height (px)</label>
                            <input type="number" min="24" max="140" class="form-control" name="gatepass_logo_height" value="<?= e($settings['gatepass_logo_height'] ?? '52') ?>" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3 align-items-center">
                        <div class="col-6 col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="gatepassShowLogo" name="gatepass_show_logo" value="1" <?= ($settings['gatepass_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="gatepassShowLogo">Show Company Logo</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="gatepassShowQr" name="gatepass_show_qr" value="1" <?= ($settings['gatepass_show_qr'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="gatepassShowQr">Show Verification QR</label>
                            </div>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label fw-semibold">Accent &amp; Border Color</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="gatepass_accent_color" value="<?= e($settings['gatepass_accent_color'] ?? '#1e293b') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['gatepass_accent_color'] ?? '#1e293b')) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label fw-semibold">Table Header Background</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="gatepass_table_header_bg" value="<?= e($settings['gatepass_table_header_bg'] ?? '#f1f5f9') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['gatepass_table_header_bg'] ?? '#f1f5f9')) ?>" readonly>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Authorization Declaration Statement</label>
                        <textarea class="form-control" name="gatepass_statement" rows="2" required><?= e($settings['gatepass_statement'] ?? \App\Controllers\SettingsController::DEFAULT_GATEPASS_STATEMENT) ?></textarea>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Signature Block 1 (Left)</label>
                            <input class="form-control" name="gatepass_sig1_label" value="<?= e($settings['gatepass_sig1_label'] ?? 'Authorized By (IT)') ?>" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Signature Block 2 (Center)</label>
                            <input class="form-control" name="gatepass_sig2_label" value="<?= e($settings['gatepass_sig2_label'] ?? 'Dispatched / Security') ?>" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Signature Block 3 (Right)</label>
                            <input class="form-control" name="gatepass_sig3_label" value="<?= e($settings['gatepass_sig3_label'] ?? 'Received By & Date') ?>" required>
                        </div>
                    </div>

                    <div class="mb-1">
                        <label class="form-label fw-semibold">Security / Gate Footer Notice</label>
                        <input class="form-control" name="gatepass_footer_note" value="<?= e($settings['gatepass_footer_note'] ?? 'Present this signed gate pass to building security upon equipment exit or entry.') ?>">
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>