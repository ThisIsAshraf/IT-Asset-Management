<?php

/** @var string $activeTab */
/** @var array<int, array<string, mixed>> $requisitions */
/** @var array<int, array<string, mixed>> $expenses */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $employees */
/** @var array<int, array<string, mixed>> $departments */
/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, array<string, mixed>> $purchaseOrders */
/** @var array<int, array<string, mixed>> $workOrders */
/** @var array{name: string, manager: string, department: string, branch_id: int} $defaultProfile */
/** @var string $targetCurrency */
/** @var array<string, float> $ratesPerTarget */
/** @var string $nextReqNumber */
/** @var string $nextExpNumber */
/** @var array<string, mixed>|null $editingReq */
/** @var array<string, mixed>|null $editingExp */

$targetCurrency = strtoupper(trim((string)($targetCurrency ?? 'USD'))) ?: 'USD';
$ratesPerTarget = $ratesPerTarget ?? [$targetCurrency => 1.0];

$reqTargetCurr  = !empty($editingReq['target_currency']) ? strtoupper((string)$editingReq['target_currency']) : $targetCurrency;
$expTargetCurr  = !empty($editingExp['target_currency']) ? strtoupper((string)$editingExp['target_currency']) : $targetCurrency;

$reqBranchId = $editingReq ? (int)($editingReq['branch_id'] ?? 0) : (int)($defaultProfile['branch_id'] ?? 0);
$expBranchId = $editingExp ? (int)($editingExp['branch_id'] ?? 0) : (int)($defaultProfile['branch_id'] ?? 0);

$branchCurrMap = [0 => $targetCurrency];
foreach ($branches as $br) {
    $branchCurrMap[(int)$br['id']] = strtoupper(trim((string)($br['currency_code'] ?? $targetCurrency))) ?: $targetCurrency;
}

$reqLocalCurr = !empty($editingReq['local_currency'])
    ? strtoupper((string)$editingReq['local_currency'])
    : ($branchCurrMap[$reqBranchId] ?? $reqTargetCurr);
$expLocalCurr = !empty($editingExp['local_currency'])
    ? strtoupper((string)$editingExp['local_currency'])
    : ($branchCurrMap[$expBranchId] ?? $expTargetCurr);

$reqSameCurr = ($reqLocalCurr === $reqTargetCurr);
$expSameCurr = ($expLocalCurr === $expTargetCurr);

$reqInitRate = $editingReq
    ? (float)($editingReq['conversion_rate'] ?? ($ratesPerTarget[$reqLocalCurr] ?? 1.0))
    : (float)($ratesPerTarget[$reqLocalCurr] ?? 1.0);
$expInitRate = $editingExp
    ? (float)($editingExp['conversion_rate'] ?? ($ratesPerTarget[$expLocalCurr] ?? 1.0))
    : (float)($ratesPerTarget[$expLocalCurr] ?? 1.0);

$reqItems = !empty($editingReq['items']) ? $editingReq['items'] : [
    ['description' => '', 'vendor_name' => '', 'quantity' => '1', 'unit_price' => '', 'currency' => $reqLocalCurr],
];
$expItems = !empty($editingExp['items']) ? $editingExp['items'] : [
    ['expense_date' => date('Y-m-d'), 'description' => '', 'category' => 'Transportation', 'quantity' => '1', 'unit_price' => '', 'currency' => $expLocalCurr],
];

$allCurrencyCodes = array_unique(array_merge([$targetCurrency, 'USD', 'GBP', 'EUR', 'BDT', 'PHP', 'INR'], array_keys($ratesPerTarget), array_values($branchCurrMap)));
?>

<style>
    .source-picker-list {
        max-height: 158px;
        overflow-y: auto;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
    }

    .source-picker-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 6px 10px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        transition: background-color 0.12s ease;
        margin: 0;
    }

    .source-picker-item:last-child {
        border-bottom: none;
    }

    .source-picker-item:hover {
        background-color: #f8fafc;
    }

    .source-picker-item.is-checked {
        background-color: #eff6ff;
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills bg-white p-1.5 rounded-3 border shadow-2xs gap-1">
        <li class="nav-item">
            <a class="nav-link fw-semibold <?= $activeTab === 'requisitions' ? 'active' : 'text-dark' ?>"
                href="<?= e(url('requisitions-expenses', ['tab' => 'requisitions'])) ?>">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Requisition Forms (Accounts PO Approval)
                <span class="badge <?= $activeTab === 'requisitions' ? 'bg-white text-primary' : 'bg-secondary' ?> ms-1"><?= count($requisitions) ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link fw-semibold <?= $activeTab === 'expenses' ? 'active' : 'text-dark' ?>"
                href="<?= e(url('requisitions-expenses', ['tab' => 'expenses'])) ?>">
                <i class="bi bi-receipt me-1"></i> Expense Reimbursements (Food / Transport / Supplies)
                <span class="badge <?= $activeTab === 'expenses' ? 'bg-white text-primary' : 'bg-secondary' ?> ms-1"><?= count($expenses) ?></span>
            </a>
        </li>
    </ul>
    <span class="badge bg-light text-dark border px-2.5 py-1.5 small">
        HQ Reporting Currency: <strong class="font-monospace text-primary"><?= e($targetCurrency) ?></strong>
        <?php if (($_SESSION['user']['role'] ?? '') === 'Super Admin'): ?>
            <a href="<?= e(url('settings', ['tab' => 'currency'])) ?>" class="ms-1 text-decoration-none">(Change)</a>
        <?php endif; ?>
    </span>
</div>

<?php if ($activeTab === 'requisitions'): ?>
    <!-- =================================================================== -->
    <!-- TAB 1: REQUISITION FORM                                             -->
    <!-- =================================================================== -->
    <div class="card shadow-sm mb-4 border-danger-subtle">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="mb-0 fw-bold text-danger">
                    <i class="bi bi-file-earmark-text me-1"></i>
                    <?= $editingReq ? 'Edit Requisition Form: ' . e($editingReq['req_number']) : 'New Requisition Form (For Accounts Deptarment)' ?>
                </h6>
                <small class="text-secondary">Search and tick one or multiple Vendor Work Orders / POs to combine items across vendors. Currency converts automatically to <strong><?= e($reqTargetCurr) ?></strong> per branch.</small>
            </div>
            <?php if ($editingReq): ?>
                <a href="<?= e(url('requisitions-expenses', ['tab' => 'requisitions'])) ?>" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= url('requisition-save') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)($editingReq['id'] ?? 0) ?>">

            <div class="card-body">
                <!-- Searchable Multi-Select Import From Work Orders & Purchase Orders -->
                <div class="p-3 rounded-3 bg-light border mb-4">
                    <div class="row g-3 align-items-start">
                        <!-- Work Orders Searchable Picker -->
                        <div class="col-12 col-lg-5">
                            <div class="d-flex justify-content-between align-items-center mb-1.5">
                                <label class="form-label fw-bold small mb-0">
                                    <i class="bi bi-file-earmark-richtext text-primary me-1"></i>Import From Vendor Work Orders
                                </label>
                                <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle" id="woSelectedBadge">0 selected</span>
                            </div>

                            <div class="input-group input-group-sm mb-1.5">
                                <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="woPickerSearch"
                                    placeholder="Search WO #, vendor, branch, or date..."
                                    oninput="filterPickerList('woPickerSearch', 'woPickerList')">
                                <button type="button" class="btn btn-outline-secondary bg-white" onclick="clearPickerSelection('woPickerList', 'woSelectedBadge')">Clear</button>
                            </div>

                            <div class="source-picker-list" id="woPickerList">
                                <?php if (empty($workOrders)): ?>
                                    <div class="p-3 text-center text-secondary small">No Work Orders available.</div>
                                <?php endif; ?>
                                <?php foreach ($workOrders as $wo): ?>
                                    <?php
                                    $woHay = strtolower(trim(($wo['wo_number'] ?? '') . ' ' . ($wo['vendor_company'] ?? '') . ' ' . ($wo['branch_code'] ?? 'global') . ' ' . ($wo['wo_date'] ?? '') . ' ' . ($wo['subject'] ?? '')));
                                    $woAmtLabel = (($wo['wo_mode'] ?? 'priced') === 'unpriced')
                                        ? 'Pending Quote'
                                        : (($wo['currency'] ?? 'BDT') . ' ' . number_format((float)($wo['total_amount'] ?? 0), 0));
                                    ?>
                                    <label class="source-picker-item" data-search="<?= e($woHay) ?>">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <input type="checkbox" class="form-check-input mt-0 flex-shrink-0" value="<?= (int)$wo['id'] ?>"
                                                onchange="togglePickerRowHighlight(this, 'woPickerList', 'woSelectedBadge')">
                                            <div class="min-w-0">
                                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                                    <span class="font-monospace fw-bold text-primary small"><?= e($wo['wo_number']) ?></span>
                                                    <span class="badge text-bg-dark font-monospace" style="font-size: 0.65rem;"><?= e($wo['branch_code'] ?: 'GLOBAL') ?></span>
                                                    <span class="small fw-semibold text-dark text-truncate"><?= e($wo['vendor_company']) ?></span>
                                                </div>
                                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;"><?= e($wo['subject']) ?></div>
                                            </div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            <div class="font-monospace fw-semibold" style="font-size: 0.74rem;"><?= e($woAmtLabel) ?></div>
                                            <div class="text-secondary" style="font-size: 0.68rem;"><?= e($wo['wo_date']) ?></div>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-1.5">
                                <span class="text-secondary" style="font-size: 0.72rem;">Tick one or more Work Orders</span>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-primary" onclick="importCheckedSources('wo', 'woPickerList', true)">Replace Items</button>
                                    <button type="button" class="btn btn-outline-primary bg-white" onclick="importCheckedSources('wo', 'woPickerList', false)">+ Append Items</button>
                                </div>
                            </div>
                        </div>

                        <!-- Purchase Orders Searchable Picker -->
                        <div class="col-12 col-lg-5">
                            <div class="d-flex justify-content-between align-items-center mb-1.5">
                                <label class="form-label fw-bold small mb-0">
                                    <i class="bi bi-cart-check text-primary me-1"></i>Or Import From Purchase Orders
                                </label>
                                <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle" id="poSelectedBadge">0 selected</span>
                            </div>

                            <div class="input-group input-group-sm mb-1.5">
                                <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="poPickerSearch"
                                    placeholder="Search PO #, vendor, branch, or date..."
                                    oninput="filterPickerList('poPickerSearch', 'poPickerList')">
                                <button type="button" class="btn btn-outline-secondary bg-white" onclick="clearPickerSelection('poPickerList', 'poSelectedBadge')">Clear</button>
                            </div>

                            <div class="source-picker-list" id="poPickerList">
                                <?php if (empty($purchaseOrders)): ?>
                                    <div class="p-3 text-center text-secondary small">No Purchase Orders available.</div>
                                <?php endif; ?>
                                <?php foreach ($purchaseOrders as $po): ?>
                                    <?php
                                    $poHay = strtolower(trim(($po['po_number'] ?? '') . ' ' . ($po['vendor_name'] ?? '') . ' ' . ($po['branch_code'] ?? 'global') . ' ' . ($po['purchase_date'] ?? '')));
                                    $poAmtLabel = !empty($po['total_amount'])
                                        ? (($po['currency'] ?? 'BDT') . ' ' . number_format((float)$po['total_amount'], 0))
                                        : '—';
                                    ?>
                                    <label class="source-picker-item" data-search="<?= e($poHay) ?>">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <input type="checkbox" class="form-check-input mt-0 flex-shrink-0" value="<?= (int)$po['id'] ?>"
                                                onchange="togglePickerRowHighlight(this, 'poPickerList', 'poSelectedBadge')">
                                            <div class="min-w-0">
                                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                                    <span class="font-monospace fw-bold text-primary small"><?= e($po['po_number'] ?: ('PO-' . $po['id'])) ?></span>
                                                    <span class="badge text-bg-dark font-monospace" style="font-size: 0.65rem;"><?= e($po['branch_code'] ?: 'GLOBAL') ?></span>
                                                </div>
                                                <div class="small fw-semibold text-dark text-truncate"><?= e($po['vendor_name'] ?? 'Direct / Unspecified') ?></div>
                                            </div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            <div class="font-monospace fw-semibold" style="font-size: 0.74rem;"><?= e($poAmtLabel) ?></div>
                                            <div class="text-secondary" style="font-size: 0.68rem;"><?= e($po['purchase_date']) ?></div>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mt-1.5">
                                <span class="text-secondary" style="font-size: 0.72rem;">Tick one or more Purchase Orders</span>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-primary" onclick="importCheckedSources('po', 'poPickerList', true)">Replace Items</button>
                                    <button type="button" class="btn btn-outline-primary bg-white" onclick="importCheckedSources('po', 'poPickerList', false)">+ Append Items</button>
                                </div>
                            </div>
                        </div>

                        <!-- Requisition # & Office / Branch -->
                        <div class="col-12 col-lg-2">
                            <div class="bg-white border rounded p-2.5 h-100">
                                <label class="form-label fw-semibold small mb-1">Requisition #</label>
                                <input class="form-control form-control-sm font-monospace fw-bold mb-2.5" name="req_number"
                                    value="<?= e($editingReq['req_number'] ?? $nextReqNumber) ?>" required>

                                <label class="form-label fw-semibold small mb-1">Office / Branch *</label>
                                <select class="form-select form-select-sm" name="branch_id" id="reqBranchSelect" onchange="onBranchChangeReq()">
                                    <option value="" data-curr="<?= e($reqTargetCurr) ?>">Global / HQ (<?= e($reqTargetCurr) ?>)</option>
                                    <?php foreach ($branches as $br): ?>
                                        <?php $bIso = strtoupper(trim((string)($br['currency_code'] ?? $reqTargetCurr))) ?: $reqTargetCurr; ?>
                                        <option value="<?= (int)$br['id'] ?>" data-curr="<?= e($bIso) ?>" <?= $reqBranchId === (int)$br['id'] ? 'selected' : '' ?>>
                                            <?= e($br['code']) ?> — <?= e($br['name']) ?> (<?= e($bIso) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Requestor & Period Details -->
                <div class="row g-3 mb-4 pb-3 border-bottom">
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold small">Requestor Name *</label>
                        <input class="form-control form-control-sm" name="requestor_name" id="reqRequestorInp" list="empNameList"
                            value="<?= e($editingReq['requestor_name'] ?? $defaultProfile['name']) ?>"
                            oninput="autoFillEmployeeMeta(this.value, 'reqManagerInp', 'reqDeptInp', 'reqBranchSelect', onBranchChangeReq)" required>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold small">Manager Name</label>
                        <input class="form-control form-control-sm" name="manager_name" id="reqManagerInp"
                            value="<?= e($editingReq['manager_name'] ?? $defaultProfile['manager']) ?>">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold small">Department</label>
                        <input class="form-control form-control-sm" name="department_name" id="reqDeptInp" list="deptNameList"
                            value="<?= e($editingReq['department_name'] ?? $defaultProfile['department']) ?>">
                    </div>
                    <div class="col-12 col-md-3 <?= $reqSameCurr ? 'd-none' : '' ?>" id="reqRateWrap">
                        <label class="form-label fw-semibold small">Conversion Rate (<span id="reqRateCurrLabel"><?= e($reqLocalCurr) ?></span> to <?= e($reqTargetCurr) ?>) *</label>
                        <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm font-monospace fw-bold"
                            name="conversion_rate" id="reqRateInp"
                            value="<?= e((string)$reqInitRate) ?>"
                            oninput="recalcReqTable()">
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label fw-semibold small">Business Purpose</label>
                        <input class="form-control form-control-sm" name="business_purpose" id="reqPurposeInp"
                            value="<?= e($editingReq['business_purpose'] ?? '') ?>" placeholder="e.g. IT Hardware & Office Equipment Procurement">
                    </div>
                    <div class="col-4 col-md-2">
                        <label class="form-label fw-semibold small">Period From</label>
                        <input type="date" class="form-control form-control-sm" name="period_from" id="reqPeriodFrom"
                            value="<?= e($editingReq['period_from'] ?? date('Y-m-01')) ?>">
                    </div>
                    <div class="col-4 col-md-2">
                        <label class="form-label fw-semibold small">Period To</label>
                        <input type="date" class="form-control form-control-sm" name="period_to" id="reqPeriodTo"
                            value="<?= e($editingReq['period_to'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-4 col-md-2">
                        <label class="form-label fw-semibold small">Date Submitted *</label>
                        <input type="date" class="form-control form-control-sm" name="submitted_date"
                            value="<?= e($editingReq['submitted_date'] ?? date('Y-m-d')) ?>" required>
                    </div>
                </div>

                <!-- Requisition Items Table -->
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold small text-uppercase text-secondary">Requisition Items</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addReqRow()">
                        <i class="bi bi-plus-circle me-1"></i> Add Item Row
                    </button>
                </div>

                <div class="table-responsive mb-3">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 44px;">No.</th>
                                <th>Description *</th>
                                <th style="width: 200px;">Vendor</th>
                                <th style="width: 85px;">Qty</th>
                                <th style="width: 120px;">Price / Qty</th>
                                <th style="width: 85px;">Curr</th>
                                <th style="width: 125px;" class="text-end req-local-col <?= $reqSameCurr ? 'd-none' : '' ?>">Total (<span class="req-local-curr-lbl"><?= e($reqLocalCurr) ?></span>)</th>
                                <th style="width: 115px;" class="text-end">Total (<?= e($reqTargetCurr) ?>)</th>
                                <th style="width: 42px;"></th>
                            </tr>
                        </thead>
                        <tbody id="reqItemsBody">
                            <?php foreach ($reqItems as $idx => $it): ?>
                                <?php $itCurr = strtoupper((string)($it['currency'] ?? $reqLocalCurr)) ?: $reqLocalCurr; ?>
                                <tr class="req-row">
                                    <td class="text-center fw-bold req-sn"><?= $idx + 1 ?></td>
                                    <td><input class="form-control form-control-sm" name="item_description[]" value="<?= e($it['description'] ?? '') ?>" placeholder="Item description..." required></td>
                                    <td><input class="form-control form-control-sm req-vendor" name="item_vendor[]" list="vendorNameList" value="<?= e($it['vendor_name'] ?? '') ?>" placeholder="Vendor name"></td>
                                    <td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end req-qty" name="item_quantity[]" value="<?= e((string)($it['quantity'] ?? '1')) ?>" oninput="recalcReqTable()"></td>
                                    <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end req-price" name="item_price[]" value="<?= e((string)($it['unit_price'] ?? '')) ?>" placeholder="0.00" oninput="recalcReqTable()"></td>
                                    <td>
                                        <select class="form-select form-select-sm req-curr" name="item_currency[]" onchange="recalcReqTable()">
                                            <?php foreach ($allCurrencyCodes as $cIso): ?>
                                                <option value="<?= e($cIso) ?>" <?= $itCurr === $cIso ? 'selected' : '' ?>><?= e($cIso) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="text-end font-monospace small fw-semibold req-bdt-cell req-local-col <?= $reqSameCurr ? 'd-none' : '' ?>">0.00</td>
                                    <td class="text-end font-monospace small fw-semibold req-usd-cell">0.00</td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeDynamicRow(this, '.req-row', '.req-sn', recalcReqTable)">
                                            <i class="bi bi-x"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Summary By Vendor + Totals & Cash Advance + Attachments -->
                <div class="row g-3 align-items-start">
                    <div class="col-12 col-md-4">
                        <div class="border rounded p-2.5 bg-light small">
                            <div class="fw-bold mb-1.5">TOTAL BY VENDOR (<?= e($reqTargetCurr) ?>)</div>
                            <div id="reqVendorSummaryBox" class="space-y-1 text-secondary">Add items to see vendor breakdown.</div>
                        </div>
                        <div class="mt-2">
                            <label class="form-label fw-semibold small mb-1">Attach Invoices / Estimates (PDF, JPG, PNG)</label>
                            <input type="file" class="form-control form-control-sm" name="receipt_files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp">
                        </div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold small">Status</label>
                        <select class="form-select form-select-sm" name="status">
                            <?php foreach (['submitted', 'draft', 'approved', 'paid', 'rejected'] as $st): ?>
                                <option value="<?= $st ?>" <?= ($editingReq['status'] ?? 'submitted') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 col-md-4">
                        <table class="table table-sm table-bordered mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>TOTALS</th>
                                    <th class="text-end req-local-col <?= $reqSameCurr ? 'd-none' : '' ?>"><span class="req-local-curr-lbl"><?= e($reqLocalCurr) ?></span></th>
                                    <th class="text-end"><?= e($reqTargetCurr) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-semibold">Subtotal</td>
                                    <td class="text-end font-monospace fw-bold req-local-col <?= $reqSameCurr ? 'd-none' : '' ?>" id="reqSubBdt">0.00</td>
                                    <td class="text-end font-monospace fw-bold" id="reqSubUsd">0.00</td>
                                </tr>
                                <tr>
                                    <td>Less: Cash Advance (<span class="req-local-curr-lbl"><?= e($reqLocalCurr) ?></span>)</td>
                                    <td class="req-local-col <?= $reqSameCurr ? 'd-none' : '' ?>">
                                        <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace"
                                            name="cash_advance_bdt" id="reqAdvBdt"
                                            value="<?= e((string)($editingReq['cash_advance_bdt'] ?? '0')) ?>" oninput="recalcReqTable()">
                                    </td>
                                    <td class="text-end font-monospace text-secondary" id="reqAdvUsdCell">
                                        <?php if ($reqSameCurr): ?>
                                            <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace"
                                                name="cash_advance_usd" id="reqAdvUsdInp"
                                                value="<?= e((string)($editingReq['cash_advance_usd'] ?? '0')) ?>" oninput="recalcReqTable()">
                                        <?php else: ?>
                                            <span id="reqAdvUsd">0.00</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr class="table-danger fw-bold">
                                    <td>TOTAL AMOUNT</td>
                                    <td class="text-end font-monospace req-local-col <?= $reqSameCurr ? 'd-none' : '' ?>" id="reqNetBdt">0.00</td>
                                    <td class="text-end font-monospace" id="reqNetUsd">0.00</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card-footer bg-white py-3 d-flex justify-content-end gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary fw-semibold px-3">
                    <i class="bi bi-save me-1"></i> Save Requisition
                </button>
                <button type="submit" name="save_and_print" value="1" class="btn btn-sm btn-danger fw-semibold px-3">
                    <i class="bi bi-printer-fill me-1"></i> Save &amp; Open A4 Requisition Form
                </button>
            </div>
        </form>
    </div>

    <!-- Saved Requisitions Directory -->
    <div class="card shadow-sm">
        <div class="card-header bg-white py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="fw-bold">Submitted Requisition Forms</span>
                <span class="badge bg-secondary" id="reqDirBadge"><?= count($requisitions) ?> Records</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="text" class="form-control form-control-sm" id="reqDirSearch" placeholder="Search REQ #, requestor, purpose..." oninput="reqDirPager.go(1)" style="width: 220px;">
                <select class="form-select form-select-sm" id="reqDirPerPage" onchange="reqDirPager.go(1)" style="width: 110px;">
                    <option value="10" selected>10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="all">Show All</option>
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Requisition #</th>
                        <th>Office / Branch</th>
                        <th>Submitted</th>
                        <th>Requestor &amp; Dept</th>
                        <th>Business Purpose</th>
                        <th class="text-end">Local Total</th>
                        <th class="text-end">HQ Total</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requisitions)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-secondary py-4">No requisition forms created yet.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($requisitions as $r): ?>
                        <?php
                        $rCurr = strtoupper((string)($r['local_currency'] ?? ($r['branch_currency'] ?? $targetCurrency))) ?: $targetCurrency;
                        $rTgt  = strtoupper((string)($r['target_currency'] ?? 'USD')) ?: 'USD';
                        $rHay  = strtolower(trim(($r['req_number'] ?? '') . ' ' . ($r['branch_code'] ?? '') . ' ' . ($r['requestor_name'] ?? '') . ' ' . ($r['department_name'] ?? '') . ' ' . ($r['business_purpose'] ?? '')));
                        ?>
                        <tr class="req-dir-row" data-search="<?= e($rHay) ?>">
                            <td class="font-monospace fw-bold">
                                <a href="<?= e(url('requisition-print', ['id' => $r['id']])) ?>" class="text-decoration-none"><?= e($r['req_number']) ?></a>
                                <div class="small text-secondary fw-normal"><?= (int)$r['item_count'] ?> items · <?= (int)$r['file_count'] ?> files</div>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge text-bg-dark font-monospace"><?= e($r['branch_code'] ?: 'GLOBAL') ?></span>
                            </td>
                            <td class="text-nowrap small"><?= e($r['submitted_date']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($r['requestor_name']) ?></div>
                                <div class="small text-secondary"><?= e($r['department_name'] ?? '—') ?></div>
                            </td>
                            <td class="small"><?= e($r['business_purpose'] ?? '—') ?></td>
                            <td class="text-end font-monospace fw-bold">
                                <?= $rCurr === $rTgt ? '—' : (e($rCurr) . ' ' . number_format((float)$r['total_bdt'], 2)) ?>
                            </td>
                            <td class="text-end font-monospace fw-bold text-primary"><?= e($rTgt) ?> <?= number_format((float)$r['total_usd'], 2) ?></td>
                            <td><span class="badge text-bg-light border text-capitalize"><?= e($r['status']) ?></span></td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-primary" title="Email Form (CC/BCC & Attachments)"
                                        onclick="openReqExpEmailModal('requisition', <?= (int)$r['id'] ?>, <?= e(json_encode((string)$r['req_number'])) ?>, <?= e(json_encode((string)$r['requestor_name'])) ?>, <?= (int)$r['file_count'] ?>)">
                                        <i class="bi bi-envelope"></i>
                                    </button>
                                    <a href="<?= e(url('requisition-print', ['id' => $r['id']])) ?>" class="btn btn-outline-dark" title="Print / View A4"><i class="bi bi-printer"></i></a>
                                    <a href="<?= e(url('requisition-pdf', ['id' => $r['id']])) ?>" class="btn btn-outline-secondary" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                    <a href="<?= e(url('requisitions-expenses', ['tab' => 'requisitions', 'edit_req' => $r['id']])) ?>" class="btn btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <form method="post" action="<?= url('requisition-delete') ?>" class="d-inline" onsubmit="return confirm('Delete <?= e($r['req_number']) ?>?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2 small" id="reqDirFooter"></div>
    </div>

<?php else: ?>
    <!-- =================================================================== -->
    <!-- TAB 2: EXPENSE REIMBURSEMENT FORM                                   -->
    <!-- =================================================================== -->
    <div class="card shadow-sm mb-4 border-danger-subtle">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="mb-0 fw-bold text-danger">
                    <i class="bi bi-receipt-cutoff me-1"></i>
                    <?= $editingExp ? 'Edit Expense Claim: ' . e($editingExp['claim_number']) : 'New Expense Reimbursement Form (Food / Transportation / Supplies)' ?>
                </h6>
                <small class="text-secondary">Log daily conveyance, food, and office/tech supply expenses with automatic branch currency conversion to <strong><?= e($expTargetCurr) ?></strong> and receipt uploads.</small>
            </div>
            <?php if ($editingExp): ?>
                <a href="<?= e(url('requisitions-expenses', ['tab' => 'expenses'])) ?>" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= url('expense-save') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)($editingExp['id'] ?? 0) ?>">

            <div class="card-body">
                <div class="row g-3 mb-4 pb-3 border-bottom">
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold small">Employee Name *</label>
                        <input class="form-control form-control-sm" name="employee_name" id="expEmpInp" list="empNameList"
                            value="<?= e($editingExp['employee_name'] ?? $defaultProfile['name']) ?>"
                            oninput="autoFillEmployeeMeta(this.value, 'expManagerInp', 'expDeptInp', 'expBranchSelect', onBranchChangeExp)" required>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold small">Manager Name</label>
                        <input class="form-control form-control-sm" name="manager_name" id="expManagerInp"
                            value="<?= e($editingExp['manager_name'] ?? $defaultProfile['manager']) ?>">
                    </div>
                    <div class="col-12 col-md-2">
                        <label class="form-label fw-semibold small">Department</label>
                        <input class="form-control form-control-sm" name="department_name" id="expDeptInp" list="deptNameList"
                            value="<?= e($editingExp['department_name'] ?? $defaultProfile['department']) ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-semibold small">Office / Branch *</label>
                        <select class="form-select form-select-sm" name="branch_id" id="expBranchSelect" onchange="onBranchChangeExp()">
                            <option value="" data-curr="<?= e($expTargetCurr) ?>">Global / HQ Office (<?= e($expTargetCurr) ?>)</option>
                            <?php foreach ($branches as $br): ?>
                                <?php $bIso = strtoupper(trim((string)($br['currency_code'] ?? $expTargetCurr))) ?: $expTargetCurr; ?>
                                <option value="<?= (int)$br['id'] ?>" data-curr="<?= e($bIso) ?>" <?= $expBranchId === (int)$br['id'] ? 'selected' : '' ?>>
                                    <?= e($br['code']) ?> — <?= e($br['name']) ?> (<?= e($bIso) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2 <?= $expSameCurr ? 'd-none' : '' ?>" id="expRateWrap">
                        <label class="form-label fw-semibold small"><span id="expRateCurrLabel"><?= e($expLocalCurr) ?></span> → <?= e($expTargetCurr) ?> Rate *</label>
                        <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm font-monospace fw-bold"
                            name="conversion_rate" id="expRateInp"
                            value="<?= e((string)$expInitRate) ?>"
                            oninput="recalcExpTable()">
                    </div>

                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold small">Business Purpose</label>
                        <input class="form-control form-control-sm" name="business_purpose"
                            value="<?= e($editingExp['business_purpose'] ?? '') ?>" placeholder="e.g. Vendor visit transportation & working lunch">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-semibold small">Claim #</label>
                        <input class="form-control form-control-sm font-monospace fw-bold" name="claim_number"
                            value="<?= e($editingExp['claim_number'] ?? $nextExpNumber) ?>" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-semibold small">Period From</label>
                        <input type="date" class="form-control form-control-sm" name="period_from"
                            value="<?= e($editingExp['period_from'] ?? date('Y-m-01')) ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-semibold small">Period To</label>
                        <input type="date" class="form-control form-control-sm" name="period_to"
                            value="<?= e($editingExp['period_to'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label fw-semibold small">Date Submitted *</label>
                        <input type="date" class="form-control form-control-sm" name="submitted_date"
                            value="<?= e($editingExp['submitted_date'] ?? date('Y-m-d')) ?>" required>
                    </div>
                </div>

                <!-- Itemized Expenses Table -->
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold small text-uppercase text-secondary">Itemized Expenses</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addExpRow()">
                        <i class="bi bi-plus-circle me-1"></i> Add Expense Line
                    </button>
                </div>

                <div class="table-responsive mb-3">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 130px;">Date *</th>
                                <th>Description *</th>
                                <th style="width: 165px;">Category</th>
                                <th style="width: 80px;">Qty</th>
                                <th style="width: 115px;">Price / Qty</th>
                                <th style="width: 80px;">Curr</th>
                                <th style="width: 120px;" class="text-end exp-local-col <?= $expSameCurr ? 'd-none' : '' ?>">Total (<span class="exp-local-curr-lbl"><?= e($expLocalCurr) ?></span>)</th>
                                <th style="width: 110px;" class="text-end">Total (<?= e($expTargetCurr) ?>)</th>
                                <th style="width: 40px;"></th>
                            </tr>
                        </thead>
                        <tbody id="expItemsBody">
                            <?php foreach ($expItems as $it): ?>
                                <?php $itCurr = strtoupper((string)($it['currency'] ?? $expLocalCurr)) ?: $expLocalCurr; ?>
                                <tr class="exp-row">
                                    <td><input type="date" class="form-control form-control-sm" name="item_date[]" value="<?= e($it['expense_date'] ?? date('Y-m-d')) ?>" required></td>
                                    <td><input class="form-control form-control-sm" name="item_description[]" value="<?= e($it['description'] ?? '') ?>" placeholder="e.g. Uber to vendor / Lunch..." required></td>
                                    <td>
                                        <select class="form-select form-select-sm exp-cat" name="item_category[]" onchange="recalcExpTable()">
                                            <?php foreach (\App\Services\RequisitionExpenseService::EXPENSE_CATEGORIES as $catName): ?>
                                                <option value="<?= e($catName) ?>" <?= ($it['category'] ?? 'Transportation') === $catName ? 'selected' : '' ?>><?= e($catName) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end exp-qty" name="item_quantity[]" value="<?= e((string)($it['quantity'] ?? '1')) ?>" oninput="recalcExpTable()"></td>
                                    <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end exp-price" name="item_price[]" value="<?= e((string)($it['unit_price'] ?? '')) ?>" placeholder="0.00" oninput="recalcExpTable()"></td>
                                    <td>
                                        <select class="form-select form-select-sm exp-curr" name="item_currency[]" onchange="recalcExpTable()">
                                            <?php foreach ($allCurrencyCodes as $cIso): ?>
                                                <option value="<?= e($cIso) ?>" <?= $itCurr === $cIso ? 'selected' : '' ?>><?= e($cIso) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="text-end font-monospace small fw-semibold exp-bdt-cell exp-local-col <?= $expSameCurr ? 'd-none' : '' ?>">0.00</td>
                                    <td class="text-end font-monospace small fw-semibold exp-usd-cell">0.00</td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeDynamicRow(this, '.exp-row', null, recalcExpTable)">
                                            <i class="bi bi-x"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Summary By Category + Totals Due + Receipts -->
                <div class="row g-3 align-items-start">
                    <div class="col-12 col-md-4">
                        <div class="border rounded p-2.5 bg-light small">
                            <div class="fw-bold mb-1.5">SUMMARY BY CATEGORY (<?= e($expTargetCurr) ?>)</div>
                            <div id="expCatSummaryBox" class="space-y-1"></div>
                        </div>
                        <div class="mt-2">
                            <label class="form-label fw-semibold small mb-1">Attach Receipts (Photos / PDFs)</label>
                            <input type="file" class="form-control form-control-sm" name="receipt_files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp">
                        </div>
                    </div>

                    <div class="col-12 col-md-4">
                        <label class="form-label fw-semibold small">Claim Status</label>
                        <select class="form-select form-select-sm" name="status">
                            <?php foreach (['submitted', 'draft', 'approved', 'reimbursed', 'rejected'] as $st): ?>
                                <option value="<?= $st ?>" <?= ($editingExp['status'] ?? 'submitted') === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 col-md-4">
                        <table class="table table-sm table-bordered mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>TOTALS</th>
                                    <th class="text-end exp-local-col <?= $expSameCurr ? 'd-none' : '' ?>"><span class="exp-local-curr-lbl"><?= e($expLocalCurr) ?></span></th>
                                    <th class="text-end"><?= e($expTargetCurr) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-semibold">Subtotal</td>
                                    <td class="text-end font-monospace fw-bold exp-local-col <?= $expSameCurr ? 'd-none' : '' ?>" id="expSubBdt">0.00</td>
                                    <td class="text-end font-monospace fw-bold" id="expSubUsd">0.00</td>
                                </tr>
                                <tr>
                                    <td>Less: Cash Advance (<span class="exp-local-curr-lbl"><?= e($expLocalCurr) ?></span>)</td>
                                    <td class="exp-local-col <?= $expSameCurr ? 'd-none' : '' ?>">
                                        <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace"
                                            name="cash_advance_bdt" id="expAdvBdt"
                                            value="<?= e((string)($editingExp['cash_advance_bdt'] ?? '0')) ?>" oninput="recalcExpTable()">
                                    </td>
                                    <td class="text-end font-monospace text-secondary" id="expAdvUsdCell">
                                        <?php if ($expSameCurr): ?>
                                            <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace"
                                                name="cash_advance_usd" id="expAdvUsdInp"
                                                value="<?= e((string)($editingExp['cash_advance_usd'] ?? '0')) ?>" oninput="recalcExpTable()">
                                        <?php else: ?>
                                            <span id="expAdvUsd">0.00</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr class="table-danger fw-bold">
                                    <td>TOTAL DUE</td>
                                    <td class="text-end font-monospace exp-local-col <?= $expSameCurr ? 'd-none' : '' ?>" id="expNetBdt">0.00</td>
                                    <td class="text-end font-monospace" id="expNetUsd">0.00</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card-footer bg-white py-3 d-flex justify-content-end gap-2">
                <button type="submit" class="btn btn-sm btn-outline-primary fw-semibold px-3">
                    <i class="bi bi-save me-1"></i> Save Expense Claim
                </button>
                <button type="submit" name="save_and_print" value="1" class="btn btn-sm btn-danger fw-semibold px-3">
                    <i class="bi bi-printer-fill me-1"></i> Save &amp; Open A4 Reimbursement Form
                </button>
            </div>
        </form>
    </div>

    <!-- Saved Expense Claims Directory -->
    <div class="card shadow-sm">
        <div class="card-header bg-white py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="fw-bold">Submitted Expense Reimbursement Claims</span>
                <span class="badge bg-secondary" id="expDirBadge"><?= count($expenses) ?> Records</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="text" class="form-control form-control-sm" id="expDirSearch" placeholder="Search Claim #, employee, purpose..." oninput="expDirPager.go(1)" style="width: 220px;">
                <select class="form-select form-select-sm" id="expDirPerPage" onchange="expDirPager.go(1)" style="width: 110px;">
                    <option value="10" selected>10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="all">Show All</option>
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Claim #</th>
                        <th>Office / Branch</th>
                        <th>Submitted</th>
                        <th>Employee &amp; Dept</th>
                        <th>Business Purpose</th>
                        <th class="text-end">Local Due</th>
                        <th class="text-end">HQ Due</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($expenses)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-secondary py-4">No expense reimbursement claims submitted yet.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($expenses as $c): ?>
                        <?php
                        $cCurr = strtoupper((string)($c['local_currency'] ?? ($c['branch_currency'] ?? $targetCurrency))) ?: $targetCurrency;
                        $cTgt  = strtoupper((string)($c['target_currency'] ?? 'USD')) ?: 'USD';
                        $cHay  = strtolower(trim(($c['claim_number'] ?? '') . ' ' . ($c['branch_code'] ?? '') . ' ' . ($c['employee_name'] ?? '') . ' ' . ($c['department_name'] ?? '') . ' ' . ($c['business_purpose'] ?? '')));
                        ?>
                        <tr class="exp-dir-row" data-search="<?= e($cHay) ?>">
                            <td class="font-monospace fw-bold">
                                <a href="<?= e(url('expense-print', ['id' => $c['id']])) ?>" class="text-decoration-none"><?= e($c['claim_number']) ?></a>
                                <div class="small text-secondary fw-normal"><?= (int)$c['item_count'] ?> items · <?= (int)$c['file_count'] ?> receipts</div>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge text-bg-dark font-monospace"><?= e($c['branch_code'] ?: 'GLOBAL') ?></span>
                            </td>
                            <td class="text-nowrap small"><?= e($c['submitted_date']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= e($c['employee_name']) ?></div>
                                <div class="small text-secondary"><?= e($c['department_name'] ?? '—') ?></div>
                            </td>
                            <td class="small"><?= e($c['business_purpose'] ?? '—') ?></td>
                            <td class="text-end font-monospace fw-bold">
                                <?= $cCurr === $cTgt ? '—' : (e($cCurr) . ' ' . number_format((float)$c['total_due_bdt'], 2)) ?>
                            </td>
                            <td class="text-end font-monospace fw-bold text-primary"><?= e($cTgt) ?> <?= number_format((float)$c['total_due_usd'], 2) ?></td>
                            <td><span class="badge text-bg-light border text-capitalize"><?= e($c['status']) ?></span></td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-primary" title="Email Form (CC/BCC & Attachments)"
                                        onclick="openReqExpEmailModal('expense', <?= (int)$c['id'] ?>, <?= e(json_encode((string)$c['claim_number'])) ?>, <?= e(json_encode((string)$c['employee_name'])) ?>, <?= (int)$c['file_count'] ?>)">
                                        <i class="bi bi-envelope"></i>
                                    </button>
                                    <a href="<?= e(url('expense-print', ['id' => $c['id']])) ?>" class="btn btn-outline-dark" title="Print / View A4"><i class="bi bi-printer"></i></a>
                                    <a href="<?= e(url('expense-pdf', ['id' => $c['id']])) ?>" class="btn btn-outline-secondary" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                    <a href="<?= e(url('requisitions-expenses', ['tab' => 'expenses', 'edit_exp' => $c['id']])) ?>" class="btn btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <form method="post" action="<?= url('expense-delete') ?>" class="d-inline" onsubmit="return confirm('Delete <?= e($c['claim_number']) ?>?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2 small" id="expDirFooter"></div>
    </div>
<?php endif; ?>

<!-- Shared Modal: Email Requisition / Expense Form with CC, BCC & Additional Attachments -->
<div class="modal fade" id="reqExpEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-envelope-paper text-primary me-2"></i>Email <span id="reModalTitleRef"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('requisition-expense-send-email') ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="form_type" id="reModalFormType" value="requisition">
                <input type="hidden" name="id" id="reModalId" value="">
                <input type="hidden" name="return_to" value="list">
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-12">
                            <label class="form-label fw-semibold small mb-1">To (Accounts / Manager Email) *</label>
                            <input type="text" class="form-control form-control-sm" name="to_email"
                                placeholder="accounts@company.com (comma-separated for multiple)" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small mb-1">CC (Optional)</label>
                            <input type="text" class="form-control form-control-sm" name="cc_emails"
                                placeholder="manager@company.com">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small mb-1">BCC (Optional)</label>
                            <input type="text" class="form-control form-control-sm" name="bcc_emails"
                                placeholder="audit@company.com">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold small mb-1">Subject *</label>
                        <input type="text" class="form-control form-control-sm fw-semibold" name="email_subject" id="reModalSubject" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold small mb-1">Message *</label>
                        <textarea class="form-control form-control-sm" name="email_body" id="reModalBody" rows="4" required></textarea>
                    </div>
                    <div class="border rounded p-2.5 bg-light">
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" name="attach_pdf" value="1" id="reModalAttachPdf" checked>
                            <label class="form-check-label small fw-semibold" for="reModalAttachPdf">
                                Attach official A4 PDF (<span class="font-monospace" id="reModalPdfName"></span>)
                            </label>
                        </div>
                        <div class="form-check mb-2 d-none" id="reModalSavedWrap">
                            <input class="form-check-input" type="checkbox" name="attach_saved_files" value="1" id="reModalAttachSaved" checked>
                            <label class="form-check-label small fw-semibold" for="reModalAttachSaved">
                                Include <span id="reModalSavedCount">0</span> uploaded receipt/invoice attachment(s)
                            </label>
                        </div>
                        <div>
                            <label class="form-label fw-semibold small mb-1">
                                <i class="bi bi-paperclip me-1"></i>Additional Attachments (Optional — Invoices, Quotes, Receipts)
                            </label>
                            <input type="file" class="form-control form-control-sm" name="extra_attachments[]" multiple
                                accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.csv,.zip">
                            <div class="form-text small">Hold <kbd>Ctrl</kbd> / <kbd>Cmd</kbd> to attach multiple files (max 10 MB each).</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                        <i class="bi bi-send-fill me-1"></i> Send Email Now
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<datalist id="empNameList">
    <?php foreach ($employees as $emp): ?>
        <option value="<?= e($emp['name']) ?>"><?= e($emp['employee_code']) ?> — <?= e($emp['department_name'] ?? '') ?></option>
    <?php endforeach; ?>
</datalist>
<datalist id="deptNameList">
    <?php foreach ($departments as $d): ?>
        <option value="<?= e($d['name']) ?>">
        <?php endforeach; ?>
</datalist>
<datalist id="vendorNameList">
    <?php foreach ($vendors as $v): ?>
        <option value="<?= e($v['name']) ?>">
        <?php endforeach; ?>
</datalist>

<script>
    const employeeDirectory = <?= json_encode($employees, JSON_UNESCAPED_UNICODE) ?>;
    const expenseCategories = <?= json_encode(\App\Services\RequisitionExpenseService::EXPENSE_CATEGORIES) ?>;
    const reqTargetCurrency = <?= json_encode($reqTargetCurr) ?>;
    const expTargetCurrency = <?= json_encode($expTargetCurr) ?>;
    const ratesPerTargetMap = <?= json_encode($ratesPerTarget, JSON_UNESCAPED_UNICODE) ?>;
    const allCurrenciesList = <?= json_encode(array_values($allCurrencyCodes), JSON_UNESCAPED_UNICODE) ?>;

    function filterPickerList(searchInputId, listId) {
        const q = (document.getElementById(searchInputId)?.value || '').trim().toLowerCase();
        const list = document.getElementById(listId);
        if (!list) return;
        list.querySelectorAll('.source-picker-item').forEach(item => {
            const hay = item.dataset.search || '';
            item.classList.toggle('d-none', q !== '' && !hay.includes(q));
        });
    }

    function togglePickerRowHighlight(chk, listId, badgeId) {
        const row = chk.closest('.source-picker-item');
        if (row) row.classList.toggle('is-checked', chk.checked);
        updatePickerBadge(listId, badgeId);
    }

    function updatePickerBadge(listId, badgeId) {
        const list = document.getElementById(listId);
        const badge = document.getElementById(badgeId);
        if (!list || !badge) return;
        const cnt = list.querySelectorAll('input[type="checkbox"]:checked').length;
        badge.textContent = cnt + ' selected';
    }

    function clearPickerSelection(listId, badgeId) {
        const list = document.getElementById(listId);
        if (!list) return;
        list.querySelectorAll('input[type="checkbox"]:checked').forEach(chk => {
            chk.checked = false;
            const row = chk.closest('.source-picker-item');
            if (row) row.classList.remove('is-checked');
        });
        updatePickerBadge(listId, badgeId);
    }

    async function importCheckedSources(type, listId, replaceExisting) {
        const list = document.getElementById(listId);
        if (!list) return;
        const selectedIds = Array.from(list.querySelectorAll('input[type="checkbox"]:checked')).map(c => c.value).filter(Boolean);
        if (selectedIds.length === 0) {
            alert('Please tick at least one ' + (type === 'wo' ? 'Work Order' : 'Purchase Order') + ' first.');
            return;
        }

        try {
            const responses = await Promise.all(
                selectedIds.map(id =>
                    fetch('<?= url('requisition-import-source') ?>&type=' + encodeURIComponent(type) + '&id=' + encodeURIComponent(id))
                    .then(r => r.json())
                )
            );

            const tbody = document.getElementById('reqItemsBody');
            if (replaceExisting) {
                tbody.innerHTML = '';
            } else {
                const rows = tbody.querySelectorAll('.req-row');
                if (rows.length === 1) {
                    const descVal = (rows[0].querySelector('input[name="item_description[]"]')?.value || '').trim();
                    if (descVal === '') rows[0].remove();
                }
            }

            const refCodes = [];
            let earliestDate = '';
            let latestDate = '';

            responses.forEach(res => {
                if (!res.ok || !res.data) return;
                const d = res.data;
                if (d.ref_code) refCodes.push(d.ref_code);
                if (d.period_date) {
                    if (!earliestDate || d.period_date < earliestDate) earliestDate = d.period_date;
                    if (!latestDate || d.period_date > latestDate) latestDate = d.period_date;
                }
                (d.items || []).forEach(it => addReqRow(it));
            });

            const purposeInp = document.getElementById('reqPurposeInp');
            if (purposeInp && refCodes.length > 0) {
                const newRefs = 'Procurement per ' + refCodes.join(', ');
                if (replaceExisting || !purposeInp.value.trim()) {
                    purposeInp.value = newRefs;
                } else {
                    purposeInp.value = purposeInp.value.trim() + ' + ' + refCodes.join(', ');
                }
            }

            if (earliestDate) document.getElementById('reqPeriodFrom').value = earliestDate;
            if (latestDate) document.getElementById('reqPeriodTo').value = latestDate;

            recalcReqTable();
        } catch (e) {
            alert('Failed to load selected records.');
        }
    }

    function openReqExpEmailModal(formType, id, refNum, personName, savedCount) {
        document.getElementById('reModalFormType').value = formType;
        document.getElementById('reModalId').value = id;
        document.getElementById('reModalTitleRef').textContent = refNum;
        document.getElementById('reModalPdfName').textContent = refNum.replace(/[^A-Za-z0-9_-]+/g, '_') + '.pdf';

        const label = formType === 'expense' ? 'Expense Reimbursement Form' : 'Requisition Form';
        document.getElementById('reModalSubject').value = refNum + ' — ' + label;
        document.getElementById('reModalBody').value =
            'Hello,\n\nPlease find attached ' + label + ' (' + refNum + ') submitted by ' + personName + '.\n\nBest regards,\n' + personName;

        const savedWrap = document.getElementById('reModalSavedWrap');
        if (savedWrap) {
            savedWrap.classList.toggle('d-none', !savedCount || savedCount <= 0);
            const cntEl = document.getElementById('reModalSavedCount');
            if (cntEl) cntEl.textContent = String(savedCount || 0);
        }

        bootstrap.Modal.getOrCreateInstance(document.getElementById('reqExpEmailModal')).show();
    }

    function getSelectedBranchCurrency(selectId, fallbackCurr) {
        const sel = document.getElementById(selectId);
        if (!sel) return fallbackCurr;
        const opt = sel.options[sel.selectedIndex];
        return ((opt && opt.dataset && opt.dataset.curr) ? opt.dataset.curr : fallbackCurr).toUpperCase();
    }

    function autoFillEmployeeMeta(nameVal, managerInputId, deptInputId, branchSelectId, onBranchCallback) {
        const clean = (nameVal || '').trim().toLowerCase();
        const match = employeeDirectory.find(e => (e.name || '').trim().toLowerCase() === clean);
        if (!match) return;
        const mInp = document.getElementById(managerInputId);
        const dInp = document.getElementById(deptInputId);
        const bSel = document.getElementById(branchSelectId);
        if (mInp && match.manager_name) mInp.value = match.manager_name;
        if (dInp && match.department_name) dInp.value = match.department_name;
        if (bSel && match.branch_id) {
            bSel.value = String(match.branch_id);
            if (typeof onBranchCallback === 'function') onBranchCallback();
        }
    }

    function onBranchChangeReq() {
        const localCurr = getSelectedBranchCurrency('reqBranchSelect', reqTargetCurrency);
        const isSame = (localCurr === reqTargetCurrency);
        const rateWrap = document.getElementById('reqRateWrap');
        const rateInp = document.getElementById('reqRateInp');
        const rateLbl = document.getElementById('reqRateCurrLabel');

        if (rateWrap) rateWrap.classList.toggle('d-none', isSame);
        if (rateLbl) rateLbl.textContent = localCurr;
        if (rateInp) {
            rateInp.value = isSame ? '1' : String(ratesPerTargetMap[localCurr] || 1);
        }

        document.querySelectorAll('.req-local-curr-lbl').forEach(el => (el.textContent = localCurr));
        document.querySelectorAll('.req-local-col').forEach(el => el.classList.toggle('d-none', isSame));

        const advCell = document.getElementById('reqAdvUsdCell');
        if (advCell) {
            if (isSame && !document.getElementById('reqAdvUsdInp')) {
                advCell.innerHTML = '<input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace" name="cash_advance_usd" id="reqAdvUsdInp" value="0" oninput="recalcReqTable()">';
            } else if (!isSame && !document.getElementById('reqAdvUsd')) {
                advCell.innerHTML = '<span id="reqAdvUsd">0.00</span>';
            }
        }

        document.querySelectorAll('.req-curr').forEach(sel => {
            sel.value = localCurr;
        });

        recalcReqTable();
    }

    function onBranchChangeExp() {
        const localCurr = getSelectedBranchCurrency('expBranchSelect', expTargetCurrency);
        const isSame = (localCurr === expTargetCurrency);
        const rateWrap = document.getElementById('expRateWrap');
        const rateInp = document.getElementById('expRateInp');
        const rateLbl = document.getElementById('expRateCurrLabel');

        if (rateWrap) rateWrap.classList.toggle('d-none', isSame);
        if (rateLbl) rateLbl.textContent = localCurr;
        if (rateInp) {
            rateInp.value = isSame ? '1' : String(ratesPerTargetMap[localCurr] || 1);
        }

        document.querySelectorAll('.exp-local-curr-lbl').forEach(el => (el.textContent = localCurr));
        document.querySelectorAll('.exp-local-col').forEach(el => el.classList.toggle('d-none', isSame));

        const advCell = document.getElementById('expAdvUsdCell');
        if (advCell) {
            if (isSame && !document.getElementById('expAdvUsdInp')) {
                advCell.innerHTML = '<input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace" name="cash_advance_usd" id="expAdvUsdInp" value="0" oninput="recalcExpTable()">';
            } else if (!isSame && !document.getElementById('expAdvUsd')) {
                advCell.innerHTML = '<span id="expAdvUsd">0.00</span>';
            }
        }

        document.querySelectorAll('.exp-curr').forEach(sel => {
            sel.value = localCurr;
        });

        recalcExpTable();
    }

    function addReqRow(prefill = {}) {
        const tbody = document.getElementById('reqItemsBody');
        if (!tbody) return;
        const localCurr = getSelectedBranchCurrency('reqBranchSelect', reqTargetCurrency);
        const isSame = (localCurr === reqTargetCurrency);
        const curr = (prefill.currency || localCurr).toUpperCase();
        const currOpts = allCurrenciesList.map(c => `<option value="${escapeHtml(c)}" ${curr === c ? 'selected' : ''}>${escapeHtml(c)}</option>`).join('');

        const tr = document.createElement('tr');
        tr.className = 'req-row';
        tr.innerHTML = `
            <td class="text-center fw-bold req-sn">1</td>
            <td><input class="form-control form-control-sm" name="item_description[]" value="${escapeHtml(prefill.description || '')}" placeholder="Item description..." required></td>
            <td><input class="form-control form-control-sm req-vendor" name="item_vendor[]" list="vendorNameList" value="${escapeHtml(prefill.vendor_name || '')}" placeholder="Vendor name"></td>
            <td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end req-qty" name="item_quantity[]" value="${prefill.quantity || 1}" oninput="recalcReqTable()"></td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end req-price" name="item_price[]" value="${prefill.unit_price || ''}" placeholder="0.00" oninput="recalcReqTable()"></td>
            <td><select class="form-select form-select-sm req-curr" name="item_currency[]" onchange="recalcReqTable()">${currOpts}</select></td>
            <td class="text-end font-monospace small fw-semibold req-bdt-cell req-local-col ${isSame ? 'd-none' : ''}">0.00</td>
            <td class="text-end font-monospace small fw-semibold req-usd-cell">0.00</td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeDynamicRow(this, '.req-row', '.req-sn', recalcReqTable)">
                    <i class="bi bi-x"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        renumberTable('.req-row', '.req-sn');
        recalcReqTable();
    }

    function addExpRow() {
        const tbody = document.getElementById('expItemsBody');
        if (!tbody) return;
        const localCurr = getSelectedBranchCurrency('expBranchSelect', expTargetCurrency);
        const isSame = (localCurr === expTargetCurrency);
        const today = new Date().toISOString().slice(0, 10);
        const catOpts = expenseCategories.map(c => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');
        const currOpts = allCurrenciesList.map(c => `<option value="${escapeHtml(c)}" ${localCurr === c ? 'selected' : ''}>${escapeHtml(c)}</option>`).join('');

        const tr = document.createElement('tr');
        tr.className = 'exp-row';
        tr.innerHTML = `
            <td><input type="date" class="form-control form-control-sm" name="item_date[]" value="${today}" required></td>
            <td><input class="form-control form-control-sm" name="item_description[]" placeholder="e.g. Uber to vendor / Lunch..." required></td>
            <td><select class="form-select form-select-sm exp-cat" name="item_category[]" onchange="recalcExpTable()">${catOpts}</select></td>
            <td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end exp-qty" name="item_quantity[]" value="1" oninput="recalcExpTable()"></td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end exp-price" name="item_price[]" placeholder="0.00" oninput="recalcExpTable()"></td>
            <td><select class="form-select form-select-sm exp-curr" name="item_currency[]" onchange="recalcExpTable()">${currOpts}</select></td>
            <td class="text-end font-monospace small fw-semibold exp-bdt-cell exp-local-col ${isSame ? 'd-none' : ''}">0.00</td>
            <td class="text-end font-monospace small fw-semibold exp-usd-cell">0.00</td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeDynamicRow(this, '.exp-row', null, recalcExpTable)">
                    <i class="bi bi-x"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
    }

    function removeDynamicRow(btn, rowSelector, snSelector, recalcFn) {
        if (document.querySelectorAll(rowSelector).length <= 1) return;
        btn.closest('tr').remove();
        if (snSelector) renumberTable(rowSelector, snSelector);
        if (recalcFn) recalcFn();
    }

    function renumberTable(rowSelector, snSelector) {
        document.querySelectorAll(rowSelector).forEach((r, i) => {
            const sn = r.querySelector(snSelector);
            if (sn) sn.textContent = String(i + 1);
        });
    }

    function recalcReqTable() {
        const localCurr = getSelectedBranchCurrency('reqBranchSelect', reqTargetCurrency);
        const isSame = (localCurr === reqTargetCurrency);
        const rate = isSame ? 1.0 : Math.max(0.0001, parseFloat(document.getElementById('reqRateInp')?.value || '1') || 1);
        let subLocal = 0,
            subTgt = 0;
        const vendorMap = {};

        document.querySelectorAll('.req-row').forEach(row => {
            const qty = parseFloat(row.querySelector('.req-qty')?.value || '0') || 0;
            const price = parseFloat(row.querySelector('.req-price')?.value || '0') || 0;
            const curr = row.querySelector('.req-curr')?.value || localCurr;
            const vendor = (row.querySelector('.req-vendor')?.value || '').trim() || 'Other / No Vendor';
            const raw = qty * price;
            let loc = raw,
                tgt = raw;
            if (!isSame) {
                if (curr === reqTargetCurrency) {
                    tgt = raw;
                    loc = raw * rate;
                } else {
                    loc = raw;
                    tgt = raw / rate;
                }
            }

            subLocal += loc;
            subTgt += tgt;
            vendorMap[vendor] = (vendorMap[vendor] || 0) + tgt;

            const bdtCell = row.querySelector('.req-bdt-cell');
            if (bdtCell) bdtCell.textContent = loc.toFixed(2);
            row.querySelector('.req-usd-cell').textContent = tgt.toFixed(2);
        });

        let advLocal = 0,
            advTgt = 0;
        if (isSame) {
            advTgt = parseFloat(document.getElementById('reqAdvUsdInp')?.value || '0') || 0;
            advLocal = advTgt;
        } else {
            advLocal = parseFloat(document.getElementById('reqAdvBdt')?.value || '0') || 0;
            advTgt = advLocal / rate;
            const advSpan = document.getElementById('reqAdvUsd');
            if (advSpan) advSpan.textContent = advTgt.toFixed(2);
        }

        document.getElementById('reqSubBdt').textContent = subLocal.toFixed(2);
        document.getElementById('reqSubUsd').textContent = subTgt.toFixed(2);
        document.getElementById('reqNetBdt').textContent = (subLocal - advLocal).toFixed(2);
        document.getElementById('reqNetUsd').textContent = (subTgt - advTgt).toFixed(2);

        const box = document.getElementById('reqVendorSummaryBox');
        if (box) {
            const entries = Object.entries(vendorMap);
            box.innerHTML = entries.length ?
                entries.map(([v, u]) => `<div class="d-flex justify-content-between"><span>${escapeHtml(v)}</span><strong class="font-monospace">${escapeHtml(reqTargetCurrency)} ${u.toFixed(2)}</strong></div>`).join('') :
                'Add items to see vendor breakdown.';
        }
    }

    function recalcExpTable() {
        const localCurr = getSelectedBranchCurrency('expBranchSelect', expTargetCurrency);
        const isSame = (localCurr === expTargetCurrency);
        const rate = isSame ? 1.0 : Math.max(0.0001, parseFloat(document.getElementById('expRateInp')?.value || '1') || 1);
        let subLocal = 0,
            subTgt = 0;
        const catMap = {};
        expenseCategories.forEach(c => (catMap[c] = 0));

        document.querySelectorAll('.exp-row').forEach(row => {
            const qty = parseFloat(row.querySelector('.exp-qty')?.value || '0') || 0;
            const price = parseFloat(row.querySelector('.exp-price')?.value || '0') || 0;
            const curr = row.querySelector('.exp-curr')?.value || localCurr;
            const cat = row.querySelector('.exp-cat')?.value || 'Transportation';
            const raw = qty * price;
            let loc = raw,
                tgt = raw;
            if (!isSame) {
                if (curr === expTargetCurrency) {
                    tgt = raw;
                    loc = raw * rate;
                } else {
                    loc = raw;
                    tgt = raw / rate;
                }
            }

            subLocal += loc;
            subTgt += tgt;
            catMap[cat] = (catMap[cat] || 0) + tgt;

            const bdtCell = row.querySelector('.exp-bdt-cell');
            if (bdtCell) bdtCell.textContent = loc.toFixed(2);
            row.querySelector('.exp-usd-cell').textContent = tgt.toFixed(2);
        });

        let advLocal = 0,
            advTgt = 0;
        if (isSame) {
            advTgt = parseFloat(document.getElementById('expAdvUsdInp')?.value || '0') || 0;
            advLocal = advTgt;
        } else {
            advLocal = parseFloat(document.getElementById('expAdvBdt')?.value || '0') || 0;
            advTgt = advLocal / rate;
            const advSpan = document.getElementById('expAdvUsd');
            if (advSpan) advSpan.textContent = advTgt.toFixed(2);
        }

        document.getElementById('expSubBdt').textContent = subLocal.toFixed(2);
        document.getElementById('expSubUsd').textContent = subTgt.toFixed(2);
        document.getElementById('expNetBdt').textContent = (subLocal - advLocal).toFixed(2);
        document.getElementById('expNetUsd').textContent = (subTgt - advTgt).toFixed(2);

        const box = document.getElementById('expCatSummaryBox');
        if (box) {
            box.innerHTML = Object.entries(catMap)
                .map(([c, u]) => `<div class="d-flex justify-content-between"><span>${escapeHtml(c)}</span><strong class="font-monospace">${escapeHtml(expTargetCurrency)} ${u.toFixed(2)}</strong></div>`)
                .join('');
        }
    }

    function createTablePager(rowSelector, searchId, perPageId, badgeId, footerId, singularLabel) {
        let currentPage = 1;

        function go(page) {
            const rows = Array.from(document.querySelectorAll(rowSelector));
            const badge = document.getElementById(badgeId);
            const footer = document.getElementById(footerId);
            if (rows.length === 0) {
                if (footer) footer.innerHTML = '';
                return;
            }

            const q = (document.getElementById(searchId)?.value || '').trim().toLowerCase();
            const perVal = document.getElementById(perPageId)?.value || '10';
            const matched = rows.filter(r => q === '' || (r.dataset.search || '').includes(q));
            const total = matched.length;
            const perPage = perVal === 'all' ? Math.max(1, total) : Math.max(1, parseInt(perVal, 10) || 10);
            const totalPages = Math.max(1, Math.ceil(total / perPage));
            currentPage = Math.min(Math.max(1, page || 1), totalPages);

            const startIdx = (currentPage - 1) * perPage;
            const endIdx = perVal === 'all' ? total : Math.min(total, startIdx + perPage);

            rows.forEach(r => r.classList.add('d-none'));
            matched.slice(startIdx, endIdx).forEach(r => r.classList.remove('d-none'));

            if (badge) badge.textContent = total + ' ' + singularLabel + (total === 1 ? '' : 's');

            if (footer) {
                if (total === 0) {
                    footer.innerHTML = '<span class="text-secondary">No matching records found.</span>';
                    return;
                }
                let btns = '';
                if (perVal !== 'all' && totalPages > 1) {
                    btns += `<div class="btn-group btn-group-sm">`;
                    btns += `<button type="button" class="btn btn-outline-secondary" ${currentPage <= 1 ? 'disabled' : ''} onclick="this.blur(); window.__pagers['${footerId}'].go(${currentPage - 1})">&laquo; Prev</button>`;
                    for (let p = 1; p <= totalPages; p++) {
                        if (p === 1 || p === totalPages || Math.abs(p - currentPage) <= 1) {
                            btns += `<button type="button" class="btn ${p === currentPage ? 'btn-primary' : 'btn-outline-secondary'}" onclick="this.blur(); window.__pagers['${footerId}'].go(${p})">${p}</button>`;
                        } else if (Math.abs(p - currentPage) === 2) {
                            btns += `<button type="button" class="btn btn-outline-secondary disabled">…</button>`;
                        }
                    }
                    btns += `<button type="button" class="btn btn-outline-secondary" ${currentPage >= totalPages ? 'disabled' : ''} onclick="this.blur(); window.__pagers['${footerId}'].go(${currentPage + 1})">Next &raquo;</button>`;
                    btns += `</div>`;
                }
                footer.innerHTML = `<span class="text-secondary">Showing <strong>${startIdx + 1}–${endIdx}</strong> of <strong>${total}</strong></span>${btns}`;
            }
        }

        return {
            go
        };
    }

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        } [m]));
    }

    window.__pagers = window.__pagers || {};
    let reqDirPager = {
        go: () => {}
    };
    let expDirPager = {
        go: () => {}
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (document.getElementById('reqItemsBody')) recalcReqTable();
        if (document.getElementById('expItemsBody')) recalcExpTable();

        if (document.getElementById('reqDirFooter')) {
            reqDirPager = createTablePager('.req-dir-row', 'reqDirSearch', 'reqDirPerPage', 'reqDirBadge', 'reqDirFooter', 'Record');
            window.__pagers['reqDirFooter'] = reqDirPager;
            reqDirPager.go(1);
        }
        if (document.getElementById('expDirFooter')) {
            expDirPager = createTablePager('.exp-dir-row', 'expDirSearch', 'expDirPerPage', 'expDirBadge', 'expDirFooter', 'Record');
            window.__pagers['expDirFooter'] = expDirPager;
            expDirPager.go(1);
        }
    });
</script>