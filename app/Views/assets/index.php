<?php

/** @var array<int, array<string, mixed>> $rows */
/** @var array<int, array<string, mixed>> $branches */
/** @var string $search */
/** @var string $statusFilter */
/** @var int $branchFilter */
/** @var int $totalRows */
/** @var int $totalPages */
/** @var int $currentPage */
/** @var int $perPage */
/** @var int $offset */
/** @var array<string, string> $baseFilterParams */

$rows             = $rows ?? [];
$branches         = $branches ?? [];
$search           = $search ?? '';
$statusFilter     = $statusFilter ?? '';
$branchFilter     = (int)($branchFilter ?? 0);
$totalRows        = (int)($totalRows ?? count($rows));
$totalPages       = (int)($totalPages ?? 1);
$currentPage      = (int)($currentPage ?? 1);
$perPage          = (int)($perPage ?? 50);
$offset           = (int)($offset ?? 0);
$baseFilterParams = $baseFilterParams ?? [];
?>
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-stretch align-items-lg-center gap-2 mb-3">
    <form class="d-flex flex-wrap gap-2 flex-grow-1" style="max-width: 780px;">
        <input type="hidden" name="page" value="assets">
        <input class="form-control flex-grow-1" style="min-width: 220px;" name="q" value="<?= e($search) ?>" placeholder="Search asset ID, legacy tag, serial, employee...">
        <select class="form-select" name="branch_id" style="max-width: 155px;">
            <option value="">All Branches</option>
            <?php foreach ($branches as $b): ?>
                <option value="<?= (int)$b['id'] ?>" <?= $branchFilter === (int)$b['id'] ? 'selected' : '' ?>>
                    <?= e($b['code']) ?> — <?= e($b['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select class="form-select" name="status" style="max-width: 155px;">
            <option value="">All Statuses</option>
            <?php foreach (['available', 'assigned', 'maintenance', 'retired', 'missing'] as $st): ?>
                <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-outline-secondary">Filter</button>
        <?php if ($search !== '' || $statusFilter !== '' || $branchFilter > 0): ?>
            <a class="btn btn-outline-danger" href="<?= e(url('assets')) ?>">Reset</a>
        <?php endif; ?>
    </form>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge bg-light text-dark border py-2 px-3"><?= number_format($totalRows) ?> Asset<?= $totalRows === 1 ? '' : 's' ?></span>
        <a class="btn btn-outline-primary flex-fill flex-md-grow-0" href="<?= e(url('import')) ?>">Bulk Import</a>
        <a class="btn btn-primary flex-fill flex-md-grow-0" href="<?= e(url('asset-create')) ?>">Add Asset</a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Asset ID</th>
                    <th>Name</th>
                    <th>Category</th>
                    <th>Branch</th>
                    <th>Assigned To</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-4">No assets matched your search or filter criteria.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="text-nowrap">
                                <a href="<?= e(url('asset', ['id' => $r['id']])) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a>
                                <?php if (!empty($r['previous_asset_tag'])): ?>
                                    <div class="small text-secondary font-monospace">Prev: <?= e($r['previous_asset_tag']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($r['name']) ?></td>
                            <td><?= e($r['category']) ?></td>
                            <td><?= e($r['branch_code']) ?></td>
                            <td><?= e($r['employee'] ?? '—') ?></td>
                            <td><?= status_badge($r['status']) ?></td>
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