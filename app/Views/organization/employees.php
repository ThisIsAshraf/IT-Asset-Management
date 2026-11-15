<?php

/** @var array<int, array<string, mixed>> $employees */
/** @var array<int, array<string, mixed>> $managers */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $departments */
/** @var string $search */
/** @var string $roleFilter */
/** @var int $managerFilter */
/** @var array<string, int> $prefixMax */
$employees     = $employees ?? [];
$managers      = $managers ?? [];
$branches      = $branches ?? [];
$departments   = $departments ?? [];
$search        = $search ?? '';
$roleFilter    = $roleFilter ?? '';
$managerFilter = $managerFilter ?? 0;
$prefixMax     = $prefixMax ?? [];
?>

<!-- Top Action Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="<?= url('employees') ?>" class="btn btn-sm <?= ($roleFilter === '' && $managerFilter === 0) ? 'btn-primary' : 'btn-outline-secondary' ?>">
            All Directory
        </a>
        <a href="<?= url('employees', ['role' => 'managers']) ?>" class="btn btn-sm <?= $roleFilter === 'managers' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i class="bi bi-person-badge me-1"></i> Managers Only (<?= count($managers) ?>)
        </a>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('employees-template') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-download me-1"></i> Sample CSV Template
        </a>
        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#bulkImportEmployeesModal">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Bulk Import Employees
        </button>
    </div>
</div>

<!-- Reporting Managers Summary Strip -->
<?php if (!empty($managers)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
            <span class="fw-bold small text-uppercase text-secondary"><i class="bi bi-diagram-3 me-1 text-primary"></i> Configured Managers &amp; Team Overview (<?= count($managers) ?>)</span>
            <span class="small text-secondary">Click a manager to filter their team or view assigned team assets</span>
        </div>
        <div class="card-body py-2">
            <div class="row g-2">
                <?php foreach ($managers as $mgr): ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="border rounded p-2 h-100 d-flex justify-content-between align-items-center bg-light-subtle">
                            <div class="me-2 overflow-hidden">
                                <div class="fw-bold text-truncate">
                                    <a href="<?= url('employee', ['id' => $mgr['id']]) ?>" class="text-decoration-none"><?= e($mgr['name']) ?></a>
                                    <span class="badge text-bg-dark ms-1" style="font-size: 0.65rem;">Manager</span>
                                </div>
                                <div class="small text-secondary text-truncate"><?= e($mgr['job_title'] ?: 'Manager') ?> · <?= e($mgr['email'] ?: 'No email') ?></div>
                            </div>
                            <div class="text-end text-nowrap">
                                <div class="mb-1">
                                    <a href="<?= url('employees', ['manager_id' => $mgr['id']]) ?>" class="badge text-bg-info text-decoration-none" title="Filter Direct Reports">
                                        <?= (int)$mgr['direct_reports_count'] ?> Staff
                                    </a>
                                    <a href="<?= url('reports', ['manager_id' => $mgr['id']]) ?>" class="badge text-bg-primary text-decoration-none" title="View Team Asset Report">
                                        <?= (int)$mgr['team_assets_count'] ?> Assets
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Register Employee / Manager</span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= url('employee-create') ?>">
                    <?= csrf_field() ?>

                    <!-- Manager Role Switch -->
                    <div class="p-2.5 mb-3 rounded border bg-light">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="createIsManager" name="is_manager" value="1">
                            <label class="form-check-label fw-semibold" for="createIsManager">
                                Configure as Reporting Manager
                            </label>
                        </div>
                        <div class="form-text mt-1 mb-0">Enable this if other employees will report to this person.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label d-flex justify-content-between align-items-center">
                            <span>Employee ID / Code</span>
                            <span class="badge text-bg-light border text-secondary fw-normal">Auto-Generated</span>
                        </label>
                        <input class="form-control font-monospace bg-light" id="empCodeInput" name="employee_code" placeholder="Select Branch & Department..." readonly>
                        <div class="form-text">Format: <code>NSG-[BRANCH]-[DEPT]-[SEQ]</code></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input class="form-control" name="name" placeholder="e.g. John Doe" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input class="form-control" type="email" name="email" placeholder="john.doe@company.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone Number</label>
                        <input class="form-control" name="phone" placeholder="e.g. +1 555-0199">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Job Title / Designation</label>
                        <input class="form-control" name="job_title" placeholder="e.g. Senior Recruiter / Team Lead">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Primary Office / Branch <span class="text-danger">*</span></label>
                        <select class="form-select" id="empBranchSelect" name="branch_id" required>
                            <option value="" data-code="">Select Branch...</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= $b['id'] ?>" data-code="<?= e(strtoupper($b['code'])) ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Department <span class="text-danger">*</span></label>
                        <select class="form-select" id="empDeptSelect" name="department_id" required>
                            <option value="" data-code="">Select Department...</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= $d['id'] ?>" data-code="<?= e($d['short_code']) ?>"><?= e($d['name']) ?> (<?= e($d['short_code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reporting Manager (Optional)</label>
                        <select class="form-select" name="manager_id">
                            <option value="">No Reporting Manager</option>
                            <?php foreach ($managers as $mgr): ?>
                                <option value="<?= (int)$mgr['id'] ?>">
                                    <?= e($mgr['name']) ?> (<?= e($mgr['job_title'] ?: $mgr['employee_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn btn-primary w-100">Save Employee Record</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold">
                    Employee Roster (<?= count($employees) ?>)
                    <?php if ($managerFilter > 0): ?>
                        <span class="badge text-bg-info ms-1">Filtered by Manager</span>
                    <?php endif; ?>
                </span>
                <form class="d-flex flex-wrap gap-2">
                    <input type="hidden" name="page" value="employees">
                    <select class="form-select form-select-sm" name="manager_id" onchange="this.form.submit()" style="width: auto; max-width: 190px;">
                        <option value="">All Managers</option>
                        <?php foreach ($managers as $mgr): ?>
                            <option value="<?= (int)$mgr['id'] ?>" <?= $managerFilter === (int)$mgr['id'] ? 'selected' : '' ?>>
                                Mgr: <?= e($mgr['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search name, ID, manager..." style="width: 180px;">
                    <button class="btn btn-sm btn-outline-secondary">Search</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name &amp; Role</th>
                            <th>Reporting Manager</th>
                            <th>Branch / Dept</th>
                            <th>Assigned Devices</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($employees)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-4">No employees found matching your filter.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($employees as $e): ?>
                            <tr>
                                <td class="text-nowrap"><span class="badge text-bg-light border font-monospace"><?= e($e['employee_code']) ?></span></td>
                                <td>
                                    <div>
                                        <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="fw-bold text-decoration-none"><?= e($e['name']) ?></a>
                                        <?php if (!empty($e['is_manager'])): ?>
                                            <span class="badge text-bg-dark ms-1">Manager</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-secondary"><?= e($e['job_title'] ?? 'Staff') ?> · <?= e($e['email'] ?? 'No email') ?></div>
                                </td>
                                <td>
                                    <?php if (!empty($e['manager_name'])): ?>
                                        <div class="small fw-semibold"><?= e($e['manager_name']) ?></div>
                                        <div class="small text-secondary font-monospace"><?= e($e['manager_code']) ?></div>
                                    <?php else: ?>
                                        <span class="small text-secondary">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge text-bg-light border font-monospace"><?= e($e['branch_code'] ?? '—') ?></span>
                                    <div class="small text-secondary"><?= e($e['department_name'] ?? 'Unassigned') ?></div>
                                </td>
                                <td class="text-nowrap">
                                    <?php if ($e['active_assets'] > 0): ?>
                                        <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="badge text-bg-primary text-decoration-none">
                                            <?= $e['active_assets'] ?> Assigned
                                        </a>
                                    <?php else: ?>
                                        <span class="badge text-bg-light border text-secondary">0 Assets</span>
                                    <?php endif; ?>
                                    <?php if ((int)($e['direct_reports'] ?? 0) > 0): ?>
                                        <div class="mt-1">
                                            <a href="<?= url('employees', ['manager_id' => $e['id']]) ?>" class="badge text-bg-info text-decoration-none">
                                                <?= (int)$e['direct_reports'] ?> Direct Reports
                                            </a>
                                        </div>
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
                                            data-is-manager="<?= (int)($e['is_manager'] ?? 0) ?>"
                                            data-manager-id="<?= (int)($e['manager_id'] ?? 0) ?>"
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

<!-- Bulk Employee Import Modal -->
<div class="modal fade" id="bulkImportEmployeesModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-spreadsheet text-success me-2"></i>Bulk Import Employees &amp; Managers</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('employees-import') ?>" enctype="multipart/form-data">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <p class="small text-secondary mb-3">
                        Upload a CSV file containing employees and managers. Leave <code>employee_code</code> blank to auto-generate <code>NSG-[BRANCH]-[DEPT]-[SEQ]</code> IDs, and set <code>is_manager</code> to <code>yes</code> for reporting managers.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Select CSV File <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" name="csv_file" accept=".csv,text/csv" required>
                    </div>
                    <div class="alert alert-light border small mb-0">
                        <strong>Columns:</strong> <code>employee_code</code>, <code>name</code>, <code>email</code>, <code>phone</code>, <code>job_title</code>, <code>branch_code</code>, <code>department_name</code>, <code>is_manager</code>, <code>manager_email_or_code</code>, <code>status</code>.
                        <div class="mt-1">
                            <a href="<?= url('employees-template') ?>" class="fw-semibold text-decoration-none"><i class="bi bi-download me-1"></i>Download Sample CSV Template</a>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-upload me-1"></i> Upload &amp; Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Employee Modal -->
<div class="modal fade" id="editEmployeeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Employee / Manager Profile</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('employee-update') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="editEmpId">
                    <input type="hidden" name="return_to" value="employees">

                    <div class="p-2 mb-3 rounded border bg-light">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="editEmpIsManager" name="is_manager" value="1">
                            <label class="form-check-label fw-semibold" for="editEmpIsManager">
                                Configure as Reporting Manager
                            </label>
                        </div>
                    </div>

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

                    <div class="row g-3 mb-3">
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

                    <div>
                        <label class="form-label">Reporting Manager</label>
                        <select class="form-select" name="manager_id" id="editEmpManager">
                            <option value="">No Reporting Manager</option>
                            <?php foreach ($managers as $mgr): ?>
                                <option value="<?= (int)$mgr['id'] ?>">
                                    <?= e($mgr['name']) ?> (<?= e($mgr['job_title'] ?: $mgr['employee_code']) ?>)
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
                document.getElementById('editEmpIsManager').checked = (this.dataset.isManager === '1');
                document.getElementById('editEmpManager').value = this.dataset.managerId && this.dataset.managerId !== '0' ? this.dataset.managerId : '';
                document.getElementById('editEmpStatus').value = this.dataset.status || 'active';
            });
        });
    })();
</script>