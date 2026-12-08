<?php

/** @var array<int, array<string, mixed>> $warranties */
/** @var array<int, array<string, mixed>> $assets */
/** @var array<int, array<string, mixed>> $branches */
/** @var int $uninsuredCount */
/** @var int $poEligibleCount */
/** @var int $totalPolicies */
/** @var int $activeCount */
/** @var int $expiringCount */
/** @var int $expiredCount */
/** @var string $activeTab */
/** @var array<string, int> $tabCounts */
/** @var string $search */
/** @var string $branchFilter */
/** @var string $statusFilter */
/** @var int $filteredTotal */
/** @var int $currentPage */
/** @var int $totalPages */
/** @var int $perPage */
$warranties      = $warranties ?? [];
$assets          = $assets ?? [];
$branches        = $branches ?? [];
$uninsuredCount  = (int)($uninsuredCount ?? 0);
$poEligibleCount = (int)($poEligibleCount ?? 0);
$totalPolicies   = (int)($totalPolicies ?? count($warranties));
$activeCount     = (int)($activeCount ?? 0);
$expiringCount   = (int)($expiringCount ?? 0);
$expiredCount    = (int)($expiredCount ?? 0);
$activeTab       = (string)($activeTab ?? 'all');
$tabCounts       = $tabCounts ?? [];
$search          = (string)($search ?? '');
$branchFilter    = (string)($branchFilter ?? '');
$statusFilter    = (string)($statusFilter ?? '');
$filteredTotal   = (int)($filteredTotal ?? count($warranties));
$currentPage     = max(1, (int)($currentPage ?? 1));
$totalPages      = max(1, (int)($totalPages ?? 1));
$perPage         = max(10, (int)($perPage ?? 20));
$isSuperAdmin    = (string)(\App\Auth::user()['role'] ?? '') === 'Super Admin';
$wRules          = \App\Services\WarrantySyncService::getWarrantyRules();
$wTabs           = \App\Services\WarrantySyncService::TABS;

$buildTabUrl = static function (array $overrides = []) use ($activeTab, $search, $branchFilter, $statusFilter, $perPage): string {
    $params = array_merge([
        'wtab'     => $activeTab,
        'q'        => $search !== '' ? $search : null,
        'branch'   => $branchFilter !== '' ? $branchFilter : null,
        'status'   => $statusFilter !== '' ? $statusFilter : null,
        'per_page' => $perPage !== 20 ? $perPage : null,
    ], $overrides);

    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== null && $v !== '' && !($k === 'wtab' && $v === 'all') && !($k === 'wp' && (int)$v <= 1)) {
            $clean[$k] = $v;
        }
    }
    return url('warranties', $clean);
};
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

<!-- Toolbar: Sync from POs, Configure Rules, Import & Export Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-secondary">
        <i class="bi bi-shield-check text-primary me-1"></i>
        Auto-sync warranties from PO-linked assets (Laptops: <?= (int)($wRules['laptop_months'] / 12) ?>y + Adapter: <?= (int)($wRules['laptop_adapter_months'] / 12) ?>y, Monitors: <?= (int)($wRules['monitor_months'] / 12) ?>y, Peripherals: <?= (int)($wRules['headphone_months'] / 12) ?>y).
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-sm btn-success fw-semibold" data-bs-toggle="modal" data-bs-target="#syncPoWarrantyModal">
            <i class="bi bi-arrow-repeat me-1"></i> Auto-Fetch from POs
            <?php if ($poEligibleCount > 0): ?>
                <span class="badge bg-light text-success ms-1"><?= $poEligibleCount ?> New</span>
            <?php endif; ?>
        </button>
        <a href="<?= e(url('settings', ['tab' => 'templates', 'form' => 'warranty_rules'])) ?>" class="btn btn-sm btn-outline-secondary bg-white">
            <i class="bi bi-sliders me-1"></i> Warranty Rules
        </a>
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
    <!-- Left Column: Register Asset Warranty with Auto-Fill from PO -->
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
                                placeholder="Type tag, device name, PO #, or serial..."
                                oninput="filterWarrantyAssetOptions(this.value)">
                            <button type="button" class="btn btn-outline-secondary" title="Clear search"
                                onclick="document.getElementById('warrantyAssetSearchInput').value=''; filterWarrantyAssetOptions('');">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <select class="form-select form-select-sm" name="asset_id" id="warrantyAssetSelect" onchange="autoFillWarrantyFromAsset(this)" required>
                            <option value="">Select Asset (<?= count($assets) ?> available)...</option>
                            <?php foreach ($assets as $a): ?>
                                <?php
                                $aTag    = (string)($a['asset_tag'] ?? '');
                                $aPrev   = (string)($a['previous_asset_tag'] ?? '');
                                $aName   = (string)($a['name'] ?? '');
                                $aCat    = (string)($a['category_name'] ?? '');
                                $aBrand  = \App\Services\AllocationFormService::normalizeBrand((string)($a['manufacturer'] ?? ''));
                                $aSerial = (string)($a['serial_number'] ?? '');
                                $aBranch = (string)($a['branch_code'] ?? '');
                                $aPo     = (string)($a['po_number'] ?? '');
                                $aVendor = (string)($a['vendor_name'] ?? '');
                                $aStart  = (string)($a['po_purchase_date'] ?? '');
                                $aMonths = \App\Services\WarrantySyncService::resolveMonthsForCategory($aCat);
                                $hay     = strtolower(trim("{$aTag} {$aPrev} {$aName} {$aCat} {$aSerial} {$aBranch} {$aPo}"));
                                $label   = $aTag . ' — ' . $aName . ($aPo !== '' ? " [{$aPo}]" : '') . ($aSerial !== '' ? " (SN: {$aSerial})" : '');
                                ?>
                                <option value="<?= (int)$a['id'] ?>"
                                    data-search="<?= e($hay) ?>"
                                    data-brand="<?= e($aBrand) ?>"
                                    data-vendor="<?= e($aVendor) ?>"
                                    data-po="<?= e($aPo) ?>"
                                    data-start="<?= e($aStart) ?>"
                                    data-months="<?= (int)$aMonths ?>"
                                    data-category="<?= e($aCat) ?>">
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small" id="warrantyAssetMatchInfo"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Warranty Provider / OEM</label>
                        <input class="form-control form-control-sm" name="provider" id="warrantyProviderInput" placeholder="e.g. Dell ProSupport, Lenovo, Acer">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Policy / PO Contract #</label>
                        <input class="form-control form-control-sm font-monospace" name="policy_number" id="warrantyPolicyInput" placeholder="e.g. NSG-PO-2026-0001">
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
                        <textarea class="form-control form-control-sm" name="notes" id="warrantyNotesInput" rows="2" placeholder="e.g. Next business day on-site repair."></textarea>
                    </div>

                    <button class="btn btn-primary w-100 fw-semibold">
                        <i class="bi bi-shield-plus me-1"></i> Save Warranty Policy
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Categorized, Searchable & Paginated Tracked Hardware Warranties -->
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <!-- Category Separation Tabs -->
            <div class="card-header bg-white pt-2.5 pb-0 px-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="fw-bold">Tracked Hardware Warranties</span>
                    <span class="badge bg-secondary"><?= number_format($filteredTotal) ?> Matching Policies</span>
                </div>

                <ul class="nav nav-tabs card-header-tabs flex-nowrap overflow-auto" style="border-bottom: none;">
                    <?php foreach ($wTabs as $tKey => $tMeta): ?>
                        <?php
                        $isTabActive = ($activeTab === $tKey);
                        $tCount      = (int)($tabCounts[$tKey] ?? 0);
                        $tabHref     = $buildTabUrl(['wtab' => $tKey, 'wp' => 1]);
                        ?>
                        <li class="nav-item">
                            <a class="nav-link py-2 px-3 small fw-semibold text-nowrap <?= $isTabActive ? 'active text-primary' : 'text-secondary' ?>"
                                href="<?= e($tabHref) ?>">
                                <i class="bi <?= e($tMeta['icon']) ?> me-1"></i>
                                <?= e($tMeta['label']) ?>
                                <span class="badge rounded-pill ms-1 <?= $isTabActive ? 'text-bg-primary' : 'text-bg-light border text-secondary' ?>">
                                    <?= number_format($tCount) ?>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- Server-Side Search & Status/Branch Filter Bar -->
            <div class="card-body bg-light border-top border-bottom py-2.5 px-3">
                <form method="get" class="row g-2 align-items-center">
                    <input type="hidden" name="page" value="warranties">
                    <input type="hidden" name="wtab" value="<?= e($activeTab) ?>">
                    <div class="col-12 col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" name="q" value="<?= e($search) ?>"
                                placeholder="Search tag, device, serial, provider, PO #...">
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <select class="form-select form-select-sm" name="branch" onchange="this.form.submit()">
                            <option value="">All Branches</option>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= e(strtolower($b['code'])) ?>" <?= strtolower($branchFilter) === strtolower($b['code']) ? 'selected' : '' ?>>
                                    <?= e($b['code']) ?> — <?= e($b['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
                            <option value="">All Status</option>
                            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active (&gt;30d)</option>
                            <option value="expiring" <?= $statusFilter === 'expiring' ? 'selected' : '' ?>>Expiring &le;30d</option>
                            <option value="expired" <?= $statusFilter === 'expired' ? 'selected' : '' ?>>Expired</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                        <?php if ($search !== '' || $branchFilter !== '' || $statusFilter !== ''): ?>
                            <a href="<?= e(url('warranties', $activeTab !== 'all' ? ['wtab' => $activeTab] : [])) ?>" class="btn btn-sm btn-outline-secondary" title="Clear filters">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="trackedWarrantiesTable">
                    <thead class="table-light">
                        <tr>
                            <th>Asset Tag</th>
                            <th>Device</th>
                            <th>Provider</th>
                            <th>Policy / PO #</th>
                            <th>Expiry Date</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($warranties)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-5">
                                    No warranty contracts found in <strong><?= e($wTabs[$activeTab]['label'] ?? 'this category') ?></strong>.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($warranties as $w): ?>
                            <?php
                            $days      = (int)($w['days_left'] ?? 0);
                            $isAdapter = str_ends_with((string)($w['policy_number'] ?? ''), '-ADAPTER')
                                || str_contains(strtolower((string)($w['notes'] ?? '')), 'charging adapter');
                            ?>
                            <tr>
                                <td class="text-nowrap">
                                    <a href="<?= url('asset', ['id' => $w['asset_id']]) ?>" class="fw-bold font-monospace text-decoration-none">
                                        <?= e($w['asset_tag']) ?>
                                    </a>
                                    <?php if (!empty($w['serial_number'])): ?>
                                        <div class="small text-secondary font-monospace" style="font-size: 0.72rem;">SN: <?= e($w['serial_number']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-medium">
                                        <?= e($w['asset_name']) ?>
                                        <?php if ($isAdapter): ?>
                                            <span class="badge text-bg-info text-dark ms-1">Charging Adapter</span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="badge text-bg-light border font-monospace"><?= e($w['branch_code']) ?></span>
                                    <?php if (!empty($w['category_name'])): ?>
                                        <span class="badge text-bg-light border text-secondary"><?= e($w['category_name']) ?></span>
                                    <?php endif; ?>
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
                                        <?php if ($isSuperAdmin): ?>
                                            <form method="post" action="<?= url('warranty-delete') ?>" class="d-inline"
                                                onsubmit="return confirm('Delete warranty policy for <?= e($w['asset_tag']) ?>?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="warranty_id" value="<?= (int)$w['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger" title="Delete Policy (Super Admin Only)">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2.5">
                    <span class="small text-secondary">
                        Showing page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong> (<?= number_format($filteredTotal) ?> policies in <?= e($wTabs[$activeTab]['label'] ?? 'All') ?>)
                    </span>
                    <div class="btn-group btn-group-sm">
                        <a href="<?= e($buildTabUrl(['wp' => max(1, $currentPage - 1)])) ?>"
                            class="btn btn-outline-secondary <?= $currentPage <= 1 ? 'disabled' : '' ?>">Previous</a>
                        <a href="<?= e($buildTabUrl(['wp' => min($totalPages, $currentPage + 1)])) ?>"
                            class="btn btn-outline-secondary <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">Next</a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Auto-Fetch Warranties from Purchase Orders Modal -->
<div class="modal fade" id="syncPoWarrantyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-arrow-repeat text-success me-2"></i>Auto-Fetch Warranties from Purchase Orders</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('warranties-sync-po') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <p class="small text-secondary mb-3">
                        Scans all PO-linked hardware assets and automatically registers warranty policies using their PO purchase date, vendor/OEM, and Admin Panel category terms:
                    </p>
                    <ul class="small mb-3">
                        <li><strong>Laptops:</strong> <?= (int)$wRules['laptop_months'] ?> months (<?= round($wRules['laptop_months'] / 12, 1) ?> yrs)</li>
                        <li><strong>Laptop Charging Adapters:</strong> <?= (int)$wRules['laptop_adapter_months'] ?> months (<?= round($wRules['laptop_adapter_months'] / 12, 1) ?> yr)</li>
                        <li><strong>Monitors / Displays:</strong> <?= (int)$wRules['monitor_months'] ?> months (<?= round($wRules['monitor_months'] / 12, 1) ?> yrs)</li>
                        <li><strong>Headphones &amp; Keyboards/Mice:</strong> <?= (int)$wRules['headphone_months'] ?> months (<?= round($wRules['headphone_months'] / 12, 1) ?> yr)</li>
                    </ul>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="syncIncludeAdapter" name="include_laptop_adapter" value="1" <?= $wRules['include_laptop_adapter'] ? 'checked' : '' ?>>
                        <label class="form-check-label small fw-semibold" for="syncIncludeAdapter">
                            Also create separate 1-Year Charging Adapter warranty policies for Laptops
                        </label>
                    </div>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="syncOverwriteExisting" name="overwrite_existing" value="1">
                        <label class="form-check-label small fw-semibold" for="syncOverwriteExisting">
                            Recalculate &amp; overwrite dates on already synced PO warranties
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-success fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> Run PO Warranty Sync Now
                    </button>
                </div>
            </form>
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
    function addMonthsToIso(isoDate, months) {
        const dt = new Date(isoDate + 'T00:00:00');
        if (isNaN(dt.getTime())) return '';
        dt.setMonth(dt.getMonth() + months);
        dt.setDate(dt.getDate() - 1);
        return dt.toISOString().slice(0, 10);
    }

    function autoFillWarrantyFromAsset(selectEl) {
        const opt = selectEl?.options?.[selectEl.selectedIndex];
        if (!opt || !opt.value) return;

        const brand = opt.dataset.brand || '';
        const vendor = opt.dataset.vendor || '';
        const po = opt.dataset.po || '';
        const start = opt.dataset.start || '';
        const months = parseInt(opt.dataset.months || '12', 10);
        const cat = opt.dataset.category || '';

        const provInp = document.getElementById('warrantyProviderInput');
        const polInp = document.getElementById('warrantyPolicyInput');
        const startInp = document.getElementById('warrantyStartDate');
        const expInp = document.getElementById('warrantyExpiryDate');
        const notesInp = document.getElementById('warrantyNotesInput');

        if (provInp) {
            provInp.value = brand ? (vendor ? `${brand} (${vendor})` : `${brand} OEM`) : vendor;
        }
        if (polInp && po) {
            polInp.value = po;
        }
        if (startInp && start) {
            startInp.value = start;
        }
        if (expInp && start && months > 0) {
            expInp.value = addMonthsToIso(start, months);
        }
        if (notesInp && po) {
            notesInp.value = `${cat} warranty linked to ${po} (${months} months coverage).`;
        }
    }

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
            autoFillWarrantyFromAsset(select);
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