<?php

/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, array<string, array<int, array<string, mixed>>>> $activityMap */
/** @var array<int, array<string, mixed>> $branches */
$vendors     = $vendors ?? [];
$activityMap = $activityMap ?? [];
$branches    = $branches ?? [];

$totalVendors   = count($vendors);
$activeVendors  = 0;
$totalOrders    = 0;
$totalPoSpend   = 0.0;
$totalOpenWos   = 0.0;

foreach ($vendors as $v) {
    if ((int)($v['is_active'] ?? 1) === 1) {
        $activeVendors++;
    }
    $totalOrders  += (int)($v['po_count'] ?? 0) + (int)($v['wo_count'] ?? 0);
    $totalPoSpend += (float)($v['po_spend'] ?? 0);
    $totalOpenWos += (float)($v['open_wo_spend'] ?? 0);
}
$baseCurr = function_exists('base_currency') ? base_currency() : 'BDT';
?>

<!-- Top Executive KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Total Registered Vendors</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format($totalVendors) ?> <span class="fs-6 fw-normal text-success">(<?= $activeVendors ?> active)</span></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Linked WOs &amp; POs</div>
                <div class="fs-4 fw-bold text-primary"><?= number_format($totalOrders) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Open Work Orders (Pending PO)</div>
                <div class="fs-4 fw-bold text-warning-emphasis"><?= e($baseCurr) ?> <?= number_format($totalOpenWos, 0) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Cumulative PO Spend</div>
                <div class="fs-4 fw-bold text-info-emphasis"><?= e($baseCurr) ?> <?= number_format($totalPoSpend, 0) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Action Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-secondary">
        <i class="bi bi-shop text-primary me-1"></i>
        Manage hardware suppliers, service partners, branch assignments, payment terms, and duplicate vendor consolidation.
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (count($vendors) >= 2): ?>
            <button type="button" class="btn btn-sm btn-outline-warning text-dark bg-white" data-bs-toggle="modal" data-bs-target="#mergeVendorModal">
                <i class="bi bi-intersect me-1"></i> Merge Duplicate Vendor
            </button>
        <?php endif; ?>
        <a href="<?= e(url('vendors-export-csv')) ?>" class="btn btn-sm btn-outline-secondary bg-white">
            <i class="bi bi-filetype-csv me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Register Supplier / Vendor -->
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 fw-bold">
                <i class="bi bi-plus-circle text-primary me-1"></i> Register Hardware Supplier / Vendor
            </div>
            <div class="card-body">
                <form method="post" action="<?= url('vendor-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-2.5">
                        <label class="form-label fw-semibold small mb-1">Vendor Company Name *</label>
                        <input class="form-control form-control-sm" name="name" placeholder="e.g. Enterprise IT Solutions Ltd." required>
                    </div>
                    <div class="mb-2.5">
                        <label class="form-label fw-semibold small mb-1">Office / Branch Scope</label>
                        <select class="form-select form-select-sm" name="branch_id">
                            <option value="">Global / All Offices</option>
                            <?php foreach ($branches as $br): ?>
                                <option value="<?= (int)$br['id'] ?>"><?= e($br['code']) ?> — <?= e($br['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2.5">
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">Vendor Category</label>
                            <select class="form-select form-select-sm" name="vendor_type">
                                <option value="both">Supplier &amp; Service</option>
                                <option value="supplier">Hardware Supplier</option>
                                <option value="service">Service &amp; Repair</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">Payment Terms</label>
                            <input class="form-control form-control-sm" name="payment_terms" placeholder="e.g. Net 15 / Cheque">
                        </div>
                    </div>
                    <div class="mb-2.5">
                        <label class="form-label fw-semibold small mb-1">Account Representative / Contact</label>
                        <input class="form-control form-control-sm" name="contact_name" placeholder="e.g. Corporate Sales Representative">
                    </div>
                    <div class="row g-2 mb-2.5">
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">Email</label>
                            <input class="form-control form-control-sm" type="email" name="email" placeholder="sales@vendor.com">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">Phone</label>
                            <input class="form-control form-control-sm" name="phone" placeholder="+880-XXXX-XXXXXX">
                        </div>
                    </div>
                    <div class="row g-2 mb-2.5">
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">Tax / BIN / VAT ID</label>
                            <input class="form-control form-control-sm font-monospace" name="tax_id" placeholder="Optional">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold small mb-1">Website</label>
                            <input class="form-control form-control-sm" name="website" placeholder="https://...">
                        </div>
                    </div>
                    <div class="mb-2.5">
                        <label class="form-label fw-semibold small mb-1">Office Address</label>
                        <textarea class="form-control form-control-sm" name="address" rows="2" placeholder="Street address, floor, area, city..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Internal Notes</label>
                        <input class="form-control form-control-sm" name="notes" placeholder="Warranty SLA, bank details, or remarks...">
                    </div>
                    <button class="btn btn-primary btn-sm w-100 fw-semibold py-2">
                        <i class="bi bi-check2-circle me-1"></i> Save Vendor
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Approved Suppliers & Maintenance Vendors -->
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-2.5">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <span class="fw-bold">Approved Suppliers &amp; Maintenance Vendors</span>
                    <span class="badge bg-secondary" id="vendorVisibleBadge"><?= $totalVendors ?> Vendors</span>
                </div>
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="vendorSearchInput"
                                placeholder="Search company, rep, email, phone..."
                                oninput="filterVendorRows()">
                        </div>
                    </div>
                    <div class="col-4 col-md-3">
                        <select class="form-select form-select-sm" id="vendorBranchFilter" onchange="filterVendorRows()">
                            <option value="">All Offices / Branches</option>
                            <option value="0">Global / All Offices</option>
                            <?php foreach ($branches as $br): ?>
                                <option value="<?= (int)$br['id'] ?>"><?= e($br['code']) ?> — <?= e($br['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-4 col-md-3">
                        <select class="form-select form-select-sm" id="vendorTypeFilter" onchange="filterVendorRows()">
                            <option value="">All Categories</option>
                            <option value="supplier">Hardware Supplier</option>
                            <option value="service">Service &amp; Repair</option>
                            <option value="both">Supplier &amp; Service</option>
                        </select>
                    </div>
                    <div class="col-4 col-md-2">
                        <select class="form-select form-select-sm" id="vendorStatusFilter" onchange="filterVendorRows()">
                            <option value="">All Status</option>
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Vendor &amp; Address</th>
                            <th>Representative &amp; Contact</th>
                            <th>Activity &amp; Spend</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($vendors)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-secondary py-5">No vendors registered yet.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($vendors as $v): ?>
                            <?php
                            $vid       = (int)$v['id'];
                            $vBranch   = (int)($v['branch_id'] ?? 0);
                            $isAct     = (int)($v['is_active'] ?? 1);
                            $vType     = (string)($v['vendor_type'] ?? 'both');
                            $woCnt     = (int)($v['wo_count'] ?? 0);
                            $poCnt     = (int)($v['po_count'] ?? 0);
                            $repCnt    = (int)($v['repair_count'] ?? 0);
                            $poSpend   = (float)($v['po_spend'] ?? 0);
                            $openWoVal = (float)($v['open_wo_spend'] ?? 0);
                            $vSearch   = strtolower(trim(
                                ($v['name'] ?? '') . ' ' .
                                    ($v['branch_code'] ?? '') . ' ' .
                                    ($v['contact_name'] ?? '') . ' ' .
                                    ($v['email'] ?? '') . ' ' .
                                    ($v['phone'] ?? '') . ' ' .
                                    ($v['address'] ?? '') . ' ' .
                                    ($v['tax_id'] ?? '')
                            ));
                            $typeLabel = match ($vType) {
                                'supplier' => 'Supplier',
                                'service'  => 'Service',
                                default    => 'Supplier & Service',
                            };
                            ?>
                            <tr class="vendor-directory-row <?= $isAct === 0 ? 'table-light text-secondary' : '' ?>"
                                data-search="<?= e($vSearch) ?>"
                                data-branch="<?= $vBranch ?>"
                                data-type="<?= e($vType) ?>"
                                data-active="<?= $isAct ?>">
                                <td>
                                    <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                        <span class="fw-bold text-dark"><?= e($v['name']) ?></span>
                                        <span class="badge text-bg-dark font-monospace" style="font-size: 0.66rem;"><?= e($v['branch_code'] ?: 'GLOBAL') ?></span>
                                        <span class="badge text-bg-light border" style="font-size: 0.68rem;"><?= e($typeLabel) ?></span>
                                        <?php if ($isAct === 0): ?>
                                            <span class="badge text-bg-secondary" style="font-size: 0.68rem;">Inactive</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($v['address'])): ?>
                                        <div class="small text-secondary mt-0.5" style="max-width: 280px;"><?= e($v['address']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($v['payment_terms']) || !empty($v['tax_id'])): ?>
                                        <div class="small text-secondary mt-0.5" style="font-size: 0.72rem;">
                                            <?php if (!empty($v['payment_terms'])): ?>
                                                <span>Terms: <strong><?= e($v['payment_terms']) ?></strong></span>
                                            <?php endif; ?>
                                            <?php if (!empty($v['tax_id'])): ?>
                                                <span class="ms-2 font-monospace">BIN/Tax: <?= e($v['tax_id']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-medium small"><?= e($v['contact_name'] ?: '—') ?></div>
                                    <div class="small">
                                        <?php if (!empty($v['email'])): ?>
                                            <a href="mailto:<?= e($v['email']) ?>" class="text-decoration-none"><?= e($v['email']) ?></a>
                                        <?php else: ?>
                                            <span class="text-secondary">No email</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($v['phone'])): ?>
                                        <div class="small text-secondary">
                                            <a href="tel:<?= e($v['phone']) ?>" class="text-secondary text-decoration-none"><?= e($v['phone']) ?></a>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1 mb-1">
                                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= $woCnt ?> WOs</span>
                                        <span class="badge bg-light text-dark border"><?= $poCnt ?> POs</span>
                                        <span class="badge bg-light text-dark border"><?= $repCnt ?> Tickets</span>
                                    </div>
                                    <?php if ($poSpend > 0): ?>
                                        <div class="small fw-semibold font-monospace text-dark">
                                            PO: <?= e($baseCurr) ?> <?= number_format($poSpend, 0) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($openWoVal > 0): ?>
                                        <div class="small fw-semibold font-monospace text-primary">
                                            Open WO: <?= e($baseCurr) ?> <?= number_format($openWoVal, 0) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-primary"
                                            title="View Vendor Activity & History"
                                            onclick="openVendorActivityModal(<?= $vid ?>, <?= e(json_encode((string)$v['name'])) ?>)">
                                            <i class="bi bi-clock-history"></i>
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary"
                                            title="Edit Vendor"
                                            data-id="<?= $vid ?>"
                                            data-branch="<?= $vBranch ?>"
                                            data-name="<?= e($v['name'] ?? '') ?>"
                                            data-type="<?= e($vType) ?>"
                                            data-contact="<?= e($v['contact_name'] ?? '') ?>"
                                            data-email="<?= e($v['email'] ?? '') ?>"
                                            data-phone="<?= e($v['phone'] ?? '') ?>"
                                            data-address="<?= e($v['address'] ?? '') ?>"
                                            data-terms="<?= e($v['payment_terms'] ?? '') ?>"
                                            data-tax="<?= e($v['tax_id'] ?? '') ?>"
                                            data-website="<?= e($v['website'] ?? '') ?>"
                                            data-notes="<?= e($v['notes'] ?? '') ?>"
                                            data-active="<?= $isAct ?>"
                                            onclick="openEditVendorModal(this)">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form method="post" action="<?= url('vendor-delete') ?>" class="d-inline"
                                            onsubmit="return confirm('Delete vendor <?= e($v['name']) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= $vid ?>">
                                            <button type="submit" class="btn btn-outline-danger" title="Delete Vendor">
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

<!-- Modal: Edit Vendor -->
<div class="modal fade" id="editVendorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Vendor Profile</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('vendor-update') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="editVendorId">

                    <div class="row g-3 mb-2">
                        <div class="col-12 col-md-5">
                            <label class="form-label fw-semibold small mb-1">Vendor Company Name *</label>
                            <input class="form-control form-control-sm" name="name" id="editVendorName" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold small mb-1">Office / Branch</label>
                            <select class="form-select form-select-sm" name="branch_id" id="editVendorBranch">
                                <option value="">Global / All Offices</option>
                                <?php foreach ($branches as $br): ?>
                                    <option value="<?= (int)$br['id'] ?>"><?= e($br['code']) ?> — <?= e($br['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label fw-semibold small mb-1">Category</label>
                            <select class="form-select form-select-sm" name="vendor_type" id="editVendorType">
                                <option value="both">Supplier &amp; Service</option>
                                <option value="supplier">Supplier</option>
                                <option value="service">Service</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-2 d-flex align-items-end pb-1">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editVendorActive">
                                <label class="form-check-label small fw-semibold" for="editVendorActive">Active</label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-2">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small mb-1">Account Representative</label>
                            <input class="form-control form-control-sm" name="contact_name" id="editVendorContact">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small mb-1">Email</label>
                            <input class="form-control form-control-sm" type="email" name="email" id="editVendorEmail">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small mb-1">Phone</label>
                            <input class="form-control form-control-sm" name="phone" id="editVendorPhone">
                        </div>
                    </div>

                    <div class="row g-3 mb-2">
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small mb-1">Payment Terms</label>
                            <input class="form-control form-control-sm" name="payment_terms" id="editVendorTerms">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small mb-1">Tax / BIN / VAT ID</label>
                            <input class="form-control form-control-sm font-monospace" name="tax_id" id="editVendorTax">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold small mb-1">Website</label>
                            <input class="form-control form-control-sm" name="website" id="editVendorWebsite">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small mb-1">Office Address</label>
                        <textarea class="form-control form-control-sm" name="address" id="editVendorAddress" rows="2"></textarea>
                    </div>

                    <div>
                        <label class="form-label fw-semibold small mb-1">Internal Notes</label>
                        <textarea class="form-control form-control-sm" name="notes" id="editVendorNotes" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Merge Duplicate Vendors -->
<?php if (count($vendors) >= 2): ?>
    <div class="modal fade" id="mergeVendorModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="bi bi-intersect text-warning me-2"></i>Merge Duplicate Vendor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="<?= url('vendor-merge') ?>"
                    onsubmit="return confirm('Merge selected duplicate vendor into the primary vendor? This action cannot be undone.');">
                    <div class="modal-body">
                        <?= csrf_field() ?>
                        <p class="small text-secondary">
                            All Purchase Orders, Work Orders, and Repair Tickets belonging to the duplicate vendor will be reassigned to the primary vendor, and the duplicate record will be removed.
                        </p>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">1. Duplicate Vendor to Remove *</label>
                            <select class="form-select form-select-sm" name="source_vendor_id" required>
                                <option value="">Select duplicate vendor...</option>
                                <?php foreach ($vendors as $v): ?>
                                    <option value="<?= (int)$v['id'] ?>">
                                        <?= e($v['name']) ?> (<?= (int)$v['wo_count'] ?> WOs, <?= (int)$v['po_count'] ?> POs)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label fw-semibold small">2. Primary Vendor to Keep *</label>
                            <select class="form-select form-select-sm" name="target_vendor_id" required>
                                <option value="">Select target primary vendor...</option>
                                <?php foreach ($vendors as $v): ?>
                                    <option value="<?= (int)$v['id'] ?>">
                                        <?= e($v['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-warning fw-semibold">Merge Vendors</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Modal: Vendor 360 Activity Ledger -->
<div class="modal fade" id="vendorActivityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-clock-history text-primary me-2"></i><span id="vendorActivityTitle">Vendor History</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="vendorActivityBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
    const vendorActivityData = <?= json_encode($activityMap, JSON_UNESCAPED_UNICODE) ?>;

    function filterVendorRows() {
        const q = (document.getElementById('vendorSearchInput')?.value || '').trim().toLowerCase();
        const vBranch = (document.getElementById('vendorBranchFilter')?.value || '').trim();
        const vType = (document.getElementById('vendorTypeFilter')?.value || '').trim().toLowerCase();
        const vAct = (document.getElementById('vendorStatusFilter')?.value || '').trim();

        let shown = 0;
        document.querySelectorAll('.vendor-directory-row').forEach(row => {
            const hay = row.dataset.search || '';
            const rBr = row.dataset.branch || '';
            const rType = row.dataset.type || '';
            const rAct = row.dataset.active || '';
            const ok = (q === '' || hay.includes(q)) &&
                (vBranch === '' || rBr === vBranch) &&
                (vType === '' || rType === vType) &&
                (vAct === '' || rAct === vAct);
            row.classList.toggle('d-none', !ok);
            if (ok) shown++;
        });

        const badge = document.getElementById('vendorVisibleBadge');
        if (badge) badge.textContent = shown + ' Vendor' + (shown === 1 ? '' : 's');
    }

    function openEditVendorModal(btn) {
        document.getElementById('editVendorId').value = btn.dataset.id || '';
        document.getElementById('editVendorBranch').value = (btn.dataset.branch && btn.dataset.branch !== '0') ? btn.dataset.branch : '';
        document.getElementById('editVendorName').value = btn.dataset.name || '';
        document.getElementById('editVendorType').value = btn.dataset.type || 'both';
        document.getElementById('editVendorContact').value = btn.dataset.contact || '';
        document.getElementById('editVendorEmail').value = btn.dataset.email || '';
        document.getElementById('editVendorPhone').value = btn.dataset.phone || '';
        document.getElementById('editVendorAddress').value = btn.dataset.address || '';
        document.getElementById('editVendorTerms').value = btn.dataset.terms || '';
        document.getElementById('editVendorTax').value = btn.dataset.tax || '';
        document.getElementById('editVendorWebsite').value = btn.dataset.website || '';
        document.getElementById('editVendorNotes').value = btn.dataset.notes || '';
        document.getElementById('editVendorActive').checked = (btn.dataset.active === '1');

        bootstrap.Modal.getOrCreateInstance(document.getElementById('editVendorModal')).show();
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function openVendorActivityModal(vid, vendorName) {
        document.getElementById('vendorActivityTitle').textContent = vendorName + ' — Procurement & Repair Ledger';
        const data = vendorActivityData[vid] || {
            work_orders: [],
            purchases: [],
            repairs: []
        };

        let html = '<h6 class="fw-bold small text-uppercase text-secondary mb-2">Recent Work Orders (' + data.work_orders.length + ')</h6>';
        if (data.work_orders.length === 0) {
            html += '<p class="small text-secondary mb-3">No Work Orders issued to this vendor.</p>';
        } else {
            html += '<div class="table-responsive mb-3"><table class="table table-sm table-bordered small mb-0"><thead class="table-light"><tr><th>WO #</th><th>Date</th><th>Subject</th><th>Amount</th><th>Status</th></tr></thead><tbody>';
            data.work_orders.forEach(w => {
                const amt = w.wo_mode === 'unpriced' ? 'Pending Quote' : (escapeHtml(w.currency) + ' ' + Number(w.total_amount || 0).toLocaleString());
                html += '<tr><td class="font-monospace fw-bold"><a target="_blank" href="?page=work-order-print&id=' + encodeURIComponent(w.id) + '">' + escapeHtml(w.wo_number) + '</a></td><td>' + escapeHtml(w.wo_date) + '</td><td>' + escapeHtml(w.subject) + '</td><td>' + amt + '</td><td class="text-capitalize">' + escapeHtml(w.status) + '</td></tr>';
            });
            html += '</tbody></table></div>';
        }

        html += '<h6 class="fw-bold small text-uppercase text-secondary mb-2">Purchase Orders (' + data.purchases.length + ')</h6>';
        if (data.purchases.length === 0) {
            html += '<p class="small text-secondary mb-3">No Purchase Orders recorded for this vendor.</p>';
        } else {
            html += '<div class="table-responsive mb-3"><table class="table table-sm table-bordered small mb-0"><thead class="table-light"><tr><th>PO #</th><th>Date</th><th>Amount</th><th>Notes</th></tr></thead><tbody>';
            data.purchases.forEach(p => {
                const amt = p.total_amount !== null ? (escapeHtml(p.currency) + ' ' + Number(p.total_amount).toLocaleString()) : '—';
                html += '<tr><td class="font-monospace fw-bold">' + escapeHtml(p.po_number || ('PO-' + p.id)) + '</td><td>' + escapeHtml(p.purchase_date) + '</td><td>' + amt + '</td><td>' + escapeHtml((p.notes || '').slice(0, 80)) + '</td></tr>';
            });
            html += '</tbody></table></div>';
        }

        html += '<h6 class="fw-bold small text-uppercase text-secondary mb-2">Maintenance &amp; Repair Tickets (' + data.repairs.length + ')</h6>';
        if (data.repairs.length === 0) {
            html += '<p class="small text-secondary mb-0">No repair tickets assigned to this vendor.</p>';
        } else {
            html += '<div class="table-responsive"><table class="table table-sm table-bordered small mb-0"><thead class="table-light"><tr><th>Asset</th><th>Issue</th><th>Opened</th><th>Cost</th><th>Status</th></tr></thead><tbody>';
            data.repairs.forEach(r => {
                const cost = r.cost !== null ? (escapeHtml(r.currency) + ' ' + Number(r.cost).toLocaleString()) : '—';
                html += '<tr><td class="font-monospace fw-bold">' + escapeHtml(r.asset_tag) + '</td><td>' + escapeHtml(r.issue) + '</td><td>' + escapeHtml(r.opened_at) + '</td><td>' + cost + '</td><td class="text-capitalize">' + escapeHtml(r.status) + '</td></tr>';
            });
            html += '</tbody></table></div>';
        }

        document.getElementById('vendorActivityBody').innerHTML = html;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('vendorActivityModal')).show();
    }
</script>