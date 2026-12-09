<?php

/** @var string $activeTab */
/** @var array<int, array<string, mixed>> $departmentSummaries */
/** @var int $selectedDepartmentId */
/** @var string $baseCurrency */
$departmentSummaries  = $departmentSummaries ?? [];
$selectedDepartmentId = (int)($selectedDepartmentId ?? 0);
$baseCurrency         = $baseCurrency ?? 'USD';
?>
<div class="tab-pane fade <?= $activeTab === 'departments' ? 'show active' : '' ?>" id="pane-departments" role="tabpanel">
    <div class="card shadow-sm">
        <div class="card-header bg-white py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold small text-uppercase text-secondary">
                <i class="bi bi-building text-primary me-1"></i> Department Hardware &amp; Valuation Summary (<?= count($departmentSummaries) ?> Departments)
            </span>
            <input type="text" class="form-control form-control-sm" id="departmentTableSearch" style="width: 240px;"
                placeholder="Search department..." oninput="filterDepartmentSummaryTable(this.value)">
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="departmentSummaryTable">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Department</th>
                        <th class="text-center">Active Staff</th>
                        <th class="text-center">Assigned Hardware</th>
                        <th class="text-center">Onsite / WFH Split</th>
                        <th class="text-end">Initial Cost (<?= e($baseCurrency) ?>)</th>
                        <th class="text-end">Net Book Value (<?= e($baseCurrency) ?>)</th>
                        <th class="text-end pe-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($departmentSummaries)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-secondary py-4">No departments configured yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($departmentSummaries as $ds): ?>
                            <?php
                            $did       = (int)($ds['dept_id'] ?? 0);
                            $isActiveD = ($selectedDepartmentId > 0 && $selectedDepartmentId === $did);
                            ?>
                            <tr class="dept-summary-row <?= $isActiveD ? 'table-primary-subtle' : '' ?>"
                                data-search="<?= e(strtolower((string)($ds['dept_name'] ?? ''))) ?>">
                                <td class="ps-3 fw-bold text-dark"><?= e($ds['dept_name'] ?? 'Department') ?></td>
                                <td class="text-center">
                                    <span class="badge text-bg-light border text-dark"><?= (int)($ds['staff_count'] ?? 0) ?> Staff</span>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-primary"><?= (int)($ds['assets_count'] ?? 0) ?> Assets</span>
                                </td>
                                <td class="text-center small text-secondary">
                                    Onsite: <strong><?= (int)($ds['onsite_count'] ?? 0) ?></strong> · WFH: <strong><?= (int)($ds['wfh_count'] ?? 0) ?></strong>
                                </td>
                                <td class="text-end font-monospace small">
                                    <?= number_format((float)($ds['initial_cost'] ?? 0), 2) ?>
                                </td>
                                <td class="text-end font-monospace small fw-bold text-success">
                                    <?= number_format((float)($ds['book_value'] ?? 0), 2) ?>
                                </td>
                                <td class="text-end pe-3">
                                    <?php if ($did > 0): ?>
                                        <?php if ($isActiveD): ?>
                                            <a href="<?= url('reports') ?>" class="btn btn-sm btn-outline-secondary py-0 px-2">Clear Filter</a>
                                        <?php else: ?>
                                            <a href="<?= url('reports', ['department_id' => $did, 'tab' => 'register']) ?>" class="btn btn-sm btn-outline-primary py-0 px-2">
                                                Filter Dept Assets
                                            </a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary small">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    function filterDepartmentSummaryTable(query) {
        const q = (query || '').trim().toLowerCase();
        document.querySelectorAll('.dept-summary-row').forEach(row => {
            const hay = row.dataset.search || '';
            row.classList.toggle('d-none', q !== '' && !hay.includes(q));
        });
    }
</script>