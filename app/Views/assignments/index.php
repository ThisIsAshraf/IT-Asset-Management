<?php

/** @var array<int, array<string, mixed>> $assets */
/** @var array<int, array<string, mixed>> $employees */
/** @var array<int, array<string, mixed>> $rows */
$assets    = $assets ?? [];
$employees = $employees ?? [];
$rows      = $rows ?? [];
?>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold">Assign Asset to Employee</div>
    <div class="card-body">
        <form method="post" action="<?= url('assign') ?>">
            <?= csrf_field() ?>
            <div class="row g-2">
                <div class="col-12 col-md-5">
                    <select class="form-select" name="asset_id" required>
                        <option value="">Select Available Asset...</option>
                        <?php foreach ($assets as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <select class="form-select" name="employee_id" required>
                        <option value="">Select Employee...</option>
                        <?php foreach ($employees as $e): ?>
                            <option value="<?= $e['id'] ?>"><?= e($e['name'] . ' (' . $e['employee_code'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <button class="btn btn-primary w-100">Assign Device</button>
                </div>
            </div>
            <input type="hidden" name="assigned_at" value="<?= date('Y-m-d') ?>">
        </form>
    </div>
</div>
<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Active Device Assignments</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Asset</th>
                    <th>Employee</th>
                    <th>Assigned Date</th>
                    <th>Condition</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a> — <?= e($r['asset_name']) ?></td>
                        <td><a href="<?= url('employee', ['id' => $r['employee_id']]) ?>"><?= e($r['employee']) ?></a></td>
                        <td class="text-nowrap"><?= e($r['assigned_at']) ?></td>
                        <td><span class="badge text-bg-light border"><?= e($r['condition_out']) ?></span></td>
                        <td>
                            <form method="post" action="<?= url('return-asset') ?>" class="d-flex flex-wrap gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="assignment_id" value="<?= $r['id'] ?>">
                                <input type="hidden" name="asset_id" value="<?= $r['asset_id'] ?>">
                                <select name="condition_in" class="form-select form-select-sm" style="width: auto;">
                                    <option value="good">Good</option>
                                    <option value="fair">Fair</option>
                                    <option value="damaged">Damaged</option>
                                </select>
                                <button class="btn btn-sm btn-outline-danger">Return</button>
                                <a href="<?= url('allocation-forms', ['employee_id' => $r['employee_id']]) ?>" class="btn btn-sm btn-outline-primary">
                                    Handover Form
                                </a>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>