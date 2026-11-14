<?php

/**
 * @var array $branches
 * @var array $departments
 * @var array $employees
 * @var string $search
 * @var array<string, int> $prefixMax
 */
$prefixMax = $prefixMax ?? [];
?>
<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Register New Employee</div>
            <div class="card-body">
                <form method="post" action="<?= url('employee-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label d-flex justify-content-between align-items-center">
                            <span>Employee ID / Code</span>
                            <span class="badge text-bg-light border text-secondary fw-normal">Auto-Generated</span>
                        </label>
                        <input class="form-control font-monospace bg-light" id="empCodeInput" name="employee_code" placeholder="Select Branch & Department..." readonly>
                        <div class="form-text">Format: <code>NSG-[BRANCH]-[DEPT]-[SEQ]</code> (e.g., <code>NSG-DHK-IT-001</code>)</div>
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
                        <select class="form-select" id="empBranchSelect" name="branch_id" required>
                            <option value="" data-code="">Select Branch...</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= $b['id'] ?>" data-code="<?= e(strtoupper($b['code'])) ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Department</label>
                        <select class="form-select" id="empDeptSelect" name="department_id" required>
                            <option value="" data-code="">Select Department...</option>
                            <?php foreach ($departments as $d): ?>
                                <?php
                                $words = preg_split('/[^A-Za-z0-9]+/', trim((string)$d['name']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                                if (count($words) >= 2) {
                                    $dCode = '';
                                    foreach ($words as $w) {
                                        $dCode .= strtoupper($w[0]);
                                        if (strlen($dCode) >= 4) {
                                            break;
                                        }
                                    }
                                } else {
                                    $dCode = substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$d['name']) ?? 'GEN'), 0, 3);
                                }
                                $dCode = $d['short_code'] ?? ($dCode !== '' ? $dCode : 'GEN');
                                ?>
                                <option value="<?= $d['id'] ?>" data-code="<?= e($dCode) ?>"><?= e($d['name']) ?> (<?= e($dCode) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-primary w-100">Add Employee</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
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
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $e): ?>
                            <tr>
                                <td class="text-nowrap"><span class="badge text-bg-light border font-monospace"><?= e($e['employee_code']) ?></span></td>
                                <td>
                                    <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="fw-bold text-decoration-none"><?= e($e['name']) ?></a>
                                    <div class="small text-secondary"><?= e($e['email'] ?? 'No email') ?></div>
                                </td>
                                <td>
                                    <div><?= e($e['job_title'] ?? 'Staff') ?></div>
                                    <div class="small text-secondary"><?= e($e['department_name'] ?? 'Unassigned') ?></div>
                                </td>
                                <td><?= e($e['branch_code'] ?? '—') ?></td>
                                <td class="text-nowrap">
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
                                <td class="text-nowrap">
                                    <div class="d-flex gap-1">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-primary edit-emp-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editEmployeeModal"
                                            data-id="<?= (int)$e['id'] ?>"
                                            data-code="<?= e($e['employee_code']) ?>"
                                            data-name="<?= e($e['name']) ?>"
                                            data-email="<?= e($e['email'] ?? '') ?>"
                                            data-phone="<?= e($e['phone'] ?? '') ?>"
                                            data-job="<?= e($e['job_title'] ?? '') ?>"
                                            data-branch="<?= (int)($e['branch_id'] ?? 0) ?>"
                                            data-dept="<?= (int)($e['department_id'] ?? 0) ?>"
                                            data-status="<?= e($e['status']) ?>">
                                            Edit
                                        </button>
                                        <a class="btn btn-sm btn-outline-danger" href="<?= url('clearance', ['id' => $e['id']]) ?>">
                                            Offboarding
                                        </a>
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

<!-- Edit Employee Modal -->
<div class="modal fade" id="editEmployeeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Employee Profile</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('employee-update') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="editEmpId">
                    <input type="hidden" name="return_to" value="employees">

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Employee ID / Code</label>
                            <input class="form-control font-monospace text-uppercase" name="employee_code" id="editEmpCode" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Employment Status</label>
                            <select class="form-select" name="status" id="editEmpStatus">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="terminated">Terminated</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input class="form-control" name="name" id="editEmpName" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Email Address</label>
                            <input class="form-control" type="email" name="email" id="editEmpEmail">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Phone Number</label>
                            <input class="form-control" name="phone" id="editEmpPhone">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Job Title / Designation</label>
                        <input class="form-control" name="job_title" id="editEmpJob">
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Primary Office / Branch</label>
                            <select class="form-select" name="branch_id" id="editEmpBranch">
                                <option value="">Select Branch...</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Department</label>
                            <select class="form-select" name="department_id" id="editEmpDept">
                                <option value="">Select Department...</option>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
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

<script>
    (function() {
        const branchSelect = document.getElementById('empBranchSelect');
        const deptSelect = document.getElementById('empDeptSelect');
        const codeInput = document.getElementById('empCodeInput');
        const prefixMax = <?= json_encode($prefixMax, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

        function updateEmployeeCodePreview() {
            const bOpt = branchSelect.options[branchSelect.selectedIndex];
            const dOpt = deptSelect.options[deptSelect.selectedIndex];
            const bCode = bOpt ? (bOpt.dataset.code || '') : '';
            const dCode = dOpt ? (dOpt.dataset.code || '') : '';

            if (!bCode || !dCode) {
                codeInput.value = '';
                return;
            }

            const prefix = 'NSG-' + bCode + '-' + dCode + '-';
            const nextNum = (prefixMax[prefix] || 0) + 1;
            codeInput.value = prefix + String(nextNum).padStart(3, '0');
        }

        branchSelect.addEventListener('change', updateEmployeeCodePreview);
        deptSelect.addEventListener('change', updateEmployeeCodePreview);

        document.querySelectorAll('.edit-emp-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('editEmpId').value = this.dataset.id || '';
                document.getElementById('editEmpCode').value = this.dataset.code || '';
                document.getElementById('editEmpName').value = this.dataset.name || '';
                document.getElementById('editEmpEmail').value = this.dataset.email || '';
                document.getElementById('editEmpPhone').value = this.dataset.phone || '';
                document.getElementById('editEmpJob').value = this.dataset.job || '';
                document.getElementById('editEmpBranch').value = this.dataset.branch && this.dataset.branch !== '0' ? this.dataset.branch : '';
                document.getElementById('editEmpDept').value = this.dataset.dept && this.dataset.dept !== '0' ? this.dataset.dept : '';
                document.getElementById('editEmpStatus').value = this.dataset.status || 'active';
            });
        });
    })();
</script>