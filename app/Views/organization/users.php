<?php

/** @var array<int, array<string, mixed>> $users */
/** @var int $totalUsers */
/** @var int $currentPage */
/** @var int $perPage */
/** @var int $totalPages */
/** @var array<int, array<string, mixed>> $roles */
/** @var array<int, array{id: int, permission_key: string, label: string}> $permissions */
/** @var array<int, array<int, int>> $rolePermissionMap */
/** @var array<string, array{label: string, keys: array<int, string>}> $rolePresets */
/** @var int $activeRoleTab */
/** @var int $uid */

$users             = $users ?? [];
$totalUsers        = (int)($totalUsers ?? count($users));
$currentPage       = max(1, (int)($currentPage ?? 1));
$perPage           = max(10, (int)($perPage ?? 10));
$totalPages        = max(1, (int)($totalPages ?? 1));
$roles             = $roles ?? [];
$permissions       = $permissions ?? [];
$rolePermissionMap = $rolePermissionMap ?? [];
$rolePresets       = $rolePresets ?? [];
$activeRoleTab     = (int)($activeRoleTab ?? 1);
$uid               = (int)($uid ?? 0);
?>
<div class="row g-4 mb-4">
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
                <span class="badge bg-secondary"><?= number_format($totalUsers) ?> Account<?= $totalUsers === 1 ? '' : 's' ?></span>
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
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-secondary">
                        Showing <?= (($currentPage - 1) * $perPage) + 1 ?>–<?= min($totalUsers, $currentPage * $perPage) ?> of <?= number_format($totalUsers) ?>
                    </div>
                    <nav aria-label="User accounts pagination">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('users', ['per_page' => $perPage, 'p' => max(1, $currentPage - 1)])) ?>">&laquo; Prev</a>
                            </li>
                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= e(url('users', ['per_page' => $perPage, 'p' => $p])) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('users', ['per_page' => $perPage, 'p' => min($totalPages, $currentPage + 1)])) ?>">Next &raquo;</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Granular Role Permission Matrix (Backed by `roles`, `permissions` & `role_permissions`) -->
<div class="card shadow-sm" id="rolePermissionsCard">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-shield-check text-primary me-1"></i> Role Permission Matrix (RBAC)</h6>
            <div class="small text-secondary">Create custom roles and configure granular module permissions in <code>role_permissions</code>.</div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-dark border"><?= count($roles) ?> Role<?= count($roles) === 1 ? '' : 's' ?> &bull; <?= count($permissions) ?> Permissions</span>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#createRoleModal">
                <i class="bi bi-plus-circle me-1"></i> Create New Role
            </button>
        </div>
    </div>
    <div class="card-body">
        <ul class="nav nav-tabs mb-3" role="tablist">
            <?php foreach ($roles as $idx => $r): ?>
                <?php
                $rId      = (int)$r['id'];
                $isActive = ($rId === $activeRoleTab) || ($idx === 0 && !in_array($activeRoleTab, array_map(static fn($x) => (int)$x['id'], $roles), true));
                $assigned = count($rolePermissionMap[$rId] ?? []);
                ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?= $isActive ? 'active' : '' ?>"
                        id="role-tab-<?= $rId ?>"
                        data-bs-toggle="tab"
                        data-bs-target="#role-pane-<?= $rId ?>"
                        type="button"
                        role="tab">
                        <?= e($r['name']) ?>
                        <span class="badge bg-secondary-subtle text-dark ms-1"><?= $assigned ?>/<?= count($permissions) ?></span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="tab-content">
            <?php foreach ($roles as $idx => $r): ?>
                <?php
                $rId          = (int)$r['id'];
                $isSuperAdmin = strtolower(trim((string)$r['name'])) === 'super admin';
                $isProtected  = \App\Services\PermissionService::isProtectedRole((string)$r['name']);
                $isActive     = ($rId === $activeRoleTab) || ($idx === 0 && !in_array($activeRoleTab, array_map(static fn($x) => (int)$x['id'], $roles), true));
                $assignedIds  = $rolePermissionMap[$rId] ?? [];
                ?>
                <div class="tab-pane fade <?= $isActive ? 'show active' : '' ?>" id="role-pane-<?= $rId ?>" role="tabpanel">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="small text-secondary">
                            Role: <strong class="text-dark"><?= e($r['name']) ?></strong>
                            <?php if ($isProtected): ?>
                                <span class="badge bg-light text-secondary border ms-1">System Role</span>
                            <?php else: ?>
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1">Custom Role</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!$isProtected): ?>
                            <div class="d-flex align-items-center gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#renameRoleModal<?= $rId ?>">
                                    <i class="bi bi-pencil me-1"></i> Rename Role
                                </button>
                                <form method="post" action="<?= e(url('user-role-delete')) ?>" class="d-inline" onsubmit="return confirm('Delete custom role <?= e($r['name']) ?>? This cannot be undone.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="role_id" value="<?= $rId ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash me-1"></i> Delete Role
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>

                    <form method="post" action="<?= e(url('user-role-permissions-save')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="role_id" value="<?= $rId ?>">

                        <?php if ($isSuperAdmin): ?>
                            <div class="alert alert-info py-2 small mb-3">
                                <i class="bi bi-lock-fill me-1"></i> <strong>Super Admin</strong> automatically holds all <?= count($permissions) ?> system permissions and cannot be restricted.
                            </div>
                        <?php endif; ?>

                        <div class="row g-2 mb-3">
                            <?php foreach ($permissions as $perm): ?>
                                <?php
                                $pid     = (int)$perm['id'];
                                $checked = $isSuperAdmin || in_array($pid, $assignedIds, true);
                                $chkId   = "rp_{$rId}_{$pid}";
                                ?>
                                <div class="col-12 col-md-6 col-xl-4">
                                    <div class="border rounded p-2 h-100 bg-light">
                                        <div class="form-check mb-0">
                                            <input class="form-check-input"
                                                type="checkbox"
                                                name="permission_ids[]"
                                                value="<?= $pid ?>"
                                                id="<?= e($chkId) ?>"
                                                <?= $checked ? 'checked' : '' ?>
                                                <?= $isSuperAdmin ? 'disabled' : '' ?>>
                                            <label class="form-check-label small" for="<?= e($chkId) ?>">
                                                <div class="fw-semibold text-dark"><?= e($perm['label']) ?></div>
                                                <code class="text-secondary" style="font-size: 0.72rem;"><?= e($perm['permission_key']) ?></code>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if (!$isSuperAdmin): ?>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-check2-circle me-1"></i> Save Permissions for <?= e($r['name']) ?>
                            </button>
                        <?php endif; ?>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Create Role Modal -->
<div class="modal fade user-admin-modal" id="createRoleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-white shadow">
            <div class="modal-header">
                <h6 class="modal-title fw-bold"><i class="bi bi-shield-plus text-primary me-1"></i> Create New RBAC Role</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= e(url('user-role-create')) ?>">
                <?= csrf_field() ?>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Role Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="role_name" placeholder="e.g., Procurement Officer, Auditor, Branch Manager" maxlength="60" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">Initial Permission Template</label>
                        <select class="form-select" name="preset">
                            <?php foreach ($rolePresets as $pKey => $pMeta): ?>
                                <option value="<?= e($pKey) ?>"><?= e($pMeta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">You can customize individual checkboxes immediately after creating the role.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary">Create Role</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Rename Custom Role Modals -->
<?php foreach ($roles as $r): ?>
    <?php
    $rId = (int)$r['id'];
    if (\App\Services\PermissionService::isProtectedRole((string)$r['name'])) {
        continue;
    }
    ?>
    <div class="modal fade user-admin-modal" id="renameRoleModal<?= $rId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content bg-white shadow">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold">Rename Role</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="<?= e(url('user-role-rename')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="role_id" value="<?= $rId ?>">
                    <div class="modal-body">
                        <label class="form-label small fw-bold">Role Name</label>
                        <input type="text" class="form-control form-control-sm" name="role_name" value="<?= e($r['name']) ?>" maxlength="60" required>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary">Save Name</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<!-- User Modals (Rendered outside table containers for clean z-index stacking) -->
<?php foreach ($users as $u): ?>
    <?php $uAuthMode = \App\Controllers\OrganizationController::getUserAuthMode((int)$u['id']); ?>
    <!-- Edit Role & Sign-In Access Modal -->
    <div class="modal fade user-admin-modal" id="accessModal<?= $u['id'] ?>" tabindex="-1">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content bg-white shadow">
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
    <div class="modal fade user-admin-modal" id="pwModal<?= $u['id'] ?>" tabindex="-1">
        <div class="modal-dialog modal-sm modal-dialog-centered">
            <div class="modal-content bg-white shadow">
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
                        <button type="submit" class="btn btn-sm btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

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

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.user-admin-modal').forEach(function(modalEl) {
            document.body.appendChild(modalEl);
        });
    });
</script>