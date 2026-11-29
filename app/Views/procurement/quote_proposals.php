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
$openComposer   = ($editingProposal !== null || empty($proposals));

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

$formItems = !empty($editingProposal['items']) ? $editingProposal['items'] : [
    ['item_group' => 'Laptop', 'vendor_id' => '', 'vendor_name' => '', 'model_name' => '', 'product_url' => '', 'specs_summary' => '', 'quantity' => '1', 'unit_price_local' => '', 'is_recommended' => 0, 'is_approved' => 0],
];

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$script = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
$activeApproveUrl = $activeProposal
    ? "{$scheme}://{$host}{$script}?page=approve-quotes&token=" . urlencode((string)$activeProposal['approval_token'])
    : '';
?>

<!-- Top Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-secondary">
        <i class="bi bi-table text-primary me-1"></i>
        Compare vendor quotes side-by-side, share with Management for item-level approval, and convert approved items into <strong>Work Orders</strong> &amp; <strong>Accounts Forms</strong> in one click.
    </div>
    <div class="d-flex gap-2">
        <span class="badge bg-light text-dark border px-2.5 py-1.5 small">
            HQ Currency: <strong class="font-monospace text-primary"><?= e($targetCurrency) ?></strong>
        </span>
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
            <small class="text-secondary">Group vendor options by hardware category (e.g. Laptop, Online UPS, Monitor), pick from registered vendors, include product URLs &amp; specs, and mark recommended picks.</small>
        </div>
        <div>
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
                        name="conversion_rate" id="qpRateInp" value="<?= e((string)$formInitRate) ?>" oninput="recalcQpRows()">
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

            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fw-bold small text-uppercase text-secondary">Vendor Quote Options (Group by Item Category)</span>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="addQpOptionRow()">
                    <i class="bi bi-plus-circle me-1"></i> Add Vendor Quote Option
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 140px;">Category / Group *</th>
                            <th style="width: 195px;">Registered Vendor *</th>
                            <th>Model / Item Title *</th>
                            <th style="width: 170px;">Key Specs</th>
                            <th style="width: 140px;">Product URL</th>
                            <th style="width: 65px;">Qty</th>
                            <th style="width: 115px;">Unit (<span class="qp-local-lbl"><?= e($formLocalCurr) ?></span>)</th>
                            <th style="width: 95px;" class="text-end qp-hq-col <?= $formSameCurr ? 'd-none' : '' ?>">Unit (<?= e($targetCurrency) ?>)</th>
                            <th class="text-center" style="width: 54px;" title="Highlight as IT Recommended">Rec.</th>
                            <th class="text-center" style="width: 54px;" title="Pre-mark as Approved">Appr.</th>
                            <th style="width: 38px;"></th>
                        </tr>
                    </thead>
                    <tbody id="qpOptionsBody">
                        <?php foreach ($formItems as $idx => $it): ?>
                            <?php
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
                            ?>
                            <tr class="qp-opt-row">
                                <td>
                                    <input class="form-control form-control-sm fw-semibold qp-group-inp" name="item_group[]" list="qpCategoryList"
                                        value="<?= e($it['item_group'] ?? 'Laptop') ?>" placeholder="e.g. Laptop" required>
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
                                    <input class="form-control form-control-sm" name="item_specs[]"
                                        value="<?= e($it['specs_summary'] ?? '') ?>" placeholder="16GB RAM | 512GB | 15.6&quot;">
                                </td>
                                <td>
                                    <input type="url" class="form-control form-control-sm" name="item_url[]"
                                        value="<?= e($it['product_url'] ?? '') ?>" placeholder="https://...">
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end qp-qty"
                                        name="item_qty[]" value="<?= e((string)($it['quantity'] ?? '1')) ?>" oninput="recalcQpRows()">
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace qp-price"
                                        name="item_price[]" value="<?= e((string)($it['unit_price_local'] ?? '')) ?>" placeholder="0.00" oninput="recalcQpRows()">
                                </td>
                                <td class="text-end font-monospace small text-secondary qp-hq-cell qp-hq-col <?= $formSameCurr ? 'd-none' : '' ?>">0.00</td>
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

<datalist id="qpCategoryList">
    <?php foreach ($categories as $cName): ?>
        <option value="<?= e($cName) ?>">
        <?php endforeach; ?>
        <option value="Online UPS">
        <option value="Keyboard/Mouse Combo">
        <option value="Android Phone">
</datalist>

<datalist id="qpEmpList">
    <?php foreach ($employees as $emp): ?>
        <option value="<?= e($emp['name']) ?>"><?= e($emp['department_name'] ?? '') ?></option>
    <?php endforeach; ?>
</datalist>

<!-- Main Workspace: Saved Proposals List (Left) + Active Comparison & Approval Matrix (Right) -->
<div class="row g-4">
    <!-- Saved Proposals Sidebar -->
    <div class="col-12 col-lg-3">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-2.5 fw-bold d-flex justify-content-between align-items-center">
                <span>Quote Proposals</span>
                <span class="badge bg-secondary"><?= count($proposals) ?></span>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($proposals)): ?>
                    <div class="p-4 text-center text-secondary small">No quote comparison sheets created yet.</div>
                <?php endif; ?>
                <?php foreach ($proposals as $pr): ?>
                    <?php
                    $isActive = ($activeProposal && (int)$activeProposal['id'] === (int)$pr['id']);
                    $stBadge  = match ($pr['status']) {
                        'approved'  => 'text-bg-success',
                        'converted' => 'text-bg-primary',
                        'sent'      => 'text-bg-info',
                        'rejected'  => 'text-bg-danger',
                        default     => 'text-bg-secondary',
                    };
                    ?>
                    <a href="<?= e(url('quote-proposals', ['id' => $pr['id']])) ?>"
                        class="list-group-item list-group-item-action py-2.5 <?= $isActive ? 'active' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="font-monospace fw-bold small"><?= e($pr['proposal_number']) ?></span>
                            <span class="badge <?= $isActive ? 'bg-white text-primary' : $stBadge ?> text-capitalize" style="font-size: 0.68rem;">
                                <?= e($pr['status']) ?>
                            </span>
                        </div>
                        <div class="fw-semibold small text-truncate"><?= e($pr['title']) ?></div>
                        <div class="d-flex justify-content-between mt-1" style="font-size: 0.72rem; opacity: 0.85;">
                            <span><?= e($pr['branch_code'] ?: 'HQ') ?> &middot; <?= (int)$pr['approved_options'] ?>/<?= (int)$pr['total_options'] ?> approved</span>
                            <span><?= e(date('M d', strtotime((string)$pr['created_at']))) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Active Quote Comparison Matrix & One-Click Conversion Panel -->
    <div class="col-12 col-lg-9">
        <?php if (!$activeProposal): ?>
            <div class="card shadow-sm">
                <div class="card-body py-5 text-center text-secondary">
                    Select a quote proposal on the left or click <strong>New Quote Comparison Matrix</strong> to begin.
                </div>
            </div>
        <?php else: ?>
            <?php
            $pLocalCurr    = strtoupper((string)($activeProposal['local_currency'] ?? 'BDT'));
            $pTargetCurr   = strtoupper((string)($activeProposal['target_currency'] ?? 'USD'));
            $pSameCurr     = ($pLocalCurr === $pTargetCurr);
            $grouped       = $activeProposal['grouped_items'] ?? [];
            $approvedCount = count($activeProposal['approved_items'] ?? []);
            ?>
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <h5 class="mb-0 fw-bold text-dark"><?= e($activeProposal['title']) ?></h5>
                            <span class="badge text-bg-dark font-monospace"><?= e($activeProposal['proposal_number']) ?></span>
                            <span class="badge text-bg-light border"><?= e($activeProposal['branch_code'] ?: 'HQ') ?> (<?= e($pLocalCurr) ?>)</span>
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
                        <button type="button" class="btn btn-sm btn-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#sendQuoteApprovalModal">
                            <i class="bi bi-envelope-paper me-1"></i> Email Boss for Approval
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copyBossApprovalLink()" title="Copy Boss Approval URL">
                            <i class="bi bi-link-45deg"></i> Copy Link
                        </button>
                        <a href="<?= e(url('quote-proposal-print', ['id' => $activeProposal['id']])) ?>" target="_blank" class="btn btn-sm btn-outline-dark">
                            <i class="bi bi-printer"></i> Print
                        </a>
                        <a href="<?= e(url('quote-proposal-pdf', ['id' => $activeProposal['id']])) ?>" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-file-earmark-pdf"></i> PDF
                        </a>
                        <a href="<?= e(url('quote-proposals', ['id' => $activeProposal['id'], 'edit' => $activeProposal['id']])) ?>" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-pencil"></i> Edit
                        </a>
                        <form method="post" action="<?= url('quote-proposal-delete') ?>" class="d-inline" onsubmit="return confirm('Delete this quote comparison proposal?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$activeProposal['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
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
                            <div class="mb-4">
                                <div class="px-3 py-1.5 rounded-top fw-bold text-dark d-flex justify-content-between align-items-center"
                                    style="background: <?= e((string)setting('quote_prop_group_bg', '#f8d7da')) ?>; border: 1px solid #cbd5e1; border-bottom: none;">
                                    <span><i class="bi bi-box-seam me-1"></i> <?= e($groupName) ?></span>
                                    <span class="small fw-normal text-secondary"><?= count($groupRows) ?> Vendor Option(s)</span>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover table-sm align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th class="text-center" style="width: 68px;">Approve</th>
                                                <th style="width: 170px;">Vendor</th>
                                                <th>Model / Item Specification</th>
                                                <th style="width: 185px;">Key Specs</th>
                                                <th class="text-center" style="width: 60px;">Qty</th>
                                                <th class="text-end" style="width: 115px;">Unit (<?= e($pLocalCurr) ?>)</th>
                                                <th class="text-end" style="width: 120px;">Total (<?= e($pLocalCurr) ?>)</th>
                                                <?php if (!$pSameCurr): ?>
                                                    <th class="text-end" style="width: 115px;">Total (<?= e($pTargetCurr) ?>)</th>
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
                                                    <td>
                                                        <div class="fw-bold text-dark"><?= e($row['vendor_name']) ?></div>
                                                        <div class="d-flex flex-wrap gap-1 mt-0.5">
                                                            <?php if ($isLow): ?>
                                                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle" style="font-size: 0.65rem;">Lowest Price</span>
                                                            <?php endif; ?>
                                                            <?php if ($isRec): ?>
                                                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;">IT Recommended</span>
                                                            <?php endif; ?>
                                                            <?php if (!empty($row['generated_wo_number'])): ?>
                                                                <span class="badge text-bg-primary font-monospace" style="font-size: 0.65rem;">WO: <?= e($row['generated_wo_number']) ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <?php if (!empty($row['product_url'])): ?>
                                                            <a href="<?= e($row['product_url']) ?>" target="_blank" rel="noopener" class="fw-semibold text-decoration-none">
                                                                <?= e($row['model_name']) ?> <i class="bi bi-box-arrow-up-right small"></i>
                                                            </a>
                                                        <?php else: ?>
                                                            <span class="fw-semibold"><?= e($row['model_name']) ?></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="small text-secondary"><?= e($row['specs_summary'] ?? '—') ?></td>
                                                    <td class="text-center font-monospace"><?= rtrim(rtrim(number_format((float)$row['quantity'], 2), '0'), '.') ?></td>
                                                    <td class="text-end font-monospace"><?= number_format((float)$row['unit_price_local'], 2) ?></td>
                                                    <td class="text-end font-monospace fw-bold"><?= number_format((float)$row['total_local'], 2) ?></td>
                                                    <?php if (!$pSameCurr): ?>
                                                        <td class="text-end font-monospace text-primary fw-semibold"><?= number_format((float)$row['total_hq'], 2) ?></td>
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

                <!-- 1-Click Automatic Conversion Panel (Generates Vendor Work Orders + Accounts Requisition / Expense Form) -->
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
                                    Automatically groups approved items by winning vendor into separate <strong>Vendor Work Orders</strong> and creates Accounts forms.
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
            </div>

            <!-- Modal: Email Boss / Management for Approval -->
            <div class="modal fade" id="sendQuoteApprovalModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">
                                <i class="bi bi-envelope-paper text-primary me-2"></i>Send Quote Comparison to Boss / Management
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
                                    <textarea class="form-control form-control-sm" name="email_body" rows="5" required><?= e("Hello,\n\nPlease review the vendor quote comparison matrix for \"{$activeProposal['title']}\" ({$activeProposal['proposal_number']}).\n\nClick the link below to select and approve your preferred vendor models:\n{$activeApproveUrl}\n\nBest regards,\n{$activeProposal['requested_by']}") ?></textarea>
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
    </div>
</div>

<script>
    const qpTargetCurrency = <?= json_encode($targetCurrency) ?>;
    const qpRatesPerTarget = <?= json_encode($ratesPerTarget, JSON_UNESCAPED_UNICODE) ?>;
    const bossApprovalLink = <?= json_encode($activeApproveUrl) ?>;
    const registeredVendorsList = <?= json_encode($vendors, JSON_UNESCAPED_UNICODE) ?>;

    function toggleQuoteBuilder(show) {
        const card = document.getElementById('quoteComposerCard');
        if (!card) return;
        card.classList.toggle('d-none', !show);
        if (show) card.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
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
        const lastGroup = tbody.querySelector('.qp-opt-row:last-child .qp-group-inp')?.value || 'Laptop';
        const sel = document.getElementById('qpBranchSelect');
        const opt = sel ? sel.options[sel.selectedIndex] : null;
        const localCurr = ((opt && opt.dataset && opt.dataset.curr) ? opt.dataset.curr : qpTargetCurrency).toUpperCase();
        const isSame = (localCurr === qpTargetCurrency);

        const vendorOpts = registeredVendorsList.map(v =>
            `<option value="${v.id}" data-name="${escapeHtml(v.name)}">${escapeHtml(v.name)}</option>`
        ).join('');

        const tr = document.createElement('tr');
        tr.className = 'qp-opt-row';
        tr.innerHTML = `
            <td><input class="form-control form-control-sm fw-semibold qp-group-inp" name="item_group[]" list="qpCategoryList" value="${escapeHtml(lastGroup)}" required></td>
            <td>
                <select class="form-select form-select-sm qp-vendor-sel" name="item_vendor_id[]" onchange="onQpVendorSelect(this)" required>
                    <option value="">Select Vendor...</option>
                    ${vendorOpts}
                    <option value="0">+ Other / Website Vendor...</option>
                </select>
                <input class="form-control form-control-sm mt-1 qp-vendor-custom d-none" name="item_vendor_name[]" value="" placeholder="Enter vendor name...">
            </td>
            <td><input class="form-control form-control-sm" name="item_model[]" placeholder="Model / Item title" required></td>
            <td><input class="form-control form-control-sm" name="item_specs[]" placeholder="Specs summary"></td>
            <td><input type="url" class="form-control form-control-sm" name="item_url[]" placeholder="https://..."></td>
            <td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm text-end qp-qty" name="item_qty[]" value="1" oninput="recalcQpRows()"></td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace qp-price" name="item_price[]" placeholder="0.00" oninput="recalcQpRows()"></td>
            <td class="text-end font-monospace small text-secondary qp-hq-cell qp-hq-col ${isSame ? 'd-none' : ''}">0.00</td>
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
    }

    function recalcQpRows() {
        const rate = Math.max(0.0001, parseFloat(document.getElementById('qpRateInp')?.value || '1') || 1);
        document.querySelectorAll('.qp-opt-row').forEach(row => {
            const price = parseFloat(row.querySelector('.qp-price')?.value || '0') || 0;
            const hqCell = row.querySelector('.qp-hq-cell');
            if (hqCell) hqCell.textContent = (price / rate).toFixed(2);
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

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        } [m]));
    }

    document.addEventListener('DOMContentLoaded', () => recalcQpRows());
</script>