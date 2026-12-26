<?php

/** @var array<int, array<string, mixed>> $rows */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $categories */
/** @var string $search */
/** @var string $statusFilter */
/** @var int $branchFilter */
/** @var int $categoryFilter */
/** @var int $totalRows */
/** @var int $totalPages */
/** @var int $currentPage */
/** @var int $perPage */
/** @var int $offset */
/** @var array<string, string> $baseFilterParams */

$rows             = $rows ?? [];
$branches         = $branches ?? [];
$categories       = $categories ?? [];
$search           = $search ?? '';
$statusFilter     = $statusFilter ?? '';
$branchFilter     = (int)($branchFilter ?? 0);
$categoryFilter   = (int)($categoryFilter ?? 0);
$totalRows        = (int)($totalRows ?? count($rows));
$totalPages       = (int)($totalPages ?? 1);
$currentPage      = (int)($currentPage ?? 1);
$perPage          = max(10, (int)($perPage ?? 10));
$offset           = (int)($offset ?? 0);
$baseFilterParams = $baseFilterParams ?? [];
if ($perPage !== 10) {
    $baseFilterParams['per_page'] = (string)$perPage;
}
$baseCurrency = \App\Controllers\SettingsController::getBaseCurrency();

$hasActiveFilters = ($search !== '' || $statusFilter !== '' || $branchFilter > 0 || $categoryFilter > 0);
$csvExportUrl     = url('export-csv', array_merge(['report_type' => 'register'], $baseFilterParams));

$statusTabs = [
    ''            => ['label' => 'All Fleet',   'icon' => 'bi-grid-fill'],
    'available'   => ['label' => 'Available',   'icon' => 'bi-check-circle-fill'],
    'assigned'    => ['label' => 'Assigned',    'icon' => 'bi-person-check-fill'],
    'maintenance' => ['label' => 'Maintenance', 'icon' => 'bi-tools'],
    'retired'     => ['label' => 'Retired',     'icon' => 'bi-archive-fill'],
    'missing'     => ['label' => 'Missing',     'icon' => 'bi-exclamation-triangle-fill'],
];

$resolveCategoryIcon = static function (string $catName): string {
    $c = strtolower($catName);
    if (str_contains($c, 'laptop') || str_contains($c, 'macbook') || str_contains($c, 'notebook')) return 'bi-laptop';
    if (str_contains($c, 'desktop') || str_contains($c, 'pc') || str_contains($c, 'workstation')) return 'bi-pc-display';
    if (str_contains($c, 'monitor') || str_contains($c, 'display') || str_contains($c, 'screen')) return 'bi-display';
    if (str_contains($c, 'headphone') || str_contains($c, 'headset') || str_contains($c, 'audio')) return 'bi-headset';
    if (str_contains($c, 'keyboard') || str_contains($c, 'mouse')) return 'bi-keyboard';
    if (str_contains($c, 'phone') || str_contains($c, 'mobile') || str_contains($c, 'tablet') || str_contains($c, 'ipad')) return 'bi-phone';
    if (str_contains($c, 'printer') || str_contains($c, 'scanner')) return 'bi-printer';
    if (str_contains($c, 'router') || str_contains($c, 'switch') || str_contains($c, 'network') || str_contains($c, 'server')) return 'bi-router';
    return 'bi-hdd-stack';
};
?>

<style>
    .asset-register-table tbody tr {
        transition: background-color 0.14s ease, box-shadow 0.14s ease;
    }

    .asset-register-table tbody tr:hover {
        background-color: #f8fafc;
    }

    .asset-device-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #f1f5f9;
        color: #334155;
        font-size: 1.05rem;
        flex-shrink: 0;
        border: 1px solid #e2e8f0;
    }

    .asset-register-table tbody tr:hover .asset-device-icon {
        background: #eff6ff;
        color: #2563eb;
        border-color: #bfdbfe;
    }

    .custodian-avatar {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #e0e7ff;
        color: #3730a3;
        font-size: 0.72rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .status-pill-nav .nav-link {
        color: #475569;
        border-radius: 8px;
        padding: 0.4rem 0.8rem;
        font-size: 0.82rem;
        font-weight: 600;
        border: 1px solid transparent;
        transition: all 0.15s ease;
    }

    .status-pill-nav .nav-link:hover {
        background: #f1f5f9;
        color: #0f172a;
    }

    .status-pill-nav .nav-link.active {
        background: #0f172a;
        color: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.18);
    }

    .copy-tag-btn {
        opacity: 0.35;
        transition: opacity 0.15s ease;
        padding: 0 4px;
        line-height: 1;
    }

    tr:hover .copy-tag-btn {
        opacity: 0.85;
    }

    .copy-tag-btn:hover {
        opacity: 1 !important;
    }
</style>

<!-- Top Header & Quick Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="d-inline-flex align-items-center gap-2 bg-white border rounded-3 px-3 py-1.5 shadow-sm">
            <i class="bi bi-hdd-stack-fill text-primary"></i>
            <span class="fw-bold text-dark"><?= number_format($totalRows) ?></span>
            <span class="text-secondary small">Matching Asset<?= $totalRows === 1 ? '' : 's' ?></span>
        </div>

        <div class="d-inline-flex align-items-center gap-1 bg-white border rounded-3 px-2.5 py-1 shadow-sm">
            <label for="assetPerPageSelect" class="small text-secondary mb-0">Show:</label>
            <select id="assetPerPageSelect" class="form-select form-select-sm border-0 fw-semibold py-0 ps-1 pe-4"
                style="width: auto; cursor: pointer;" onchange="changeAssetPerPage(this.value)">
                <?php foreach ([10, 20, 50, 100] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?> / page</option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ($hasActiveFilters): ?>
            <span class="badge rounded-pill text-bg-info-subtle text-info-emphasis border border-info-subtle px-3 py-2">
                <i class="bi bi-funnel-fill me-1"></i> Filtered View
            </span>
        <?php endif; ?>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <a class="btn btn-sm btn-outline-secondary bg-white" href="<?= e($csvExportUrl) ?>" title="Download filtered assets as CSV">
            <i class="bi bi-filetype-csv me-1"></i> Export CSV
        </a>
        <a class="btn btn-sm btn-outline-primary bg-white" href="<?= e(url('import')) ?>">
            <i class="bi bi-upload me-1"></i> Bulk Import
        </a>
        <a class="btn btn-sm btn-primary fw-semibold shadow-sm" href="<?= e(url('asset-create')) ?>">
            <i class="bi bi-plus-lg me-1"></i> Register Asset
        </a>
    </div>
</div>

<!-- Filter & Quick Status Pill Card -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white border-bottom py-2.5 px-3">
        <ul class="nav nav-pills status-pill-nav gap-1 flex-wrap" role="tablist">
            <?php foreach ($statusTabs as $stKey => $stMeta): ?>
                <?php
                $isCurrent = ($statusFilter === $stKey);
                $tabParams = $baseFilterParams;
                unset($tabParams['p']);
                if ($stKey === '') {
                    unset($tabParams['status']);
                } else {
                    $tabParams['status'] = $stKey;
                }
                ?>
                <li class="nav-item">
                    <a class="nav-link <?= $isCurrent ? 'active' : '' ?>" href="<?= e(url('assets', $tabParams)) ?>">
                        <i class="bi <?= e($stMeta['icon']) ?> me-1"></i><?= e($stMeta['label']) ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="card-body py-3 px-3 bg-light-subtle">
        <form method="get" id="assetRegisterFilterForm" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="assets">
            <input type="hidden" name="per_page" id="hiddenAssetPerPage" value="<?= $perPage ?>">

            <div class="col-12 col-md-6 col-xl-4">
                <label class="form-label small fw-semibold text-secondary mb-1">Search Register</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                    <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Asset ID, legacy tag, name, serial, model, staff...">
                </div>
            </div>

            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small fw-semibold text-secondary mb-1">Asset Type</label>
                <select class="form-select form-select-sm" name="category_id" onchange="this.form.submit()">
                    <option value="">All Asset Types</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $categoryFilter === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small fw-semibold text-secondary mb-1">Branch / Location</label>
                <select class="form-select form-select-sm" name="branch_id" onchange="this.form.submit()">
                    <option value="">All Branches</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $branchFilter === (int)$b['id'] ? 'selected' : '' ?>>
                            <?= e($b['code']) ?> — <?= e($b['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small fw-semibold text-secondary mb-1">Status</label>
                <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <?php foreach (['available', 'assigned', 'maintenance', 'retired', 'missing'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                    <option value="damaged" <?= $statusFilter === 'damaged' ? 'selected' : '' ?>>Damaged (Active)</option>
                    <option value="repair_damaged" <?= $statusFilter === 'repair_damaged' ? 'selected' : '' ?>>Repair / Damaged (Active)</option>
                    <option value="retired_missing" <?= $statusFilter === 'retired_missing' ? 'selected' : '' ?>>Retired / Missing</option>
                </select>
            </div>

            <div class="col-6 col-md-8 col-xl-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary fw-semibold w-100">
                    <i class="bi bi-funnel me-1"></i> Apply
                </button>
                <?php if ($hasActiveFilters): ?>
                    <a class="btn btn-sm btn-outline-secondary bg-white" href="<?= e(url('assets', $perPage !== 10 ? ['per_page' => $perPage] : [])) ?>" title="Clear all filters">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Modern Asset Register Table -->
<div class="card border-0 shadow-sm overflow-hidden">
    <div class="table-responsive">
        <table class="table asset-register-table align-middle mb-0">
            <thead class="table-light border-bottom">
                <tr class="text-uppercase small text-secondary" style="font-size: 0.73rem; letter-spacing: 0.03em;">
                    <th class="ps-3">Asset ID</th>
                    <th>Device &amp; Hardware Specs</th>
                    <th>Category</th>
                    <th>Location</th>
                    <th>Current Custodian</th>
                    <th>Value / Cost</th>
                    <th>Status</th>
                    <th class="text-end pe-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-secondary mb-3" style="width: 56px; height: 56px;">
                                <i class="bi bi-laptop fs-3"></i>
                            </div>
                            <h6 class="fw-bold text-dark mb-1">No matching assets found</h6>
                            <p class="small text-secondary mb-3">Try adjusting your search keyword, status filter, or branch selection.</p>
                            <?php if ($hasActiveFilters): ?>
                                <a href="<?= e(url('assets', $perPage !== 10 ? ['per_page' => $perPage] : [])) ?>" class="btn btn-sm btn-outline-primary">Clear All Filters</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $makeModel = trim(($r['manufacturer'] ?? '') . ' ' . ($r['model'] ?? ''));
                        $catName   = (string)($r['category'] ?? 'Hardware');
                        $iconClass = $resolveCategoryIcon($catName);
                        $empName   = trim((string)($r['employee'] ?? ''));
                        $initials  = '';
                        if ($empName !== '') {
                            $parts    = preg_split('/\s+/', $empName) ?: [];
                            $initials = strtoupper(substr($parts[0] ?? '', 0, 1) . substr($parts[1] ?? '', 0, 1));
                        }
                        $rawCost = isset($r['unit_cost']) && is_numeric($r['unit_cost']) ? (float)$r['unit_cost'] : 0.0;
                        ?>
                        <tr>
                            <td class="ps-3 text-nowrap">
                                <div class="d-flex align-items-center gap-1">
                                    <a href="<?= e(url('asset', ['id' => $r['id']])) ?>" class="fw-bold font-monospace text-decoration-none text-primary">
                                        <?= e($r['asset_tag']) ?>
                                    </a>
                                    <button type="button" class="btn btn-link btn-sm text-secondary copy-tag-btn"
                                        title="Copy Asset Tag"
                                        onclick="copyAssetTag(this, '<?= e($r['asset_tag']) ?>')">
                                        <i class="bi bi-clipboard" style="font-size: 0.78rem;"></i>
                                    </button>
                                </div>
                                <?php if (!empty($r['previous_asset_tag'])): ?>
                                    <div class="text-secondary font-monospace" style="font-size: 0.72rem;">Prev: <?= e($r['previous_asset_tag']) ?></div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="d-flex align-items-center gap-2.5">
                                    <span class="asset-device-icon">
                                        <i class="bi <?= e($iconClass) ?>"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <a href="<?= e(url('asset', ['id' => $r['id']])) ?>" class="fw-semibold text-dark text-decoration-none d-block text-truncate">
                                            <?= e($r['name']) ?>
                                        </a>
                                        <?php if ($makeModel !== '' || !empty($r['serial_number'])): ?>
                                            <div class="small text-secondary text-truncate">
                                                <?= e($makeModel) ?>
                                                <?php if (!empty($r['serial_number'])): ?>
                                                    <?= $makeModel !== '' ? ' · ' : '' ?><span class="font-monospace">SN: <?= e($r['serial_number']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>

                            <td class="text-nowrap">
                                <span class="badge rounded-pill text-bg-light border text-dark fw-medium px-2.5 py-1">
                                    <?= e($catName) ?>
                                </span>
                            </td>

                            <td class="text-nowrap">
                                <span class="badge text-bg-dark font-monospace"><?= e($r['branch_code']) ?></span>
                            </td>

                            <td>
                                <?php if ($empName !== ''): ?>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="custodian-avatar"><?= e($initials ?: 'U') ?></span>
                                        <span class="fw-semibold text-dark small"><?= e($empName) ?></span>
                                    </div>
                                <?php else: ?>
                                    <span class="badge text-bg-light border text-secondary fw-normal">In Stock</span>
                                <?php endif; ?>
                            </td>

                            <td class="text-nowrap small">
                                <?php if ($rawCost > 0): ?>
                                    <?= \App\Controllers\AssetController::formatCurrencyDisplay($rawCost, (string)($r['currency'] ?? $baseCurrency), false) ?>
                                <?php else: ?>
                                    <span class="text-secondary">—</span>
                                <?php endif; ?>
                            </td>

                            <td class="text-nowrap"><?= status_badge($r['status']) ?></td>

                            <td class="text-end pe-3 text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= e(url('asset', ['id' => $r['id']])) ?>" class="btn btn-outline-secondary" title="View Asset Details">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="<?= e(url('asset', ['id' => $r['id'], 'edit' => 1])) ?>" class="btn btn-outline-secondary" title="Edit Asset">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a href="<?= e(url('label-sheet', ['asset_ids' => $r['id']])) ?>" target="_blank" class="btn btn-outline-secondary" title="Print Asset Label">
                                        <i class="bi bi-qr-code"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalRows > 0): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2.5 px-3">
            <div class="small text-secondary">
                Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalRows) ?></strong> of <strong><?= number_format($totalRows) ?></strong> assets
                <?php if ($totalPages > 1): ?>
                    (Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>)
                <?php endif; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav aria-label="Asset register pagination">
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('assets', array_merge($baseFilterParams, ['p' => 1]))) ?>" title="First Page">&laquo;</a>
                        </li>
                        <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('assets', array_merge($baseFilterParams, ['p' => max(1, $currentPage - 1)]))) ?>">Previous</a>
                        </li>
                        <?php
                        $startPage = max(1, $currentPage - 2);
                        $endPage   = min($totalPages, $currentPage + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e(url('assets', array_merge($baseFilterParams, ['p' => $p]))) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('assets', array_merge($baseFilterParams, ['p' => min($totalPages, $currentPage + 1)]))) ?>">Next</a>
                        </li>
                        <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="<?= e(url('assets', array_merge($baseFilterParams, ['p' => $totalPages]))) ?>" title="Last Page">&raquo;</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script>
    function changeAssetPerPage(val) {
        const hidden = document.getElementById('hiddenAssetPerPage');
        const form = document.getElementById('assetRegisterFilterForm');
        if (hidden && form) {
            hidden.value = val;
            form.submit();
        }
    }

    function copyAssetTag(btn, tag) {
        if (!navigator.clipboard) return;
        navigator.clipboard.writeText(tag).then(() => {
            const icon = btn.querySelector('i');
            if (!icon) return;
            icon.className = 'bi bi-check2 text-success';
            setTimeout(() => {
                icon.className = 'bi bi-clipboard';
            }, 1300);
        });
    }
</script>