<div class="row g-4">
    <div class="col-12 col-lg-7">
        <form method="post" action="<?= url('settings-save') ?>">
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
                            <input class="form-control" name="smtp_username" value="<?= e($settings['smtp_username'] ?? '') ?>" placeholder="user@gmail.com">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">SMTP Password / App Password</label>
                            <input class="form-control" type="password" name="smtp_password" value="" placeholder="Leave blank to keep existing password">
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
    </div>

    <div class="col-12 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Send Live Test Email</h6>
            </div>
            <div class="card-body">
                <p class="small text-secondary">
                    Tests connection and delivers an email directly to your inbox using PHPMailer.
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
    </div>
</div>