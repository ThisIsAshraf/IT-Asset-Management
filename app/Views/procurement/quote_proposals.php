<?php

/** @var array<int, array<string, mixed>> $proposals */
/** @var array<string, mixed>|null $activeProposal */
/** @var array<string, mixed>|null $editingProposal */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $departments */
/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, array<string, mixed>> $employees */
/** @var array<int, string> $categories */
/** @var string $targetCurrency */
/** @var array<string, float> $ratesPerTarget */
/** @var string $defaultUserName */
/** @var int $defaultBranchId */
/** @var string $defaultDepartment */
/** @var string $nextProposalNo */

$targetCurrency = strtoupper(trim((string)($targetCurrency ?? 'USD'))) ?: 'USD';
$ratesPerTarget = $ratesPerTarget ?? [$targetCurrency => 1.0];

$kpiPending   = 0;
$kpiApproved  = 0;
$kpiConverted = 0;
$kpiSpendHq   = 0.0;
foreach ($proposals as $pr) {
    $st = (string)($pr['status'] ?? 'draft');
    if ($st === 'approved') {
        $kpiApproved++;
    } elseif ($st === 'converted') {
        $kpiConverted++;
    } else {
        $kpiPending++;
    }
    $kpiSpendHq += (float)($pr['approved_total_hq'] ?? 0);
}

$openComposer = ($editingProposal !== null);

$formId       = (int)($editingProposal['id'] ?? 0);
$formNo       = $editingProposal['proposal_number'] ?? $nextProposalNo;
$formTitle    = $editingProposal['title'] ?? '';
$formBranchId = (int)($editingProposal['branch_id'] ?? ($defaultBranchId ?? 0));
$formReqBy    = $editingProposal['requested_by'] ?? $defaultUserName;
$formDept     = $editingProposal['department_name'] ?? ($defaultDepartment ?? 'IT Operations');
$formNotes    = $editingProposal['notes'] ?? '';

$branchCurrMap = [0 => $targetCurrency];
foreach ($branches as $br) {
    $branchCurrMap[(int)$br['id']] = strtoupper(trim((string)($br['currency_code'] ?? $targetCurrency))) ?: $targetCurrency;
}

$formLocalCurr = !empty($editingProposal['local_currency'])
    ? strtoupper((string)$editingProposal['local_currency'])
    : ($branchCurrMap[$formBranchId] ?? $targetCurrency);
$formSameCurr  = ($formLocalCurr === $targetCurrency);
$formInitRate  = $editingProposal
    ? (float)($editingProposal['conversion_rate'] ?? ($ratesPerTarget[$formLocalCurr] ?? 1.0))
    : (float)($ratesPerTarget[$formLocalCurr] ?? 1.0);

$defaultCat = !empty($categories) ? (string)$categories[0] : 'Laptop';
foreach ($categories as $cn) {
    if (stripos((string)$cn, 'laptop') !== false) {
        $defaultCat = (string)$cn;
        break;
    }
}

$formItems = !empty($editingProposal['items']) ? $editingProposal['items'] : [
    [
        'item_group'       => $defaultCat,
        'vendor_id'        => '',
        'vendor_name'      => '',
        'model_name'       => '',
        'product_url'      => '',
        'specs_summary'    => '',
        'spec_details'     => ['cpu' => '', 'ram' => '', 'storage' => '', 'display' => '', 'lan' => 'Yes', 'general' => '', 'extra' => []],
        'quantity'         => '1',
        'unit_price_local' => '',
        'is_recommended'   => 0,
        'is_approved'      => 0,
    ],
];

$existingExtraCols = $editingProposal['custom_spec_columns'] ?? [];

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$script = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
$activeApproveUrl = $activeProposal
    ? "{$scheme}://{$host}{$script}?page=approve-quotes&token=" . urlencode((string)$activeProposal['approval_token'])
    : '';
?>

<style>
    .qp-matrix-tbl th,
    .qp-matrix-tbl td {
        font-size: 0.76rem;
        padding: 0.36rem 0.42rem;
        vertical-align: middle;
    }

    .qp-matrix-tbl th {
        white-space: nowrap;
        font-weight: 700;
    }

    .qp-model-cell {
        min-width: 155px;
        max-width: 240px;
        word-break: break-word;
        line-height: 1.3;
    }

    .qp-vendor-cell {
        min-width: 115px;
        max-width: 155px;
        word-break: break-word;
        line-height: 1.25;
    }
</style>

<!-- Executive KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-2 px-3">
                <div class="text-secondary small fw-medium">Pending Approval</div>
                <div class="fs-4 fw-bold text-warning-emphasis"><?= number_format($kpiPending) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-2 px-3">
                <div class="text-secondary small fw-medium">Approved (Ready to Convert)</div>
                <div class="fs-4 fw-bold text-success"><?= number_format($kpiApproved) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-2 px-3">
                <div class="text-secondary small fw-medium">Converted (WO / Req)</div>
                <div class="fs-4 fw-bold text-primary"><?= number_format($kpiConverted) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body py-2 px-3">
                <div class="text-secondary small fw-medium">Approved Spend (<?= e($targetCurrency) ?>)</div>
                <div class="fs-4 fw-bold text-dark font-monospace"><?= e($targetCurrency) ?> <?= number_format($kpiSpendHq, 2) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Top Action Bar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-secondary">
        <i class="bi bi-table text-primary me-1"></i>
        Compare vendor quotes side-by-side, share with Management for item-level approval, and convert approved items into <strong>Work Orders</strong> &amp; <strong>Accounts Forms</strong>.
    </div>
    <div class="d-flex gap-2">
        <?php if ($activeProposal): ?>
            <a href="<?= e(url('quote-proposals')) ?>" class="btn btn-sm btn-outline-secondary fw-semibold">
                <i class="bi bi-arrow-left me-1"></i> Back to All Proposals
            </a>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-primary fw-semibold shadow-sm" onclick="toggleQuoteBuilder(true)">
            <i class="bi bi-plus-lg me-1"></i> New Quote Comparison Matrix
        </button>
    </div>
</div>

<!-- Collapsible / Active Quote Comparison Builder -->
<div class="card shadow-sm mb-4 border-primary <?= $openComposer ? '' : 'd-none' ?>" id="quoteComposerCard">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h6 class="mb-0 fw-bold text-primary">
                <i class="bi bi-kanban me-1"></i>
                <?= $editingProposal ? 'Edit Quote Comparison: ' . e($formNo) : 'New Vendor Quote Comparison Matrix' ?>
            </h6>
            <small class="text-secondary">Select registered categories &amp; vendors, enter Laptop specs (CPU, RAM, Storage, Display, LAN) or custom columns, and review live totals.</small>
        </div>
        <div class="d-flex gap-2">
            <?php if ($editingProposal): ?>
                <a href="<?= e(url('quote-proposals', ['id' => $editingProposal['id']])) ?>" class="btn btn-sm btn-outline-secondary">Cancel Edit</a>
            <?php else: ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleQuoteBuilder(false)">Close</button>
            <?php endif; ?>
        </div>
    </div>

    <form method="post" action="<?= url('quote-proposal-save') ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $formId ?>">

        <div class="card-body">
            <div class="row g-3 mb-4 pb-3 border-bottom">
                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold small">Proposal / Purchase Title *</label>
                    <input class="form-control form-control-sm fw-semibold" name="title"
                        value="<?= e($formTitle) ?>" placeholder="e.g. Hardware Request From Dev Team / BD Office Purchase" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label fw-semibold small">Proposal #</label>
                    <input class="form-control form-control-sm font-monospace fw-bold" name="proposal_number"
                        value="<?= e($formNo) ?>" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label fw-semibold small">Office / Branch *</label>
                    <select class="form-select form-select-sm" name="branch_id" id="qpBranchSelect" onchange="onQpBranchChange()">
                        <option value="" data-curr="<?= e($targetCurrency) ?>">Global / HQ (<?= e($targetCurrency) ?>)</option>
                        <?php foreach ($branches as $br): ?>
                            <?php $bIso = strtoupper(trim((string)($br['currency_code'] ?? $targetCurrency))) ?: $targetCurrency; ?>
                            <option value="<?= (int)$br['id'] ?>" data-curr="<?= e($bIso) ?>" <?= $formBranchId === (int)$br['id'] ? 'selected' : '' ?>>
                                <?= e($br['code']) ?> — <?= e($br['name']) ?> (<?= e($bIso) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2 <?= $formSameCurr ? 'd-none' : '' ?>" id="qpRateWrap">
                    <label class="form-label fw-semibold small"><span id="qpRateCurrLbl"><?= e($formLocalCurr) ?></span> &rarr; <?= e($targetCurrency) ?> Rate</label>
                    <input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm font-monospace fw-bold"
                        name="conversion_rate" id="qpRateInp" value="<?= e((string)$formInitRate) ?>" onwheel="this.blur()" oninput="recalcQpRows()">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label fw-semibold small">Requested By *</label>
                    <input class="form-control form-control-sm" name="requested_by" list="qpEmpList" value="<?= e($formReqBy) ?>" required>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label fw-semibold small">Department</label>
                    <select class="form-select form-select-sm" name="department_name">
                        <option value="">-- Select Department --</option>
                        <?php
                        $deptNames = array_column($departments, 'name');
                        if ($formDept !== '' && !in_array($formDept, $deptNames, true)):
                        ?>
                            <option value="<?= e($formDept) ?>" selected><?= e($formDept) ?></option>
                        <?php endif; ?>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= e($d['name']) ?>" <?= strcasecmp((string)$d['name'], (string)$formDept) === 0 ? 'selected' : '' ?>>
                                <?= e($d['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-9">
                    <label class="form-label fw-semibold small">Summary / Management Notes (Optional)</label>
                    <input class="form-control form-control-sm" name="notes" value="<?= e($formNotes) ?>" placeholder="e.g. Quotes collected from Aim Computers, Ryans, and Star Tech">
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <span class="fw-bold small text-uppercase text-secondary">Vendor Quote Options (Group by Registered Category)</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addCustomSpecColumn()">
                        <i class="bi bi-layout-three-columns me-1"></i> Add Spec Column
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addQpOptionRow()">
                        <i class="bi bi-plus-circle me-1"></i> Add Vendor Quote Option
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" id="qpBuilderTable">
                    <thead class="table-light">
                        <tr id="qpBuilderHeadRow">
                            <th style="min-width: 135px;">Device Category *</th>
                            <th style="min-width: 175px;">Registered Vendor *</th>
                            <th style="min-width: 190px;">Model / Item Title *</th>
                            <th style="min-width: 340px;">Specifications (Laptop: CPU, RAM, Storage, Display, LAN)</th>
                            <?php foreach ($existingExtraCols as $cIdx => $colName): ?>
                                <th class="qp-extra-th" data-cidx="<?= (int)$cIdx ?>" style="min-width: 115px;">
                                    <div class="d-flex align-items-center gap-1">
                                        <input type="text" class="form-control form-control-sm fw-bold py-0 px-1" name="custom_spec_col[<?= (int)$cIdx ?>]" value="<?= e($colName) ?>">
                                        <button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeCustomSpecColumn(<?= (int)$cIdx ?>)" title="Remove column">&times;</button>
                                    </div>
                                </th>
                            <?php endforeach; ?>
                            <th style="min-width: 120px;">Product URL</th>
                            <th style="min-width: 80px;">Qty</th>
                            <th style="min-width: 120px;">Unit (<span class="qp-local-lbl"><?= e($formLocalCurr) ?></span>)</th>
                            <th style="min-width: 92px;" class="text-end qp-hq-col <?= $formSameCurr ? 'd-none' : '' ?>">Unit (<?= e($targetCurrency) ?>)</th>
                            <th style="min-width: 110px;" class="text-end">Total (<span class="qp-local-lbl"><?= e($formLocalCurr) ?></span>)</th>
                            <th style="min-width: 96px;" class="text-end qp-hq-col <?= $formSameCurr ? 'd-none' : '' ?>">Total (<?= e($targetCurrency) ?>)</th>
                            <th class="text-center" style="width: 44px;" title="Highlight as IT Recommended">Rec.</th>
                            <th class="text-center" style="width: 44px;" title="Pre-mark as Approved">Appr.</th>
                            <th style="width: 34px;"></th>
                        </tr>
                    </thead>
                    <tbody id="qpOptionsBody">
                        <?php foreach ($formItems as $idx => $it): ?>
                            <?php
                            $rowCat      = trim((string)($it['item_group'] ?? $defaultCat)) ?: $defaultCat;
                            $isCustomCat = ($rowCat !== '' && !in_array($rowCat, $categories, true));
                            $isLaptop    = (stripos($rowCat, 'laptop') !== false);

                            $selVid   = (int)($it['vendor_id'] ?? 0);
                            $selVName = trim((string)($it['vendor_name'] ?? ''));
                            if ($selVid === 0 && $selVName !== '') {
                                foreach ($vendors as $vRow) {
                                    if (strcasecmp((string)$vRow['name'], $selVName) === 0) {
                                        $selVid = (int)$vRow['id'];
                                        break;
                                    }
                                }
                            }
                            $isCustomVendor = ($selVid === 0 && $selVName !== '');
                            $sd = $it['spec_details'] ?? ['cpu' => '', 'ram' => '', 'storage' => '', 'display' => '', 'lan' => 'Yes', 'general' => $it['specs_summary'] ?? '', 'extra' => []];
                            ?>
                            <tr class="qp-opt-row" data-ridx="<?= (int)$idx ?>">
                                <td>
                                    <select class="form-select form-select-sm fw-semibold qp-cat-sel" onchange="onQpCategoryChange(this)">
                                        <?php foreach ($categories as $cName): ?>
                                            <option value="<?= e($cName) ?>" <?= strcasecmp((string)$cName, $rowCat) === 0 ? 'selected' : '' ?>>
                                                <?= e($cName) ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <option value="__custom__" <?= $isCustomCat ? 'selected' : '' ?>>+ Custom Group...</option>
                                    </select>
                                    <input class="form-control form-control-sm mt-1 qp-group-inp <?= $isCustomCat ? '' : 'd-none' ?>"
                                        name="item_group[]" value="<?= e($rowCat) ?>" placeholder="Group name..." required>
                                </td>
                                <td>
                                    <select class="form-select form-select-sm qp-vendor-sel" name="item_vendor_id[]" onchange="onQpVendorSelect(this)" required>
                                        <option value="">Select Vendor...</option>
                                        <?php foreach ($vendors as $v): ?>
                                            <option value="<?= (int)$v['id'] ?>" data-name="<?= e($v['name']) ?>" <?= $selVid === (int)$v['id'] ? 'selected' : '' ?>>
                                                <?= e($v['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <option value="0" <?= $isCustomVendor ? 'selected' : '' ?>>+ Other / Website Vendor...</option>
                                    </select>
                                    <input class="form-control form-control-sm mt-1 qp-vendor-custom <?= $isCustomVendor ? '' : 'd-none' ?>"
                                        name="item_vendor_name[]" value="<?= e($selVName) ?>" placeholder="Enter vendor name...">
                                </td>
                                <td>
                                    <input class="form-control form-control-sm" name="item_model[]"
                                        value="<?= e($it['model_name'] ?? '') ?>" placeholder="e.g. Lenovo IdeaPad Slim 3 i7" required>
                                </td>
                                <td>
                                    <div class="qp-laptop-specs row g-1 <?= $isLaptop ? '' : 'd-none' ?>">
                                        <div class="col-6">
                                            <input class="form-control form-control-sm py-0 px-1.5" name="item_cpu[]" value="<?= e($sd['cpu'] ?? '') ?>" placeholder="CPU (e.g. Core i7 13th)">
                                        </div>
                                        <div class="col-6">
                                            <input class="form-control form-control-sm py-0 px-1.5" name="item_ram[]" value="<?= e($sd['ram'] ?? '') ?>" placeholder="RAM (e.g. 16GB DDR5)">
                                        </div>
                                        <div class="col-5">
                                            <input class="form-control form-control-sm py-0 px-1.5" name="item_storage[]" value="<?= e($sd['storage'] ?? '') ?>" placeholder="Storage (512GB SSD)">
                                        </div>
                                        <div class="col-4">
                                            <input class="form-control form-control-sm py-0 px-1.5" name="item_display[]" value="<?= e($sd['display'] ?? '') ?>" placeholder="Display (15.6&quot;)">
                                        </div>
                                        <div class="col-3">
                                            <select class="form-select form-select-sm py-0 ps-1.5 pe-4" name="item_lan[]" title="LAN Port">
                                                <?php $lanVal = $sd['lan'] ?? 'Yes'; ?>
                                                <option value="Yes" <?= $lanVal === 'Yes' ? 'selected' : '' ?>>LAN: Y</option>
                                                <option value="No" <?= $lanVal === 'No' ? 'selected' : '' ?>>LAN: N</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="qp-general-specs <?= $isLaptop ? 'd-none' : '' ?>">
                                        <input class="form-control form-control-sm" name="item_specs[]"
                                            value="<?= e($sd['general'] ?? ($it['specs_summary'] ?? '')) ?>" placeholder="Key specifications / capacity / warranty...">
                                    </div>
                                </td>
                                <?php foreach ($existingExtraCols as $cIdx => $colName): ?>
                                    <td class="qp-extra-td" data-cidx="<?= (int)$cIdx ?>">
                                        <input class="form-control form-control-sm" name="item_extra_spec[<?= (int)$cIdx ?>][<?= (int)$idx ?>]"
                                            value="<?= e($sd['extra'][$colName] ?? '') ?>" placeholder="<?= e($colName) ?>">
                                    </td>
                                <?php endforeach; ?>
                                <td class="qp-url-td">
                                    <input type="url" class="form-control form-control-sm" name="item_url[]"
                                        value="<?= e($it['product_url'] ?? '') ?>" placeholder="https://...">
                                </td>
                                <td>
                                    <input type="number" step="1" min="1" class="form-control form-control-sm text-end font-monospace qp-qty"
                                        name="item_qty[]" value="<?= e(rtrim(rtrim(number_format((float)($it['quantity'] ?? 1), 2, '.', ''), '0'), '.')) ?>"
                                        onwheel="this.blur()" oninput="recalcQpRows()">
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace qp-price"
                                        name="item_price[]" value="<?= e((string)($it['unit_price_local'] ?? '')) ?>" placeholder="0.00"
                                        onwheel="this.blur()" oninput="recalcQpRows()">
                                </td>
                                <td class="text-end font-monospace small text-secondary qp-unit-hq-cell qp-hq-col <?= $formSameCurr ? 'd-none' : '' ?>">0.00</td>
                                <td class="text-end font-monospace small fw-bold text-dark qp-tot-local-cell">0.00</td>
                                <td class="text-end font-monospace small fw-bold text-primary qp-tot-hq-cell qp-hq-col <?= $formSameCurr ? 'd-none' : '' ?>">0.00</td>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input" name="item_recommended[<?= $idx ?>]" value="1" <?= !empty($it['is_recommended']) ? 'checked' : '' ?>>
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input" name="item_approved[<?= $idx ?>]" value="1" <?= !empty($it['is_approved']) ? 'checked' : '' ?>>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeQpRow(this)">
                                        <i class="bi bi-x"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card-footer bg-white py-3 d-flex justify-content-end gap-2">
            <button type="submit" class="btn btn-sm btn-primary fw-semibold px-4">
                <i class="bi bi-check2-circle me-1"></i> Save Quote Comparison Matrix
            </button>
        </div>
    </form>
</div>

<datalist id="qpEmpList">
    <?php foreach ($employees as $emp): ?>
        <option value="<?= e($emp['name']) ?>"><?= e($emp['department_name'] ?? '') ?></option>
    <?php endforeach; ?>
</datalist>

<!-- ===================================================================== -->
<!-- ON-DEMAND SELECTED PROPOSAL COMPARISON & APPROVAL MATRIX (?id=X)      -->
<!-- ===================================================================== -->
<?php if ($activeProposal): ?>
    <?php
    $pLocalCurr    = strtoupper((string)($activeProposal['local_currency'] ?? 'BDT'));
    $pTargetCurr   = strtoupper((string)($activeProposal['target_currency'] ?? 'USD'));
    $pSameCurr     = ($pLocalCurr === $pTargetCurr);
    $grouped       = $activeProposal['grouped_items'] ?? [];
    $extraCols     = $activeProposal['custom_spec_columns'] ?? [];
    $approvedCount = count($activeProposal['approved_items'] ?? []);
    $isLocked      = (int)($activeProposal['approval_locked'] ?? 0) === 1;
    $historyLogs   = $activeProposal['approval_history'] ?? [];
    ?>
    <div class="card shadow-sm mb-4 border-dark-subtle">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h5 class="mb-0 fw-bold text-dark"><?= e($activeProposal['title']) ?></h5>
                    <span class="badge text-bg-dark font-monospace"><?= e($activeProposal['proposal_number']) ?></span>
                    <span class="badge text-bg-light border"><?= e($activeProposal['branch_code'] ?: 'HQ') ?> (<?= e($pLocalCurr) ?>)</span>
                    <?php if ($isLocked): ?>
                        <span class="badge text-bg-success"><i class="bi bi-lock-fill me-1"></i>Approved &amp; Link Locked</span>
                    <?php endif; ?>
                </div>
                <div class="small text-secondary mt-1">
                    Requested by <strong><?= e($activeProposal['requested_by']) ?></strong>
                    <?php if (!empty($activeProposal['department_name'])): ?> (<?= e($activeProposal['department_name']) ?>)<?php endif; ?>
                        <?php if (!empty($activeProposal['approved_by_name'])): ?>
                            &middot; <span class="text-success fw-semibold">Approved by <?= e($activeProposal['approved_by_name']) ?> on <?= e(date('M d, Y H:i', strtotime((string)$activeProposal['approved_at']))) ?></span>
                        <?php endif; ?>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-1.5">
                <?php if ($isLocked): ?>
                    <button type="button" class="btn btn-sm btn-warning fw-semibold" data-bs-toggle="modal" data-bs-target="#reopenApprovalModal">
                        <i class="bi bi-arrow-repeat me-1"></i> Re-open &amp; New Link
                    </button>
                <?php else: ?>
                    <button type="button" class="btn btn-sm btn-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#sendQuoteApprovalModal">
                        <i class="bi bi-envelope-paper me-1"></i> Email Boss for Approval
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copyBossApprovalLink()" title="Copy Boss Approval URL">
                        <i class="bi bi-link-45deg"></i> Copy Link
                    </button>
                <?php endif; ?>
                <a href="<?= e(url('quote-proposal-print', ['id' => $activeProposal['id']])) ?>" target="_blank" class="btn btn-sm btn-outline-dark">
                    <i class="bi bi-printer"></i> Print
                </a>
                <a href="<?= e(url('quote-proposal-pdf', ['id' => $activeProposal['id']])) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-file-earmark-pdf"></i> PDF
                </a>
                <a href="<?= e(url('quote-proposals', ['id' => $activeProposal['id'], 'edit' => $activeProposal['id']])) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-pencil"></i> Edit
                </a>
                <a href="<?= e(url('quote-proposals')) ?>" class="btn btn-sm btn-outline-secondary" title="Collapse Matrix">
                    <i class="bi bi-x-lg"></i> Close
                </a>
            </div>
        </div>

        <!-- Interactive Management Selection & Approval Form -->
        <form method="post" action="<?= url('quote-proposal-approve') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="proposal_id" value="<?= (int)$activeProposal['id'] ?>">

            <div class="card-body">
                <?php if (!empty($activeProposal['notes'])): ?>
                    <div class="alert alert-light border py-2 px-3 small mb-3">
                        <strong>Notes:</strong> <?= e($activeProposal['notes']) ?>
                    </div>
                <?php endif; ?>

                <?php foreach ($grouped as $groupName => $groupRows): ?>
                    <?php $isLaptopGroup = (stripos((string)$groupName, 'laptop') !== false); ?>
                    <div class="mb-4">
                        <div class="px-3 py-1.5 rounded-top fw-bold text-dark d-flex justify-content-between align-items-center"
                            style="background: <?= e((string)setting('quote_prop_group_bg', '#f8d7da')) ?>; border: 1px solid #cbd5e1; border-bottom: none;">
                            <span><i class="bi bi-box-seam me-1"></i> <?= e($groupName) ?></span>
                            <span class="small fw-normal text-secondary"><?= count($groupRows) ?> Vendor Option(s)</span>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-hover table-sm align-middle mb-0 qp-matrix-tbl">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width: 52px;">Appr.</th>
                                        <th>Vendor</th>
                                        <th>Model / Item Specification</th>
                                        <?php if ($isLaptopGroup): ?>
                                            <th>CPU</th>
                                            <th>RAM</th>
                                            <th>Storage</th>
                                            <th>Display</th>
                                            <th class="text-center">LAN</th>
                                        <?php else: ?>
                                            <th>Specifications</th>
                                        <?php endif; ?>
                                        <?php foreach ($extraCols as $cName): ?>
                                            <th><?= e($cName) ?></th>
                                        <?php endforeach; ?>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Unit (<?= e($pLocalCurr) ?>)</th>
                                        <?php if (!$pSameCurr): ?>
                                            <th class="text-end">Unit (<?= e($pTargetCurr) ?>)</th>
                                        <?php endif; ?>
                                        <th class="text-end">Total (<?= e($pLocalCurr) ?>)</th>
                                        <?php if (!$pSameCurr): ?>
                                            <th class="text-end">Total (<?= e($pTargetCurr) ?>)</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($groupRows as $row): ?>
                                        <?php
                                        $isApproved = (int)$row['is_approved'] === 1;
                                        $isRec      = (int)$row['is_recommended'] === 1;
                                        $isLow      = !empty($row['is_lowest']);
                                        $rowClass   = $isApproved ? 'table-success' : ($isRec ? 'table-warning-subtle' : '');
                                        $sd         = $row['spec_details'] ?? [];
                                        ?>
                                        <tr class="<?= $rowClass ?>">
                                            <td class="text-center">
                                                <input type="checkbox" class="form-check-input qp-approve-chk"
                                                    name="approved_item_ids[]"
                                                    value="<?= (int)$row['id'] ?>"
                                                    data-local="<?= (float)$row['total_local'] ?>"
                                                    data-hq="<?= (float)$row['total_hq'] ?>"
                                                    <?= $isApproved ? 'checked' : '' ?>
                                                    onchange="recalcApprovedSummary()">
                                            </td>
                                            <td class="qp-vendor-cell">
                                                <div class="fw-bold text-dark"><?= e($row['vendor_name']) ?></div>
                                                <div class="d-flex flex-wrap gap-1 mt-0.5">
                                                    <?php if ($isLow): ?>
                                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle" style="font-size: 0.62rem;">Lowest Price</span>
                                                    <?php endif; ?>
                                                    <?php if ($isRec): ?>
                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.62rem;">IT Recommended</span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($row['generated_wo_number'])): ?>
                                                        <span class="badge text-bg-primary font-monospace" style="font-size: 0.62rem;">WO: <?= e($row['generated_wo_number']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="qp-model-cell">
                                                <?php if (!empty($row['product_url'])): ?>
                                                    <a href="<?= e($row['product_url']) ?>" target="_blank" rel="noopener" class="fw-semibold text-decoration-none">
                                                        <?= e($row['model_name']) ?> <i class="bi bi-box-arrow-up-right small"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="fw-semibold"><?= e($row['model_name']) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <?php if ($isLaptopGroup): ?>
                                                <td class="text-nowrap"><?= e(($sd['cpu'] ?? '') !== '' ? $sd['cpu'] : '—') ?></td>
                                                <td class="text-nowrap"><?= e(($sd['ram'] ?? '') !== '' ? $sd['ram'] : '—') ?></td>
                                                <td class="text-nowrap"><?= e(($sd['storage'] ?? '') !== '' ? $sd['storage'] : '—') ?></td>
                                                <td class="text-nowrap"><?= e(($sd['display'] ?? '') !== '' ? $sd['display'] : '—') ?></td>
                                                <td class="text-center text-nowrap">
                                                    <?php $lan = trim((string)($sd['lan'] ?? '')); ?>
                                                    <?php if ($lan !== ''): ?>
                                                        <span class="badge <?= strcasecmp($lan, 'Yes') === 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($lan) ?></span>
                                                    <?php else: ?>
                                                        —
                                                    <?php endif; ?>
                                                </td>
                                            <?php else: ?>
                                                <td class="text-secondary"><?= e(($sd['general'] ?? '') !== '' ? $sd['general'] : ($row['specs_summary'] ?? '—')) ?></td>
                                            <?php endif; ?>
                                            <?php foreach ($extraCols as $cName): ?>
                                                <td><?= e($sd['extra'][$cName] ?? '—') ?></td>
                                            <?php endforeach; ?>
                                            <td class="text-center font-monospace text-nowrap"><?= rtrim(rtrim(number_format((float)$row['quantity'], 2), '0'), '.') ?></td>
                                            <td class="text-end font-monospace text-nowrap"><?= number_format((float)$row['unit_price_local'], 2) ?></td>
                                            <?php if (!$pSameCurr): ?>
                                                <td class="text-end font-monospace text-secondary text-nowrap"><?= number_format((float)$row['unit_price_hq'], 2) ?></td>
                                            <?php endif; ?>
                                            <td class="text-end font-monospace fw-bold text-nowrap"><?= number_format((float)$row['total_local'], 2) ?></td>
                                            <?php if (!$pSameCurr): ?>
                                                <td class="text-end font-monospace text-primary fw-semibold text-nowrap"><?= number_format((float)$row['total_hq'], 2) ?></td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Management Approval Sign-Off Bar -->
                <div class="p-3 rounded-3 bg-light border d-flex flex-wrap justify-content-between align-items-end gap-3">
                    <div class="d-flex flex-wrap gap-2 flex-grow-1">
                        <div style="min-width: 200px;">
                            <label class="form-label fw-semibold small mb-1">Approved By (Boss / Manager)</label>
                            <input class="form-control form-control-sm" name="approved_by_name"
                                value="<?= e($activeProposal['approved_by_name'] ?? $defaultUserName) ?>" required>
                        </div>
                        <div class="flex-grow-1" style="min-width: 220px;">
                            <label class="form-label fw-semibold small mb-1">Approval Remarks (Optional)</label>
                            <input class="form-control form-control-sm" name="approval_remarks"
                                value="<?= e($activeProposal['approval_remarks'] ?? '') ?>" placeholder="e.g. Approved Lenovo Slim 3 & Ryans UPS">
                        </div>
                    </div>
                    <div class="text-end">
                        <div class="small text-secondary mb-1">
                            Selected Total: <strong class="font-monospace text-dark" id="qpSelLocalTot"><?= e($pLocalCurr) ?> <?= number_format((float)$activeProposal['approved_total_local'], 2) ?></strong>
                            <?php if (!$pSameCurr): ?>
                                (<strong class="font-monospace text-primary" id="qpSelHqTot"><?= e($pTargetCurr) ?> <?= number_format((float)$activeProposal['approved_total_hq'], 2) ?></strong>)
                            <?php endif; ?>
                        </div>
                        <button type="submit" class="btn btn-sm btn-success fw-semibold px-3">
                            <i class="bi bi-check2-all me-1"></i> Save &amp; Approve Selected Items
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <!-- 1-Click Automatic Conversion Panel -->
        <div class="card-footer bg-white py-3 border-top">
            <form method="post" action="<?= url('quote-proposal-convert') ?>"
                onsubmit="return confirm('Generate the selected Vendor Work Orders and Accounts Form(s) from the approved items?');">
                <?= csrf_field() ?>
                <input type="hidden" name="proposal_id" value="<?= (int)$activeProposal['id'] ?>">

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="fw-bold small text-uppercase text-primary">
                            <i class="bi bi-magic me-1"></i> 1-Click Procurement Automation
                        </div>
                        <div class="small text-secondary">
                            Groups approved items by winning vendor into separate <strong>Vendor Work Orders</strong> and creates Accounts forms.
                            <?php if (!empty($activeProposal['generated_req_number'])): ?>
                                <span class="badge text-bg-success ms-1">Requisition: <?= e($activeProposal['generated_req_number']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="create_work_orders" value="1" id="chkConvWo" checked>
                            <label class="form-check-label small fw-semibold" for="chkConvWo">Vendor Work Orders</label>
                        </div>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="create_requisition" value="1" id="chkConvReq"
                                <?= empty($activeProposal['generated_requisition_id']) ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="chkConvReq">Accounts Requisition</label>
                        </div>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="create_expense_claim" value="1" id="chkConvExp">
                            <label class="form-check-label small fw-semibold" for="chkConvExp">Expense Claim Form</label>
                        </div>
                        <button type="submit" class="btn btn-sm btn-dark fw-semibold px-3" <?= $approvedCount === 0 ? 'disabled' : '' ?>>
                            <i class="bi bi-lightning-charge-fill text-warning me-1"></i> Convert Approved Items
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Collapsible Approval & Re-open Audit Log -->
        <?php if (!empty($historyLogs)): ?>
            <div class="card-footer bg-light py-2 border-top">
                <a class="small fw-bold text-uppercase text-secondary text-decoration-none d-flex justify-content-between align-items-center"
                    data-bs-toggle="collapse" href="#activePropAuditLog" role="button" aria-expanded="false">
                    <span><i class="bi bi-clock-history text-primary me-1"></i> Approval &amp; Link Activity Log (<?= count($historyLogs) ?>)</span>
                    <i class="bi bi-chevron-down"></i>
                </a>
                <div class="collapse mt-2" id="activePropAuditLog">
                    <div class="table-responsive bg-white rounded border">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Timestamp</th>
                                    <th>Action</th>
                                    <th>By / Actor</th>
                                    <th>Channel &amp; IP</th>
                                    <th>Selected Items / Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_reverse($historyLogs) as $log): ?>
                                    <tr>
                                        <td class="font-monospace text-nowrap"><?= e($log['timestamp'] ?? '') ?></td>
                                        <td>
                                            <?php $isReopen = stripos((string)($log['action'] ?? ''), 'Re-open') !== false; ?>
                                            <span class="badge <?= $isReopen ? 'text-bg-warning' : 'text-bg-success' ?>">
                                                <?= e($log['action'] ?? '') ?>
                                            </span>
                                        </td>
                                        <td class="fw-semibold"><?= e($log['actor'] ?? '') ?></td>
                                        <td class="text-secondary"><?= e(($log['channel'] ?? '') . (!empty($log['ip']) ? ' (' . $log['ip'] . ')' : '')) ?></td>
                                        <td>
                                            <?php if (!empty($log['items'])): ?>
                                                <div class="text-dark"><?= e(implode('; ', (array)$log['items'])) ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($log['remarks'])): ?>
                                                <div class="text-secondary fst-italic"><?= e($log['remarks']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal: Re-open & Regenerate Link for Re-Approval -->
    <div class="modal fade" id="reopenApprovalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="<?= url('quote-proposal-reopen') ?>" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="proposal_id" value="<?= (int)$activeProposal['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-arrow-repeat text-warning me-2"></i>Re-open &amp; Generate New Approval Link
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-secondary mb-3">
                        Unlocking this proposal will invalidate the previous approval link, generate a fresh security token, and record this action in the Approval Activity Log so the approver can select revised vendor options.
                    </p>
                    <div>
                        <label class="form-label fw-semibold small">Reason for Re-opening / Resending *</label>
                        <input class="form-control form-control-sm" name="reopen_reason"
                            placeholder="e.g. Approver requested changing laptop model to Asus ExpertBook" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-warning fw-semibold">Unlock &amp; Generate New URL</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Email Boss / Management for Approval -->
    <div class="modal fade" id="sendQuoteApprovalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-envelope-paper text-primary me-2"></i>Send Quote Comparison for Approval
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="<?= url('quote-proposal-send-email') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="proposal_id" value="<?= (int)$activeProposal['id'] ?>">
                    <div class="modal-body">
                        <div class="mb-2">
                            <label class="form-label fw-semibold small mb-1">To (Boss / Approver Email) *</label>
                            <input type="text" class="form-control form-control-sm" name="to_email"
                                placeholder="boss@company.com (comma-separated for multiple)" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small mb-1">CC (Manager / Procurement Team)</label>
                            <input type="text" class="form-control form-control-sm" name="cc_emails"
                                placeholder="manager@company.com">
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small mb-1">Subject *</label>
                            <input type="text" class="form-control form-control-sm fw-semibold" name="email_subject"
                                value="<?= e('Approval Request: ' . $activeProposal['title'] . ' (' . $activeProposal['proposal_number'] . ')') ?>" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small mb-1">Message &amp; Secure Approval Link *</label>
                            <textarea class="form-control form-control-sm" name="email_body" rows="5" required><?= e("Hello,\n\nPlease review the vendor quote comparison matrix for \"{$activeProposal['title']}\" ({$activeProposal['proposal_number']}).\n\nClick the link below to select and approve your preferred vendor models (this link locks automatically once submitted):\n{$activeApproveUrl}\n\nBest regards,\n{$activeProposal['requested_by']}") ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                            <i class="bi bi-send-fill me-1"></i> Send Approval Email
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ===================================================================== -->
<!-- SEARCHABLE, FILTERABLE & PAGINATED QUOTE PROPOSALS DIRECTORY          -->
<!-- ===================================================================== -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2.5">
            <h6 class="mb-0 fw-bold">
                <i class="bi bi-list-ul text-primary me-1"></i> All Vendor Quote Proposals
                <span class="badge bg-secondary ms-1" id="qpDirCountBadge"><?= count($proposals) ?></span>
            </h6>
        </div>

        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="qpDirSearch"
                        placeholder="Search Proposal #, Title, Requestor, Dept..."
                        oninput="renderQpDirectoryPage(1)">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <select class="form-select form-select-sm" id="qpDirBranchFilter" onchange="renderQpDirectoryPage(1)">
                    <option value="">All Branches / Offices</option>
                    <?php foreach ($branches as $br): ?>
                        <option value="<?= (int)$br['id'] ?>"><?= e($br['code']) ?> — <?= e($br['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <select class="form-select form-select-sm" id="qpDirStatusFilter" onchange="renderQpDirectoryPage(1)">
                    <option value="">All Statuses</option>
                    <option value="pending">Pending (Draft &amp; Sent)</option>
                    <option value="draft">Draft</option>
                    <option value="sent">Sent for Approval</option>
                    <option value="approved">Approved</option>
                    <option value="converted">Converted (WO / Req)</option>
                </select>
            </div>
            <div class="col-12 col-md-2">
                <select class="form-select form-select-sm" id="qpDirPerPage" onchange="renderQpDirectoryPage(1)">
                    <option value="10" selected>10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="100">100 / page</option>
                    <option value="all">Show All</option>
                </select>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Proposal #</th>
                    <th>Branch</th>
                    <th>Title &amp; Department</th>
                    <th>Requested By</th>
                    <th class="text-center">Options</th>
                    <th class="text-end">Approved Total</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($proposals)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-secondary py-5">
                            No quote comparison proposals yet. Click <strong>New Quote Comparison Matrix</strong> to create one.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($proposals as $pr): ?>
                    <?php
                    $isViewing = ($activeProposal && (int)$activeProposal['id'] === (int)$pr['id']);
                    $prStatus  = (string)($pr['status'] ?? 'draft');
                    $stBadge   = match ($prStatus) {
                        'approved'  => 'text-bg-success',
                        'converted' => 'text-bg-primary',
                        'sent'      => 'text-bg-info',
                        'rejected'  => 'text-bg-danger',
                        default     => 'text-bg-secondary',
                    };
                    $prLocal   = strtoupper((string)($pr['local_currency'] ?? $targetCurrency));
                    $prTarget  = strtoupper((string)($pr['target_currency'] ?? $targetCurrency));
                    $prSearch  = strtolower(trim(
                        ($pr['proposal_number'] ?? '') . ' ' .
                            ($pr['title'] ?? '') . ' ' .
                            ($pr['branch_code'] ?? '') . ' ' .
                            ($pr['branch_name'] ?? '') . ' ' .
                            ($pr['requested_by'] ?? '') . ' ' .
                            ($pr['department_name'] ?? '') . ' ' .
                            ($pr['approved_by_name'] ?? '')
                    ));
                    ?>
                    <tr class="qp-dir-row <?= $isViewing ? 'table-primary' : '' ?>"
                        data-branch="<?= (int)($pr['branch_id'] ?? 0) ?>"
                        data-status="<?= e($prStatus) ?>"
                        data-search="<?= e($prSearch) ?>">
                        <td class="font-monospace fw-bold text-nowrap">
                            <a href="<?= e(url('quote-proposals', ['id' => $pr['id']])) ?>" class="text-decoration-none">
                                <?= e($pr['proposal_number']) ?>
                            </a>
                        </td>
                        <td class="text-nowrap">
                            <span class="badge text-bg-dark font-monospace"><?= e($pr['branch_code'] ?: 'HQ') ?></span>
                        </td>
                        <td>
                            <a href="<?= e(url('quote-proposals', ['id' => $pr['id']])) ?>" class="fw-semibold text-dark text-decoration-none">
                                <?= e($pr['title']) ?>
                            </a>
                            <?php if (!empty($pr['department_name'])): ?>
                                <div class="small text-secondary"><?= e($pr['department_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <div><?= e($pr['requested_by']) ?></div>
                            <?php if (!empty($pr['approved_by_name'])): ?>
                                <div class="text-success" style="font-size: 0.72rem;">Appr: <?= e($pr['approved_by_name']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center font-monospace small">
                            <span class="badge bg-light text-dark border"><?= (int)$pr['approved_options'] ?> / <?= (int)$pr['total_options'] ?></span>
                        </td>
                        <td class="text-end font-monospace small text-nowrap">
                            <?php if ((float)$pr['approved_total_local'] > 0): ?>
                                <div class="fw-bold"><?= e($prLocal) ?> <?= number_format((float)$pr['approved_total_local'], 2) ?></div>
                                <?php if ($prLocal !== $prTarget): ?>
                                    <div class="text-primary" style="font-size: 0.72rem;"><?= e($prTarget) ?> <?= number_format((float)$pr['approved_total_hq'], 2) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-secondary">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <span class="badge <?= $stBadge ?> text-capitalize"><?= e($prStatus) ?></span>
                        </td>
                        <td class="small text-secondary text-nowrap">
                            <?= e(date('Y-m-d', strtotime((string)$pr['created_at']))) ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <div class="btn-group btn-group-sm">
                                <a href="<?= e(url('quote-proposals', ['id' => $pr['id']])) ?>" class="btn btn-outline-primary fw-semibold">
                                    <i class="bi bi-eye me-1"></i>View
                                </a>
                                <a href="<?= e(url('quote-proposal-print', ['id' => $pr['id']])) ?>" target="_blank" class="btn btn-outline-secondary" title="Print">
                                    <i class="bi bi-printer"></i>
                                </a>
                                <a href="<?= e(url('quote-proposal-pdf', ['id' => $pr['id']])) ?>" class="btn btn-outline-secondary" title="Download PDF">
                                    <i class="bi bi-file-earmark-pdf"></i>
                                </a>
                                <a href="<?= e(url('quote-proposals', ['id' => $pr['id'], 'edit' => $pr['id']])) ?>" class="btn btn-outline-secondary" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            </div>
                            <form method="post" action="<?= url('quote-proposal-delete') ?>" class="d-inline ms-1" onsubmit="return confirm('Delete this quote comparison proposal?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2 small" id="qpDirPaginationFooter"></div>
</div>

<script>
    const qpTargetCurrency = <?= json_encode($targetCurrency) ?>;
    const qpRatesPerTarget = <?= json_encode($ratesPerTarget, JSON_UNESCAPED_UNICODE) ?>;
    const bossApprovalLink = <?= json_encode($activeApproveUrl) ?>;
    const registeredVendorsList = <?= json_encode($vendors, JSON_UNESCAPED_UNICODE) ?>;
    const registeredCategoriesList = <?= json_encode($categories, JSON_UNESCAPED_UNICODE) ?>;
    let nextExtraColIdx = <?= count($existingExtraCols) ?>;
    let currentQpDirPage = 1;

    function toggleQuoteBuilder(show) {
        const card = document.getElementById('quoteComposerCard');
        if (!card) return;
        card.classList.toggle('d-none', !show);
        if (show) card.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }

    function onQpCategoryChange(sel) {
        const td = sel.closest('td');
        const tr = sel.closest('tr');
        if (!td || !tr) return;
        const customInp = td.querySelector('.qp-group-inp');
        let catName = sel.value;

        if (sel.value === '__custom__') {
            if (customInp) {
                customInp.classList.remove('d-none');
                customInp.value = '';
                customInp.focus();
            }
            catName = '';
        } else {
            if (customInp) {
                customInp.classList.add('d-none');
                customInp.value = sel.value;
            }
        }

        const isLaptop = catName.toLowerCase().includes('laptop');
        const lapBox = tr.querySelector('.qp-laptop-specs');
        const genBox = tr.querySelector('.qp-general-specs');
        if (lapBox) lapBox.classList.toggle('d-none', !isLaptop);
        if (genBox) genBox.classList.toggle('d-none', isLaptop);
    }

    function onQpVendorSelect(sel) {
        const td = sel.closest('td');
        if (!td) return;
        const customInp = td.querySelector('.qp-vendor-custom');
        const opt = sel.options[sel.selectedIndex];
        if (sel.value === '0') {
            if (customInp) {
                customInp.classList.remove('d-none');
                customInp.value = '';
                customInp.required = true;
                customInp.focus();
            }
        } else {
            if (customInp) {
                customInp.classList.add('d-none');
                customInp.required = false;
                customInp.value = (opt && opt.dataset && opt.dataset.name) ? opt.dataset.name : '';
            }
        }
    }

    function addCustomSpecColumn() {
        const colName = prompt('Enter custom specification column name (e.g. Warranty, Battery, Graphics):');
        if (!colName || !colName.trim()) return;
        const cleanTitle = colName.trim();
        const cIdx = nextExtraColIdx++;

        const headRow = document.getElementById('qpBuilderHeadRow');
        const urlTh = headRow.children[4 + document.querySelectorAll('.qp-extra-th').length];
        const th = document.createElement('th');
        th.className = 'qp-extra-th';
        th.dataset.cidx = String(cIdx);
        th.style.minWidth = '115px';
        th.innerHTML = `
            <div class="d-flex align-items-center gap-1">
                <input type="text" class="form-control form-control-sm fw-bold py-0 px-1" name="custom_spec_col[${cIdx}]" value="${escapeHtml(cleanTitle)}">
                <button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeCustomSpecColumn(${cIdx})" title="Remove column">&times;</button>
            </div>
        `;
        headRow.insertBefore(th, urlTh);

        document.querySelectorAll('#qpOptionsBody .qp-opt-row').forEach(tr => {
            const rIdx = tr.dataset.ridx || '0';
            const urlTd = tr.querySelector('.qp-url-td');
            const td = document.createElement('td');
            td.className = 'qp-extra-td';
            td.dataset.cidx = String(cIdx);
            td.innerHTML = `<input class="form-control form-control-sm" name="item_extra_spec[${cIdx}][${rIdx}]" placeholder="${escapeHtml(cleanTitle)}">`;
            tr.insertBefore(td, urlTd);
        });
    }

    function removeCustomSpecColumn(cIdx) {
        document.querySelectorAll(`.qp-extra-th[data-cidx="${cIdx}"], .qp-extra-td[data-cidx="${cIdx}"]`).forEach(el => el.remove());
    }

    function onQpBranchChange() {
        const sel = document.getElementById('qpBranchSelect');
        if (!sel) return;
        const opt = sel.options[sel.selectedIndex];
        const localCurr = ((opt && opt.dataset && opt.dataset.curr) ? opt.dataset.curr : qpTargetCurrency).toUpperCase();
        const isSame = (localCurr === qpTargetCurrency);

        const rateWrap = document.getElementById('qpRateWrap');
        const rateInp = document.getElementById('qpRateInp');
        const rateLbl = document.getElementById('qpRateCurrLbl');
        if (rateWrap) rateWrap.classList.toggle('d-none', isSame);
        if (rateLbl) rateLbl.textContent = localCurr;
        if (rateInp) rateInp.value = isSame ? '1' : String(qpRatesPerTarget[localCurr] || 1);

        document.querySelectorAll('.qp-local-lbl').forEach(el => (el.textContent = localCurr));
        document.querySelectorAll('.qp-hq-col').forEach(el => el.classList.toggle('d-none', isSame));
        recalcQpRows();
    }

    function addQpOptionRow() {
        const tbody = document.getElementById('qpOptionsBody');
        if (!tbody) return;
        const idx = tbody.querySelectorAll('.qp-opt-row').length;
        const lastGroup = tbody.querySelector('.qp-opt-row:last-child .qp-group-inp')?.value || <?= json_encode($defaultCat) ?>;
        const isLaptop = lastGroup.toLowerCase().includes('laptop');
        const isCustomCat = !registeredCategoriesList.some(c => c.toLowerCase() === lastGroup.toLowerCase());

        const sel = document.getElementById('qpBranchSelect');
        const opt = sel ? sel.options[sel.selectedIndex] : null;
        const localCurr = ((opt && opt.dataset && opt.dataset.curr) ? opt.dataset.curr : qpTargetCurrency).toUpperCase();
        const isSame = (localCurr === qpTargetCurrency);

        const catOpts = registeredCategoriesList.map(c =>
            `<option value="${escapeHtml(c)}" ${c.toLowerCase() === lastGroup.toLowerCase() ? 'selected' : ''}>${escapeHtml(c)}</option>`
        ).join('');

        const vendorOpts = registeredVendorsList.map(v =>
            `<option value="${v.id}" data-name="${escapeHtml(v.name)}">${escapeHtml(v.name)}</option>`
        ).join('');

        let extraCellsHtml = '';
        document.querySelectorAll('#qpBuilderHeadRow .qp-extra-th').forEach(th => {
            const cIdx = th.dataset.cidx;
            const cTitle = th.querySelector('input')?.value || 'Spec';
            extraCellsHtml += `<td class="qp-extra-td" data-cidx="${cIdx}"><input class="form-control form-control-sm" name="item_extra_spec[${cIdx}][${idx}]" placeholder="${escapeHtml(cTitle)}"></td>`;
        });

        const tr = document.createElement('tr');
        tr.className = 'qp-opt-row';
        tr.dataset.ridx = String(idx);
        tr.innerHTML = `
            <td>
                <select class="form-select form-select-sm fw-semibold qp-cat-sel" onchange="onQpCategoryChange(this)">
                    ${catOpts}
                    <option value="__custom__" ${isCustomCat ? 'selected' : ''}>+ Custom Group...</option>
                </select>
                <input class="form-control form-control-sm mt-1 qp-group-inp ${isCustomCat ? '' : 'd-none'}" name="item_group[]" value="${escapeHtml(lastGroup)}" placeholder="Group name..." required>
            </td>
            <td>
                <select class="form-select form-select-sm qp-vendor-sel" name="item_vendor_id[]" onchange="onQpVendorSelect(this)" required>
                    <option value="">Select Vendor...</option>
                    ${vendorOpts}
                    <option value="0">+ Other / Website Vendor...</option>
                </select>
                <input class="form-control form-control-sm mt-1 qp-vendor-custom d-none" name="item_vendor_name[]" value="" placeholder="Enter vendor name...">
            </td>
            <td><input class="form-control form-control-sm" name="item_model[]" placeholder="Model / Item title" required></td>
            <td>
                <div class="qp-laptop-specs row g-1 ${isLaptop ? '' : 'd-none'}">
                    <div class="col-6"><input class="form-control form-control-sm py-0 px-1.5" name="item_cpu[]" placeholder="CPU (e.g. Core i7 13th)"></div>
                    <div class="col-6"><input class="form-control form-control-sm py-0 px-1.5" name="item_ram[]" placeholder="RAM (e.g. 16GB DDR5)"></div>
                    <div class="col-5"><input class="form-control form-control-sm py-0 px-1.5" name="item_storage[]" placeholder="Storage (512GB SSD)"></div>
                    <div class="col-4"><input class="form-control form-control-sm py-0 px-1.5" name="item_display[]" placeholder="Display (15.6&quot;)"></div>
                    <div class="col-3">
                        <select class="form-select form-select-sm py-0 ps-1.5 pe-4" name="item_lan[]" title="LAN Port">
                            <option value="Yes" selected>LAN: Y</option>
                            <option value="No">LAN: N</option>
                        </select>
                    </div>
                </div>
                <div class="qp-general-specs ${isLaptop ? 'd-none' : ''}">
                    <input class="form-control form-control-sm" name="item_specs[]" placeholder="Key specifications / capacity / warranty...">
                </div>
            </td>
            ${extraCellsHtml}
            <td class="qp-url-td"><input type="url" class="form-control form-control-sm" name="item_url[]" placeholder="https://..."></td>
            <td><input type="number" step="1" min="1" class="form-control form-control-sm text-end font-monospace qp-qty" name="item_qty[]" value="1" onwheel="this.blur()" oninput="recalcQpRows()"></td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace qp-price" name="item_price[]" placeholder="0.00" onwheel="this.blur()" oninput="recalcQpRows()"></td>
            <td class="text-end font-monospace small text-secondary qp-unit-hq-cell qp-hq-col ${isSame ? 'd-none' : ''}">0.00</td>
            <td class="text-end font-monospace small fw-bold text-dark qp-tot-local-cell">0.00</td>
            <td class="text-end font-monospace small fw-bold text-primary qp-tot-hq-cell qp-hq-col ${isSame ? 'd-none' : ''}">0.00</td>
            <td class="text-center"><input type="checkbox" class="form-check-input" name="item_recommended[${idx}]" value="1"></td>
            <td class="text-center"><input type="checkbox" class="form-check-input" name="item_approved[${idx}]" value="1"></td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" onclick="removeQpRow(this)"><i class="bi bi-x"></i></button></td>
        `;
        tbody.appendChild(tr);
    }

    function removeQpRow(btn) {
        const rows = document.querySelectorAll('.qp-opt-row');
        if (rows.length <= 1) return;
        btn.closest('tr').remove();
        recalcQpRows();
    }

    function recalcQpRows() {
        const rate = Math.max(0.0001, parseFloat(document.getElementById('qpRateInp')?.value || '1') || 1);

        document.querySelectorAll('.qp-opt-row').forEach(row => {
            const qty = Math.max(0.01, parseFloat(row.querySelector('.qp-qty')?.value || '1') || 1);
            const price = Math.max(0, parseFloat(row.querySelector('.qp-price')?.value || '0') || 0);
            const unitHq = price / rate;
            const totLocal = qty * price;
            const totHq = totLocal / rate;

            const uHqCell = row.querySelector('.qp-unit-hq-cell');
            const tLocCell = row.querySelector('.qp-tot-local-cell');
            const tHqCell = row.querySelector('.qp-tot-hq-cell');
            if (uHqCell) uHqCell.textContent = unitHq.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
            if (tLocCell) tLocCell.textContent = totLocal.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
            if (tHqCell) tHqCell.textContent = totHq.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        });
    }

    function recalcApprovedSummary() {
        let loc = 0,
            hq = 0;
        document.querySelectorAll('.qp-approve-chk:checked').forEach(chk => {
            loc += parseFloat(chk.dataset.local || '0') || 0;
            hq += parseFloat(chk.dataset.hq || '0') || 0;
        });
        const locEl = document.getElementById('qpSelLocalTot');
        const hqEl = document.getElementById('qpSelHqTot');
        if (locEl) locEl.textContent = <?= json_encode($activeProposal['local_currency'] ?? $targetCurrency) ?> + ' ' + loc.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        if (hqEl) hqEl.textContent = <?= json_encode($activeProposal['target_currency'] ?? $targetCurrency) ?> + ' ' + hq.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function copyBossApprovalLink() {
        if (!bossApprovalLink) return;
        navigator.clipboard.writeText(bossApprovalLink).then(() => {
            alert('Management Approval Link copied to clipboard!');
        });
    }

    function renderQpDirectoryPage(page) {
        const rows = Array.from(document.querySelectorAll('.qp-dir-row'));
        const footer = document.getElementById('qpDirPaginationFooter');
        const badge = document.getElementById('qpDirCountBadge');
        if (rows.length === 0) {
            if (footer) footer.innerHTML = '';
            return;
        }

        const q = (document.getElementById('qpDirSearch')?.value || '').trim().toLowerCase();
        const branch = (document.getElementById('qpDirBranchFilter')?.value || '').trim();
        const status = (document.getElementById('qpDirStatusFilter')?.value || '').trim();
        const perVal = document.getElementById('qpDirPerPage')?.value || '10';

        const matched = rows.filter(row => {
            const rBr = row.dataset.branch || '';
            const rSt = row.dataset.status || '';
            const hay = row.dataset.search || '';
            const branchOk = (branch === '' || rBr === branch);
            const statusOk = (status === '' || (status === 'pending' ? (rSt === 'draft' || rSt === 'sent') : rSt === status));
            const searchOk = (q === '' || hay.includes(q));
            return branchOk && statusOk && searchOk;
        });

        const total = matched.length;
        const perPage = perVal === 'all' ? Math.max(1, total) : Math.max(1, parseInt(perVal, 10) || 10);
        const totalPages = Math.max(1, Math.ceil(total / perPage));
        currentQpDirPage = Math.min(Math.max(1, page || 1), totalPages);

        const startIdx = (currentQpDirPage - 1) * perPage;
        const endIdx = perVal === 'all' ? total : Math.min(total, startIdx + perPage);

        rows.forEach(r => r.classList.add('d-none'));
        matched.slice(startIdx, endIdx).forEach(r => r.classList.remove('d-none'));

        if (badge) badge.textContent = String(total);

        if (footer) {
            if (total === 0) {
                footer.innerHTML = '<span class="text-secondary">No quote proposals match the selected filters.</span>';
                return;
            }
            let btns = '';
            if (perVal !== 'all' && totalPages > 1) {
                btns += `<div class="btn-group btn-group-sm">`;
                btns += `<button type="button" class="btn btn-outline-secondary" ${currentQpDirPage <= 1 ? 'disabled' : ''} onclick="renderQpDirectoryPage(${currentQpDirPage - 1})">&laquo; Prev</button>`;
                for (let p = 1; p <= totalPages; p++) {
                    if (p === 1 || p === totalPages || Math.abs(p - currentQpDirPage) <= 1) {
                        btns += `<button type="button" class="btn ${p === currentQpDirPage ? 'btn-primary' : 'btn-outline-secondary'}" onclick="renderQpDirectoryPage(${p})">${p}</button>`;
                    } else if (Math.abs(p - currentQpDirPage) === 2) {
                        btns += `<button type="button" class="btn btn-outline-secondary disabled">…</button>`;
                    }
                }
                btns += `<button type="button" class="btn btn-outline-secondary" ${currentQpDirPage >= totalPages ? 'disabled' : ''} onclick="renderQpDirectoryPage(${currentQpDirPage + 1})">Next &raquo;</button>`;
                btns += `</div>`;
            }
            footer.innerHTML = `<span class="text-secondary">Showing <strong>${startIdx + 1}–${endIdx}</strong> of <strong>${total}</strong> Proposals</span>${btns}`;
        }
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

    document.addEventListener('DOMContentLoaded', () => {
        recalcQpRows();
        renderQpDirectoryPage(1);
    });
</script>