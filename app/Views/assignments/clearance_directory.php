<?php

/** @var array<int, array<string, mixed>> $allEmployees */
/** @var array<int, array<string, mixed>> $employees */
/** @var array<int, array<string, mixed>> $branches */
/** @var int $totalRows */
/** @var int $totalPages */
/** @var int $currentPage */
/** @var int $perPage */
/** @var string $perPageRaw */
/** @var int $offset */
/** @var array<string, string> $paginationParams */
/** @var array<string, mixed> $filters */

$allEmployees     = $allEmployees ?? [];
$employees        = $employees ?? [];
$branches         = $branches ?? [];
$totalRows        = (int)($totalRows ?? count($employees));
$totalPages       = (int)($totalPages ?? 1);
$currentPage      = (int)($currentPage ?? 1);
$perPage          = (int)($perPage ?? 10);
$perPageRaw       = (string)($perPageRaw ?? '10');
$offset           = (int)($offset ?? 0);
$paginationParams = $paginationParams ?? [];
$filters          = $filters ?? [];

$q               = (string)($filters['q'] ?? '');
$branchFilter    = (int)($filters['branch_id'] ?? 0);
$clearanceFilter = (string)($filters['clearance_status'] ?? '');
$hasFilters      = ($q !== '' || $branchFilter > 0 || $clearanceFilter !== '');
?>
<div class="card shadow-sm mb-3">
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

<!-- Search & Filter Bar -->
<div class="card shadow-sm mb-3">
    <div class="card-body py-2.5">
        <form method="get" id="clearanceFilterForm" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="clearance">
            <input type="hidden" name="per_page" id="clearanceHiddenPerPage" value="<?= e($perPageRaw) ?>">

            <div class="col-12 col-md-5">
                <label class="form-label small text-secondary mb-1">Search Employee</label>
                <input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Name, employee code, department...">
            </div>

            <div class="col-6 col-md-3">
                <label class="form-label small text-secondary mb-1">Branch</label>
                <select class="form-select form-select-sm" name="branch_id">
                    <option value="">All Branches</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $branchFilter === (int)$b['id'] ? 'selected' : '' ?>>
                            <?= e($b['code']) ?> — <?= e($b['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label class="form-label small text-secondary mb-1">Clearance Status</label>
                <select class="form-select form-select-sm" name="clearance_status">
                    <option value="">All Statuses</option>
                    <option value="pending" <?= $clearanceFilter === 'pending' ? 'selected' : '' ?>>Pending Return</option>
                    <option value="cleared" <?= $clearanceFilter === 'cleared' ? 'selected' : '' ?>>Cleared</option>
                </select>
            </div>

            <div class="col-12 col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <?php if ($hasFilters): ?>
                    <a href="<?= url('clearance') ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="fw-bold">
                Employee Clearance Status Overview
                <span class="badge text-bg-light border text-dark ms-1"><?= number_format($totalRows) ?></span>
            </span>

            <div class="d-inline-flex align-items-center gap-1 ms-2">
                <label for="clearancePerPageSelect" class="small text-secondary mb-0">Show:</label>
                <select id="clearancePerPageSelect" class="form-select form-select-sm" style="width: auto;" onchange="changeClearancePerPage(this.value)">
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
                    <th>Code</th>
                    <th>Employee</th>
                    <th>Branch</th>
                    <th>Custody</th>
                    <th>Clearance Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($employees)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-4">No employees match your filter criteria.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($employees as $empRow): ?>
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
                <nav aria-label="Clearance directory pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('clearance', array_merge($paginationParams, ['p' => 1]))) ?>" title="First Page">&laquo;</a>
                        </li>
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('clearance', array_merge($paginationParams, ['p' => max(1, $currentPage - 1)]))) ?>">Previous</a>
                        </li>
                        <?php
                        $startPage = max(1, $currentPage - 2);
                        $endPage   = min($totalPages, $currentPage + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e(url('clearance', array_merge($paginationParams, ['p' => $p]))) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('clearance', array_merge($paginationParams, ['p' => min($totalPages, $currentPage + 1)]))) ?>">Next</a>
                        </li>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('clearance', array_merge($paginationParams, ['p' => $totalPages]))) ?>" title="Last Page">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script>
    function changeClearancePerPage(val) {
        const hidden = document.getElementById('clearanceHiddenPerPage');
        if (hidden) hidden.value = val;
        document.getElementById('clearanceFilterForm').submit();
    }
</script>