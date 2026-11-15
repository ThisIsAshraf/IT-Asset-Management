<div class="row g-4">
    <div class="col-12 col-lg-8">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="sso">
            <input type="hidden" name="return_tab" value="sso">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Google &amp; Microsoft Account Sign-In</h6>
                        <small class="text-secondary">Allow pre-approved users (personal or Workspace/M365 emails) to sign in with Google or Microsoft.</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save SSO Settings
                    </button>
                </div>
                <div class="card-body">
                    <div class="alert alert-info small mb-4">
                        <i class="bi bi-info-circle me-1"></i>
                        <strong>Admin Allowlist Enforced:</strong> Even when enabled, only email addresses explicitly registered and marked <strong>Active</strong> by a Super Admin under <a href="<?= url('users') ?>" class="fw-bold">Users &amp; Roles</a> can log in.
                    </div>

                    <div class="border rounded p-3 mb-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold"><i class="bi bi-google text-danger me-1"></i> Sign in with Google (Personal Gmail &amp; Workspace)</span>
                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="sso_google_enabled" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="swSsoGoogle" name="sso_google_enabled" value="1" <?= ($settings['sso_google_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold" for="swSsoGoogle">Enabled</label>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-md-6">
                                <label class="form-label small mb-1">Google Client ID</label>
                                <input class="form-control form-control-sm font-monospace" name="sso_google_client_id" value="<?= e($settings['sso_google_client_id'] ?? '') ?>" placeholder="xxxx.apps.googleusercontent.com">
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label small mb-1">Google Client Secret</label>
                                <input type="password" class="form-control form-control-sm font-monospace" name="sso_google_client_secret" value="<?= e($settings['sso_google_client_secret'] ?? '') ?>" placeholder="GOCSPX-...">
                            </div>
                        </div>
                        <div class="small text-secondary">
                            Authorized Redirect URI: <code class="user-select-all"><?= e(\App\Services\OAuthService::getRedirectUri('google')) ?></code>
                        </div>
                    </div>

                    <div class="border rounded p-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold"><i class="bi bi-microsoft text-primary me-1"></i> Sign in with Microsoft (Personal Outlook/Hotmail &amp; M365)</span>
                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="sso_microsoft_enabled" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="swSsoMs" name="sso_microsoft_enabled" value="1" <?= ($settings['sso_microsoft_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label small fw-semibold" for="swSsoMs">Enabled</label>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-md-4">
                                <label class="form-label small mb-1">Application (Client) ID</label>
                                <input class="form-control form-control-sm font-monospace" name="sso_ms_client_id" value="<?= e($settings['sso_ms_client_id'] ?? '') ?>" placeholder="00000000-0000-...">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small mb-1">Client Secret Value</label>
                                <input type="password" class="form-control form-control-sm font-monospace" name="sso_ms_client_secret" value="<?= e($settings['sso_ms_client_secret'] ?? '') ?>" placeholder="Secret value">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small mb-1">Tenant Mode</label>
                                <input class="form-control form-control-sm font-monospace" name="sso_ms_tenant_id" value="<?= e($settings['sso_ms_tenant_id'] ?? 'common') ?>" placeholder="common">
                            </div>
                        </div>
                        <div class="small text-secondary">
                            Use <code>common</code> for both personal Outlook/Hotmail and M365 accounts. Redirect URI: <code class="user-select-all"><?= e(\App\Services\OAuthService::getRedirectUri('microsoft')) ?></code>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>