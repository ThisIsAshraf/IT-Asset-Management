<?php

/**
 * @var array $branches
 * @var array $categories
 * @var array $rows
 * @var float $totalCost
 * @var int $availCount
 * @var int $assignCount
 * @var string $filterQuery
 */
?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="reports">
            <div class="col-md-3">
                <label class="form-label small">Search Keyword</label>
                <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Tag, name, serial, staff...">
            </div>
            <div class="col-md-2">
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
            <div class="col-md-2">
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
            <div class="col-md-2">
                <label class="form-label small">Status</label>
                <select class="form-select form-select-sm" name="status">
                    <option value="">All Statuses</option>
                    <?php foreach (['available' => 'Available', 'assigned' => 'Assigned', 'maintenance' => 'Maintenance', 'retired' => 'Retired', 'missing' => 'Missing'] as $k => $label): ?>
                        <option value="<?= $k ?>" <?= (($_GET['status'] ?? '') === $k) ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-sm btn-primary w-100">Filter</button>
                <a class="btn btn-sm btn-outline-secondary" href="<?= url('reports') ?>">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card metric shadow-sm">
            <div class="card-body">
                <div class="text-secondary small">Filtered Assets</div>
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

<div class="d-flex justify-content-between align-items-center mb-3">
    <span class="fw-bold">Report Results (<?= count($rows) ?> records)</span>
    <div class="d-flex gap-2">
        <a class="btn btn-sm btn-outline-dark" href="<?= url('label-sheet') . '&' . $filterQuery ?>" target="_blank">Print Label Sheet</a>
        <a class="btn btn-sm btn-outline-primary" href="<?= url('export-csv') . '&' . $filterQuery ?>">Download CSV</a>
        <a class="btn btn-sm btn-primary" href="<?= url('export-pdf') . '&' . $filterQuery ?>">Download PDF Report</a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Asset ID</th>
                    <th>Device Name</th>
                    <th>Category</th>
                    <th>Branch</th>
                    <th>Serial Number</th>
                    <th>Assigned To</th>
                    <th>Unit Cost</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-4">No assets match your search or filter criteria.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><span class="font-monospace fw-bold"><?= e($r['asset_tag']) ?></span></td>
                        <td><?= e($r['name']) ?></td>
                        <td><?= e($r['category']) ?></td>
                        <td><span class="badge text-bg-light border font-monospace"><?= e($r['branch_code']) ?></span></td>
                        <td class="font-monospace small"><?= e($r['serial_number'] ?? '—') ?></td>
                        <td>
                            <?php if (!empty($r['assigned_to'])): ?>
                                <span class="fw-semibold"><?= e($r['assigned_to']) ?></span>
                            <?php else: ?>
                                <span class="text-secondary">In Stock</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $r['unit_cost'] ? e($r['currency'] . ' ' . number_format((float)$r['unit_cost'], 2)) : '—' ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>