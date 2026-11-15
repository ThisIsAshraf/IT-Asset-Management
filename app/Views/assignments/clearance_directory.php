<?php

/** @var array<int, array<string, mixed>> $allEmployees */
$allEmployees = $allEmployees ?? [];
?>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Select Employee for IT Clearance</span>
        <?php if (($_SESSION['user']['role'] ?? '') === 'Super Admin'): ?>
            <a href="<?= url('settings', ['tab' => 'templates']) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-sliders me-1"></i> Customize Certificate
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="clearance">
            <div class="col-12 col-md-8">
                <label class="form-label small fw-semibold">Employee</label>
                <select class="form-select" name="id" required>
                    <option value="">Choose an employee...</option>
                    <?php foreach ($allEmployees as $empRow): ?>
                        <option value="<?= (int)$empRow['id'] ?>">
                            <?= e($empRow['name']) ?> (<?= e($empRow['employee_code']) ?>) — <?= (int)$empRow['active_assets'] ?> Active Device(s)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <button class="btn btn-primary w-100">Open Clearance Desk</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Employee Clearance Status Overview</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Employee</th>
                    <th>Branch</th>
                    <th>Custody</th>
                    <th>Clearance Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allEmployees as $empRow): ?>
                    <?php $cleared = ((int)$empRow['active_assets'] === 0); ?>
                    <tr>
                        <td><span class="badge text-bg-light border font-monospace"><?= e($empRow['employee_code']) ?></span></td>
                        <td>
                            <div class="fw-bold"><?= e($empRow['name']) ?></div>
                            <div class="small text-secondary"><?= e($empRow['department_name'] ?? '—') ?></div>
                        </td>
                        <td><?= e($empRow['branch_code'] ?? '—') ?></td>
                        <td>
                            <?php if (!$cleared): ?>
                                <span class="badge text-bg-warning"><?= (int)$empRow['active_assets'] ?> Held</span>
                            <?php else: ?>
                                <span class="badge text-bg-light border text-secondary">0 Devices</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge text-bg-<?= $cleared ? 'success' : 'danger' ?>">
                                <?= $cleared ? 'Cleared' : 'Pending Return' ?>
                            </span>
                        </td>
                        <td class="text-nowrap">
                            <a href="<?= url('clearance', ['id' => $empRow['id']]) ?>" class="btn btn-sm btn-outline-primary">Manage</a>
                            <?php if ($cleared): ?>
                                <a href="<?= url('clearance-print', ['id' => $empRow['id']]) ?>" target="_blank" class="btn btn-sm btn-outline-success">Certificate</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>