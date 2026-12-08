<?php
$sigEnabled   = ($settings['email_sig_enabled'] ?? '1') === '1';
$sigClosing   = (string)($settings['email_sig_closing'] ?? 'Should you have any questions, please let me know.');
$sigName      = (string)($settings['email_sig_name'] ?? ($settings['wo_default_sig_name'] ?? 'Ashraful Alam Shihab'));
$sigTitle     = (string)($settings['email_sig_title'] ?? ($settings['wo_default_sig_title'] ?? 'Senior Desktop and Product Support Specialist'));
$sigCompany   = (string)($settings['email_sig_company'] ?? 'NOOR INC');
$sigCompColor = (string)($settings['email_sig_company_color'] ?? '#cc0000');
$sigEmail     = (string)($settings['email_sig_email'] ?? ($settings['wo_default_sig_email'] ?? 'ashihab@noorstaffing.com'));
$sigPhone     = (string)($settings['email_sig_phone'] ?? ($settings['wo_default_sig_phone'] ?? '+8801982401992'));
$sigExtra     = (string)($settings['email_sig_extra'] ?? '');
$sigModules   = \App\Services\EmailSignatureService::MODULES;
?>
<div class="row g-4">
    <div class="col-12 col-lg-7">
        <form method="post" action="<?= url('settings-save') ?>" class="mb-4">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="smtp">
            <input type="hidden" name="return_tab" value="smtp">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h6 class="mb-0 fw-bold">Outgoing SMTP Mail Configuration</h6>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save SMTP
                    </button>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-8">
                            <label class="form-label fw-semibold">SMTP Host</label>
                            <input class="form-control font-monospace" name="smtp_host" value="<?= e($settings['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label fw-semibold">Port</label>
                            <input class="form-control font-monospace" type="number" name="smtp_port" value="<?= e($settings['smtp_port'] ?? '587') ?>" placeholder="587" required>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">SMTP Username</label>
                            <input class="form-control font-monospace" name="smtp_username" value="<?= e($settings['smtp_username'] ?? '') ?>" placeholder="alerts@noorstaffing.com" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">SMTP Password / App Password</label>
                            <input class="form-control font-monospace" type="password" name="smtp_password" value="<?= e($settings['smtp_password'] ?? '') ?>" placeholder="Leave unchanged or paste app password">
                        </div>
                    </div>

                    <div class="row g-3 mb-2">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Encryption</label>
                            <select class="form-select" name="smtp_encryption">
                                <option value="tls" <?= ($settings['smtp_encryption'] ?? '') === 'tls' ? 'selected' : '' ?>>TLS (Port 587)</option>
                                <option value="ssl" <?= ($settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                                <option value="none" <?= ($settings['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None (Port 25)</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">From Email Address</label>
                            <input class="form-control" type="email" name="smtp_from_email" value="<?= e($settings['smtp_from_email'] ?? '') ?>" placeholder="alerts@noorstaffing.com" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">From Display Name</label>
                            <input class="form-control" name="smtp_from_name" value="<?= e($settings['smtp_from_name'] ?? '') ?>" placeholder="NSG Asset Management">
                        </div>
                    </div>
                </div>
            </div>
        </form>

        <!-- Global Corporate Email Signature -->
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="email_signature">
            <input type="hidden" name="return_tab" value="smtp">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold"><i class="bi bi-pen text-primary me-1"></i> Global Outgoing Email Signature</h6>
                        <small class="text-secondary">Control which modules append your corporate signature (or place <code>{{signature}}</code> inside any email template).</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Signature
                    </button>
                </div>
                <div class="card-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="emailSigEnabled" name="email_sig_enabled" value="1" <?= $sigEnabled ? 'checked' : '' ?> onchange="updateEmailSigPreview()">
                        <label class="form-check-label fw-semibold" for="emailSigEnabled">Enable Corporate Signature Globally</label>
                    </div>

                    <div class="p-3 border rounded bg-light mb-3">
                        <div class="small fw-bold text-dark mb-2">Apply Corporate Signature Automatically To:</div>
                        <div class="row g-2">
                            <?php foreach ($sigModules as $modKey => $modLabel): ?>
                                <?php $modChecked = ($settings['email_sig_mod_' . $modKey] ?? '1') === '1'; ?>
                                <div class="col-12 col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="sigMod_<?= e($modKey) ?>" name="email_sig_mod_<?= e($modKey) ?>" value="1" <?= $modChecked ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="sigMod_<?= e($modKey) ?>"><?= e($modLabel) ?></label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="form-text mt-2 mb-0">
                            Uncheck modules whose email templates already end with a generic team sign-off (such as <em>"Best regards, NSG IT Asset Desk"</em>) to avoid duplicate signatures.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Closing Line (Optional)</label>
                        <input class="form-control form-control-sm" id="sigClosingInp" name="email_sig_closing" value="<?= e($sigClosing) ?>" placeholder="Should you have any questions, please let me know." oninput="updateEmailSigPreview()">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Sender Full Name</label>
                            <input class="form-control form-control-sm" id="sigNameInp" name="email_sig_name" value="<?= e($sigName) ?>" placeholder="Ashraful Alam Shihab" oninput="updateEmailSigPreview()">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Job Title / Designation</label>
                            <input class="form-control form-control-sm" id="sigTitleInp" name="email_sig_title" value="<?= e($sigTitle) ?>" placeholder="Senior Desktop and Product Support Specialist" oninput="updateEmailSigPreview()">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-8 col-md-8">
                            <label class="form-label small fw-semibold">Company / Entity Header</label>
                            <input class="form-control form-control-sm fw-bold" id="sigCompanyInp" name="email_sig_company" value="<?= e($sigCompany) ?>" placeholder="NOOR INC" oninput="updateEmailSigPreview()">
                        </div>
                        <div class="col-4 col-md-4">
                            <label class="form-label small fw-semibold">Company Text Color</label>
                            <div class="input-group input-group-sm">
                                <input type="color" class="form-control form-control-color" id="sigColorInp" name="email_sig_company_color" value="<?= e($sigCompColor) ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase(); updateEmailSigPreview()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($sigCompColor)) ?>" readonly>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Signature Email</label>
                            <input class="form-control form-control-sm" type="email" id="sigEmailInp" name="email_sig_email" value="<?= e($sigEmail) ?>" placeholder="ash@noorstaffing.com" oninput="updateEmailSigPreview()">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold">Direct Line / Phone</label>
                            <input class="form-control form-control-sm" id="sigPhoneInp" name="email_sig_phone" value="<?= e($sigPhone) ?>" placeholder="(212) 878-2020" oninput="updateEmailSigPreview()">
                        </div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label small fw-semibold">Additional Footer Note / Address (Optional)</label>
                        <textarea class="form-control form-control-sm" id="sigExtraInp" name="email_sig_extra" rows="2" placeholder="Optional office address or confidentiality notice" oninput="updateEmailSigPreview()"><?= e($sigExtra) ?></textarea>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Send Live Test Email</h6>
            </div>
            <div class="card-body">
                <p class="small text-secondary">
                    Tests connection and delivers an email directly to your inbox (including your active corporate signature below).
                </p>
                <form method="post" action="<?= url('settings-test-smtp') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Recipient Email for Testing</label>
                        <input class="form-control" type="email" name="test_recipient" placeholder="you@domain.com" required>
                    </div>
                    <button type="submit" class="btn btn-outline-primary w-100">
                        <i class="bi bi-send me-1"></i> Send Real Test Email
                    </button>
                </form>
            </div>
        </div>

        <!-- Live Signature Preview -->
        <div class="card shadow-sm">
            <div class="card-header bg-white py-2.5 fw-bold small text-uppercase text-secondary">
                <i class="bi bi-eye text-primary me-1"></i> Live Signature Preview
            </div>
            <div class="card-body bg-white" id="emailSigPreviewBox" style="font-family: Arial, Helvetica, sans-serif; font-size: 13px; line-height: 1.45;">
                <div class="text-secondary">--</div>
                <div id="prevSigClosing" class="mb-2 text-dark"><?= e($sigClosing) ?></div>
                <div style="border-top: 1px dashed #6b7280; width: 230px; margin: 8px 0;"></div>
                <div id="prevSigName" class="fw-bold text-dark" style="font-size: 13.5px;"><?= e($sigName) ?></div>
                <div id="prevSigTitle" class="text-dark"><?= e($sigTitle) ?></div>
                <div id="prevSigCompany" class="fw-bold" style="color: <?= e($sigCompColor) ?>; letter-spacing: 0.3px; margin: 2px 0;"><?= e($sigCompany) ?></div>
                <div id="prevSigEmailWrap" class="<?= $sigEmail === '' ? 'd-none' : '' ?>">
                    Email | <a href="mailto:<?= e($sigEmail) ?>" id="prevSigEmail" style="color: #1155cc;"><?= e($sigEmail) ?></a>
                </div>
                <div id="prevSigPhoneWrap" class="<?= $sigPhone === '' ? 'd-none' : '' ?>">
                    Direct Line | <a href="tel:<?= e($sigPhone) ?>" id="prevSigPhone" style="color: #1155cc;"><?= e($sigPhone) ?></a>
                </div>
                <div id="prevSigExtra" class="text-secondary small mt-1"><?= nl2br(e($sigExtra)) ?></div>
            </div>
        </div>
    </div>
</div>

<script>
    function updateEmailSigPreview() {
        const enabled = document.getElementById('emailSigEnabled')?.checked ?? true;
        const box = document.getElementById('emailSigPreviewBox');
        if (box) box.style.opacity = enabled ? '1' : '0.45';

        const closing = document.getElementById('sigClosingInp')?.value || '';
        const name = document.getElementById('sigNameInp')?.value || '';
        const title = document.getElementById('sigTitleInp')?.value || '';
        const company = document.getElementById('sigCompanyInp')?.value || '';
        const color = document.getElementById('sigColorInp')?.value || '#cc0000';
        const email = document.getElementById('sigEmailInp')?.value || '';
        const phone = document.getElementById('sigPhoneInp')?.value || '';
        const extra = document.getElementById('sigExtraInp')?.value || '';

        document.getElementById('prevSigClosing').textContent = closing;
        document.getElementById('prevSigName').textContent = name;
        document.getElementById('prevSigTitle').textContent = title;
        const compEl = document.getElementById('prevSigCompany');
        compEl.textContent = company;
        compEl.style.color = color;

        const emWrap = document.getElementById('prevSigEmailWrap');
        const emEl = document.getElementById('prevSigEmail');
        emWrap.classList.toggle('d-none', email.trim() === '');
        emEl.textContent = email;
        emEl.href = 'mailto:' + email;

        const phWrap = document.getElementById('prevSigPhoneWrap');
        const phEl = document.getElementById('prevSigPhone');
        phWrap.classList.toggle('d-none', phone.trim() === '');
        phEl.textContent = phone;
        phEl.href = 'tel:' + phone;

        document.getElementById('prevSigExtra').textContent = extra;
    }
</script>