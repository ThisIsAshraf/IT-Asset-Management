<?php

/**
 * @var array $rows
 * @var string $search
 */
?>
<div class="d-flex justify-content-between mb-3">
    <form class="d-flex gap-2">
        <input type="hidden" name="page" value="assets">
        <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search asset ID, serial, employee...">
        <button class="btn btn-outline-secondary">Search</button>
    </form>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary" href="<?= url('import') ?>">Bulk Import</a>
        <a class="btn btn-primary" href="<?= url('asset-create') ?>">Add Asset</a>
    </div>
</div>
<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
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
                        <td><a href="<?= url('asset', ['id' => $r['id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a></td>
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