<?php

/** @var array<int, array<string, mixed>> $departments */
$departments = $departments ?? [];
?>
<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Add Department</div>
            <div class="card-body">
                <form method="post" action="<?= url('department-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Department Name</label>
                        <input class="form-control" name="name" placeholder="e.g. Information Technology" required>
                    </div>
                    <button class="btn btn-primary w-100">Save Department</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Company Departments</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Assigned Staff</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($departments as $d): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($d['name']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= $d['employee_count'] ?></span></td>
                                <td>
                                    <?= $d['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                </td>
                                <td>
                                    <form method="post" action="<?= url('department-toggle') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $d['id'] ?>">
                                        <button class="btn btn-sm btn-outline-secondary">
                                            <?= $d['is_active'] ? 'Disable' : 'Enable' ?>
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