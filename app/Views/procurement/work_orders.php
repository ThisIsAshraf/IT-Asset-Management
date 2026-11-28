<?php

/** @var array<int, array<string, mixed>> $workOrders */
/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<string, mixed>|null $editing */
/** @var string $nextWoNumber */
/** @var array<string, array<string, string>> $presets */
$workOrders   = $workOrders ?? [];
$vendors      = $vendors ?? [];
$branches     = $branches ?? [];
$editing      = $editing ?? null;
$nextWoNumber = $nextWoNumber ?? (\App\Controllers\SettingsController::getIdPrefix() . '-WO-' . date('Y') . '-0001');
$presets      = $presets ?? [];

$isEditMode   = ($editing !== null && (int)($editing['id'] ?? 0) > 0);
$isCloneMode  = ($editing !== null && (int)($editing['id'] ?? 0) === 0);
$openBuilder  = ($editing !== null);

$formWoId     = $isEditMode ? (int)$editing['id'] : 0;
$formWoNum    = $editing['wo_number'] ?? $nextWoNumber;
$formBranchId = (int)($editing['branch_id'] ?? 0);
$formWoDate   = $editing['wo_date'] ?? date('Y-m-d');
$formMode     = $editing['wo_mode'] ?? 'priced';
$formStatus   = $editing['status'] ?? 'issued';
$formVendorId = (int)($editing['vendor_id'] ?? 0);

$rawRecName    = trim((string)($editing['recipient_name'] ?? ''));
$formHonorific = 'Mr.';
$formRecName   = $rawRecName;
if ($rawRecName !== '') {
    if (preg_match('/^(Mr\.?|Ms\.?|Mrs\.?|Md\.?|Engr\.?|Dr\.?)\s+(.+)$/i', $rawRecName, $m)) {
        $prefixNorm    = rtrim($m[1], '.') . '.';
        $formHonorific = $prefixNorm;
        $formRecName   = trim($m[2]);
    } else {
        $formHonorific = 'Mr.';
        $formRecName   = $rawRecName;
    }
}

$formRecTitle = $editing['recipient_title'] ?? '';
$formCompany  = $editing['vendor_company'] ?? '';
$formAddress  = $editing['vendor_address'] ?? '';
$formEmail    = $editing['vendor_email'] ?? '';
$formPhone    = $editing['vendor_phone'] ?? '';
$formRefProp  = $editing['reference_proposal'] ?? '';
$formPropDate = $editing['proposal_date'] ?? '';
$formSubject  = $editing['subject'] ?? 'Work Order for Supply of IT Hardware & Accessories';
$formSalut    = $editing['salutation'] ?? 'Dear Sir/Madam,';
$formIntro    = $editing['intro_text'] ?? ($presets['hardware_priced']['intro'] ?? '');
$formSecNote  = $editing['secondary_note'] ?? '';
$formColLabel = $editing['item_col_label'] ?? 'Descriptions Of Items';
$formCurrency = $editing['currency'] ?? 'BDT';
$formWords    = $editing['amount_in_words'] ?? '';
$formTerms    = $editing['terms_text'] ?? ($presets['hardware_priced']['terms'] ?? '');

$defaultSigName  = (string)setting('wo_default_sig_name', '');
$defaultSigTitle = (string)setting('wo_default_sig_title', '');
$defaultSigPhone = (string)setting('wo_default_sig_phone', '');
$defaultSigEmail = (string)setting('wo_default_sig_email', '');

$formSigName  = $editing['signatory_name'] ?? $defaultSigName;
$formSigTitle = $editing['signatory_title'] ?? $defaultSigTitle;
$formSigPhone = $editing['signatory_phone'] ?? $defaultSigPhone;
$formSigEmail = $editing['signatory_email'] ?? $defaultSigEmail;

$formItems = !empty($editing['items']) ? $editing['items'] : [
    ['description' => '', 'quantity' => '1', 'unit_label' => 'Unit', 'unit_price' => '', 'line_total' => ''],
];

$allCurrencies = array_unique(array_merge(['BDT', 'USD', 'PHP', 'INR', 'EUR', 'GBP'], array_keys(\App\Controllers\SettingsController::getCurrencyRates())));

$totalWos      = count($workOrders);
$issuedCnt     = 0;
$pendingQteCnt = 0;
$completedCnt  = 0;
foreach ($workOrders as $w) {
    if (($w['status'] ?? '') === 'completed') $completedCnt++;
    else $issuedCnt++;
    if (($w['wo_mode'] ?? '') === 'unpriced') $pendingQteCnt++;
}
?>

<!-- Executive KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Total Work Orders</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format($totalWos) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Active / Issued</div>
                <div class="fs-4 fw-bold text-primary"><?= number_format($issuedCnt) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Pending Final Quote</div>
                <div class="fs-4 fw-bold text-warning-emphasis"><?= number_format($pendingQteCnt) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Completed / Converted to PO</div>
                <div class="fs-4 fw-bold text-success"><?= number_format($completedCnt) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Action Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-secondary">
        <i class="bi bi-file-earmark-richtext text-primary me-1"></i>
        Generate official vendor Work Orders (Priced or Pending Final Quote), email PDFs with CC/BCC, and convert to POs.
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('work-orders-export-csv')) ?>" class="btn btn-sm btn-outline-secondary bg-white">
            <i class="bi bi-filetype-csv me-1"></i> Export CSV
        </a>
        <button type="button" class="btn btn-sm btn-primary fw-semibold shadow-sm" onclick="toggleWoBuilder(true)">
            <i class="bi bi-plus-lg me-1"></i> Create New Work Order
        </button>
    </div>
</div>

<!-- Collapsible / Active Work Order Composer -->
<div class="card shadow-sm mb-4 border-primary <?= $openBuilder ? '' : 'd-none' ?>" id="woComposerCard">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h6 class="mb-0 fw-bold text-primary">
                <i class="bi bi-pencil-square me-1"></i>
                <?= $isEditMode ? 'Edit Work Order: ' . e($formWoNum) : ($isCloneMode ? 'Duplicate Work Order (New Reference)' : 'Create New Vendor Work Order') ?>
            </h6>
            <small class="text-secondary">All fields are customizable and render directly onto your official A4 Work Order layout.</small>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if ($openBuilder): ?>
                <a href="<?= e(url('work-orders')) ?>" class="btn btn-sm btn-outline-secondary">Cancel / Close</a>
            <?php else: ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleWoBuilder(false)">Close</button>
            <?php endif; ?>
        </div>
    </div>

    <form method="post" action="<?= url('work-order-save') ?>" id="workOrderForm">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $formWoId ?>">

        <div class="card-body">
            <!-- Step 1: Work Order Mode, Presets, Branch & Reference Metadata -->
            <div class="row g-3 mb-4 pb-3 border-bottom">
                <div class="col-12 col-md-4">
                    <label class="form-label fw-bold small">1. Work Order Type / Pricing Mode *</label>
                    <select class="form-select form-select-sm fw-semibold" name="wo_mode" id="woModeSelect" onchange="applyWoMode(this.value)">
                        <option value="priced" <?= $formMode === 'priced' ? 'selected' : '' ?>>
                            Priced Work Order (Unit Price, Total &amp; In Words)
                        </option>
                        <option value="unpriced" <?= $formMode === 'unpriced' ? 'selected' : '' ?>>
                            Unpriced / Pending Final Quote (Qty &amp; Description Only)
                        </option>
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label fw-bold small">2. Quick Preset (Intro + Terms &amp; Conditions)</label>
                    <select class="form-select form-select-sm" id="woPresetSelect" onchange="applyWoPreset(this.value)">
                        <option value="">-- Choose a Preset Template (Optional) --</option>
                        <?php foreach ($presets as $pKey => $pInfo): ?>
                            <option value="<?= e($pKey) ?>"><?= e($pInfo['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label fw-bold small">Office / Branch</label>
                    <select class="form-select form-select-sm" name="branch_id" id="woBranchSelect" onchange="syncWoBranchCurrency(this)">
                        <option value="" data-curr="USD">Global / All</option>
                        <?php foreach ($branches as $br): ?>
                            <?php $bIso = strtoupper(trim((string)($br['currency_code'] ?? 'USD'))) ?: 'USD'; ?>
                            <option value="<?= (int)$br['id'] ?>" data-curr="<?= e($bIso) ?>" <?= $formBranchId === (int)$br['id'] ? 'selected' : '' ?>>
                                <?= e($br['code']) ?> — <?= e($br['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <label class="form-label fw-bold small">Document Status</label>
                    <select class="form-select form-select-sm" name="status">
                        <option value="issued" <?= $formStatus === 'issued' ? 'selected' : '' ?>>Issued</option>
                        <option value="draft" <?= $formStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                        <option value="delivered" <?= $formStatus === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                        <option value="completed" <?= $formStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="cancelled" <?= $formStatus === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label fw-semibold small">Work Order No *</label>
                    <input class="form-control form-control-sm font-monospace fw-bold" name="wo_number" id="woNumberInput"
                        value="<?= e($formWoNum) ?>" required>
                </div>

                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold small">Issue Date *</label>
                    <input type="date" class="form-control form-control-sm" name="wo_date" id="woDateInput"
                        value="<?= e($formWoDate) ?>" onchange="refreshWoNumberForDate(this.value)" required>
                </div>

                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold small">Reference Proposal #</label>
                    <input class="form-control form-control-sm" name="reference_proposal" id="woRefPropInput"
                        value="<?= e($formRefProp) ?>" placeholder="e.g. QTN-2026-001 or Pending Final Quote">
                </div>

                <div class="col-12 col-md-3">
                    <label class="form-label fw-semibold small">Proposal Date</label>
                    <input class="form-control form-control-sm" name="proposal_date" id="woPropDateInput"
                        value="<?= e($formPropDate) ?>" placeholder="e.g. YYYY-MM-DD or TBD">
                </div>
            </div>

            <!-- Step 2: Recipient & Vendor Details -->
            <div class="row g-3 mb-4 pb-3 border-bottom">
                <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-bold small text-uppercase text-secondary">Vendor &amp; Recipient ("To:") Details</span>
                    <div class="d-flex align-items-center gap-2">
                        <select class="form-select form-select-sm" name="vendor_id" id="woVendorSelect" style="min-width: 260px;" onchange="populateVendorFields(this)">
                            <option value="">-- Select Saved Vendor or Type Manually --</option>
                            <?php foreach ($vendors as $v): ?>
                                <option value="<?= (int)$v['id'] ?>"
                                    <?= $formVendorId === (int)$v['id'] ? 'selected' : '' ?>
                                    data-name="<?= e($v['name'] ?? '') ?>"
                                    data-contact="<?= e($v['contact_name'] ?? '') ?>"
                                    data-email="<?= e($v['email'] ?? '') ?>"
                                    data-phone="<?= e($v['phone'] ?? '') ?>"
                                    data-address="<?= e($v['address'] ?? '') ?>">
                                    <?= e($v['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold small">Vendor / Supplier Company Name *</label>
                    <input class="form-control form-control-sm" name="vendor_company" id="woVendorCompany"
                        value="<?= e($formCompany) ?>" placeholder="e.g. Enterprise IT Solutions Ltd." required>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold small">Attention / Recipient Name</label>
                    <div class="input-group input-group-sm">
                        <select class="form-select" name="recipient_honorific" id="woRecipientHonorific" style="max-width: 82px;" onchange="syncSalutationFromRecipient()">
                            <option value="">None</option>
                            <?php foreach (['Mr.', 'Ms.', 'Mrs.', 'Md.', 'Engr.', 'Dr.'] as $hon): ?>
                                <option value="<?= $hon ?>" <?= $formHonorific === $hon ? 'selected' : '' ?>><?= $hon ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input class="form-control" name="recipient_name" id="woRecipientName"
                            value="<?= e($formRecName) ?>" placeholder="Recipient full name" oninput="syncSalutationFromRecipient()">
                    </div>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold small">Recipient Designation / Title</label>
                    <input class="form-control form-control-sm" name="recipient_title" id="woRecipientTitle"
                        value="<?= e($formRecTitle) ?>" placeholder="e.g. Corporate Sales Manager">
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold small">Vendor Address</label>
                    <textarea class="form-control form-control-sm" name="vendor_address" id="woVendorAddress" rows="2"
                        placeholder="Street address, floor, area, city..."><?= e($formAddress) ?></textarea>
                </div>

                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold small">Vendor Email</label>
                    <input type="email" class="form-control form-control-sm" name="vendor_email" id="woVendorEmail"
                        value="<?= e($formEmail) ?>" placeholder="sales@vendor.com">
                </div>

                <div class="col-6 col-md-3">
                    <label class="form-label fw-semibold small">Vendor Phone</label>
                    <input class="form-control form-control-sm" name="vendor_phone" id="woVendorPhone"
                        value="<?= e($formPhone) ?>" placeholder="+880-XXXX-XXXXXX">
                    <div class="form-check mt-1" id="saveNewVendorWrap">
                        <input class="form-check-input" type="checkbox" name="save_new_vendor" value="1" id="chkSaveNewVendor">
                        <label class="form-check-label small text-secondary" for="chkSaveNewVendor">Save to Vendor Directory</label>
                    </div>
                </div>
            </div>

            <!-- Step 3: Subject, Salutation & Opening Paragraphs -->
            <div class="row g-3 mb-4 pb-3 border-bottom">
                <div class="col-12 col-md-8">
                    <label class="form-label fw-semibold small">Work Order Subject *</label>
                    <input class="form-control form-control-sm fw-semibold" name="subject" id="woSubjectInput"
                        value="<?= e($formSubject) ?>" required>
                </div>

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold small">Salutation</label>
                    <input class="form-control form-control-sm" name="salutation" id="woSalutationInput"
                        value="<?= e($formSalut) ?>" placeholder="e.g. Dear Sir/Madam,">
                </div>

                <div class="col-12">
                    <label class="form-label fw-semibold small">Opening / Authorization Paragraph</label>
                    <textarea class="form-control form-control-sm" name="intro_text" id="woIntroInput" rows="2"><?= e($formIntro) ?></textarea>
                </div>

                <div class="col-12">
                    <label class="form-label fw-semibold small">Optional Secondary Scope / Note Paragraph (Before Items Table)</label>
                    <input class="form-control form-control-sm" name="secondary_note" id="woSecondaryInput"
                        value="<?= e($formSecNote) ?>" placeholder="Optional extra instruction line before the items table...">
                </div>
            </div>

            <!-- Step 4: Dynamic Line Items Table -->
            <div class="mb-4 pb-3 border-bottom">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-bold small text-uppercase text-secondary">Line Items Schedule</span>
                        <input type="text" class="form-control form-control-sm" name="item_col_label" id="woItemColLabel"
                            value="<?= e($formColLabel) ?>" style="width: 220px;" title="Table Description Column Header">
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <div class="input-group input-group-sm wo-priced-only <?= $formMode === 'unpriced' ? 'd-none' : '' ?>" style="width: 150px;">
                            <span class="input-group-text">Currency</span>
                            <select class="form-select" name="currency" id="woCurrencySelect" onchange="recalcWoTotals(true)">
                                <?php foreach ($allCurrencies as $c): ?>
                                    <option value="<?= e($c) ?>" <?= $formCurrency === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addWoItemRow()">
                            <i class="bi bi-plus-circle me-1"></i> Add Line Item
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-2" id="woItemsTable">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 52px;">S/N</th>
                                <th>Item / Service Description (Multi-line supported)</th>
                                <th style="width: 110px;">Qty</th>
                                <th style="width: 120px;">Unit</th>
                                <th class="wo-priced-only <?= $formMode === 'unpriced' ? 'd-none' : '' ?>" style="width: 150px;">Unit Price</th>
                                <th class="wo-priced-only <?= $formMode === 'unpriced' ? 'd-none' : '' ?>" style="width: 160px;">Amount</th>
                                <th class="text-center" style="width: 48px;"></th>
                            </tr>
                        </thead>
                        <tbody id="woItemsBody">
                            <?php foreach ($formItems as $idx => $item): ?>
                                <?php
                                $qVal = is_numeric($item['quantity'] ?? null) ? rtrim(rtrim(number_format((float)$item['quantity'], 2, '.', ''), '0'), '.') : '1';
                                $pVal = ($item['unit_price'] !== null && $item['unit_price'] !== '') ? (string)$item['unit_price'] : '';
                                $lVal = ($item['line_total'] !== null && $item['line_total'] !== '') ? number_format((float)$item['line_total'], 2, '.', '') : '0.00';
                                ?>
                                <tr class="wo-item-row">
                                    <td class="text-center fw-bold wo-sn-cell"><?= $idx + 1 ?></td>
                                    <td>
                                        <textarea class="form-control form-control-sm" name="item_description[]" rows="2"
                                            placeholder="Enter product specs or service description..." required><?= e($item['description'] ?? '') ?></textarea>
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end wo-qty-inp"
                                            name="item_quantity[]" value="<?= e($qVal) ?>" oninput="recalcWoTotals(true)" required>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control form-control-sm" name="item_unit[]"
                                            value="<?= e($item['unit_label'] ?? 'Unit') ?>" placeholder="Pc / Units / Job" list="woUnitSuggestions">
                                    </td>
                                    <td class="wo-priced-only <?= $formMode === 'unpriced' ? 'd-none' : '' ?>">
                                        <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end wo-price-inp"
                                            name="item_unit_price[]" value="<?= e($pVal) ?>" placeholder="0.00" oninput="recalcWoTotals(true)">
                                    </td>
                                    <td class="wo-priced-only <?= $formMode === 'unpriced' ? 'd-none' : '' ?>">
                                        <input type="text" class="form-control form-control-sm text-end font-monospace fw-bold bg-light wo-line-total"
                                            value="<?= e($lVal) ?>" readonly>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1.5" onclick="removeWoItemRow(this)" title="Remove row">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="wo-priced-only <?= $formMode === 'unpriced' ? 'd-none' : '' ?>">
                            <tr class="table-light fw-bold">
                                <td colspan="5" class="text-end">Total Amount (<span id="woTotalCurrLabel"><?= e($formCurrency) ?></span>):</td>
                                <td class="text-end font-monospace fs-6" id="woGrandTotalDisplay">0.00</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <datalist id="woUnitSuggestions">
                    <option value="Pc">
                    <option value="Pcs">
                    <option value="Unit">
                    <option value="Units">
                    <option value="Job">
                    <option value="Set">
                    <option value="Box">
                    <option value="Meter">
                </datalist>

                <div class="row g-2 align-items-center mt-1 wo-priced-only <?= $formMode === 'unpriced' ? 'd-none' : '' ?>">
                    <div class="col-12">
                        <label class="form-label fw-semibold small mb-1">Amount In Words (Auto-calculated — editable if needed)</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light fw-bold">In Words:</span>
                            <input type="text" class="form-control fw-semibold fst-italic" name="amount_in_words" id="woAmountWordsInput"
                                value="<?= e($formWords) ?>">
                            <button type="button" class="btn btn-outline-secondary" onclick="recalcWoTotals(true)" title="Regenerate words from total">
                                <i class="bi bi-arrow-clockwise"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 5: Terms & Conditions + Authorized Signatory -->
            <div class="row g-3">
                <div class="col-12 col-lg-7">
                    <label class="form-label fw-semibold small">Terms &amp; Conditions (One numbered point per line)</label>
                    <textarea class="form-control form-control-sm" name="terms_text" id="woTermsInput" rows="6"><?= e($formTerms) ?></textarea>
                    <div class="form-text small">Tip: Format each line as <code>Title: Description</code> (e.g., <code>Warranty: Standard 2-year warranty applies.</code>) — the title before the colon is automatically bolded on print.</div>
                </div>

                <div class="col-12 col-lg-5">
                    <div class="border rounded p-3 bg-light h-100">
                        <div class="fw-bold small text-uppercase text-secondary mb-2">Authorized Signatory ("Sincerely")</div>
                        <div class="mb-2">
                            <label class="form-label small mb-0.5">Signatory Full Name</label>
                            <input class="form-control form-control-sm" name="signatory_name" value="<?= e($formSigName) ?>" placeholder="Issuer full name">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small mb-0.5">Designation / Title</label>
                            <input class="form-control form-control-sm" name="signatory_title" value="<?= e($formSigTitle) ?>" placeholder="e.g. IT Operations Lead">
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small mb-0.5">Phone</label>
                                <input class="form-control form-control-sm" name="signatory_phone" value="<?= e($formSigPhone) ?>" placeholder="+880-XXXX-XXXXXX">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-0.5">Email</label>
                                <input class="form-control form-control-sm" name="signatory_email" value="<?= e($formSigEmail) ?>" placeholder="it@company.com">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-footer bg-white py-3 d-flex flex-wrap justify-content-end gap-2">
            <button type="submit" class="btn btn-sm btn-outline-primary fw-semibold px-3">
                <i class="bi bi-save me-1"></i> Save Work Order
            </button>
            <button type="submit" name="save_and_print" value="1" class="btn btn-sm btn-primary fw-semibold px-3">
                <i class="bi bi-printer-fill me-1"></i> Save &amp; Open Printable A4 PDF
            </button>
        </div>
    </form>
</div>

<!-- Issued Work Orders Directory -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-2.5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <span class="fw-bold">Issued Vendor Work Orders</span>
            <div class="d-flex align-items-center gap-2">
                <select class="form-select form-select-sm" id="woPerPageSelect" onchange="renderWorkOrderPage(1)" style="width: 110px;">
                    <option value="10" selected>10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="100">100 / page</option>
                    <option value="all">Show All</option>
                </select>
                <span class="badge bg-secondary" id="woVisibleCountBadge"><?= $totalWos ?> Work Orders</span>
            </div>
        </div>

        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="woTableSearchInput"
                        placeholder="Search WO #, vendor, contact, proposal #, or subject..."
                        oninput="renderWorkOrderPage(1)">
                </div>
            </div>
            <div class="col-4 col-md-3">
                <select class="form-select form-select-sm" id="woBranchFilter" onchange="renderWorkOrderPage(1)">
                    <option value="">All Offices / Branches</option>
                    <option value="0">Global / Unassigned</option>
                    <?php foreach ($branches as $br): ?>
                        <option value="<?= (int)$br['id'] ?>"><?= e($br['code']) ?> — <?= e($br['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-4 col-md-2">
                <select class="form-select form-select-sm" id="woModeFilter" onchange="renderWorkOrderPage(1)">
                    <option value="">All Modes</option>
                    <option value="priced">Priced</option>
                    <option value="unpriced">Pending Quote</option>
                </select>
            </div>
            <div class="col-4 col-md-3">
                <select class="form-select form-select-sm" id="woStatusFilter" onchange="renderWorkOrderPage(1)">
                    <option value="">All Statuses</option>
                    <option value="issued">Issued</option>
                    <option value="draft">Draft</option>
                    <option value="delivered">Delivered</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Work Order #</th>
                    <th>Branch</th>
                    <th>Date</th>
                    <th>Vendor &amp; Attention</th>
                    <th>Subject &amp; Ref Proposal</th>
                    <th>Total Amount</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($workOrders)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-5">
                            No Work Orders created yet. Click <strong>Create New Work Order</strong> above to issue your first vendor Work Order.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($workOrders as $w): ?>
                    <?php
                    $wMode   = (string)($w['wo_mode'] ?? 'priced');
                    $wStatus = (string)($w['status'] ?? 'issued');
                    $wBranch = (int)($w['branch_id'] ?? 0);
                    $wSearch = strtolower(trim(
                        ($w['wo_number'] ?? '') . ' ' .
                            ($w['branch_code'] ?? '') . ' ' .
                            ($w['vendor_company'] ?? '') . ' ' .
                            ($w['recipient_name'] ?? '') . ' ' .
                            ($w['reference_proposal'] ?? '') . ' ' .
                            ($w['subject'] ?? '') . ' ' .
                            ($w['wo_date'] ?? '')
                    ));
                    ?>
                    <tr class="wo-directory-row"
                        data-search="<?= e($wSearch) ?>"
                        data-branch="<?= $wBranch ?>"
                        data-mode="<?= e($wMode) ?>"
                        data-status="<?= e($wStatus) ?>">
                        <td class="text-nowrap">
                            <a href="<?= e(url('work-order-print', ['id' => $w['id']])) ?>" target="_blank"
                                class="fw-bold font-monospace text-decoration-none">
                                <?= e($w['wo_number']) ?>
                            </a>
                            <div>
                                <span class="badge text-bg-light border" style="font-size: 0.7rem;">
                                    <?= (int)($w['item_count'] ?? 0) ?> item<?= ((int)($w['item_count'] ?? 0)) === 1 ? '' : 's' ?>
                                </span>
                            </div>
                        </td>
                        <td class="text-nowrap">
                            <span class="badge text-bg-dark font-monospace"><?= e($w['branch_code'] ?: 'GLOBAL') ?></span>
                        </td>
                        <td class="text-nowrap small"><?= e($w['wo_date']) ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($w['vendor_company']) ?></div>
                            <?php if (!empty($w['recipient_name'])): ?>
                                <div class="small text-secondary">Attn: <?= e($w['recipient_name']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($w['vendor_email'])): ?>
                                <div class="small text-secondary" style="font-size: 0.72rem;"><?= e($w['vendor_email']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="small fw-medium"><?= e($w['subject']) ?></div>
                            <?php if (!empty($w['reference_proposal'])): ?>
                                <div class="small text-secondary">Ref: <?= e($w['reference_proposal']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <?php if ($wMode === 'unpriced'): ?>
                                <span class="badge text-bg-warning">Pending Quote</span>
                            <?php else: ?>
                                <span class="fw-bold font-monospace">
                                    <?= e($w['currency']) ?> <?= number_format((float)$w['total_amount'], 2) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <?php
                            $stBadge = match ($wStatus) {
                                'completed' => 'text-bg-success',
                                'delivered' => 'text-bg-info',
                                'draft'     => 'text-bg-secondary',
                                'cancelled' => 'text-bg-danger',
                                default     => 'text-bg-primary',
                            };
                            ?>
                            <span class="badge <?= $stBadge ?> text-capitalize"><?= e($wStatus) ?></span>
                            <?php if (!empty($w['last_emailed_at'])): ?>
                                <div class="small text-primary" style="font-size: 0.7rem;" title="Emailed to: <?= e($w['last_emailed_to'] ?? '') ?>">
                                    <i class="bi bi-envelope-check"></i> Sent <?= e(date('M d', strtotime((string)$w['last_emailed_at']))) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($w['linked_po_number'])): ?>
                                <div class="small text-success fw-semibold" style="font-size: 0.7rem;">
                                    <i class="bi bi-check2-all"></i> In POs
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-primary"
                                    title="Send Work Order / Quote via Email (CC/BCC & Attachments)"
                                    data-id="<?= (int)$w['id'] ?>"
                                    data-number="<?= e($w['wo_number']) ?>"
                                    data-company="<?= e($w['vendor_company']) ?>"
                                    data-recipient="<?= e($w['recipient_name'] ?? '') ?>"
                                    data-email="<?= e($w['vendor_email'] ?? '') ?>"
                                    data-subject="<?= e($w['subject']) ?>"
                                    data-mode="<?= e($wMode) ?>"
                                    onclick="openWoEmailModal(this)">
                                    <i class="bi bi-envelope"></i>
                                </button>
                                <a href="<?= e(url('work-order-print', ['id' => $w['id']])) ?>" target="_blank"
                                    class="btn btn-outline-dark" title="Print / View A4">
                                    <i class="bi bi-printer"></i>
                                </a>
                                <a href="<?= e(url('work-order-pdf', ['id' => $w['id']])) ?>"
                                    class="btn btn-outline-secondary" title="Download A4 PDF">
                                    <i class="bi bi-file-earmark-pdf"></i>
                                </a>
                                <a href="<?= e(url('work-orders', ['edit' => $w['id']])) ?>"
                                    class="btn btn-outline-secondary" title="Edit Work Order">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <a href="<?= e(url('work-orders', ['clone' => $w['id']])) ?>"
                                    class="btn btn-outline-secondary" title="Duplicate as New Work Order">
                                    <i class="bi bi-copy"></i>
                                </a>
                                <?php if (empty($w['purchase_id'])): ?>
                                    <form method="post" action="<?= url('work-order-to-po') ?>" class="d-inline"
                                        onsubmit="return confirm('Convert <?= e($w['wo_number']) ?> into a Purchase Order record?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                                        <button type="submit" class="btn btn-outline-success" title="Convert to Purchase Order">
                                            <i class="bi bi-cart-plus"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= url('work-order-delete') ?>" class="d-inline"
                                    onsubmit="return confirm('Permanently delete Work Order <?= e($w['wo_number']) ?>?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger" title="Delete Work Order">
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
    <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2 small" id="woPaginationFooter"></div>
</div>

<!-- Modal: Send Work Order / Quote via Email with CC, BCC & Additional Attachments -->
<div class="modal fade" id="sendWoEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-envelope-paper text-primary me-2"></i>Send Work Order / Quote to Vendor
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('work-order-send-email') ?>" enctype="multipart/form-data">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" id="modalWoEmailId" value="">
                    <input type="hidden" name="return_to" value="list">

                    <div class="alert alert-light border py-2 px-3 mb-3 small d-flex justify-content-between align-items-center">
                        <span>Sending <strong class="font-monospace" id="modalWoEmailRef"></strong> to <strong id="modalWoEmailVendor"></strong></span>
                        <span class="badge text-bg-primary">A4 PDF Ready</span>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-12">
                            <label class="form-label fw-semibold small mb-1">To (Vendor Email Address) *</label>
                            <input type="text" class="form-control form-control-sm" name="to_email" id="modalWoToInput"
                                placeholder="vendor@example.com (comma-separated for multiple)" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small mb-1">CC (Optional)</label>
                            <input type="text" class="form-control form-control-sm" name="cc_emails"
                                placeholder="manager@company.com, procurement@company.com">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small mb-1">BCC (Optional)</label>
                            <input type="text" class="form-control form-control-sm" name="bcc_emails"
                                placeholder="audit@company.com">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small mb-1">Email Subject *</label>
                        <input type="text" class="form-control form-control-sm fw-semibold" name="email_subject" id="modalWoSubjectInput" required>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small mb-1">Email Message *</label>
                        <textarea class="form-control form-control-sm" name="email_body" id="modalWoBodyInput" rows="5" required></textarea>
                    </div>

                    <div class="border rounded p-2.5 bg-light">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="attach_pdf" value="1" id="chkModalAttachWoPdf" checked>
                            <label class="form-check-label small fw-semibold" for="chkModalAttachWoPdf">
                                Attach official A4 Work Order PDF (<span class="font-monospace" id="modalWoPdfFilename">Work_Order.pdf</span>)
                            </label>
                        </div>

                        <div>
                            <label class="form-label fw-semibold small mb-1">
                                <i class="bi bi-paperclip me-1"></i>Additional Attachments (Optional — Quotes, Specs, BOQ, etc.)
                            </label>
                            <input type="file" class="form-control form-control-sm" name="extra_attachments[]" id="modalWoExtraFiles"
                                multiple
                                accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip"
                                onchange="renderSelectedWoFiles(this, 'modalWoSelectedFilesList')">
                            <div class="form-text small">Hold <kbd>Ctrl</kbd> / <kbd>Cmd</kbd> to select multiple files (PDF, Excel, Word, Images, ZIP &middot; max 10 MB each).</div>
                            <div id="modalWoSelectedFilesList" class="d-flex flex-wrap gap-1 mt-1"></div>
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

<script>
    const woPresetsData = <?= json_encode($presets, JSON_UNESCAPED_UNICODE) ?>;
    const defaultSenderName = <?= json_encode($defaultSigName ?: setting('app_name', 'IT Procurement Desk'), JSON_UNESCAPED_UNICODE) ?>;
    const orgDisplayName = <?= json_encode(setting('app_name', 'Noor Staffing Group'), JSON_UNESCAPED_UNICODE) ?>;
    let wordsTimer = null;
    let currentWoPage = 1;

    function toggleWoBuilder(show) {
        const card = document.getElementById('woComposerCard');
        if (!card) return;
        card.classList.toggle('d-none', !show);
        if (show) {
            card.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    }

    function syncWoBranchCurrency(sel) {
        const opt = sel.options[sel.selectedIndex];
        const curr = (opt && opt.dataset && opt.dataset.curr) ? opt.dataset.curr : '';
        const currSel = document.getElementById('woCurrencySelect');
        if (curr && currSel && Array.from(currSel.options).some(o => o.value === curr)) {
            currSel.value = curr;
            recalcWoTotals(true);
        }
    }

    function applyWoMode(mode) {
        const isPriced = (mode === 'priced');
        document.querySelectorAll('.wo-priced-only').forEach(el => {
            el.classList.toggle('d-none', !isPriced);
        });
        if (!isPriced) {
            const refInp = document.getElementById('woRefPropInput');
            const propDateInp = document.getElementById('woPropDateInput');
            if (refInp && !refInp.value) refInp.value = 'Pending Final Quote';
            if (propDateInp && !propDateInp.value) propDateInp.value = 'TBD';
        } else {
            recalcWoTotals(true);
        }
    }

    function applyWoPreset(key) {
        if (!key || !woPresetsData[key]) return;
        const p = woPresetsData[key];
        const modeSel = document.getElementById('woModeSelect');
        if (modeSel) {
            modeSel.value = p.mode;
            applyWoMode(p.mode);
        }
        const colInp = document.getElementById('woItemColLabel');
        if (colInp) colInp.value = p.item_col;

        const introInp = document.getElementById('woIntroInput');
        if (introInp) introInp.value = p.intro;

        const termsInp = document.getElementById('woTermsInput');
        if (termsInp) termsInp.value = p.terms;
    }

    function populateVendorFields(sel) {
        const opt = sel.options[sel.selectedIndex];
        const saveWrap = document.getElementById('saveNewVendorWrap');
        if (!opt || !opt.value) {
            if (saveWrap) saveWrap.classList.remove('d-none');
            return;
        }
        if (saveWrap) saveWrap.classList.add('d-none');

        document.getElementById('woVendorCompany').value = opt.dataset.name || '';
        document.getElementById('woVendorEmail').value = opt.dataset.email || '';
        document.getElementById('woVendorPhone').value = opt.dataset.phone || '';
        document.getElementById('woVendorAddress').value = opt.dataset.address || '';

        const rawContact = (opt.dataset.contact || '').trim();
        const honSel = document.getElementById('woRecipientHonorific');
        const nameInp = document.getElementById('woRecipientName');
        const prefixMatch = rawContact.match(/^(Mr\.?|Ms\.?|Mrs\.?|Md\.?|Engr\.?|Dr\.?)\s+(.+)$/i);
        if (prefixMatch) {
            if (honSel) honSel.value = prefixMatch[1].replace(/\.?$/, '.');
            if (nameInp) nameInp.value = prefixMatch[2].trim();
        } else {
            if (honSel && honSel.value === '') honSel.value = 'Mr.';
            if (nameInp) nameInp.value = rawContact;
        }

        syncSalutationFromRecipient();
    }

    function syncSalutationFromRecipient() {
        const hon = (document.getElementById('woRecipientHonorific')?.value || '').trim();
        const clean = (document.getElementById('woRecipientName')?.value || '').trim();
        const salInp = document.getElementById('woSalutationInput');
        if (!salInp) return;

        if (clean === '') {
            salInp.value = 'Dear Sir/Madam,';
            return;
        }
        const firstWord = clean.split(/\s+/)[0];
        const greeting = hon !== '' ? (hon + ' ' + firstWord) : firstWord;
        salInp.value = 'Dear ' + greeting.trim() + ',';
    }

    function refreshWoNumberForDate(dateVal) {
        if (!dateVal) return;
        fetch('<?= url('work-order-next-number') ?>&date=' + encodeURIComponent(dateVal))
            .then(r => r.json())
            .then(data => {
                if (data && data.wo_number) {
                    document.getElementById('woNumberInput').value = data.wo_number;
                }
            })
            .catch(() => {});
    }

    function addWoItemRow() {
        const tbody = document.getElementById('woItemsBody');
        const isUnpriced = (document.getElementById('woModeSelect')?.value === 'unpriced');
        const hiddenCls = isUnpriced ? 'd-none' : '';
        const tr = document.createElement('tr');
        tr.className = 'wo-item-row';
        tr.innerHTML = `
            <td class="text-center fw-bold wo-sn-cell">1</td>
            <td>
                <textarea class="form-control form-control-sm" name="item_description[]" rows="2"
                    placeholder="Enter product specs or service description..." required></textarea>
            </td>
            <td>
                <input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end wo-qty-inp"
                    name="item_quantity[]" value="1" oninput="recalcWoTotals(true)" required>
            </td>
            <td>
                <input type="text" class="form-control form-control-sm" name="item_unit[]"
                    value="Pc" placeholder="Pc / Units / Job" list="woUnitSuggestions">
            </td>
            <td class="wo-priced-only ${hiddenCls}">
                <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end wo-price-inp"
                    name="item_unit_price[]" value="" placeholder="0.00" oninput="recalcWoTotals(true)">
            </td>
            <td class="wo-priced-only ${hiddenCls}">
                <input type="text" class="form-control form-control-sm text-end font-monospace fw-bold bg-light wo-line-total"
                    value="0.00" readonly>
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1.5" onclick="removeWoItemRow(this)" title="Remove row">
                    <i class="bi bi-x-lg"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        renumberWoRows();
    }

    function removeWoItemRow(btn) {
        const rows = document.querySelectorAll('.wo-item-row');
        if (rows.length <= 1) return;
        btn.closest('tr').remove();
        renumberWoRows();
        recalcWoTotals(true);
    }

    function renumberWoRows() {
        document.querySelectorAll('.wo-item-row').forEach((row, i) => {
            const sn = row.querySelector('.wo-sn-cell');
            if (sn) sn.textContent = String(i + 1);
        });
    }

    function recalcWoTotals(updateWords) {
        let grand = 0;
        document.querySelectorAll('.wo-item-row').forEach(row => {
            const qty = parseFloat(row.querySelector('.wo-qty-inp')?.value || '0') || 0;
            const price = parseFloat(row.querySelector('.wo-price-inp')?.value || '0') || 0;
            const line = qty * price;
            grand += line;
            const out = row.querySelector('.wo-line-total');
            if (out) out.value = line.toFixed(2);
        });

        const curr = document.getElementById('woCurrencySelect')?.value || 'BDT';
        const currLbl = document.getElementById('woTotalCurrLabel');
        if (currLbl) currLbl.textContent = curr;

        const grandEl = document.getElementById('woGrandTotalDisplay');
        if (grandEl) {
            grandEl.textContent = grand.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        if (updateWords && document.getElementById('woModeSelect')?.value === 'priced') {
            clearTimeout(wordsTimer);
            wordsTimer = setTimeout(() => {
                fetch('<?= url('work-order-amount-words') ?>&amount=' + encodeURIComponent(grand.toFixed(2)) + '&currency=' + encodeURIComponent(curr))
                    .then(r => r.json())
                    .then(d => {
                        if (d && d.words) {
                            document.getElementById('woAmountWordsInput').value = d.words;
                        }
                    })
                    .catch(() => {});
            }, 250);
        }
    }

    function renderSelectedWoFiles(input, listId) {
        const list = document.getElementById(listId);
        if (!list) return;
        list.innerHTML = '';
        if (!input.files || input.files.length === 0) return;
        Array.from(input.files).forEach(f => {
            const kb = Math.max(1, Math.round(f.size / 1024));
            const badge = document.createElement('span');
            badge.className = 'badge text-bg-secondary fw-normal';
            badge.textContent = f.name + ' (' + kb + ' KB)';
            list.appendChild(badge);
        });
    }

    function openWoEmailModal(btn) {
        const id = btn.dataset.id || '';
        const num = btn.dataset.number || '';
        const company = btn.dataset.company || '';
        const recipient = btn.dataset.recipient || '';
        const email = btn.dataset.email || '';
        const subject = btn.dataset.subject || '';
        const mode = btn.dataset.mode || 'priced';

        document.getElementById('modalWoEmailId').value = id;
        document.getElementById('modalWoEmailRef').textContent = num;
        document.getElementById('modalWoEmailVendor').textContent = company;
        document.getElementById('modalWoToInput').value = email;
        document.getElementById('modalWoPdfFilename').textContent = num.replace(/[^A-Za-z0-9_-]+/g, '_') + '.pdf';
        document.getElementById('modalWoSubjectInput').value = num + ' — ' + subject;

        const fileInp = document.getElementById('modalWoExtraFiles');
        if (fileInp) fileInp.value = '';
        const listEl = document.getElementById('modalWoSelectedFilesList');
        if (listEl) listEl.innerHTML = '';

        const greeting = recipient ? ('Dear ' + recipient + ',') : 'Dear Sir/Madam,';
        const actionLine = mode === 'unpriced' ?
            'Please find attached our official Work Order (' + num + ') detailing the requested IT hardware items. Kindly confirm your best final corporate quotation prior to delivery.' :
            'Please find attached our official Work Order (' + num + ') issued to ' + company + '. Kindly acknowledge receipt and proceed with delivery as per the terms outlined in the attached document.';

        document.getElementById('modalWoBodyInput').value =
            greeting + '\n\n' +
            actionLine + '\n\n' +
            'Best regards,\n' +
            defaultSenderName + '\n' +
            orgDisplayName;

        const modalEl = document.getElementById('sendWoEmailModal');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    function renderWorkOrderPage(page) {
        const rows = Array.from(document.querySelectorAll('.wo-directory-row'));
        const footer = document.getElementById('woPaginationFooter');
        const badge = document.getElementById('woVisibleCountBadge');
        if (rows.length === 0) {
            if (footer) footer.innerHTML = '';
            return;
        }

        const q = (document.getElementById('woTableSearchInput')?.value || '').trim().toLowerCase();
        const branch = (document.getElementById('woBranchFilter')?.value || '').trim();
        const mode = (document.getElementById('woModeFilter')?.value || '').trim().toLowerCase();
        const st = (document.getElementById('woStatusFilter')?.value || '').trim().toLowerCase();
        const perVal = document.getElementById('woPerPageSelect')?.value || '10';

        const matched = rows.filter(row => {
            const hay = row.dataset.search || '';
            const rBr = row.dataset.branch || '';
            const rMode = row.dataset.mode || '';
            const rSt = row.dataset.status || '';
            return (q === '' || hay.includes(q)) &&
                (branch === '' || rBr === branch) &&
                (mode === '' || rMode === mode) &&
                (st === '' || rSt === st);
        });

        const total = matched.length;
        const perPage = perVal === 'all' ? Math.max(1, total) : Math.max(1, parseInt(perVal, 10) || 10);
        const totalPages = Math.max(1, Math.ceil(total / perPage));
        currentWoPage = Math.min(Math.max(1, page || 1), totalPages);

        const startIdx = (currentWoPage - 1) * perPage;
        const endIdx = perVal === 'all' ? total : Math.min(total, startIdx + perPage);

        rows.forEach(r => r.classList.add('d-none'));
        matched.slice(startIdx, endIdx).forEach(r => r.classList.remove('d-none'));

        if (badge) badge.textContent = total + ' Work Order' + (total === 1 ? '' : 's');

        if (footer) {
            if (total === 0) {
                footer.innerHTML = '<span class="text-secondary">No Work Orders match the selected filters.</span>';
                return;
            }
            let btns = '';
            if (perVal !== 'all' && totalPages > 1) {
                btns += `<div class="btn-group btn-group-sm">`;
                btns += `<button type="button" class="btn btn-outline-secondary" ${currentWoPage <= 1 ? 'disabled' : ''} onclick="renderWorkOrderPage(${currentWoPage - 1})">&laquo; Prev</button>`;
                for (let p = 1; p <= totalPages; p++) {
                    if (p === 1 || p === totalPages || Math.abs(p - currentWoPage) <= 1) {
                        btns += `<button type="button" class="btn ${p === currentWoPage ? 'btn-primary' : 'btn-outline-secondary'}" onclick="renderWorkOrderPage(${p})">${p}</button>`;
                    } else if (Math.abs(p - currentWoPage) === 2) {
                        btns += `<button type="button" class="btn btn-outline-secondary disabled">…</button>`;
                    }
                }
                btns += `<button type="button" class="btn btn-outline-secondary" ${currentWoPage >= totalPages ? 'disabled' : ''} onclick="renderWorkOrderPage(${currentWoPage + 1})">Next &raquo;</button>`;
                btns += `</div>`;
            }
            footer.innerHTML = `<span class="text-secondary">Showing <strong>${startIdx + 1}–${endIdx}</strong> of <strong>${total}</strong> Work Orders</span>${btns}`;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        recalcWoTotals(<?= $formWords === '' ? 'true' : 'false' ?>);
        renderWorkOrderPage(1);
    });
</script>