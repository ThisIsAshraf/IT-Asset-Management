<?php

/** @var array<int, array<string, mixed>> $warranties */
/** @var array<int, array<string, mixed>> $assets */
/** @var array<int, array<string, mixed>> $branches */
/** @var int $uninsuredCount */
$warranties     = $warranties ?? [];
$assets         = $assets ?? [];
$branches       = $branches ?? [];
$uninsuredCount = (int)($uninsuredCount ?? 0);

$totalPolicies = count($warranties);
$activeCount   = 0;
$expiringCount = 0;
$expiredCount  = 0;

foreach ($warranties as $w) {
    $d = (int)($w['days_left'] ?? 0);
    if ($d < 0) {
        $expiredCount++;
    } elseif ($d <= 30) {
        $expiringCount++;
        $activeCount++;
    } else {
        $activeCount++;
    }
}
?>

<!-- Top Executive KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Total Policies</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format($totalPolicies) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Active Coverage</div>
                <div class="fs-4 fw-bold text-success"><?= number_format($activeCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Expiring &le; 30 Days</div>
                <div class="fs-4 fw-bold text-warning-emphasis"><?= number_format($expiringCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-6 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-danger">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Expired Policies</div>
                <div class="fs-4 fw-bold text-danger"><?= number_format($expiredCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl">
        <div class="card shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Uninsured Active Fleet</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format($uninsuredCount) ?></div>
                <div class="text-secondary" style="font-size: 0.72rem;">Active devices without valid warranty</div>
            </div>
        </div>
    </div>
</div>

<!-- Toolbar: Import & Export Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-secondary">
        <i class="bi bi-shield-check text-primary me-1"></i>
        Track OEM &amp; extended support contracts, expiration alerts, and bulk CSV records.
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('warranties-template')) ?>" class="btn btn-sm btn-outline-secondary bg-white">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> CSV Template
        </a>
        <button type="button" class="btn btn-sm btn-outline-primary bg-white" data-bs-toggle="modal" data-bs-target="#importWarrantyModal">
            <i class="bi bi-upload me-1"></i> Bulk Import CSV
        </button>
        <a href="<?= e(url('warranties-export-csv')) ?>" class="btn btn-sm btn-primary fw-semibold">
            <i class="bi bi-filetype-csv me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Register Asset Warranty with Searchable Asset Picker -->
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-plus-circle text-primary me-1"></i> Register Asset Warranty</span>
                <span class="badge text-bg-light border text-secondary"><?= count($assets) ?> Devices</span>
            </div>
            <div class="card-body">
                <form method="post" action="<?= url('warranty-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Search &amp; Select Asset *</label>
                        <div class="input-group input-group-sm mb-1.5">
                            <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="warrantyAssetSearchInput"
                                placeholder="Type tag, device name, or serial..."
                                oninput="filterWarrantyAssetOptions(this.value)">
                            <button type="button" class="btn btn-outline-secondary" title="Clear search"
                                onclick="document.getElementById('warrantyAssetSearchInput').value=''; filterWarrantyAssetOptions('');">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <select class="form-select form-select-sm" name="asset_id" id="warrantyAssetSelect" required>
                            <option value="">Select Asset (<?= count($assets) ?> available)...</option>
                            <?php foreach ($assets as $a): ?>
                                <?php
                                $aTag    = (string)($a['asset_tag'] ?? '');
                                $aPrev   = (string)($a['previous_asset_tag'] ?? '');
                                $aName   = (string)($a['name'] ?? '');
                                $aSerial = (string)($a['serial_number'] ?? '');
                                $aBranch = (string)($a['branch_code'] ?? '');
                                $hay     = strtolower(trim("{$aTag} {$aPrev} {$aName} {$aSerial} {$aBranch}"));
                                $label   = $aTag . ' — ' . $aName . ($aSerial !== '' ? " (SN: {$aSerial})" : '');
                                ?>
                                <option value="<?= (int)$a['id'] ?>" data-search="<?= e($hay) ?>">
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small" id="warrantyAssetMatchInfo"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Warranty Provider / OEM</label>
                        <input class="form-control form-control-sm" name="provider" placeholder="e.g. Dell ProSupport, AppleCare, Lenovo">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Policy / Service Contract #</label>
                        <input class="form-control form-control-sm font-monospace" name="policy_number" placeholder="e.g. DEL-PS-99214">
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Start Date</label>
                            <input class="form-control form-control-sm" type="date" name="start_date" id="warrantyStartDate">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Expiry Date *</label>
                            <input class="form-control form-control-sm" type="date" name="expiry_date" id="warrantyExpiryDate" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <span class="small text-secondary me-1">Quick Term:</span>
                            <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" onclick="setWarrantyYears(1)">+1 Yr</button>
                            <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" onclick="setWarrantyYears(2)">+2 Yrs</button>
                            <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" onclick="setWarrantyYears(3)">+3 Yrs</button>
                            <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" onclick="setWarrantyYears(5)">+5 Yrs</button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Coverage Terms &amp; Notes</label>
                        <textarea class="form-control form-control-sm" name="notes" rows="2" placeholder="e.g. Next business day on-site repair."></textarea>
                    </div>

                    <button class="btn btn-primary w-100 fw-semibold">
                        <i class="bi bi-shield-plus me-1"></i> Save Warranty Policy
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Searchable & Filterable Tracked Hardware Warranties -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-2.5">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="fw-bold">Tracked Hardware Warranties</span>
                    <span class="badge bg-secondary" id="warrantyVisibleCountBadge"><?= $totalPolicies ?> Policies</span>
                </div>

                <!-- Search & Status/Branch Filter Bar -->
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="warrantyTableSearch"
                                placeholder="Search tag, device, serial, provider, policy #..."
                                oninput="filterWarrantyTable()">
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <select class="form-select form-select-sm" id="warrantyBranchFilter" onchange="filterWarrantyTable()">
                            <option value="">All Branches</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= e(strtolower($b['code'])) ?>"><?= e($b['code']) ?> — <?= e($b['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <select class="form-select form-select-sm" id="warrantyStatusFilter" onchange="filterWarrantyTable()">
                            <option value="">All Statuses (<?= $totalPolicies ?>)</option>
                            <option value="active">Active (&gt; 30d) (<?= max(0, $activeCount - $expiringCount) ?>)</option>
                            <option value="expiring">Expiring &le; 30d (<?= $expiringCount ?>)</option>
                            <option value="expired">Expired (<?= $expiredCount ?>)</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="trackedWarrantiesTable">
                    <thead class="table-light">
                        <tr>
                            <th>Asset Tag</th>
                            <th>Device</th>
                            <th>Provider</th>
                            <th>Policy #</th>
                            <th>Expiry Date</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($warranties)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-5">
                                    No warranty contracts logged yet. Register a policy on the left or use <strong>Bulk Import CSV</strong>.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($warranties as $w): ?>
                            <?php
                            $days      = (int)($w['days_left'] ?? 0);
                            $stBucket  = $days < 0 ? 'expired' : ($days <= 30 ? 'expiring' : 'active');
                            $rowSearch = strtolower(trim(
                                ($w['asset_tag'] ?? '') . ' ' .
                                ($w['previous_asset_tag'] ?? '') . ' ' .
                                ($w['asset_name'] ?? '') . ' ' .
                                ($w['serial_number'] ?? '') . ' ' .
                                ($w['provider'] ?? '') . ' ' .
                                ($w['policy_number'] ?? '') . ' ' .
                                ($w['notes'] ?? '')
                            ));
                            ?>
                            <tr class="warranty-row"
                                data-search="<?= e($rowSearch) ?>"
                                data-branch="<?= e(strtolower((string)($w['branch_code'] ?? ''))) ?>"
                                data-status="<?= e($stBucket) ?>">
                                <td class="text-nowrap">
                                    <a href="<?= url('asset', ['id' => $w['asset_id']]) ?>" class="fw-bold font-monospace text-decoration-none">
                                        <?= e($w['asset_tag']) ?>
                                    </a>
                                    <?php if (!empty($w['serial_number'])): ?>
                                        <div class="small text-secondary font-monospace" style="font-size: 0.72rem;">SN: <?= e($w['serial_number']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= e($w['asset_name']) ?></div>
                                    <span class="badge text-bg-light border font-monospace"><?= e($w['branch_code']) ?></span>
                                </td>
                                <td><?= e($w['provider'] ?? 'OEM') ?></td>
                                <td class="font-monospace small"><?= e($w['policy_number'] ?? '—') ?></td>
                                <td class="text-nowrap small">
                                    <div><?= e($w['expiry_date']) ?></div>
                                    <?php if (!empty($w['start_date'])): ?>
                                        <div class="text-secondary" style="font-size: 0.72rem;">From <?= e($w['start_date']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php
                                    if ($days < 0) {
                                        echo '<span class="badge text-bg-danger">Expired (' . abs($days) . 'd ago)</span>';
                                    } elseif ($days <= 30) {
                                        echo "<span class=\"badge text-bg-warning\">{$days}d Left</span>";
                                    } else {
                                        echo '<span class="badge text-bg-success">Active (' . $days . 'd)</span>';
                                    }
                                    ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-secondary" title="Edit / Renew Policy"
                                            onclick='openEditWarrantyModal(<?= json_encode([
                                                "id"            => (int)$w["id"],
                                                "asset_tag"     => (string)$w["asset_tag"],
                                                "asset_name"    => (string)$w["asset_name"],
                                                "provider"      => (string)($w["provider"] ?? ""),
                                                "policy_number" => (string)($w["policy_number"] ?? ""),
                                                "start_date"    => (string)($w["start_date"] ?? ""),
                                                "expiry_date"   => (string)($w["expiry_date"] ?? ""),
                                                "notes"         => (string)($w["notes"] ?? ""),
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form method="post" action="<?= url('warranty-delete') ?>" class="d-inline"
                                            onsubmit="return confirm('Delete warranty policy for <?= e($w['asset_tag']) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="warranty_id" value="<?= (int)$w['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger" title="Delete Policy">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Bulk CSV Import Modal -->
<div class="modal fade" id="importWarrantyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-upload text-primary me-2"></i>Bulk Import Warranty Policies (CSV)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('warranties-import') ?>" enctype="multipart/form-data">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <p class="small text-secondary mb-3">
                        Upload a CSV containing <code>asset_tag</code> (or <code>serial_number</code>), <code>provider</code>, <code>policy_number</code>, <code>start_date</code>, <code>expiry_date</code> (YYYY-MM-DD), and <code>notes</code>. Matching asset + policy numbers are updated automatically.
                    </p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Select CSV File *</label>
                        <input type="file" class="form-control" name="csv_file" accept=".csv,text/csv" required>
                    </div>
                    <div class="d-flex justify-content-between align-items-center bg-light p-2.5 rounded border small">
                        <span>Need the exact column format?</span>
                        <a href="<?= e(url('warranties-template')) ?>" class="fw-semibold text-decoration-none">
                            <i class="bi bi-download me-1"></i> Download Template CSV
                        </a>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold">Import Warranties</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit / Renew Warranty Modal -->
<div class="modal fade" id="editWarrantyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editWarrantyModalTitle">Edit Warranty Policy</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('warranty-update') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="warranty_id" id="editWarrantyId">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Warranty Provider / OEM</label>
                        <input class="form-control form-control-sm" name="provider" id="editWarrantyProvider">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Policy / Service Contract #</label>
                        <input class="form-control form-control-sm font-monospace" name="policy_number" id="editWarrantyPolicy">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Start Date</label>
                            <input class="form-control form-control-sm" type="date" name="start_date" id="editWarrantyStart">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small">Expiry Date *</label>
                            <input class="form-control form-control-sm" type="date" name="expiry_date" id="editWarrantyExpiry" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold small">Coverage Terms &amp; Notes</label>
                        <textarea class="form-control form-control-sm" name="notes" id="editWarrantyNotes" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function filterWarrantyAssetOptions(query) {
        const q = (query || '').trim().toLowerCase();
        const select = document.getElementById('warrantyAssetSelect');
        const info = document.getElementById('warrantyAssetMatchInfo');
        if (!select) return;

        let visibleCount = 0;
        let firstMatch = null;

        Array.from(select.options).forEach((opt, idx) => {
            if (idx === 0) return;
            const hay = opt.dataset.search || opt.textContent.toLowerCase();
            const matched = (q === '' || hay.includes(q));
            opt.hidden = !matched;
            if (matched) {
                visibleCount++;
                if (!firstMatch) firstMatch = opt;
            }
        });

        if (q !== '' && firstMatch) {
            select.value = firstMatch.value;
        } else if (q === '') {
            select.value = '';
        }

        if (info) {
            info.textContent = q === '' ? '' : (visibleCount + ' matching device' + (visibleCount === 1 ? '' : 's'));
        }
    }

    function setWarrantyYears(years) {
        const startInp = document.getElementById('warrantyStartDate');
        const expInp = document.getElementById('warrantyExpiryDate');
        if (!expInp) return;

        let base = startInp && startInp.value ? new Date(startInp.value + 'T00:00:00') : new Date();
        if (startInp && !startInp.value) {
            startInp.value = base.toISOString().slice(0, 10);
        }
        base.setFullYear(base.getFullYear() + years);
        base.setDate(base.getDate() - 1);
        expInp.value = base.toISOString().slice(0, 10);
    }

    function filterWarrantyTable() {
        const q = (document.getElementById('warrantyTableSearch')?.value || '').trim().toLowerCase();
        const branch = (document.getElementById('warrantyBranchFilter')?.value || '').trim().toLowerCase();
        const status = (document.getElementById('warrantyStatusFilter')?.value || '').trim().toLowerCase();

        let shown = 0;
        document.querySelectorAll('.warranty-row').forEach(row => {
            const hay = row.dataset.search || '';
            const rBr = row.dataset.branch || '';
            const rSt = row.dataset.status || '';
            const match = (q === '' || hay.includes(q)) &&
                          (branch === '' || rBr === branch) &&
                          (status === '' || rSt === status);
            row.classList.toggle('d-none', !match);
            if (match) shown++;
        });

        const badge = document.getElementById('warrantyVisibleCountBadge');
        if (badge) {
            badge.textContent = shown + ' ' + (shown === 1 ? 'Policy' : 'Policies');
        }
    }

    function openEditWarrantyModal(data) {
        document.getElementById('editWarrantyModalTitle').textContent = 'Edit Warranty: ' + data.asset_tag + ' (' + data.asset_name + ')';
        document.getElementById('editWarrantyId').value = data.id;
        document.getElementById('editWarrantyProvider').value = data.provider || '';
        document.getElementById('editWarrantyPolicy').value = data.policy_number || '';
        document.getElementById('editWarrantyStart').value = data.start_date || '';
        document.getElementById('editWarrantyExpiry').value = data.expiry_date || '';
        document.getElementById('editWarrantyNotes').value = data.notes || '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editWarrantyModal')).show();
    }
</script>