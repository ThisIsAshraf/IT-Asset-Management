<?php

/**
 * @var array $branches
 * @var array $departments
 * @var array $employees
 * @var string $search
 */
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Register New Employee</div>
            <div class="card-body">
                <form method="post" action="<?= url('employee-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Employee ID / Code</label>
                        <input class="form-control" name="employee_code" placeholder="e.g. NSG-EMP-104" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input class="form-control" name="name" placeholder="e.g. John Doe" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input class="form-control" type="email" name="email" placeholder="john.doe@noorstaffing.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input class="form-control" name="phone" placeholder="e.g. +1 555-0199">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Job Title / Designation</label>
                        <input class="form-control" name="job_title" placeholder="e.g. Senior Recruiter">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Primary Office / Branch</label>
                        <select class="form-select" name="branch_id">
                            <option value="">Select Branch...</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Department</label>
                        <select class="form-select" name="department_id">
                            <option value="">Select Department...</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-primary w-100">Add Employee</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <span class="fw-bold">Employee Roster (<?= count($employees) ?>)</span>
                <form class="d-flex gap-2">
                    <input type="hidden" name="page" value="employees">
                    <input class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search employee...">
                    <button class="btn btn-sm btn-outline-secondary">Search</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Department / Role</th>
                            <th>Branch</th>
                            <th>Assigned Devices</th>
                            <th>Status</th>
                            <th>Clearance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $e): ?>
                            <tr>
                                <td><span class="badge text-bg-light border font-monospace"><?= e($e['employee_code']) ?></span></td>
                                <td>
                                    <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="fw-bold text-decoration-none"><?= e($e['name']) ?></a>
                                    <div class="small text-secondary"><?= e($e['email'] ?? 'No email') ?></div>
                                </td>
                                <td>
                                    <div><?= e($e['job_title'] ?? 'Staff') ?></div>
                                    <div class="small text-secondary"><?= e($e['department_name'] ?? 'Unassigned') ?></div>
                                </td>
                                <td><?= e($e['branch_code'] ?? '—') ?></td>
                                <td>
                                    <?php if ($e['active_assets'] > 0): ?>
                                        <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="badge text-bg-primary text-decoration-none">
                                            <?= $e['active_assets'] ?> Assigned
                                        </a>
                                    <?php else: ?>
                                        <span class="badge text-bg-light border text-secondary">0 Assets</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php $stMap = ['active' => 'success', 'inactive' => 'secondary', 'terminated' => 'danger']; ?>
                                    <span class="badge text-bg-<?= $stMap[$e['status']] ?? 'secondary' ?>"><?= ucfirst($e['status']) ?></span>
                                </td>
                                <td>
                                    <a class="btn btn-sm btn-outline-danger" href="<?= url('clearance', ['id' => $e['id']]) ?>">
                                        Offboarding
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>