<?php

/** @var array<int, array<string, mixed>> $warranties */
/** @var array<int, array<string, mixed>> $assets */
$warranties = $warranties ?? [];
$assets     = $assets ?? [];
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Register Asset Warranty</div>
            <div class="card-body">
                <form method="post" action="<?= url('warranty-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Asset</label>
                        <select class="form-select" name="asset_id" required>
                            <option value="">Select Asset...</option>
                            <?php foreach ($assets as $a): ?>
                                <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Warranty Provider / OEM</label>
                        <input class="form-control" name="provider" placeholder="e.g. Dell ProSupport, AppleCare">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Policy / Service Contract #</label>
                        <input class="form-control font-monospace" name="policy_number" placeholder="e.g. DEL-PS-99214">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Start Date</label>
                        <input class="form-control" type="date" name="start_date">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Expiry Date</label>
                        <input class="form-control" type="date" name="expiry_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Coverage Terms &amp; Notes</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="e.g. Next business day on-site repair."></textarea>
                    </div>
                    <button class="btn btn-primary w-100">Save Warranty Policy</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Tracked Hardware Warranties</span>
                <span class="badge bg-secondary"><?= count($warranties) ?> Policies</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Asset Tag</th>
                            <th>Device</th>
                            <th>Provider</th>
                            <th>Policy #</th>
                            <th>Expiry Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($warranties)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">No warranty contracts logged yet.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($warranties as $w): ?>
                            <tr>
                                <td><a href="<?= url('asset', ['id' => $w['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($w['asset_tag']) ?></a></td>
                                <td><?= e($w['asset_name']) ?> <span class="badge text-bg-light border font-monospace"><?= e($w['branch_code']) ?></span></td>
                                <td><?= e($w['provider'] ?? 'OEM') ?></td>
                                <td class="font-monospace small"><?= e($w['policy_number'] ?? '—') ?></td>
                                <td><?= e($w['expiry_date']) ?></td>
                                <td>
                                    <?php
                                    $days = (int)$w['days_left'];
                                    if ($days < 0) {
                                        echo '<span class="badge text-bg-danger">Expired</span>';
                                    } elseif ($days <= 30) {
                                        echo "<span class=\"badge text-bg-warning\">{$days}d Left</span>";
                                    } else {
                                        echo '<span class="badge text-bg-success">Active</span>';
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>