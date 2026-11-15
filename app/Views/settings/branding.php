<div class="row g-4">
    <div class="col-12 col-lg-8">
        <form method="post" action="<?= url('settings-save') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="branding">
            <input type="hidden" name="return_tab" value="branding">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h6 class="mb-0 fw-bold">Branding &amp; Sidebar Theme</h6>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Branding
                    </button>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Application Title</label>
                        <input class="form-control" name="app_name" value="<?= e($settings['app_name'] ?? 'NSG IT Assets') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Login Page Headline</label>
                        <input class="form-control" name="login_headline" value="<?= e($settings['login_headline'] ?? 'Enterprise Asset Intelligence') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Login Page Subtitle / Description</label>
                        <textarea class="form-control" name="login_subtitle" rows="2"><?= e($settings['login_subtitle'] ?? 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.') ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Login Security Footer Note</label>
                        <input class="form-control" name="login_footer" value="<?= e($settings['login_footer'] ?? 'Authorized Personnel Only. All activities are monitored and audited.') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Current Logo</label>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <?php
                            $logoVal      = $settings['app_logo'] ?? '';
                            $logoDiskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($logoVal, '/\\');
                            if (!empty($logoVal) && file_exists($logoDiskPath)):
                            ?>
                                <div class="p-2 border rounded bg-light">
                                    <img src="<?= e(ltrim($logoVal, '/')) ?>" alt="Logo" style="max-height: 48px; max-width: 160px; object-fit: contain;">
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="remove_logo" id="rmLogo" value="1">
                                    <label class="form-check-label text-danger" for="rmLogo">Remove logo</label>
                                </div>
                            <?php else: ?>
                                <div class="text-secondary small">No logo uploaded. Defaulting to system icon.</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Upload New Logo (PNG, SVG, JPG, WebP)</label>
                        <input class="form-control" type="file" name="app_logo" accept="image/*">
                    </div>

                    <div class="row g-3 pt-2">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Sidebar Background</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="sidebar_bg" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['sidebar_bg'] ?? '#1e293b')) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Text &amp; Icon Color</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="sidebar_text" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['sidebar_text'] ?? '#e2e8f0')) ?>" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Active Link Highlight</label>
                            <div class="input-group">
                                <input type="color" class="form-control form-control-color" name="sidebar_active" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['sidebar_active'] ?? '#0284c7')) ?>" readonly>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 pt-3 border-top text-end">
                        <button type="submit" class="btn btn-primary px-4">Save Branding &amp; Theme</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>