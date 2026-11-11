<?php

/**
 * @var array $emp
 * @var array $activeAssets
 * @var array $historyAssets
 */
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h4 class="card-title fw-bold"><?= e($emp['name']) ?></h4>
                <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Employee Code</span>
                        <span class="font-monospace fw-bold"><?= e($emp['employee_code']) ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Branch</span>
                        <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Department</span>
                        <span><?= e($emp['department_name'] ?? '—') ?></span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span class="text-secondary">Email</span>
                        <span><?= e($emp['email'] ?? '—') ?></span>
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
    <div class="col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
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
                                <td><a href="<?= url('asset', ['id' => $a['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($a['asset_tag']) ?></a></td>
                                <td><?= e($a['asset_name']) ?></td>
                                <td><?= e($a['category_name']) ?></td>
                                <td><?= e($a['assigned_at']) ?></td>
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
                                <td><a href="<?= url('asset', ['id' => $h['asset_id']]) ?>" class="font-monospace"><?= e($h['asset_tag']) ?></a></td>
                                <td><?= e($h['asset_name']) ?></td>
                                <td><?= e($h['category_name']) ?></td>
                                <td><?= e($h['assigned_at']) ?></td>
                                <td><?= e($h['returned_at']) ?></td>
                                <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>