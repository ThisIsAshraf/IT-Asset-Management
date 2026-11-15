<div class="row g-4">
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
</div>