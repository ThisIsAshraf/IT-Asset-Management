<?php

/** @var array<int, array<string, mixed>> $branches */
/** @var int $sid */
/** @var array<int, array<string, mixed>> $devices */
$branches = $branches ?? [];
$sid      = $sid ?? 0;
$devices  = $devices ?? [];
?>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Create Inventory Session</div>
    <div class="card-body">
        <form method="post" action="<?= url('inventory-create') ?>" class="row g-2">
            <?= csrf_field() ?>
            <div class="col-md-5">
                <input class="form-control" name="name" placeholder="e.g. Dhaka Office - Weekly Floor Audit" required>
            </div>
            <div class="col-md-4">
                <select class="form-select" name="branch_id" required>
                    <option value="">Select Branch...</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary w-100">Start Session</button>
            </div>
        </form>
    </div>
</div>
<?php if ($sid): ?>
    <div class="card shadow-sm">
        <div class="card-header bg-white fw-bold">Floor Devices Verification</div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Asset Tag</th>
                        <th>Device Name</th>
                        <th>Current Result</th>
                        <th>Verify Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($devices as $r): ?>
                        <tr>
                            <td class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></td>
                            <td><?= e($r['name']) ?></td>
                            <td>
                                <?php if ($r['result']): ?>
                                    <span class="badge text-bg-success text-capitalize"><?= e($r['result']) ?></span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Unchecked</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="<?= url('verify-asset') ?>" class="d-flex gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="session_id" value="<?= $sid ?>">
                                    <input type="hidden" name="asset_id" value="<?= $r['id'] ?>">
                                    <select name="result" class="form-select form-select-sm">
                                        <option value="verified">Verified</option>
                                        <option value="missing">Missing</option>
                                        <option value="damaged">Damaged</option>
                                        <option value="location_mismatch">Location Mismatch</option>
                                        <option value="assignment_mismatch">Assignment Mismatch</option>
                                    </select>
                                    <button class="btn btn-sm btn-primary">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>