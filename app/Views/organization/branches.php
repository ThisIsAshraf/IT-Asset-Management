<?php

/** @var array<int, array<string, mixed>> $branches */
$branches = $branches ?? [];
?>
<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Add New Branch</div>
            <div class="card-body">
                <form method="post" action="<?= url('branch-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Branch Code (3-4 Letters)</label>
                        <input class="form-control text-uppercase" name="code" placeholder="e.g. DHK, NYC, MNL" maxlength="8" required>
                        <div class="form-text">Used for global Asset &amp; Employee ID prefixes (e.g., NSG-DHK-...).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Branch Name</label>
                        <input class="form-control" name="name" placeholder="e.g. Dhaka Office" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Country</label>
                        <input class="form-control" name="country" placeholder="e.g. Bangladesh" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">City</label>
                        <input class="form-control" name="city" placeholder="e.g. Dhaka" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Office Address (Optional)</label>
                        <textarea class="form-control" name="address" rows="2"></textarea>
                    </div>
                    <button class="btn btn-primary w-100">Save Branch</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Registered Office Locations</span>
                <span class="badge bg-secondary"><?= count($branches) ?> Branches</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Location</th>
                            <th>Assets</th>
                            <th>Staff</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($branches as $b): ?>
                            <tr>
                                <td><span class="badge text-bg-dark font-monospace"><?= e($b['code']) ?></span></td>
                                <td class="fw-semibold"><?= e($b['name']) ?></td>
                                <td><?= e($b['city']) ?>, <?= e($b['country']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= $b['asset_count'] ?></span></td>
                                <td><span class="badge bg-light text-dark border"><?= $b['employee_count'] ?></span></td>
                                <td>
                                    <?= $b['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                </td>
                                <td>
                                    <form method="post" action="<?= url('branch-toggle') ?>" onsubmit="return confirm('Change status for this branch?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                        <button class="btn btn-sm btn-outline-secondary">
                                            <?= $b['is_active'] ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>