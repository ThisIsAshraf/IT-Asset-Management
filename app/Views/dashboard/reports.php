<?php

use App\Services\Exports;

/** @var array<int, array<string, mixed>> $rows */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $categories */
/** @var array<int, array<string, mixed>> $managers */
/** @var float $totalCost */
/** @var int $availCount */
/** @var int $assignCount */
/** @var string $filterQuery */
/** @var string $reportType */
/** @var array<string, string> $reportTypes */
/** @var array<string, array<string, mixed>> $allColumns */
/** @var array<int, string> $selectedCols */
/** @var bool $needsDep */
/** @var string $labelSheetBaseUrl */
$rows              = $rows ?? [];
$branches          = $branches ?? [];
$categories        = $categories ?? [];
$managers          = $managers ?? [];
$totalCost         = $totalCost ?? 0.0;
$availCount        = $availCount ?? 0;
$assignCount       = $assignCount ?? 0;
$filterQuery       = $filterQuery ?? '';
$reportType        = $reportType ?? 'register';
$reportTypes       = $reportTypes ?? [];
$allColumns        = $allColumns ?? [];
$selectedCols      = $selectedCols ?? [];
$needsDep          = $needsDep ?? false;
$labelSheetBaseUrl = $labelSheetBaseUrl ?? url('label-sheet');
$selectedManagerId = (int)($_GET['manager_id'] ?? 0);
?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" id="reportFilterForm">
            <input type="hidden" name="page" value="reports">

            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-3 col-xl-2">
                    <label class="form-label small">Report Type</label>
                    <select class="form-select form-select-sm fw-semibold" name="report_type" onchange="handleReportTypeChange(this.value)">
                        <?php foreach ($reportTypes as $rtKey => $rtLabel): ?>
                            <option value="<?= e($rtKey) ?>" <?= $reportType === $rtKey ? 'selected' : '' ?>>
                                <?= e($rtLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3 col-xl-2">
                    <label class="form-label small">Search Keyword</label>
                    <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Tag, name, staff, mgr...">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small">Branch</label>
                    <select class="form-select form-select-sm" name="branch_id">
                        <option value="">All Branches</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?= $b['id'] ?>" <?= (($_GET['branch_id'] ?? '') == $b['id']) ? 'selected' : '' ?>>
                                <?= e($b['code']) ?> — <?= e($b['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small">Category</label>
                    <select class="form-select form-select-sm" name="category_id">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= (($_GET['category_id'] ?? '') == $c['id']) ? 'selected' : '' ?>>
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3 col-xl-2">
                    <label class="form-label small">Reporting Manager</label>
                    <select class="form-select form-select-sm" name="manager_id">
                        <option value="">All Managers</option>
                        <?php foreach ($managers as $m): ?>
                            <option value="<?= (int)$m['id'] ?>" <?= $selectedManagerId === (int)$m['id'] ? 'selected' : '' ?>>
                                <?= e($m['name']) ?> (<?= (int)$m['team_assets_count'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3 col-xl-2 d-flex gap-2">
                    <button class="btn btn-sm btn-primary w-100">Generate</button>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= url('reports') ?>">Reset</a>
                </div>
            </div>

            <!-- Column Picker Toggle & Collapsible Drawer -->
            <div class="mt-3 pt-2 border-top">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#reportColumnPicker" aria-expanded="false">
                        <i class="bi bi-layout-three-columns me-1"></i> Select Report Columns (<?= count($selectedCols) ?> of <?= count($allColumns) ?> active)
                    </button>
                    <span class="small text-secondary">Selected columns apply automatically to on-screen table, CSV, and PDF exports.</span>
                </div>

                <div class="collapse mt-2" id="reportColumnPicker">
                    <div class="p-3 bg-light border rounded">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <span class="small fw-bold text-dark">Check Columns to Include:</span>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="applyColPreset('all')">Select All</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="applyColPreset('default')">Default Columns</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="applyColPreset('valuation')">Valuation Columns</button>
                                <button type="submit" class="btn btn-sm btn-primary py-0 px-2 ms-1">Apply Columns</button>
                            </div>
                        </div>
                        <div class="row g-2">
                            <?php foreach ($allColumns as $cKey => $cMeta): ?>
                                <?php $isChecked = in_array($cKey, $selectedCols, true); ?>
                                <div class="col-6 col-sm-4 col-md-3">
                                    <label class="d-flex align-items-center gap-2 small bg-white border rounded px-2 py-1 mb-0" style="cursor: pointer;">
                                        <input type="checkbox"
                                            class="form-check-input mt-0 report-col-cb"
                                            name="cols[]"
                                            value="<?= e($cKey) ?>"
                                            data-default="<?= !empty($cMeta['default']) ? '1' : '0' ?>"
                                            data-valuation="<?= !empty($cMeta['valuation']) ? '1' : '0' ?>"
                                            <?= $isChecked ? 'checked' : '' ?>>
                                        <span class="text-truncate"><?= e($cMeta['label']) ?></span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Manager Summary Breakdown Card -->
<?php if (!empty($managers)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold small text-uppercase text-secondary">
                <i class="bi bi-diagram-3 text-primary me-1"></i> Manager Team &amp; Asset Summary (<?= count($managers) ?> Managers)
            </span>
            <button class="btn btn-sm btn-outline-secondary py-0 px-2" type="button" data-bs-toggle="collapse" data-bs-target="#managerSummaryCollapse" aria-expanded="true">
                Toggle Breakdown
            </button>
        </div>
        <div class="collapse show" id="managerSummaryCollapse">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Reporting Manager</th>
                            <th>Designation</th>
                            <th class="text-center">Direct Reports</th>
                            <th class="text-center">Team Assigned Assets</th>
                            <th class="text-end pe-3">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($managers as $m): ?>
                            <?php $isActiveMgr = ($selectedManagerId === (int)$m['id']); ?>
                            <tr class="<?= $isActiveMgr ? 'table-primary-subtle' : '' ?>">
                                <td class="ps-3">
                                    <a href="<?= url('employee', ['id' => $m['id']]) ?>" class="fw-bold text-decoration-none"><?= e($m['name']) ?></a>
                                    <span class="badge text-bg-light border font-monospace ms-1"><?= e($m['employee_code']) ?></span>
                                </td>
                                <td class="small text-secondary"><?= e($m['job_title'] ?: 'Manager') ?></td>
                                <td class="text-center">
                                    <a href="<?= url('employees', ['manager_id' => $m['id']]) ?>" class="badge text-bg-info text-decoration-none">
                                        <?= (int)$m['direct_reports_count'] ?> Employees
                                    </a>
                                </td>
                                <td class="text-center">
                                    <span class="badge text-bg-primary"><?= (int)$m['team_assets_count'] ?> Assets</span>
                                </td>
                                <td class="text-end pe-3">
                                    <?php if ($isActiveMgr): ?>
                                        <a href="<?= url('reports') ?>" class="btn btn-sm btn-outline-secondary py-0 px-2">Clear Filter</a>
                                    <?php else: ?>
                                        <a href="<?= url('reports', ['manager_id' => $m['id']]) ?>" class="btn btn-sm btn-outline-primary py-0 px-2">Filter Team Assets</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm">
            <div class="card-body">
                <div class="text-secondary small">Matching Assets</div>
                <div class="fs-4 fw-bold"><?= count($rows) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm">
            <div class="card-body">
                <div class="text-secondary small">Available in Stock</div>
                <div class="fs-4 fw-bold text-success"><?= $availCount ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm">
            <div class="card-body">
                <div class="text-secondary small">Assigned to Staff</div>
                <div class="fs-4 fw-bold text-primary"><?= $assignCount ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm">
            <div class="card-body">
                <div class="text-secondary small">Total Inventory Cost</div>
                <div class="fs-4 fw-bold">$<?= number_format($totalCost, 2) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <span class="fw-bold"><?= e($reportTypes[$reportType] ?? 'Report') ?></span>
        <span class="text-secondary small ms-1">(<?= count($rows) ?> records)</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-sm btn-dark" id="printSelectedLabelsBtn" disabled onclick="openSelectedLabels()">
            <i class="bi bi-qr-code me-1"></i> Print Selected Labels (<span id="selectedLabelCount">0</span>)
        </button>
        <a class="btn btn-sm btn-outline-dark" href="<?= url('label-sheet') . '&' . $filterQuery ?>" target="_blank">
            Print All Labels
        </a>
        <a class="btn btn-sm btn-outline-primary" href="<?= url('export-csv') . '&' . $filterQuery ?>">
            <i class="bi bi-filetype-csv me-1"></i> Download CSV
        </a>
        <a class="btn btn-sm btn-primary" href="<?= url('export-pdf') . '&' . $filterQuery ?>">
            <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF Report
        </a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 36px;">
                        <input class="form-check-input" type="checkbox" id="selectAllReportAssets" title="Select all rows for label printing">
                    </th>
                    <?php foreach ($selectedCols as $colKey): ?>
                        <th><?= e($allColumns[$colKey]['label']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= count($selectedCols) + 1 ?>" class="text-center text-secondary py-4">No assets match your selected report type or filter criteria.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $dep = null;
                    if ($needsDep) {
                        $cost      = (float)($r['unit_cost'] ?? 0);
                        $startDate = $r['purchase_date'] ?: $r['created_at'];
                        $dep       = \App\Services\DepreciationService::calculate($cost, $startDate, (int)$r['category_code']);
                    }
                    ?>
                    <tr>
                        <td>
                            <input class="form-check-input report-asset-cb" type="checkbox" value="<?= (int)$r['id'] ?>">
                        </td>
                        <?php foreach ($selectedCols as $colKey): ?>
                            <?php if ($colKey === 'asset_tag'): ?>
                                <td class="text-nowrap">
                                    <a href="<?= url('asset', ['id' => $r['id']]) ?>" class="font-monospace fw-bold text-decoration-none"><?= e($r['asset_tag']) ?></a>
                                </td>
                            <?php elseif ($colKey === 'branch_code'): ?>
                                <td><span class="badge text-bg-light border font-monospace"><?= e($r['branch_code']) ?></span></td>
                            <?php elseif ($colKey === 'serial_number'): ?>
                                <td class="font-monospace small"><?= e($r['serial_number'] ?? '—') ?></td>
                            <?php elseif ($colKey === 'assigned_to'): ?>
                                <td>
                                    <?php if (!empty($r['assigned_to'])): ?>
                                        <span class="fw-semibold"><?= e($r['assigned_to']) ?></span>
                                    <?php else: ?>
                                        <span class="text-secondary">In Stock</span>
                                    <?php endif; ?>
                                </td>
                            <?php elseif ($colKey === 'manager_name'): ?>
                                <td>
                                    <?php if (!empty($r['manager_name'])): ?>
                                        <span class="fw-semibold"><?= e($r['manager_name']) ?></span>
                                        <?php if (!empty($r['manager_code'])): ?>
                                            <div class="small text-secondary font-monospace"><?= e($r['manager_code']) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php elseif ($colKey === 'status'): ?>
                                <td><?= status_badge($r['status']) ?></td>
                            <?php elseif ($colKey === 'book_value'): ?>
                                <td class="text-nowrap fw-bold text-success"><?= e(Exports::formatCellPlain($r, $colKey, $dep)) ?></td>
                            <?php elseif ($colKey === 'accum_deprec'): ?>
                                <td class="text-nowrap text-danger"><?= e(Exports::formatCellPlain($r, $colKey, $dep)) ?></td>
                            <?php else: ?>
                                <td class="<?= in_array($colKey, ['unit_cost', 'assigned_at', 'created_at'], true) ? 'text-nowrap' : '' ?>">
                                    <?= e(Exports::formatCellPlain($r, $colKey, $dep)) ?>
                                </td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    function applyColPreset(preset) {
        document.querySelectorAll('.report-col-cb').forEach(cb => {
            if (preset === 'all') {
                cb.checked = true;
            } else if (preset === 'valuation') {
                cb.checked = (cb.dataset.valuation === '1');
            } else {
                cb.checked = (cb.dataset.default === '1');
            }
        });
    }

    function handleReportTypeChange(type) {
        if (type === 'valuation') {
            applyColPreset('valuation');
        }
        document.getElementById('reportFilterForm').submit();
    }

    (function() {
        const selectAll = document.getElementById('selectAllReportAssets');
        const checkboxes = document.querySelectorAll('.report-asset-cb');
        const btn = document.getElementById('printSelectedLabelsBtn');
        const countSpan = document.getElementById('selectedLabelCount');

        function syncSelectionCount() {
            const checked = document.querySelectorAll('.report-asset-cb:checked');
            countSpan.textContent = checked.length;
            btn.disabled = (checked.length === 0);
            if (selectAll) {
                selectAll.checked = (checkboxes.length > 0 && checked.length === checkboxes.length);
            }
        }

        if (selectAll) {
            selectAll.addEventListener('change', function() {
                checkboxes.forEach(cb => {
                    cb.checked = selectAll.checked;
                });
                syncSelectionCount();
            });
        }

        checkboxes.forEach(cb => cb.addEventListener('change', syncSelectionCount));

        window.openSelectedLabels = function() {
            const ids = [];
            document.querySelectorAll('.report-asset-cb:checked').forEach(cb => ids.push(cb.value));
            if (ids.length === 0) return;
            window.open('<?= e($labelSheetBaseUrl) ?>&asset_ids=' + encodeURIComponent(ids.join(',')), '_blank');
        };
    })();
</script>