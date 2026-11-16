<?php

/** @var array<string, mixed> $emp */
/** @var array<int, array<string, mixed>> $activeAssets */
/** @var array<int, array<string, mixed>> $historyAssets */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $departments */
$emp           = $emp ?? [];
$activeAssets  = $activeAssets ?? [];
$historyAssets = $historyAssets ?? [];
$branches      = $branches ?? [];
$departments   = $departments ?? [];

$wm = strtolower(trim((string)($emp['work_mode'] ?? 'onsite')));
$wmBadge = match ($wm) {
    'wfh'    => '<span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle">Work From Home (WFH)</span>',
    'hybrid' => '<span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle">Hybrid</span>',
    default  => '<span class="badge text-bg-light text-secondary border">Onsite / Office</span>',
};
?>
<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <h4 class="card-title fw-bold mb-1"><?= e($emp['name']) ?></h4>
                        <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" data-bs-toggle="modal" data-bs-target="#editProfileEmployeeModal">
                        <i class="bi bi-pencil-square me-1"></i> Edit
                    </button>
                </div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Employee Code</span>
                        <span class="font-monospace fw-bold"><?= e($emp['employee_code']) ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Branch</span>
                        <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                        <span class="text-secondary">Work Mode</span>
                        <span><?= $wmBadge ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Department</span>
                        <span><?= e($emp['department_name'] ?? '—') ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Email</span>
                        <span class="text-break"><?= e($emp['email'] ?? '—') ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Phone</span>
                        <span><?= e($emp['phone'] ?? '—') ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Employment Status</span>
                        <span class="badge text-bg-<?= $emp['status'] === 'active' ? 'success' : 'secondary' ?>"><?= ucfirst($emp['status']) ?></span>
                    </li>
                </ul>
                <div class="mt-3">
                    <a class="btn btn-outline-danger w-100" href="<?= url('clearance', ['id' => $emp['id']]) ?>">
                        Employee Clearance / Offboarding
                    </a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Currently Assigned Devices (<?= count($activeAssets) ?>)</span>
                <a class="btn btn-sm btn-primary" href="<?= url('assignments') ?>">Assign More</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Asset ID</th>
                            <th>Device Name</th>
                            <th>Category</th>
                            <th>Assigned Date</th>
                            <th>Condition Out</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($activeAssets)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-3">No devices currently in custody.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($activeAssets as $a): ?>
                            <tr>
                                <td class="text-nowrap"><a href="<?= url('asset', ['id' => $a['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($a['asset_tag']) ?></a></td>
                                <td><?= e($a['asset_name']) ?></td>
                                <td><?= e($a['category_name']) ?></td>
                                <td class="text-nowrap"><?= e($a['assigned_at']) ?></td>
                                <td><span class="badge text-bg-light border"><?= e($a['condition_out']) ?></span></td>
                                <td>
                                    <form method="post" action="<?= url('return-asset') ?>" class="d-flex gap-1">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                        <input type="hidden" name="asset_id" value="<?= $a['asset_id'] ?>">
                                        <select name="condition_in" class="form-select form-select-sm">
                                            <option value="good">Good</option>
                                            <option value="fair">Fair</option>
                                            <option value="damaged">Damaged</option>
                                        </select>
                                        <button class="btn btn-sm btn-outline-danger">Return</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Device Custody History</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Asset ID</th>
                            <th>Device</th>
                            <th>Category</th>
                            <th>Assigned</th>
                            <th>Returned</th>
                            <th>Return Condition</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historyAssets)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-3">No historical records.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($historyAssets as $h): ?>
                            <tr>
                                <td class="text-nowrap"><a href="<?= url('asset', ['id' => $h['asset_id']]) ?>" class="font-monospace"><?= e($h['asset_tag']) ?></a></td>
                                <td><?= e($h['asset_name']) ?></td>
                                <td><?= e($h['category_name']) ?></td>
                                <td class="text-nowrap"><?= e($h['assigned_at']) ?></td>
                                <td class="text-nowrap"><?= e($h['returned_at']) ?></td>
                                <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Edit Employee Profile Modal -->
<div class="modal fade" id="editProfileEmployeeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Employee: <?= e($emp['name']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('employee-update') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$emp['id'] ?>">
                    <input type="hidden" name="return_to" value="employee">
                    <input type="hidden" name="is_manager" value="<?= (int)($emp['is_manager'] ?? 0) ?>">
                    <input type="hidden" name="manager_id" value="<?= (int)($emp['manager_id'] ?? 0) ?>">

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Employee ID / Code</label>
                            <input class="form-control font-monospace text-uppercase" name="employee_code" value="<?= e($emp['employee_code']) ?>" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Employment Status</label>
                            <select class="form-select" name="status">
                                <option value="active" <?= $emp['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $emp['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                <option value="terminated" <?= $emp['status'] === 'terminated' ? 'selected' : '' ?>>Terminated</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input class="form-control" name="name" value="<?= e($emp['name']) ?>" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Email Address</label>
                            <input class="form-control" type="email" name="email" value="<?= e($emp['email'] ?? '') ?>">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Phone Number</label>
                            <input class="form-control" name="phone" value="<?= e($emp['phone'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Job Title / Designation</label>
                        <input class="form-control" name="job_title" value="<?= e($emp['job_title'] ?? '') ?>">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Primary Office / Branch</label>
                            <select class="form-select" name="branch_id">
                                <option value="">Select Branch...</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>" <?= (int)$b['id'] === (int)($emp['branch_id'] ?? 0) ? 'selected' : '' ?>>
                                        <?= e($b['name']) ?> (<?= e($b['code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Work Mode</label>
                            <select class="form-select" name="work_mode">
                                <option value="onsite" <?= $wm === 'onsite' ? 'selected' : '' ?>>Onsite / Office</option>
                                <option value="wfh" <?= $wm === 'wfh' ? 'selected' : '' ?>>Work From Home (WFH)</option>
                                <option value="hybrid" <?= $wm === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="form-label">Department</label>
                        <select class="form-select" name="department_id">
                            <option value="">Select Department...</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= $d['id'] ?>" <?= (int)$d['id'] === (int)($emp['department_id'] ?? 0) ? 'selected' : '' ?>>
                                    <?= e($d['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>