<?php

use App\Services\Exports;

/** @var array<int, array<string, mixed>> $rows */
/** @var array<int, array<string, mixed>> $allModalAssets */
/** @var int $totalRows */
/** @var int $totalPages */
/** @var int $currentPage */
/** @var int $perPage */
/** @var string $perPageRaw */
/** @var int $offset */
/** @var array<string, string> $paginationParams */
/** @var string $activeTab */
/** @var array<string, mixed> $mgmtReport */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $categories */
/** @var array<int, array<string, mixed>> $departments */
/** @var array<int, array<string, mixed>> $departmentSummaries */
/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, string> $manufacturers */
/** @var array<int, array<string, mixed>> $managers */
/** @var array<int, array<string, mixed>> $employees */
/** @var float $totalCost */
/** @var int $availCount */
/** @var int $assignCount */
/** @var int $maintCount */
/** @var int $otherCount */
/** @var array<string, int> $byCategory */
/** @var array<string, int> $byBranch */
/** @var array<string, int> $byWorkMode */
/** @var array<string, int> $byManufacturer */
/** @var string $filterQuery */
/** @var string $reportType */
/** @var array<string, string> $reportTypes */
/** @var array<string, array<string, mixed>> $allColumns */
/** @var array<int, string> $selectedCols */
/** @var bool $needsDep */
/** @var string $labelSheetBaseUrl */

$rows                 = $rows ?? [];
$allModalAssets       = $allModalAssets ?? $rows;
$totalRows            = (int)($totalRows ?? count($rows));
$totalPages           = (int)($totalPages ?? 1);
$currentPage          = (int)($currentPage ?? 1);
$perPage              = (int)($perPage ?? 25);
$perPageRaw           = (string)($perPageRaw ?? '25');
$offset               = (int)($offset ?? 0);
$paginationParams     = $paginationParams ?? [];
$activeTab            = $activeTab ?? 'register';
$mgmtReport           = $mgmtReport ?? [];
$branches             = $branches ?? [];
$categories           = $categories ?? [];
$departments          = $departments ?? [];
$departmentSummaries  = $departmentSummaries ?? [];
$vendors              = $vendors ?? [];
$manufacturers        = $manufacturers ?? [];
$managers             = $managers ?? [];
$employees            = $employees ?? [];
$baseCurrency         = $baseCurrency ?? \App\Controllers\SettingsController::getBaseCurrency();
$totalCost            = (float)($totalCost ?? 0.0);
$totalBookValue       = (float)($totalBookValue ?? $totalCost);
$availCount           = (int)($availCount ?? 0);
$assignCount          = (int)($assignCount ?? 0);
$maintCount           = (int)($maintCount ?? 0);
$otherCount           = (int)($otherCount ?? 0);
$byCategory           = $byCategory ?? [];
$byBranch             = $byBranch ?? [];
$byWorkMode           = $byWorkMode ?? [];
$byManufacturer       = $byManufacturer ?? [];
$filterQuery          = $filterQuery ?? '';
$reportType           = $reportType ?? 'register';
$reportTypes          = $reportTypes ?? [];
$allColumns           = $allColumns ?? [];
$selectedCols         = $selectedCols ?? [];
$needsDep             = (bool)($needsDep ?? false);
$labelSheetBaseUrl    = $labelSheetBaseUrl ?? url('label-sheet');
$selectedDepartmentId = (int)($_GET['department_id'] ?? 0);
$selectedManagerId    = (int)($_GET['manager_id'] ?? 0);
$selectedEmployeeId   = (int)($_GET['employee_id'] ?? 0);
$selectedWorkMode     = strtolower(trim((string)($_GET['work_mode'] ?? '')));
$selectedStatus       = (string)($_GET['status'] ?? '');
$selectedVendorId     = (int)($_GET['vendor_id'] ?? 0);
$selectedManufacturer = trim((string)($_GET['manufacturer'] ?? ''));
$selectedCondition    = strtolower(trim((string)($_GET['condition_status'] ?? '')));
$selectedWarrantySt   = strtolower(trim((string)($_GET['warranty_status'] ?? '')));
$selectedPoNumber     = trim((string)($_GET['po_number'] ?? ''));
$selectedPurchFrom    = trim((string)($_GET['purchased_from'] ?? ''));
$selectedPurchTo      = trim((string)($_GET['purchased_to'] ?? ''));
$hasGranularFilters   = ($selectedVendorId > 0 || $selectedManufacturer !== '' || $selectedCondition !== '' || $selectedWarrantySt !== '' || $selectedPoNumber !== '' || $selectedPurchFrom !== '' || $selectedPurchTo !== '');
$utilizationRate      = $totalRows > 0 ? (int)round(($assignCount / $totalRows) * 100) : 0;
?>

<!-- Top Executive KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Matching Fleet</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format($totalRows) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Available in Stock</div>
                <div class="fs-4 fw-bold text-success"><?= number_format($availCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Assigned to Staff</div>
                <div class="fs-4 fw-bold text-primary">
                    <?= number_format($assignCount) ?>
                    <span class="fs-6 fw-normal text-secondary">(<?= $utilizationRate ?>%)</span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-6 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Maintenance / Other</div>
                <div class="fs-4 fw-bold text-warning-emphasis"><?= number_format($maintCount + $otherCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">
                    <?= $reportType === 'decommission' ? 'Retired Write-Off Cost' : 'Active Net Book Value' ?>
                </div>
                <div class="fs-4 fw-bold text-dark">
                    <?= e($baseCurrency ?? 'USD') ?> <?= number_format($reportType === 'decommission' ? $totalCost : ($totalBookValue ?? $totalCost), 2) ?>
                </div>
                <?php if ($reportType !== 'decommission'): ?>
                    <div class="text-secondary" style="font-size: 0.72rem;">
                        Initial Cost: <?= e($baseCurrency ?? 'USD') ?> <?= number_format($totalCost, 2) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Unified Filter & Column Builder Card -->
<div class="card shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="get" id="reportFilterForm">
            <input type="hidden" name="page" value="reports">
            <input type="hidden" name="per_page" id="hiddenPerPage" value="<?= e($perPageRaw) ?>">
            <input type="hidden" name="tab" id="hiddenActiveTab" value="<?= e($activeTab) ?>">

            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-xl-2">
                    <label class="form-label small text-secondary mb-1">Report Type</label>
                    <select class="form-select form-select-sm fw-semibold" name="report_type" onchange="handleReportTypeChange(this.value)">
                        <?php foreach ($reportTypes as $rtKey => $rtLabel): ?>
                            <option value="<?= e($rtKey) ?>" <?= $reportType === $rtKey ? 'selected' : '' ?>>
                                <?= e($rtLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-4 col-xl-2">
                    <label class="form-label small text-secondary mb-1">Search Keyword</label>
                    <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Tag, name, serial, dept, PO...">
                </div>

                <div class="col-6 col-md-4 col-xl-1">
                    <label class="form-label small text-secondary mb-1">Branch</label>
                    <select class="form-select form-select-sm" name="branch_id">
                        <option value="">All</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?= $b['id'] ?>" <?= (($_GET['branch_id'] ?? '') == $b['id']) ? 'selected' : '' ?>>
                                <?= e($b['code']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-4 col-xl-2">
                    <label class="form-label small text-secondary mb-1">Department</label>
                    <select class="form-select form-select-sm" name="department_id">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= (int)$dept['id'] ?>" <?= $selectedDepartmentId === (int)$dept['id'] ? 'selected' : '' ?>>
                                <?= e($dept['name']) ?> (<?= (int)$dept['assigned_assets_count'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-4 col-xl-1">
                    <label class="form-label small text-secondary mb-1">Work Mode</label>
                    <select class="form-select form-select-sm" name="work_mode">
                        <option value="">All</option>
                        <option value="onsite" <?= $selectedWorkMode === 'onsite' ? 'selected' : '' ?>>Onsite</option>
                        <option value="wfh" <?= $selectedWorkMode === 'wfh' ? 'selected' : '' ?>>WFH</option>
                        <option value="hybrid" <?= $selectedWorkMode === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                    </select>
                </div>

                <div class="col-6 col-md-4 col-xl-1">
                    <label class="form-label small text-secondary mb-1">Category</label>
                    <select class="form-select form-select-sm" name="category_id">
                        <option value="">All</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= (($_GET['category_id'] ?? '') == $c['id']) ? 'selected' : '' ?>>
                                <?= e($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-4 col-xl-1">
                    <label class="form-label small text-secondary mb-1">Custodian</label>
                    <select class="form-select form-select-sm" name="employee_id">
                        <option value="">All</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?= (int)$emp['id'] ?>" <?= $selectedEmployeeId === (int)$emp['id'] ? 'selected' : '' ?>>
                                <?= e($emp['name']) ?> (<?= (int)$emp['active_assets_count'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-4 col-xl-1">
                    <label class="form-label small text-secondary mb-1">Manager</label>
                    <select class="form-select form-select-sm" name="manager_id">
                        <option value="">All</option>
                        <?php foreach ($managers as $m): ?>
                            <option value="<?= (int)$m['id'] ?>" <?= $selectedManagerId === (int)$m['id'] ? 'selected' : '' ?>>
                                <?= e($m['name']) ?> (<?= (int)$m['team_assets_count'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-4 col-xl-1">
                    <label class="form-label small text-secondary mb-1">Status</label>
                    <select class="form-select form-select-sm" name="status">
                        <option value="">All</option>
                        <?php foreach (['available', 'assigned', 'maintenance', 'retired', 'missing'] as $st): ?>
                            <option value="<?= e($st) ?>" <?= $selectedStatus === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Collapsible Report Columns & Granular Filters Drawer -->
            <div class="mt-2 pt-2 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-sm btn-outline-secondary py-1" type="button" data-bs-toggle="collapse" data-bs-target="#reportColumnPicker" aria-expanded="false">
                        <i class="bi bi-layout-three-columns me-1"></i> Columns (<?= count($selectedCols) ?>/<?= count($allColumns) ?>)
                    </button>
                    <button class="btn btn-sm <?= $hasGranularFilters ? 'btn-primary' : 'btn-outline-secondary' ?> py-1" type="button" data-bs-toggle="collapse" data-bs-target="#reportGranularFilters" aria-expanded="<?= $hasGranularFilters ? 'true' : 'false' ?>">
                        <i class="bi bi-sliders me-1"></i> Granular Filters (Vendor, Brand, Warranty, PO, Date)
                        <?php if ($hasGranularFilters): ?>
                            <span class="badge bg-light text-primary ms-1">Active</span>
                        <?php endif; ?>
                    </button>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="small text-secondary d-none d-lg-inline">Filters apply to table, Excel (.xlsx), and PDF exports.</span>
                    <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">Apply</button>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= url('reports') ?>" title="Reset all filters">Reset</a>
                </div>
            </div>

            <!-- Granular Filters Drawer -->
            <div class="collapse <?= $hasGranularFilters ? 'show' : '' ?> mt-2" id="reportGranularFilters">
                <div class="p-3 bg-light border rounded">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                            <label class="form-label small fw-semibold mb-1">Vendor / Supplier</label>
                            <select class="form-select form-select-sm" name="vendor_id">
                                <option value="">All Vendors</option>
                                <?php foreach ($vendors as $v): ?>
                                    <option value="<?= (int)$v['id'] ?>" <?= $selectedVendorId === (int)$v['id'] ? 'selected' : '' ?>>
                                        <?= e($v['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                            <label class="form-label small fw-semibold mb-1">Manufacturer / Brand</label>
                            <select class="form-select form-select-sm" name="manufacturer">
                                <option value="">All Brands</option>
                                <?php foreach ($manufacturers as $mfg): ?>
                                    <option value="<?= e($mfg) ?>" <?= strcasecmp($selectedManufacturer, (string)$mfg) === 0 ? 'selected' : '' ?>>
                                        <?= e($mfg) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-sm-4 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Condition</label>
                            <select class="form-select form-select-sm" name="condition_status">
                                <option value="">All Conditions</option>
                                <option value="new" <?= $selectedCondition === 'new' ? 'selected' : '' ?>>New</option>
                                <option value="good" <?= $selectedCondition === 'good' ? 'selected' : '' ?>>Good</option>
                                <option value="fair" <?= $selectedCondition === 'fair' ? 'selected' : '' ?>>Refurbished / Fair</option>
                                <option value="damaged" <?= $selectedCondition === 'damaged' ? 'selected' : '' ?>>Damaged</option>
                            </select>
                        </div>
                        <div class="col-6 col-sm-4 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Warranty Status</label>
                            <select class="form-select form-select-sm" name="warranty_status">
                                <option value="">All Warranties</option>
                                <option value="active" <?= $selectedWarrantySt === 'active' ? 'selected' : '' ?>>Active Warranty</option>
                                <option value="expiring" <?= $selectedWarrantySt === 'expiring' ? 'selected' : '' ?>>Expiring &le; 30d</option>
                                <option value="expired" <?= $selectedWarrantySt === 'expired' ? 'selected' : '' ?>>Expired Warranty</option>
                                <option value="uninsured" <?= $selectedWarrantySt === 'uninsured' ? 'selected' : '' ?>>Uninsured (No Policy)</option>
                            </select>
                        </div>
                        <div class="col-6 col-sm-4 col-md-2 col-xl-1">
                            <label class="form-label small fw-semibold mb-1">PO Number</label>
                            <input type="text" class="form-control form-control-sm font-monospace" name="po_number" value="<?= e($selectedPoNumber) ?>" placeholder="PO-...">
                        </div>
                        <div class="col-6 col-sm-6 col-md-2 col-xl-1">
                            <label class="form-label small fw-semibold mb-1">Purchased From</label>
                            <input type="date" class="form-control form-control-sm" name="purchased_from" value="<?= e($selectedPurchFrom) ?>">
                        </div>
                        <div class="col-6 col-sm-6 col-md-2 col-xl-1">
                            <label class="form-label small fw-semibold mb-1">Purchased To</label>
                            <input type="date" class="form-control form-control-sm" name="purchased_to" value="<?= e($selectedPurchTo) ?>">
                        </div>
                        <div class="col-6 col-sm-6 col-md-2 col-xl-1">
                            <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">Filter</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Column Picker Drawer -->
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
        </form>
    </div>
</div>

<!-- Workspace Navigation Tabs -->
<ul class="nav nav-tabs mb-3" id="reportsWorkspaceTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold <?= $activeTab === 'register' ? 'active' : '' ?>"
            id="tab-register-btn"
            data-bs-toggle="tab"
            data-bs-target="#pane-register"
            type="button"
            role="tab"
            onclick="setReportTab('register')">
            <i class="bi bi-table me-1"></i> Asset Register &amp; Exports
            <span class="badge text-bg-secondary ms-1"><?= number_format($totalRows) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold <?= $activeTab === 'management' ? 'active' : '' ?>"
            id="tab-management-btn"
            data-bs-toggle="tab"
            data-bs-target="#pane-management"
            type="button"
            role="tab"
            onclick="setReportTab('management')">
            <i class="bi bi-calendar2-check-fill me-1"></i> Management Summary (Weekly / Bi-Monthly / Monthly)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold <?= $activeTab === 'analytics' ? 'active' : '' ?>"
            id="tab-analytics-btn"
            data-bs-toggle="tab"
            data-bs-target="#pane-analytics"
            type="button"
            role="tab"
            onclick="setReportTab('analytics')">
            <i class="bi bi-pie-chart-fill me-1"></i> Visual Analytics &amp; Charts
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold <?= $activeTab === 'departments' ? 'active' : '' ?>"
            id="tab-departments-btn"
            data-bs-toggle="tab"
            data-bs-target="#pane-departments"
            type="button"
            role="tab"
            onclick="setReportTab('departments')">
            <i class="bi bi-building me-1"></i> Department Summary
            <span class="badge text-bg-light border text-dark ms-1"><?= count($departmentSummaries) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link fw-semibold <?= $activeTab === 'managers' ? 'active' : '' ?>"
            id="tab-managers-btn"
            data-bs-toggle="tab"
            data-bs-target="#pane-managers"
            type="button"
            role="tab"
            onclick="setReportTab('managers')">
            <i class="bi bi-diagram-3-fill me-1"></i> Manager Team Summary
            <span class="badge text-bg-light border text-dark ms-1"><?= count($managers) ?></span>
        </button>
    </li>
</ul>

<div class="tab-content" id="reportsWorkspaceContent">
    <!-- TAB 1: Paginated Asset Register & Export Toolbar -->
    <div class="tab-pane fade <?= $activeTab === 'register' ? 'show active' : '' ?>" id="pane-register" role="tabpanel">
        <!-- Toolbar: Title, Rows Per Page Selector, Label & Export Buttons -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="fw-bold"><?= e($reportTypes[$reportType] ?? 'Report') ?></span>
                <span class="badge text-bg-light border text-dark"><?= number_format($totalRows) ?> total</span>

                <div class="d-inline-flex align-items-center gap-1 ms-2">
                    <label for="perPageSelect" class="small text-secondary mb-0">Show:</label>
                    <select id="perPageSelect" class="form-select form-select-sm" style="width: auto;" onchange="changePerPage(this.value)">
                        <?php foreach (['15' => '15 rows', '25' => '25 rows', '50' => '50 rows', '100' => '100 rows', '250' => '250 rows', 'all' => 'All (' . $totalRows . ')'] as $optVal => $optLabel): ?>
                            <option value="<?= e($optVal) ?>" <?= $perPageRaw === $optVal ? 'selected' : '' ?>><?= e($optLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#batchLabelByTargetModal">
                    <i class="bi bi-person-badge me-1"></i> Print Labels By Employee / Device
                </button>
                <button type="button" class="btn btn-sm btn-dark" id="printSelectedLabelsBtn" disabled onclick="openSelectedLabels()">
                    <i class="bi bi-qr-code me-1"></i> Print Selected (<span id="selectedLabelCount">0</span>)
                </button>
                <a class="btn btn-sm btn-outline-dark" href="<?= url('label-sheet') . '&' . $filterQuery ?>" target="_blank">
                    Print All Labels (<?= number_format($totalRows) ?>)
                </a>
                <a class="btn btn-sm btn-outline-success fw-semibold" href="<?= url('export-csv') . '&' . $filterQuery ?>">
                    <i class="bi bi-file-earmark-excel-fill me-1"></i> Excel (.xlsx)
                </a>
                <a class="btn btn-sm btn-primary" href="<?= url('export-pdf') . '&' . $filterQuery ?>">
                    <i class="bi bi-file-earmark-pdf me-1"></i> PDF Report
                </a>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 36px;">
                                <input class="form-check-input" type="checkbox" id="selectAllReportAssets" title="Select all rows on this page">
                            </th>
                            <?php foreach ($selectedCols as $colKey): ?>
                                <th><?= e($allColumns[$colKey]['label']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="<?= count($selectedCols) + 1 ?>" class="text-center text-secondary py-5">
                                    No assets match your selected report type or filter criteria.
                                </td>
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
                                    <?php elseif ($colKey === 'work_mode'): ?>
                                        <td class="text-nowrap">
                                            <?php if (!empty($r['assigned_to'])): ?>
                                                <?php
                                                $wm = strtolower(trim((string)($r['work_mode'] ?? 'onsite')));
                                                echo match ($wm) {
                                                    'wfh'    => '<span class="badge text-bg-info-subtle text-info-emphasis border border-info-subtle">WFH</span>',
                                                    'hybrid' => '<span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle">Hybrid</span>',
                                                    default  => '<span class="badge text-bg-light text-secondary border">Onsite</span>',
                                                };
                                                ?>
                                            <?php else: ?>
                                                <span class="text-secondary">—</span>
                                            <?php endif; ?>
                                        </td>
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
                                    <?php elseif ($colKey === 'unit_cost'): ?>
                                        <?php $rawCost = isset($r['unit_cost']) && is_numeric($r['unit_cost']) ? (float)$r['unit_cost'] : 0.0; ?>
                                        <td class="text-nowrap">
                                            <?= $rawCost > 0
                                                ? \App\Controllers\AssetController::formatCurrencyDisplay($rawCost, (string)($r['currency'] ?? $baseCurrency), false)
                                                : e(Exports::formatCellPlain($r, $colKey, $dep)) ?>
                                        </td>
                                    <?php elseif ($colKey === 'book_value'): ?>
                                        <?php $rawBook = is_array($dep) && isset($dep['current_value']) ? (float)$dep['current_value'] : 0.0; ?>
                                        <td class="text-nowrap fw-bold text-success">
                                            <?= $rawBook > 0
                                                ? \App\Controllers\AssetController::formatCurrencyDisplay($rawBook, (string)($r['currency'] ?? $baseCurrency), false)
                                                : e(Exports::formatCellPlain($r, $colKey, $dep)) ?>
                                        </td>
                                    <?php elseif ($colKey === 'accum_deprec'): ?>
                                        <?php $rawAccum = is_array($dep) && isset($dep['accumulated']) ? (float)$dep['accumulated'] : 0.0; ?>
                                        <td class="text-nowrap text-danger">
                                            <?= $rawAccum > 0
                                                ? \App\Controllers\AssetController::formatCurrencyDisplay($rawAccum, (string)($r['currency'] ?? $baseCurrency), false)
                                                : e(Exports::formatCellPlain($r, $colKey, $dep)) ?>
                                        </td>
                                    <?php else: ?>
                                        <td class="<?= in_array($colKey, ['assigned_at', 'created_at'], true) ? 'text-nowrap' : '' ?>">
                                            <?= e(Exports::formatCellPlain($r, $colKey, $dep)) ?>
                                        </td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <?php if ($totalRows > 0): ?>
                <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2.5">
                    <div class="small text-secondary">
                        Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalRows) ?></strong> of <strong><?= number_format($totalRows) ?></strong> assets
                        <?php if ($totalPages > 1): ?>
                            (Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>)
                        <?php endif; ?>
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Report pagination">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('reports', array_merge($paginationParams, ['p' => 1]))) ?>" title="First Page">&laquo;</a>
                                </li>
                                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('reports', array_merge($paginationParams, ['p' => max(1, $currentPage - 1)]))) ?>">Previous</a>
                                </li>
                                <?php
                                $startPage = max(1, $currentPage - 2);
                                $endPage   = min($totalPages, $currentPage + 2);
                                for ($p = $startPage; $p <= $endPage; $p++):
                                ?>
                                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                        <a class="page-link" href="<?= e(url('reports', array_merge($paginationParams, ['p' => $p]))) ?>"><?= $p ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('reports', array_merge($paginationParams, ['p' => min($totalPages, $currentPage + 1)]))) ?>">Next</a>
                                </li>
                                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('reports', array_merge($paginationParams, ['p' => $totalPages]))) ?>" title="Last Page">&raquo;</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TAB 1B: Periodic Management Report (Weekly / Bi-Monthly / Monthly / Quarterly / Custom) -->
    <div class="tab-pane fade <?= $activeTab === 'management' ? 'show active' : '' ?>" id="pane-management" role="tabpanel">
        <?php require __DIR__ . '/_periodic_management_report.php'; ?>
    </div>

    <!-- TAB 2: Visual Analytics & Interactive Charts (2x2 Enterprise Grid) -->
    <div class="tab-pane fade <?= $activeTab === 'analytics' ? 'show active' : '' ?>" id="pane-analytics" role="tabpanel">
        <div class="row g-3">
            <!-- Chart 1: Assets by Category (Donut) -->
            <div class="col-12 col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-bold small text-uppercase text-secondary">
                        Assets by Category
                    </div>
                    <div class="card-body d-flex align-items-center justify-content-center" style="min-height: 290px;">
                        <?php if (empty($byCategory)): ?>
                            <span class="text-secondary small">No matching assets to chart.</span>
                        <?php else: ?>
                            <canvas id="chartByCategory"></canvas>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Chart 2: Assets by Branch / Location (Bar) -->
            <div class="col-12 col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-bold small text-uppercase text-secondary">
                        Assets by Branch / Location
                    </div>
                    <div class="card-body d-flex align-items-center justify-content-center" style="min-height: 290px;">
                        <?php if (empty($byBranch)): ?>
                            <span class="text-secondary small">No matching assets to chart.</span>
                        <?php else: ?>
                            <canvas id="chartByBranch"></canvas>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Chart 3: Hardware Distribution by Work Mode (Onsite vs WFH vs Hybrid) -->
            <div class="col-12 col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-bold small text-uppercase text-secondary">
                        Hardware Distribution by Work Mode (Onsite vs. WFH)
                    </div>
                    <div class="card-body d-flex align-items-center justify-content-center" style="min-height: 290px;">
                        <?php if (empty($byWorkMode)): ?>
                            <span class="text-secondary small">No matching assets to chart.</span>
                        <?php else: ?>
                            <canvas id="chartByWorkMode"></canvas>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Chart 4: Top Manufacturers / Brands (Horizontal Bar) -->
            <div class="col-12 col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-bold small text-uppercase text-secondary">
                        Top Manufacturers / Brands
                    </div>
                    <div class="card-body d-flex align-items-center justify-content-center" style="min-height: 290px;">
                        <?php if (empty($byManufacturer)): ?>
                            <span class="text-secondary small">No matching assets to chart.</span>
                        <?php else: ?>
                            <canvas id="chartByManufacturer"></canvas>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2B: Department Hardware & Valuation Summary -->
    <?php require __DIR__ . '/_department_summary_tab.php'; ?>

    <!-- TAB 3: Manager Team & Asset Summary -->
    <div class="tab-pane fade <?= $activeTab === 'managers' ? 'show active' : '' ?>" id="pane-managers" role="tabpanel">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold small text-uppercase text-secondary">
                    <i class="bi bi-diagram-3 text-primary me-1"></i> Manager Team &amp; Asset Breakdown (<?= count($managers) ?> Managers)
                </span>
                <input type="text" class="form-control form-control-sm" id="managerTableSearch" style="width: 240px;" placeholder="Search manager or title...">
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="managerSummaryTable">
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
                        <?php if (empty($managers)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-4">No reporting managers configured.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($managers as $m): ?>
                                <?php $isActiveMgr = ($selectedManagerId === (int)$m['id']); ?>
                                <tr class="mgr-summary-row <?= $isActiveMgr ? 'table-primary-subtle' : '' ?>"
                                    data-search="<?= e(strtolower(($m['name'] ?? '') . ' ' . ($m['employee_code'] ?? '') . ' ' . ($m['job_title'] ?? ''))) ?>">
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
                                            <a href="<?= url('reports', ['manager_id' => $m['id'], 'tab' => 'register']) ?>" class="btn btn-sm btn-outline-primary py-0 px-2">Filter Team Assets</a>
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
</div>

<!-- Modal: Print Labels Employee-Wise, Rule-Wise, or Specific Asset-Wise -->
<div class="modal fade" id="batchLabelByTargetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-qr-code-scan text-primary me-2"></i>Print Labels: Employee, Rule, or Specific Devices
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- 1. Employee / Location Custodian Wise -->
                <div class="p-3 rounded border bg-light mb-3">
                    <label class="form-label fw-bold small text-uppercase text-secondary mb-1">
                        1. Print All Labels Assigned to an Employee / Room Location
                    </label>
                    <p class="small text-secondary mb-2">
                        Search by employee name, code, or room location to print every sticker currently in their custody.
                    </p>
                    <div class="input-group input-group-sm mb-2">
                        <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="quickLabelEmployeeSearch"
                            placeholder="Search employee name, ID, or room..."
                            oninput="filterQuickLabelEmployees(this.value)">
                        <button type="button" class="btn btn-outline-secondary" title="Clear search"
                            onclick="document.getElementById('quickLabelEmployeeSearch').value=''; filterQuickLabelEmployees('');">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="input-group input-group-sm">
                        <select class="form-select" id="quickLabelEmployeeSelect">
                            <option value="">Select Employee or Location Custodian...</option>
                            <?php foreach ($employees as $emp): ?>
                                <?php
                                $cnt     = (int)($emp['active_assets_count'] ?? 0);
                                $empText = $emp['name'] . ' (' . $emp['employee_code'] . ') — ' . $cnt . ' device' . ($cnt === 1 ? '' : 's');
                                ?>
                                <option value="<?= (int)$emp['id'] ?>"
                                    data-search="<?= e(strtolower($emp['name'] . ' ' . $emp['employee_code'])) ?>"
                                    <?= $cnt === 0 ? 'disabled' : '' ?>>
                                    <?= e($empText) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-primary fw-semibold" onclick="launchEmployeeLabelSheet()">
                            <i class="bi bi-printer me-1"></i> Print Labels
                        </button>
                    </div>
                    <div class="form-text small" id="quickLabelEmployeeMatchInfo"></div>
                </div>

                <!-- 2. Filter Rule: Device Type + Location + Status (including Retired) -->
                <div class="p-3 rounded border bg-light mb-3">
                    <label class="form-label fw-bold small text-uppercase text-secondary mb-1">
                        2. Print Labels by Filter Rule (Asset Type, Location &amp; Status)
                    </label>
                    <p class="small text-secondary mb-2">
                        Batch-print stickers by hardware type, branch location, and lifecycle status (including Retired devices).
                    </p>
                    <div class="row g-2 mb-2">
                        <div class="col-12 col-sm-5">
                            <select class="form-select form-select-sm" id="quickLabelCategorySelect">
                                <option value="">All Asset Types / Categories</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-4">
                            <select class="form-select form-select-sm" id="quickLabelBranchSelect">
                                <option value="">All Branches / Locations</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= (int)$b['id'] ?>"><?= e($b['code']) ?> — <?= e($b['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-sm-3">
                            <select class="form-select form-select-sm" id="quickLabelStatusSelect">
                                <option value="">All Statuses</option>
                                <option value="available">Available</option>
                                <option value="assigned">Assigned</option>
                                <option value="maintenance">Maintenance</option>
                                <option value="retired">Retired</option>
                                <option value="missing">Missing</option>
                            </select>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-dark fw-semibold" onclick="launchCategoryLabelSheet()">
                        <i class="bi bi-printer me-1"></i> Print Filtered Labels
                    </button>
                </div>

                <!-- 3. Specific Devices Picker -->
                <div class="p-3 rounded border bg-light">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-bold small text-uppercase text-secondary mb-0">
                            3. Pick Specific Devices / Asset Tags
                        </label>
                        <span class="badge text-bg-primary" id="modalPickedAssetBadge">0 selected</span>
                    </div>
                    <p class="small text-secondary mb-2">
                        Search across all devices (including Retired) and check the exact asset tags to print.
                    </p>
                    <div class="row g-2 mb-2">
                        <div class="col-12 col-sm-6">
                            <input type="text" class="form-control form-control-sm" id="modalAssetSearchInput"
                                placeholder="Search tag, name, serial, category..." oninput="filterModalAssetList()">
                        </div>
                        <div class="col-6 col-sm-3">
                            <select class="form-select form-select-sm" id="modalAssetBranchFilter" onchange="filterModalAssetList()">
                                <option value="">All Branches</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= e(strtolower($b['code'])) ?>"><?= e($b['code']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-sm-3">
                            <select class="form-select form-select-sm" id="modalAssetStatusFilter" onchange="filterModalAssetList()">
                                <option value="">All Status</option>
                                <option value="available">Available</option>
                                <option value="assigned">Assigned</option>
                                <option value="maintenance">Maintenance</option>
                                <option value="retired">Retired</option>
                                <option value="missing">Missing</option>
                            </select>
                        </div>
                    </div>

                    <div class="border rounded bg-white p-2 mb-2" style="max-height: 210px; overflow-y: auto;" id="modalAssetChecklist">
                        <?php foreach ($allModalAssets as $mr): ?>
                            <?php
                            $mId     = (int)($mr['id'] ?? 0);
                            $mTag    = (string)($mr['asset_tag'] ?? '');
                            $mPrev   = (string)($mr['previous_asset_tag'] ?? '');
                            $mName   = (string)($mr['name'] ?? '');
                            $mCat    = (string)($mr['category_name'] ?? $mr['category'] ?? '');
                            $mBranch = (string)($mr['branch_code'] ?? '');
                            $mSerial = (string)($mr['serial_number'] ?? '');
                            $mStatus = strtolower(trim((string)($mr['status'] ?? '')));
                            $mSearch = strtolower(trim("{$mTag} {$mPrev} {$mName} {$mCat} {$mBranch} {$mSerial} {$mStatus}"));
                            ?>
                            <label class="d-flex align-items-center justify-content-between gap-2 px-2 py-1 border-bottom small modal-asset-item"
                                style="cursor: pointer;"
                                data-search="<?= e($mSearch) ?>"
                                data-branch="<?= e(strtolower($mBranch)) ?>"
                                data-status="<?= e($mStatus) ?>">
                                <span class="d-flex align-items-center gap-2 text-truncate">
                                    <input type="checkbox" class="form-check-input mt-0 modal-asset-cb"
                                        value="<?= $mId ?>" onchange="updateModalPickedCount()">
                                    <span class="font-monospace fw-semibold text-primary"><?= e($mTag) ?></span>
                                    <span class="text-truncate"><?= e($mName) ?></span>
                                </span>
                                <span class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <?php if ($mBranch !== ''): ?>
                                        <span class="badge text-bg-light border text-dark"><?= e($mBranch) ?></span>
                                    <?php endif; ?>
                                    <span class="badge <?= $mStatus === 'retired' ? 'text-bg-secondary' : ($mStatus === 'available' ? 'text-bg-success' : 'text-bg-primary') ?>">
                                        <?= e(ucfirst($mStatus)) ?>
                                    </span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <?php if (empty($allModalAssets)): ?>
                            <div class="text-center text-secondary small py-3">No assets found in inventory.</div>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary" onclick="toggleVisibleModalAssets(true)">Select Visible</button>
                            <button type="button" class="btn btn-outline-secondary" onclick="toggleVisibleModalAssets(false)">Clear</button>
                        </div>
                        <button type="button" class="btn btn-sm btn-primary fw-semibold" id="printModalPickedBtn" disabled onclick="launchModalPickedLabels()">
                            <i class="bi bi-printer me-1"></i> Print Selected Devices
                        </button>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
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

    function changePerPage(val) {
        document.getElementById('hiddenPerPage').value = val;
        document.getElementById('hiddenActiveTab').value = 'register';
        document.getElementById('reportFilterForm').submit();
    }

    function setReportTab(tabName) {
        const hiddenTab = document.getElementById('hiddenActiveTab');
        if (hiddenTab) hiddenTab.value = tabName;
        if (tabName === 'analytics') {
            renderAnalyticsCharts();
        }
    }

    function filterQuickLabelEmployees(query) {
        const q = (query || '').trim().toLowerCase();
        const select = document.getElementById('quickLabelEmployeeSelect');
        const infoEl = document.getElementById('quickLabelEmployeeMatchInfo');
        if (!select) return;

        let visibleCount = 0;
        let firstEnabledMatch = null;

        Array.from(select.options).forEach((opt, idx) => {
            if (idx === 0) return;
            const hay = opt.dataset.search || opt.textContent.toLowerCase();
            const matched = (q === '' || hay.includes(q));
            opt.hidden = !matched;
            if (matched) {
                visibleCount++;
                if (!opt.disabled && !firstEnabledMatch) {
                    firstEnabledMatch = opt;
                }
            }
        });

        if (q !== '' && firstEnabledMatch) {
            select.value = firstEnabledMatch.value;
        } else if (q === '') {
            select.value = '';
        }

        if (infoEl) {
            infoEl.textContent = q === '' ? '' : (visibleCount + ' matching custodian' + (visibleCount === 1 ? '' : 's'));
        }
    }

    function launchEmployeeLabelSheet() {
        const empId = document.getElementById('quickLabelEmployeeSelect').value;
        if (!empId) {
            alert('Please select an employee or location custodian with assigned devices.');
            return;
        }
        window.open('<?= e($labelSheetBaseUrl) ?>&employee_id=' + encodeURIComponent(empId), '_blank');
    }

    function launchCategoryLabelSheet() {
        const catId = document.getElementById('quickLabelCategorySelect').value;
        const branchId = document.getElementById('quickLabelBranchSelect').value;
        const status = document.getElementById('quickLabelStatusSelect').value;
        if (!catId && !branchId && !status) {
            alert('Please select at least one rule (Asset Type, Location, or Status).');
            return;
        }
        let targetUrl = '<?= e($labelSheetBaseUrl) ?>';
        if (catId) targetUrl += '&category_id=' + encodeURIComponent(catId);
        if (branchId) targetUrl += '&branch_id=' + encodeURIComponent(branchId);
        if (status) targetUrl += '&status=' + encodeURIComponent(status);
        window.open(targetUrl, '_blank');
    }

    function filterModalAssetList() {
        const q = (document.getElementById('modalAssetSearchInput')?.value || '').trim().toLowerCase();
        const branch = (document.getElementById('modalAssetBranchFilter')?.value || '').trim().toLowerCase();
        const status = (document.getElementById('modalAssetStatusFilter')?.value || '').trim().toLowerCase();

        document.querySelectorAll('.modal-asset-item').forEach(row => {
            const hay = row.dataset.search || '';
            const rBr = row.dataset.branch || '';
            const rSt = row.dataset.status || '';
            const okQ = (q === '' || hay.includes(q));
            const okBr = (branch === '' || rBr === branch);
            const okSt = (status === '' || rSt === status);
            row.classList.toggle('d-none', !(okQ && okBr && okSt));
            row.classList.toggle('d-flex', (okQ && okBr && okSt));
        });
    }

    function updateModalPickedCount() {
        const checked = document.querySelectorAll('.modal-asset-cb:checked').length;
        const badge = document.getElementById('modalPickedAssetBadge');
        const btn = document.getElementById('printModalPickedBtn');
        if (badge) badge.textContent = checked + ' selected';
        if (btn) btn.disabled = (checked === 0);
    }

    function toggleVisibleModalAssets(state) {
        document.querySelectorAll('.modal-asset-item:not(.d-none) .modal-asset-cb').forEach(cb => {
            cb.checked = state;
        });
        updateModalPickedCount();
    }

    function launchModalPickedLabels() {
        const ids = Array.from(document.querySelectorAll('.modal-asset-cb:checked')).map(cb => cb.value);
        if (ids.length === 0) return;
        window.open('<?= e($labelSheetBaseUrl) ?>&ids=' + encodeURIComponent(ids.join(',')), '_blank');
    }

    // Label multi-select checkboxes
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

    // Manager summary quick search
    (function() {
        const mgrSearch = document.getElementById('managerTableSearch');
        if (!mgrSearch) return;
        mgrSearch.addEventListener('input', function() {
            const term = mgrSearch.value.trim().toLowerCase();
            document.querySelectorAll('.mgr-summary-row').forEach(row => {
                const hay = row.dataset.search || '';
                row.classList.toggle('d-none', term !== '' && !hay.includes(term));
            });
        });
    })();

    // Interactive Analytics Charts (rendered once on tab open or immediately if active)
    let chartsInitialized = false;

    function renderAnalyticsCharts() {
        if (chartsInitialized || typeof Chart === 'undefined') return;
        chartsInitialized = true;

        const palette = ['#2563eb', '#16a34a', '#f59e0b', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#4b5563', '#059669', '#d97706'];

        const catLabels = <?= json_encode(array_keys($byCategory), JSON_UNESCAPED_UNICODE) ?>;
        const catValues = <?= json_encode(array_values($byCategory)) ?>;
        const catCtx = document.getElementById('chartByCategory');
        if (catCtx && catLabels.length > 0) {
            new Chart(catCtx, {
                type: 'doughnut',
                data: {
                    labels: catLabels,
                    datasets: [{
                        data: catValues,
                        backgroundColor: palette,
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 12
                            }
                        }
                    }
                }
            });
        }

        const brLabels = <?= json_encode(array_keys($byBranch), JSON_UNESCAPED_UNICODE) ?>;
        const brValues = <?= json_encode(array_values($byBranch)) ?>;
        const brCtx = document.getElementById('chartByBranch');
        if (brCtx && brLabels.length > 0) {
            new Chart(brCtx, {
                type: 'bar',
                data: {
                    labels: brLabels,
                    datasets: [{
                        label: 'Assets',
                        data: brValues,
                        backgroundColor: '#2563eb',
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
        }

        const wmLabels = <?= json_encode(array_keys($byWorkMode), JSON_UNESCAPED_UNICODE) ?>;
        const wmValues = <?= json_encode(array_values($byWorkMode)) ?>;
        const wmCtx = document.getElementById('chartByWorkMode');
        if (wmCtx && wmLabels.length > 0) {
            new Chart(wmCtx, {
                type: 'doughnut',
                data: {
                    labels: wmLabels,
                    datasets: [{
                        data: wmValues,
                        backgroundColor: ['#2563eb', '#0891b2', '#f59e0b', '#9ca3af'],
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 12
                            }
                        }
                    }
                }
            });
        }

        const mfgLabels = <?= json_encode(array_keys($byManufacturer), JSON_UNESCAPED_UNICODE) ?>;
        const mfgValues = <?= json_encode(array_values($byManufacturer)) ?>;
        const mfgCtx = document.getElementById('chartByManufacturer');
        if (mfgCtx && mfgLabels.length > 0) {
            new Chart(mfgCtx, {
                type: 'bar',
                data: {
                    labels: mfgLabels,
                    datasets: [{
                        label: 'Devices',
                        data: mfgValues,
                        backgroundColor: '#0891b2',
                        borderRadius: 6
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0
                            }
                        }
                    }
                }
            });
        }
    }

    <?php if ($activeTab === 'analytics'): ?>
        document.addEventListener('DOMContentLoaded', renderAnalyticsCharts);
    <?php endif; ?>
</script>