<?php

/** @var array<int, array<string, mixed>> $users */
/** @var array<int, array<string, mixed>> $roles */
/** @var int $uid */
$users = $users ?? [];
$roles = $roles ?? [];
$uid   = $uid ?? 0;
?>
<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Create User Account</div>
            <div class="card-body">
                <form method="post" action="<?= url('user-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input class="form-control" name="name" placeholder="e.g. Alex Johnson" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Address (Gmail, Outlook, or Work)</label>
                        <input class="form-control" type="email" name="email" placeholder="name@gmail.com or name@outlook.com" required>
                        <div class="form-text">Supports personal Gmail, Outlook/Hotmail, Google Workspace, and M365 accounts.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Allowed Sign-In Method</label>
                        <select class="form-select" name="auth_mode" id="createUserAuthMode" onchange="toggleCreatePasswordField(this.value)">
                            <option value="both" selected>Password + Google / Microsoft SSO</option>
                            <option value="google">Google Account Only (No Password)</option>
                            <option value="microsoft">Microsoft Account Only (No Password)</option>
                            <option value="password">Local Password Only (Disable SSO)</option>
                        </select>
                    </div>
                    <div class="mb-3" id="createUserPwGroup">
                        <label class="form-label">Password <span class="text-secondary small" id="createUserPwHint">(Required)</span></label>
                        <input class="form-control" type="password" name="password" id="createUserPwInput" minlength="6" placeholder="Min 6 characters" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role Permission</label>
                        <select class="form-select" name="role_id" required>
                            <option value="">Select Role...</option>
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-primary w-100">Create &amp; Enable Account</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>System Operators &amp; Administrators</span>
                <span class="badge bg-secondary"><?= count($users) ?> Accounts</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Name &amp; Email</th>
                            <th>Role</th>
                            <th>Sign-In Access</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <?php $uAuthMode = \App\Controllers\OrganizationController::getUserAuthMode((int)$u['id']); ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?= e($u['name']) ?></div>
                                    <div class="small text-secondary"><?= e($u['email']) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $u['role_name'] === 'Super Admin' ? 'text-bg-danger' : 'text-bg-primary' ?>">
                                        <?= e($u['role_name']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($uAuthMode === 'both'): ?>
                                        <span class="badge text-bg-light border text-dark"><i class="bi bi-key me-1"></i>Password</span>
                                        <span class="badge text-bg-light border text-danger"><i class="bi bi-google me-1"></i>Google</span>
                                        <span class="badge text-bg-light border text-primary"><i class="bi bi-microsoft me-1"></i>Microsoft</span>
                                    <?php elseif ($uAuthMode === 'google'): ?>
                                        <span class="badge text-bg-light border text-danger"><i class="bi bi-google me-1"></i>Google Only</span>
                                    <?php elseif ($uAuthMode === 'microsoft'): ?>
                                        <span class="badge text-bg-light border text-primary"><i class="bi bi-microsoft me-1"></i>Microsoft Only</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-light border text-secondary"><i class="bi bi-key me-1"></i>Password Only</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $u['is_active']
                                        ? '<span class="badge text-bg-success">Active</span>'
                                        : '<span class="badge text-bg-secondary">Disabled</span>'
                                    ?>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#accessModal<?= $u['id'] ?>">Access</button>
                                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#pwModal<?= $u['id'] ?>">Password</button>
                                        <?php if ((int)$u['id'] !== $uid): ?>
                                            <form method="post" action="<?= url('user-toggle') ?>" onsubmit="return confirm('Toggle status for this account?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                <button class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                    <?= $u['is_active'] ? 'Disable' : 'Enable' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Edit Role & Sign-In Access Modal -->
                                    <div class="modal fade" id="accessModal<?= $u['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog modal-sm modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h6 class="modal-title fw-bold">Access &amp; SSO Settings</h6>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="post" action="<?= url('user-update-access') ?>">
                                                    <div class="modal-body">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <div class="mb-3">
                                                            <label class="form-label small fw-bold">Role Permission</label>
                                                            <select class="form-select form-select-sm" name="role_id" required>
                                                                <?php foreach ($roles as $r): ?>
                                                                    <option value="<?= $r['id'] ?>" <?= (int)$u['role_id'] === (int)$r['id'] ? 'selected' : '' ?>>
                                                                        <?= e($r['name']) ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="mb-0">
                                                            <label class="form-label small fw-bold">Allowed Sign-In Method</label>
                                                            <select class="form-select form-select-sm" name="auth_mode">
                                                                <option value="both" <?= $uAuthMode === 'both' ? 'selected' : '' ?>>Password + Google / Microsoft SSO</option>
                                                                <option value="google" <?= $uAuthMode === 'google' ? 'selected' : '' ?>>Google Account Only</option>
                                                                <option value="microsoft" <?= $uAuthMode === 'microsoft' ? 'selected' : '' ?>>Microsoft Account Only</option>
                                                                <option value="password" <?= $uAuthMode === 'password' ? 'selected' : '' ?>>Local Password Only</option>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                        <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Reset Password Modal -->
                                    <div class="modal fade" id="pwModal<?= $u['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog modal-sm modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h6 class="modal-title fw-bold">Reset Password</h6>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="post" action="<?= url('user-reset-password') ?>">
                                                    <div class="modal-body">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <div class="mb-3">
                                                            <label class="form-label small">New Password for <?= e($u['name']) ?></label>
                                                            <input class="form-control form-control-sm" type="password" name="new_password" minlength="6" placeholder="Min 6 characters" required>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                        <button class="btn btn-sm btn-primary">Update</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    function toggleCreatePasswordField(mode) {
        const pwInput = document.getElementById('createUserPwInput');
        const pwHint = document.getElementById('createUserPwHint');
        if (mode === 'google' || mode === 'microsoft') {
            pwInput.required = false;
            pwInput.placeholder = 'Optional (SSO login enabled)';
            pwHint.textContent = '(Optional for SSO-only)';
        } else {
            pwInput.required = true;
            pwInput.placeholder = 'Min 6 characters';
            pwHint.textContent = '(Required)';
        }
    }
</script>