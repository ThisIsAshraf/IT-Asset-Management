<?php

/** @var array<int, array<string, mixed>> $branches */
$branches   = $branches ?? [];
$baseCurr   = \App\Controllers\SettingsController::getBaseCurrency();
$currencies = array_keys(\App\Controllers\SettingsController::getCurrencyRates());

foreach ($branches as $br) {
    $existingIso = strtoupper(trim((string)($br['currency_code'] ?? '')));
    if ($existingIso !== '' && !in_array($existingIso, $currencies, true)) {
        $currencies[] = $existingIso;
    }
}
if (empty($currencies)) {
    $currencies = [$baseCurr];
}
?>
<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Add New Branch</div>
            <div class="card-body">
                <form method="post" action="<?= url('branch-create') ?>">
                    <?= csrf_field() ?>
                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label">Branch Code (3-4 Letters)</label>
                            <input class="form-control text-uppercase" name="code" placeholder="e.g. DHK, NYC, MNL" maxlength="8" required>
                        </div>
                        <div class="col-5">
                            <label class="form-label">Local Currency</label>
                            <select class="form-select font-monospace" name="currency_code">
                                <?php foreach ($currencies as $iso): ?>
                                    <option value="<?= e($iso) ?>" <?= $iso === $baseCurr ? 'selected' : '' ?>><?= e($iso) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-text">
                                Currencies are loaded dynamically from <a href="<?= e(url('settings', ['tab' => 'currency'])) ?>">Site Settings &rarr; Currency &amp; Rates</a>.
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Branch Name</label>
                        <input class="form-control" name="name" placeholder="e.g. Dhaka Office" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Country</label>
                        <input class="form-control" name="country" placeholder="e.g. Bangladesh" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">City</label>
                        <input class="form-control" name="city" placeholder="e.g. Dhaka" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Office Address (Optional)</label>
                        <textarea class="form-control" name="address" rows="2"></textarea>
                    </div>
                    <button class="btn btn-primary w-100">Save Branch</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Registered Office Locations</span>
                <span class="badge bg-secondary"><?= count($branches) ?> Branches</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Location</th>
                            <th>Local Currency</th>
                            <th>Assets</th>
                            <th>Staff</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($branches as $b): ?>
                            <?php $bCurr = strtoupper((string)($b['currency_code'] ?? $baseCurr)) ?: $baseCurr; ?>
                            <tr>
                                <td><span class="badge text-bg-dark font-monospace"><?= e($b['code']) ?></span></td>
                                <td class="fw-semibold"><?= e($b['name']) ?></td>
                                <td><?= e($b['city']) ?>, <?= e($b['country']) ?></td>
                                <td>
                                    <form method="post" action="<?= url('branch-currency') ?>" class="d-flex align-items-center gap-1">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                                        <select name="currency_code" class="form-select form-select-sm font-monospace" style="width: 86px;" onchange="this.form.submit()">
                                            <?php foreach ($currencies as $iso): ?>
                                                <option value="<?= e($iso) ?>" <?= $bCurr === $iso ? 'selected' : '' ?>><?= e($iso) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= $b['asset_count'] ?></span></td>
                                <td><span class="badge bg-light text-dark border"><?= $b['employee_count'] ?></span></td>
                                <td>
                                    <?= $b['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                </td>
                                <td>
                                    <form method="post" action="<?= url('branch-toggle') ?>" onsubmit="return confirm('Change status for this branch?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                        <button class="btn btn-sm btn-outline-secondary">
                                            <?= $b['is_active'] ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>