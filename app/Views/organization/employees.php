<?php

/** @var array<int, array<string, mixed>> $employees */
/** @var int $totalRows */
/** @var int $totalPages */
/** @var int $currentPage */
/** @var int $perPage */
/** @var string $perPageRaw */
/** @var int $offset */
/** @var array<string, mixed> $paginationParams */
/** @var array<int, array<string, mixed>> $managers */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $departments */
/** @var array<string, mixed> $filters */
/** @var array<string, mixed> $kpis */
/** @var string $exportQuery */
/** @var array<string, int> $prefixMax */

$employees        = $employees ?? [];
$totalRows        = (int)($totalRows ?? count($employees));
$totalPages       = (int)($totalPages ?? 1);
$currentPage      = (int)($currentPage ?? 1);
$perPage          = (int)($perPage ?? 10);
$perPageRaw       = (string)($perPageRaw ?? '10');
$offset           = (int)($offset ?? 0);
$paginationParams = $paginationParams ?? [];
$managers         = $managers ?? [];
$branches         = $branches ?? [];
$departments      = $departments ?? [];
$filters          = $filters ?? [];
$kpis             = $kpis ?? [];
$exportQuery      = $exportQuery ?? '';
$prefixMax        = $prefixMax ?? [];
$orgPrefix        = strtoupper(trim((string)setting('org_prefix', 'NSG'))) ?: 'NSG';

$q              = (string)($filters['q'] ?? '');
$roleFilter     = (string)($filters['role'] ?? '');
$branchId       = (int)($filters['branch_id'] ?? 0);
$workModeFilter = (string)($filters['work_mode'] ?? '');
$deptId         = (int)($filters['department_id'] ?? 0);
$managerId      = (int)($filters['manager_id'] ?? 0);
$status         = (string)($filters['status'] ?? '');
$custodyFilter  = (string)($filters['custody'] ?? '');

$hasActiveFilters = ($q !== '' || $roleFilter !== '' || $branchId > 0 || $workModeFilter !== '' || $deptId > 0 || $managerId > 0 || $status !== '' || $custodyFilter !== '');
$exportSuffix     = $exportQuery !== '' ? ('&' . $exportQuery) : '';
?>

<!-- Top KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Total Directory</div>
                <div class="fs-4 fw-bold"><?= (int)($kpis['total_count'] ?? 0) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Reporting Managers</div>
                <div class="fs-4 fw-bold text-dark"><?= (int)($kpis['manager_count'] ?? 0) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Active Personnel</div>
                <div class="fs-4 fw-bold text-success"><?= (int)($kpis['active_count'] ?? 0) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm h-100">
            <div class="card-body py-3">
                <div class="text-secondary small">Assigned Assets</div>
                <div class="fs-4 fw-bold text-primary"><?= (int)($kpis['total_assigned_assets'] ?? 0) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Primary Action Bar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="btn-group btn-group-sm" role="group">
        <a href="<?= url('employees') ?>" class="btn <?= $roleFilter === '' && !$hasActiveFilters ? 'btn-primary' : 'btn-outline-secondary' ?>">
            All Directory
        </a>
        <a href="<?= url('employees', ['role' => 'managers']) ?>" class="btn <?= $roleFilter === 'managers' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i class="bi bi-person-badge me-1"></i> Managers (<?= count($managers) ?>)
        </a>
        <a href="<?= url('employees', ['role' => 'staff']) ?>" class="btn <?= $roleFilter === 'staff' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            Individual Staff
        </a>
        <?php if (!empty($managers)): ?>
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#managerMatrixDrawer" aria-expanded="false">
                <i class="bi bi-diagram-3 me-1"></i> Team Matrix
            </button>
        <?php endif; ?>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="btn-group btn-group-sm">
            <a href="<?= url('employees-export-csv') . $exportSuffix ?>" class="btn btn-outline-secondary" title="Export filtered roster to CSV">
                <i class="bi bi-filetype-csv me-1"></i> Export CSV
            </a>
            <a href="<?= url('employees-export-pdf') . $exportSuffix ?>" class="btn btn-outline-secondary" title="Export filtered roster to PDF">
                <i class="bi bi-file-earmark-pdf me-1"></i> Export PDF
            </a>
        </div>

        <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#bulkImportEmployeesModal">
            <i class="bi bi-upload me-1"></i> Bulk Import
        </button>

        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="offcanvas" data-bs-target="#registerEmployeeDrawer">
            <i class="bi bi-person-plus-fill me-1"></i> Register Employee
        </button>
    </div>
</div>

<!-- Collapsible Manager Team Matrix -->
<?php if (!empty($managers)): ?>
    <div class="collapse mb-3" id="managerMatrixDrawer">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold small text-uppercase text-secondary">
                    <i class="bi bi-diagram-3 text-primary me-1"></i> Reporting Managers &amp; Team Overview (<?= count($managers) ?>)
                </span>
                <button type="button" class="btn-close btn-sm" data-bs-toggle="collapse" data-bs-target="#managerMatrixDrawer"></button>
            </div>
            <div class="table-responsive" style="max-height: 300px;">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th class="ps-3">Manager</th>
                            <th>Designation</th>
                            <th>Branch / Dept</th>
                            <th class="text-center">Direct Reports</th>
                            <th class="text-center">Team Assets</th>
                            <th class="text-end pe-3">Quick Filter</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($managers as $mgr): ?>
                            <tr>
                                <td class="ps-3">
                                    <a href="<?= url('employee', ['id' => $mgr['id']]) ?>" class="fw-bold text-decoration-none"><?= e($mgr['name']) ?></a>
                                    <span class="badge text-bg-light border font-monospace ms-1"><?= e($mgr['employee_code']) ?></span>
                                </td>
                                <td class="small text-secondary"><?= e($mgr['job_title'] ?: 'Manager') ?></td>
                                <td class="small"><?= e($mgr['branch_code'] ?: '—') ?> · <?= e($mgr['department_name'] ?: '—') ?></td>
                                <td class="text-center"><span class="badge text-bg-info"><?= (int)$mgr['direct_reports_count'] ?> Staff</span></td>
                                <td class="text-center"><span class="badge text-bg-primary"><?= (int)$mgr['team_assets_count'] ?> Assets</span></td>
                                <td class="text-end pe-3 text-nowrap">
                                    <a href="<?= url('employees', ['manager_id' => $mgr['id']]) ?>" class="btn btn-sm btn-outline-primary py-0 px-2">View Team</a>
                                    <a href="<?= url('reports', ['manager_id' => $mgr['id']]) ?>" class="btn btn-sm btn-outline-dark py-0 px-2">Asset Report</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Advanced Search & Filter Bar -->
<div class="card shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="get" id="employeeFilterForm" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="employees">
            <input type="hidden" name="per_page" id="empHiddenPerPage" value="<?= e($perPageRaw) ?>">
            <?php if ($roleFilter !== ''): ?>
                <input type="hidden" name="role" value="<?= e($roleFilter) ?>">
            <?php endif; ?>

            <div class="col-12 col-md-4 col-xl-2">
                <label class="form-label small text-secondary mb-1">Search Directory</label>
                <input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Name, ID, email, phone...">
            </div>

            <div class="col-6 col-md-4 col-xl-1">
                <label class="form-label small text-secondary mb-1">Branch</label>
                <select class="form-select form-select-sm" name="branch_id">
                    <option value="">All</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $branchId === (int)$b['id'] ? 'selected' : '' ?>>
                            <?= e($b['code']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-secondary mb-1">Work Mode</label>
                <select class="form-select form-select-sm" name="work_mode">
                    <option value="">All Modes</option>
                    <option value="onsite" <?= $workModeFilter === 'onsite' ? 'selected' : '' ?>>Onsite / Office</option>
                    <option value="wfh" <?= $workModeFilter === 'wfh' ? 'selected' : '' ?>>Work From Home (WFH)</option>
                    <option value="hybrid" <?= $workModeFilter === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-secondary mb-1">Department</label>
                <select class="form-select form-select-sm" name="department_id">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= $deptId === (int)$d['id'] ? 'selected' : '' ?>>
                            <?= e($d['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-secondary mb-1">Reporting Manager</label>
                <select class="form-select form-select-sm" name="manager_id">
                    <option value="">All Managers</option>
                    <?php foreach ($managers as $mgr): ?>
                        <option value="<?= (int)$mgr['id'] ?>" <?= $managerId === (int)$mgr['id'] ? 'selected' : '' ?>>
                            <?= e($mgr['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-1">
                <label class="form-label small text-secondary mb-1">Custody</label>
                <select class="form-select form-select-sm" name="custody">
                    <option value="">All</option>
                    <option value="with_assets" <?= $custodyFilter === 'with_assets' ? 'selected' : '' ?>>&gt;0 Assets</option>
                    <option value="no_assets" <?= $custodyFilter === 'no_assets' ? 'selected' : '' ?>>0 Assets</option>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-1">
                <label class="form-label small text-secondary mb-1">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="">All</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    <option value="terminated" <?= $status === 'terminated' ? 'selected' : '' ?>>Terminated</option>
                </select>
            </div>

            <div class="col-12 col-md-4 col-xl-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <?php if ($hasActiveFilters): ?>
                    <a href="<?= url('employees') ?>" class="btn btn-sm btn-outline-secondary" title="Clear all filters">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Paginated Employee Roster Table -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="fw-bold">
                Employee Roster
                <span class="badge text-bg-light border text-dark ms-1"><?= number_format($totalRows) ?></span>
            </span>

            <div class="d-inline-flex align-items-center gap-1 ms-2">
                <label for="empPerPageSelect" class="small text-secondary mb-0">Show:</label>
                <select id="empPerPageSelect" class="form-select form-select-sm" style="width: auto;" onchange="changeEmpPerPage(this.value)">
                    <?php foreach (['10' => '10 rows', '25' => '25 rows', '50' => '50 rows', '100' => '100 rows', 'all' => 'All (' . $totalRows . ')'] as $optVal => $optLabel): ?>
                        <option value="<?= e($optVal) ?>" <?= $perPageRaw === $optVal ? 'selected' : '' ?>><?= e($optLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <span class="small text-secondary">
            <?php if ($totalRows > 0): ?>
                Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalRows) ?></strong> of <strong><?= number_format($totalRows) ?></strong> employee(s)
            <?php else: ?>
                0 matching records
            <?php endif; ?>
        </span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Employee ID</th>
                    <th>Name &amp; Contact</th>
                    <th>Designation &amp; Dept</th>
                    <th>Branch &amp; Mode</th>
                    <th>Reporting Manager</th>
                    <th>Custody &amp; Team</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($employees)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-5">
                            <i class="bi bi-people fs-3 d-block mb-2"></i>
                            No employees found matching your filter criteria.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($employees as $e): ?>
                    <?php
                    $wm = strtolower(trim((string)($e['work_mode'] ?? 'onsite')));
                    $wmBadge = match ($wm) {
                        'wfh'    => '<span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size: 0.68rem;">WFH</span>',
                        'hybrid' => '<span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.68rem;">Hybrid</span>',
                        default  => '<span class="badge text-bg-light text-secondary border" style="font-size: 0.68rem;">Onsite</span>',
                    };
                    ?>
                    <tr>
                        <td class="text-nowrap">
                            <span class="badge text-bg-light border font-monospace"><?= e($e['employee_code']) ?></span>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-1 flex-wrap">
                                <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="fw-bold text-decoration-none"><?= e($e['name']) ?></a>
                                <?php if (!empty($e['is_manager'])): ?>
                                    <span class="badge text-bg-dark" style="font-size: 0.68rem;">Manager</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-secondary">
                                <?= e($e['email'] ?? 'No email') ?>
                                <?php if (!empty($e['phone'])): ?>
                                    · <?= e($e['phone']) ?>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <div class="fw-medium"><?= e($e['job_title'] ?? 'Staff') ?></div>
                            <div class="small text-secondary"><?= e($e['department_name'] ?? 'Unassigned') ?></div>
                        </td>
                        <td class="text-nowrap">
                            <div class="d-flex flex-column align-items-start gap-1">
                                <span class="badge text-bg-light border font-monospace"><?= e($e['branch_code'] ?? '—') ?></span>
                                <?= $wmBadge ?>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($e['manager_name'])): ?>
                                <a href="<?= url('employees', ['manager_id' => $e['manager_id']]) ?>" class="small fw-semibold text-decoration-none">
                                    <?= e($e['manager_name']) ?>
                                </a>
                                <div class="small text-secondary font-monospace"><?= e($e['manager_code']) ?></div>
                            <?php else: ?>
                                <span class="small text-secondary">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <div class="d-flex flex-wrap gap-1">
                                <?php if ((int)$e['active_assets'] > 0): ?>
                                    <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="badge text-bg-primary text-decoration-none">
                                        <?= (int)$e['active_assets'] ?> Assets
                                    </a>
                                <?php else: ?>
                                    <span class="badge text-bg-light border text-secondary">0 Assets</span>
                                <?php endif; ?>

                                <?php if ((int)($e['direct_reports'] ?? 0) > 0): ?>
                                    <a href="<?= url('employees', ['manager_id' => $e['id']]) ?>" class="badge text-bg-info text-decoration-none">
                                        <?= (int)$e['direct_reports'] ?> Staff
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="text-nowrap">
                            <?php $stMap = ['active' => 'success', 'inactive' => 'secondary', 'terminated' => 'danger']; ?>
                            <span class="badge text-bg-<?= $stMap[$e['status']] ?? 'secondary' ?>"><?= ucfirst($e['status']) ?></span>
                        </td>
                        <td class="text-nowrap text-end">
                            <div class="d-inline-flex gap-1">
                                <?php if ($e['status'] === 'active'): ?>
                                    <a class="btn btn-sm btn-outline-success" href="<?= url('assignments', ['employee_id' => $e['id']]) ?>" title="Assign devices to this employee">
                                        + Assign
                                    </a>
                                <?php endif; ?>
                                <?php if ((int)$e['active_assets'] > 0): ?>
                                    <a class="btn btn-sm btn-outline-secondary" href="<?= url('allocation-forms', ['employee_id' => $e['id']]) ?>" title="Generate or view IT Handover Form">
                                        Form
                                    </a>
                                <?php endif; ?>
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
                                    data-work-mode="<?= e($wm) ?>"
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

    <!-- Pagination Footer -->
    <?php if ($totalRows > 0): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2.5">
            <div class="small text-secondary">
                Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalRows) ?></strong> of <strong><?= number_format($totalRows) ?></strong> employees
                <?php if ($totalPages > 1): ?>
                    (Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>)
                <?php endif; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav aria-label="Employee directory pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('employees', array_merge($paginationParams, ['p' => 1]))) ?>" title="First Page">&laquo;</a>
                        </li>
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('employees', array_merge($paginationParams, ['p' => max(1, $currentPage - 1)]))) ?>">Previous</a>
                        </li>
                        <?php
                        $startPage = max(1, $currentPage - 2);
                        $endPage   = min($totalPages, $currentPage + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e(url('employees', array_merge($paginationParams, ['p' => $p]))) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('employees', array_merge($paginationParams, ['p' => min($totalPages, $currentPage + 1)]))) ?>">Next</a>
                        </li>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('employees', array_merge($paginationParams, ['p' => $totalPages]))) ?>" title="Last Page">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Slide-Over Drawer: Register New Employee / Manager -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="registerEmployeeDrawer" style="width: 440px; max-width: 100vw;">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-bold"><i class="bi bi-person-plus text-primary me-2"></i>Register Employee / Manager</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
        <form method="post" action="<?= url('employee-create') ?>">
            <?= csrf_field() ?>

            <div class="p-3 mb-3 rounded border bg-light">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" id="createIsManager" name="is_manager" value="1">
                    <label class="form-check-label fw-semibold" for="createIsManager">
                        Configure as Reporting Manager
                    </label>
                </div>
                <div class="form-text mt-1 mb-0">Enable this if other staff members will report to this person.</div>
            </div>

            <div class="mb-3">
                <label class="form-label d-flex justify-content-between align-items-center">
                    <span>Employee ID / Code</span>
                    <span class="badge text-bg-light border text-secondary fw-normal">Auto-Generated</span>
                </label>
                <input class="form-control font-monospace bg-light" id="empCodeInput" name="employee_code" placeholder="Select Branch & Department..." readonly>
                <div class="form-text">Format: <code><?= e($orgPrefix) ?>-[BRANCH]-[DEPT]-[SEQ]</code></div>
            </div>

            <div class="mb-3">
                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                <input class="form-control" name="name" placeholder="e.g. John Doe" required>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label">Email Address</label>
                    <input class="form-control" type="email" name="email" placeholder="john.doe@company.com">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label">Phone Number</label>
                    <input class="form-control" name="phone" placeholder="e.g. +1 555-0199">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Job Title / Designation</label>
                <input class="form-control" name="job_title" placeholder="e.g. Senior Recruiter / Team Lead">
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label">Primary Branch <span class="text-danger">*</span></label>
                    <select class="form-select" id="empBranchSelect" name="branch_id" required>
                        <option value="" data-code="">Select Branch...</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?= $b['id'] ?>" data-code="<?= e(strtoupper($b['code'])) ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label">Department <span class="text-danger">*</span></label>
                    <select class="form-select" id="empDeptSelect" name="department_id" required>
                        <option value="" data-code="">Select Dept...</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= $d['id'] ?>" data-code="<?= e(strtoupper($d['short_code'])) ?>"><?= e($d['name']) ?> (<?= e($d['short_code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Work Mode <span class="text-danger">*</span></label>
                <select class="form-select" name="work_mode" required>
                    <option value="onsite" selected>Onsite / Office</option>
                    <option value="wfh">Work From Home (WFH)</option>
                    <option value="hybrid">Hybrid</option>
                </select>
            </div>

            <div class="mb-4">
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

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary">Save Employee Record</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">Cancel</button>
            </div>
        </form>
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
                        Upload a CSV file containing employees and managers. Leave <code>employee_code</code> blank to auto-generate <code><?= e($orgPrefix) ?>-[BRANCH]-[DEPT]-[SEQ]</code> IDs, and set <code>work_mode</code> to <code>onsite</code>, <code>wfh</code>, or <code>hybrid</code>.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Select CSV File <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" name="csv_file" accept=".csv,text/csv" required>
                    </div>
                    <div class="alert alert-light border small mb-0">
                        <strong>Columns:</strong> <code>employee_code</code>, <code>name</code>, <code>email</code>, <code>phone</code>, <code>job_title</code>, <code>branch_code</code>, <code>work_mode</code>, <code>department_name</code>, <code>is_manager</code>, <code>manager_email_or_code</code>, <code>status</code>.
                        <div class="mt-2">
                            <a href="<?= url('employees-template') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1"></i>Download Sample CSV Template</a>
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
                        <div class="col-12 col-sm-7">
                            <label class="form-label">Employee ID / Code</label>
                            <div class="input-group">
                                <input class="form-control font-monospace text-uppercase" name="employee_code" id="editEmpCode" required>
                                <button type="button" class="btn btn-outline-secondary" id="editEmpAutoCodeBtn" title="Generate next ID from selected Branch & Department">
                                    <i class="bi bi-magic"></i> Auto-ID
                                </button>
                            </div>
                        </div>
                        <div class="col-12 col-sm-5">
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
                                <option value="" data-code="">Select Branch...</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>" data-code="<?= e(strtoupper($b['code'])) ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Work Mode</label>
                            <select class="form-select" name="work_mode" id="editEmpWorkMode">
                                <option value="onsite">Onsite / Office</option>
                                <option value="wfh">Work From Home (WFH)</option>
                                <option value="hybrid">Hybrid</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label">Department</label>
                            <select class="form-select" name="department_id" id="editEmpDept">
                                <option value="" data-code="">Select Department...</option>
                                <?php foreach ($departments as $d): ?>
                                    <option value="<?= $d['id'] ?>" data-code="<?= e(strtoupper($d['short_code'])) ?>"><?= e($d['name']) ?> (<?= e($d['short_code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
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
    function changeEmpPerPage(val) {
        const hidden = document.getElementById('empHiddenPerPage');
        if (hidden) hidden.value = val;
        document.getElementById('employeeFilterForm').submit();
    }

    (function() {
        const branchSelect = document.getElementById('empBranchSelect');
        const deptSelect = document.getElementById('empDeptSelect');
        const codeInput = document.getElementById('empCodeInput');
        const prefixMax = <?= json_encode($prefixMax, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
        const orgPrefix = <?= json_encode($orgPrefix, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

        function computeNextCode(bSel, dSel) {
            const bOpt = bSel ? bSel.options[bSel.selectedIndex] : null;
            const dOpt = dSel ? dSel.options[dSel.selectedIndex] : null;
            const bCode = bOpt ? (bOpt.dataset.code || '') : '';
            const dCode = dOpt ? (dOpt.dataset.code || '') : '';

            if (!bCode || !dCode) {
                return '';
            }

            const prefix = orgPrefix + '-' + bCode + '-' + dCode + '-';
            const nextNum = (prefixMax[prefix] || 0) + 1;
            return prefix + String(nextNum).padStart(3, '0');
        }

        function updateEmployeeCodePreview() {
            codeInput.value = computeNextCode(branchSelect, deptSelect);
        }

        if (branchSelect) branchSelect.addEventListener('change', updateEmployeeCodePreview);
        if (deptSelect) deptSelect.addEventListener('change', updateEmployeeCodePreview);

        const editBranch = document.getElementById('editEmpBranch');
        const editDept = document.getElementById('editEmpDept');
        const editCode = document.getElementById('editEmpCode');
        const editAutoBtn = document.getElementById('editEmpAutoCodeBtn');

        if (editAutoBtn) {
            editAutoBtn.addEventListener('click', function() {
                const nextCode = computeNextCode(editBranch, editDept);
                if (nextCode) {
                    editCode.value = nextCode;
                } else {
                    alert('Please select both Primary Office / Branch and Department first.');
                }
            });
        }

        document.querySelectorAll('.edit-emp-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('editEmpId').value = this.dataset.id || '';
                document.getElementById('editEmpCode').value = this.dataset.code || '';
                document.getElementById('editEmpName').value = this.dataset.name || '';
                document.getElementById('editEmpEmail').value = this.dataset.email || '';
                document.getElementById('editEmpPhone').value = this.dataset.phone || '';
                document.getElementById('editEmpJob').value = this.dataset.job || '';
                document.getElementById('editEmpBranch').value = this.dataset.branch && this.dataset.branch !== '0' ? this.dataset.branch : '';
                document.getElementById('editEmpWorkMode').value = this.dataset.workMode || 'onsite';
                document.getElementById('editEmpDept').value = this.dataset.dept && this.dataset.dept !== '0' ? this.dataset.dept : '';
                document.getElementById('editEmpIsManager').checked = (this.dataset.isManager === '1');
                document.getElementById('editEmpManager').value = this.dataset.managerId && this.dataset.managerId !== '0' ? this.dataset.managerId : '';
                document.getElementById('editEmpStatus').value = this.dataset.status || 'active';
            });
        });
    })();
</script>