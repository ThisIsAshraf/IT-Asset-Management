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
$perPage          = (int)($perPage ?? 50);
$offset           = (int)($offset ?? 0);
$baseFilterParams = $baseFilterParams ?? [];

$hasActiveFilters = ($search !== '' || $statusFilter !== '' || $branchFilter > 0 || $categoryFilter > 0);
$csvExportUrl     = url('export-csv', array_merge(['report_type' => 'register'], $baseFilterParams));
?>

<!-- Top Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-white text-dark border py-2 px-3 shadow-sm">
            <i class="bi bi-hdd-stack text-primary me-1"></i>
            <strong><?= number_format($totalRows) ?></strong> Asset<?= $totalRows === 1 ? '' : 's' ?>
        </span>
        <?php if ($hasActiveFilters): ?>
            <span class="badge text-bg-info py-2 px-2">Filtered View</span>
        <?php endif; ?>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2">
        <a class="btn btn-sm btn-outline-secondary" href="<?= e($csvExportUrl) ?>" title="Download filtered assets as CSV">
            <i class="bi bi-filetype-csv me-1"></i> Export CSV
        </a>
        <a class="btn btn-sm btn-outline-primary" href="<?= e(url('import')) ?>">
            <i class="bi bi-upload me-1"></i> Bulk Import
        </a>
        <a class="btn btn-sm btn-primary" href="<?= e(url('asset-create')) ?>">
            <i class="bi bi-plus-lg me-1"></i> Add Asset
        </a>
    </div>
</div>

<!-- Search & Multi-Filter Card -->
<div class="card shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="assets">

            <div class="col-12 col-md-6 col-xl-4">
                <label class="form-label small text-secondary mb-1">Search Register</label>
                <input class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Asset ID, legacy tag, name, serial, model, staff...">
            </div>

            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label small text-secondary mb-1">Asset Type</label>
                <select class="form-select form-select-sm" name="category_id">
                    <option value="">All Asset Types</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $categoryFilter === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-3 col-xl-2">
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

            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label small text-secondary mb-1">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="">All Statuses</option>
                    <?php foreach (['available', 'assigned', 'maintenance', 'retired', 'missing'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-8 col-xl-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary w-100">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <?php if ($hasActiveFilters): ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('assets')) ?>" title="Clear all filters">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Asset Register Table -->
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Asset ID</th>
                    <th>Device / Asset Name</th>
                    <th>Asset Type</th>
                    <th>Branch</th>
                    <th>Assigned To</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-5">
                            <i class="bi bi-laptop fs-3 d-block mb-2"></i>
                            No assets matched your search or filter criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php $makeModel = trim(($r['manufacturer'] ?? '') . ' ' . ($r['model'] ?? '')); ?>
                        <tr>
                            <td class="text-nowrap">
                                <a href="<?= e(url('asset', ['id' => $r['id']])) ?>" class="fw-bold font-monospace text-decoration-none"><?= e($r['asset_tag']) ?></a>
                                <?php if (!empty($r['previous_asset_tag'])): ?>
                                    <div class="small text-secondary font-monospace">Prev: <?= e($r['previous_asset_tag']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-medium"><?= e($r['name']) ?></div>
                                <?php if ($makeModel !== '' || !empty($r['serial_number'])): ?>
                                    <div class="small text-secondary">
                                        <?= e($makeModel) ?>
                                        <?php if (!empty($r['serial_number'])): ?>
                                            <?= $makeModel !== '' ? ' · ' : '' ?><span class="font-monospace">SN: <?= e($r['serial_number']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge text-bg-light border text-dark fw-normal"><?= e($r['category']) ?></span>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge text-bg-light border font-monospace"><?= e($r['branch_code']) ?></span>
                            </td>
                            <td>
                                <?php if (!empty($r['employee'])): ?>
                                    <span class="fw-semibold"><?= e($r['employee']) ?></span>
                                <?php else: ?>
                                    <span class="text-secondary">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?= status_badge($r['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small text-secondary">
                Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalRows) ?></strong> of <strong><?= number_format($totalRows) ?></strong> assets (Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>)
            </div>
            <nav aria-label="Asset register pagination">
                <ul class="pagination pagination-sm mb-0">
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
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>