<?php
$currPrefix = strtoupper(trim((string)($settings['org_id_prefix'] ?? 'NSG'))) ?: 'NSG';
$currYear   = date('Y');
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <form method="post" action="<?= url('settings-save') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="branding">
            <input type="hidden" name="return_tab" value="branding">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h6 class="mb-0 fw-bold">Branding, ID Prefix &amp; Sidebar Theme</h6>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Branding
                    </button>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Application Title</label>
                            <input class="form-control" name="app_name" value="<?= e($settings['app_name'] ?? 'NSG IT Assets') ?>" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Global Organization ID &amp; Document Prefix</label>
                            <input class="form-control font-monospace text-uppercase" id="orgIdPrefixInput" name="org_id_prefix" maxlength="12" pattern="[A-Za-z0-9]+" value="<?= e($currPrefix) ?>" oninput="updateIdPrefixPreview(this.value)" required>
                            <div class="form-text lh-base">
                                Applies globally across Assets, Employees &amp; Procurement:<br>
                                <code class="org-pfx-prev" data-tpl="{P}-DHK-100001"><?= e($currPrefix) ?>-DHK-100001</code> &middot;
                                <code class="org-pfx-prev" data-tpl="{P}-HQ-GEN-001"><?= e($currPrefix) ?>-HQ-GEN-001</code> &middot;
                                <code class="org-pfx-prev" data-tpl="{P}-RFQ-<?= $currYear ?>-0001"><?= e($currPrefix) ?>-RFQ-<?= $currYear ?>-0001</code> &middot;
                                <code class="org-pfx-prev" data-tpl="{P}-WO-<?= $currYear ?>-0001"><?= e($currPrefix) ?>-WO-<?= $currYear ?>-0001</code> &middot;
                                <code class="org-pfx-prev" data-tpl="{P}-PO-<?= $currYear ?>-0001"><?= e($currPrefix) ?>-PO-<?= $currYear ?>-0001</code> &middot;
                                <code class="org-pfx-prev" data-tpl="{P}-REQ-<?= $currYear ?>-0001"><?= e($currPrefix) ?>-REQ-<?= $currYear ?>-0001</code> &middot;
                                <code class="org-pfx-prev" data-tpl="{P}-EXP-<?= $currYear ?>-0001"><?= e($currPrefix) ?>-EXP-<?= $currYear ?>-0001</code>
                            </div>
                        </div>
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

                    <div class="border rounded p-3 bg-light-subtle mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div>
                                <div class="fw-semibold">Application &amp; Login Logo Display</div>
                                <small class="text-secondary">Control whether your uploaded logo appears in the sidebar and login screen, along with its max dimensions.</small>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="appShowLogo" name="app_show_logo" value="1" <?= ($settings['app_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="appShowLogo">Show Company Logo</label>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6 col-md-4">
                                <label class="form-label small fw-semibold">Logo Max Height (px)</label>
                                <input type="number" min="20" max="140" class="form-control form-control-sm" name="app_logo_height" value="<?= e($settings['app_logo_height'] ?? '38') ?>" required>
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label small fw-semibold">Logo Max Width (px)</label>
                                <input type="number" min="50" max="320" class="form-control form-control-sm" name="app_logo_width" value="<?= e($settings['app_logo_width'] ?? '170') ?>" required>
                            </div>
                            <div class="col-12 col-md-4 d-flex align-items-end">
                                <div class="small text-secondary pb-1">Default: 38px &times; 170px</div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Current Logo</label>
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <?php
                                $logoVal      = $settings['app_logo'] ?? '';
                                $logoDiskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($logoVal, '/\\');
                                $prevH        = max(20, min(140, (int)($settings['app_logo_height'] ?? 38)));
                                $prevW        = max(50, min(320, (int)($settings['app_logo_width'] ?? 170)));
                                if (!empty($logoVal) && file_exists($logoDiskPath)):
                                ?>
                                    <div class="p-2 border rounded bg-white">
                                        <img src="<?= e(ltrim($logoVal, '/')) ?>" alt="Logo" style="max-height: <?= $prevH ?>px; max-width: <?= $prevW ?>px; object-fit: contain;">
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="remove_logo" id="rmLogo" value="1">
                                        <label class="form-check-label text-danger" for="rmLogo">Remove logo</label>
                                    </div>
                                <?php else: ?>
                                    <div class="text-secondary small">No logo uploaded. Defaulting to system icon + Application Title.</div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <label class="form-label small fw-semibold">Upload New Logo (PNG, SVG, JPG, WebP)</label>
                            <input class="form-control form-control-sm" type="file" name="app_logo" accept="image/*">
                        </div>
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
<script>
    function updateIdPrefixPreview(val) {
        const clean = (val || '').toUpperCase().replace(/[^A-Z0-9]/g, '') || 'NSG';
        document.querySelectorAll('.org-pfx-prev').forEach(el => {
            el.textContent = (el.dataset.tpl || '').replace('{P}', clean);
        });
    }
</script>