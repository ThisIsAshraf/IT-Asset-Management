<?php

/** @var array<int, array<string, mixed>> $rows */
$rows = $rows ?? [];
?>
<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
        <span>All Inter-Branch &amp; Custody Transfers</span>
        <span class="badge bg-secondary"><?= count($rows) ?> Transfers</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Asset Tag &amp; Device</th>
                    <th>Branch Route</th>
                    <th>Custody Route</th>
                    <th>Reason</th>
                    <th>Transferred By</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-4">No transfer activity recorded yet.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e($r['transfer_date']) ?></td>
                        <td>
                            <a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a>
                            <div class="small text-secondary"><?= e($r['asset_name']) ?></div>
                        </td>
                        <td>
                            <span class="badge text-bg-light border font-monospace"><?= e($r['from_code']) ?></span>
                            →
                            <span class="badge text-bg-dark font-monospace"><?= e($r['to_code']) ?></span>
                        </td>
                        <td>
                            <?= e($r['from_emp'] ?? 'In Stock') ?>
                            →
                            <strong><?= e($r['to_emp'] ?? 'In Stock') ?></strong>
                        </td>
                        <td><?= e($r['reason'] ?? '—') ?></td>
                        <td><?= e($r['user_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>