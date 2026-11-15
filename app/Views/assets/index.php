<?php

/** @var array<int, array<string, mixed>> $rows */
/** @var string $search */
$rows   = $rows ?? [];
$search = $search ?? '';
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-2 mb-3">
    <form class="d-flex gap-2 flex-grow-1" style="max-width: 480px;">
        <input type="hidden" name="page" value="assets">
        <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search asset ID, legacy tag, serial, employee...">
        <button class="btn btn-outline-secondary">Search</button>
    </form>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-primary flex-fill flex-md-grow-0" href="<?= url('import') ?>">Bulk Import</a>
        <a class="btn btn-primary flex-fill flex-md-grow-0" href="<?= url('asset-create') ?>">Add Asset</a>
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
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="text-nowrap">
                            <a href="<?= url('asset', ['id' => $r['id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a>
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
            </tbody>
        </table>
    </div>
</div>