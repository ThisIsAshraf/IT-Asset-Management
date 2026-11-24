<?php

/** @var array<int, array<string, mixed>> $rows */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $employees */
/** @var array<int, array<string, mixed>> $assets */
$rows      = $rows ?? [];
$branches  = $branches ?? [];
$employees = $employees ?? [];
$assets    = $assets ?? [];

$totalTransfers  = count($rows);
$interBranchCnt  = 0;
$custodyOnlyCnt  = 0;
$thisMonthCnt    = 0;
$currentYm       = date('Y-m');

foreach ($rows as $r) {
    if (($r['from_code'] ?? '') !== ($r['to_code'] ?? '')) {
        $interBranchCnt++;
    } else {
        $custodyOnlyCnt++;
    }
    if (str_starts_with((string)($r['transfer_date'] ?? ''), $currentYm)) {
        $thisMonthCnt++;
    }
}
?>

<!-- Top Executive KPI Strip -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Total Transfers</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format($totalTransfers) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Inter-Branch Moves</div>
                <div class="fs-4 fw-bold text-primary"><?= number_format($interBranchCnt) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Custody / Stock Moves</div>
                <div class="fs-4 fw-bold text-info-emphasis"><?= number_format($custodyOnlyCnt) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Transfers This Month</div>
                <div class="fs-4 fw-bold text-success"><?= number_format($thisMonthCnt) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Action Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-secondary">
        <i class="bi bi-arrow-left-right text-primary me-1"></i>
        Immutable chain-of-custody log for inter-branch relocations, staff reassignments, and stock returns.
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('transfers-export-csv')) ?>" class="btn btn-sm btn-outline-secondary bg-white">
            <i class="bi bi-filetype-csv me-1"></i> Export CSV
        </a>
        <button type="button" class="btn btn-sm btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#newTransferModal">
            <i class="bi bi-plus-lg me-1"></i> New Asset / Branch Transfer
        </button>
    </div>
</div>

<!-- Main Transfers Log Card -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-2.5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <span class="fw-bold">All Inter-Branch &amp; Custody Transfers</span>
            <span class="badge bg-secondary" id="transferVisibleBadge"><?= $totalTransfers ?> Transfers</span>
        </div>

        <!-- Search & Route Filters -->
        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="transferSearchInput"
                        placeholder="Search tag, device, serial, staff, or reason..."
                        oninput="filterTransferRows()">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <select class="form-select form-select-sm" id="transferFromFilter" onchange="filterTransferRows()">
                    <option value="">From: All Branches</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= e(strtolower($b['code'])) ?>">From: <?= e($b['code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select class="form-select form-select-sm" id="transferToFilter" onchange="filterTransferRows()">
                    <option value="">To: All Branches</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= e(strtolower($b['code'])) ?>">To: <?= e($b['code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <select class="form-select form-select-sm" id="transferTypeFilter" onchange="filterTransferRows()">
                    <option value="">All Movement Types (<?= $totalTransfers ?>)</option>
                    <option value="inter">Inter-Branch Relocations Only (<?= $interBranchCnt ?>)</option>
                    <option value="custody">Same-Branch Custody / Stock Moves (<?= $custodyOnlyCnt ?>)</option>
                </select>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Asset Tag &amp; Device</th>
                    <th>Branch Route</th>
                    <th>Custody Route</th>
                    <th>Reason</th>
                    <th>Transferred By</th>
                    <th class="text-end">Gate Pass</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-secondary py-5">
                            No transfer activity recorded yet. Click <strong>New Asset / Branch Transfer</strong> above to log a movement.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <?php
                    $fromCode  = (string)($r['from_code'] ?? '');
                    $toCode    = (string)($r['to_code'] ?? '');
                    $moveType  = ($fromCode !== $toCode) ? 'inter' : 'custody';
                    $rowSearch = strtolower(trim(
                        ($r['asset_tag'] ?? '') . ' ' .
                        ($r['previous_asset_tag'] ?? '') . ' ' .
                        ($r['asset_name'] ?? '') . ' ' .
                        ($r['serial_number'] ?? '') . ' ' .
                        $fromCode . ' ' . $toCode . ' ' .
                        ($r['from_emp'] ?? 'in stock') . ' ' .
                        ($r['to_emp'] ?? 'in stock') . ' ' .
                        ($r['reason'] ?? '') . ' ' .
                        ($r['user_name'] ?? '')
                    ));
                    ?>
                    <tr class="transfer-log-row"
                        data-search="<?= e($rowSearch) ?>"
                        data-from="<?= e(strtolower($fromCode)) ?>"
                        data-to="<?= e(strtolower($toCode)) ?>"
                        data-type="<?= e($moveType) ?>">
                        <td class="text-nowrap small"><?= e(format_dt($r['transfer_date'])) ?></td>
                        <td>
                            <a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace text-decoration-none">
                                <?= e($r['asset_tag']) ?>
                            </a>
                            <div class="small text-secondary">
                                <?= e($r['asset_name']) ?>
                                <?php if (!empty($r['serial_number'])): ?>
                                    &middot; <span class="font-monospace">SN: <?= e($r['serial_number']) ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="text-nowrap">
                            <span class="badge text-bg-light border font-monospace"><?= e($fromCode) ?></span>
                            <i class="bi bi-arrow-right mx-1 text-secondary"></i>
                            <span class="badge <?= $moveType === 'inter' ? 'text-bg-primary' : 'text-bg-dark' ?> font-monospace"><?= e($toCode) ?></span>
                        </td>
                        <td>
                            <span class="text-secondary"><?= e($r['from_emp'] ?? 'In Stock') ?></span>
                            <i class="bi bi-arrow-right mx-1 text-secondary"></i>
                            <strong><?= e($r['to_emp'] ?? 'In Stock') ?></strong>
                        </td>
                        <td class="small"><?= e($r['reason'] ?? '—') ?></td>
                        <td class="text-nowrap small"><?= e($r['user_name']) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('transfer-slip', ['id' => $r['id']])) ?>" target="_blank"
                                class="btn btn-sm btn-outline-secondary" title="Print Transfer Gate Pass / Slip">
                                <i class="bi bi-printer"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Initiate New Single or Multi-Asset Transfer -->
<div class="modal fade" id="newTransferModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-arrow-left-right text-primary me-2"></i>Initiate Asset / Branch Transfer
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('transfer-asset') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect_to" value="transfers">

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold small mb-0">1. Select Asset(s) to Transfer *</label>
                            <span class="badge text-bg-primary" id="transferPickedBadge">0 selected</span>
                        </div>
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="transferModalAssetSearch"
                                placeholder="Search by tag, device name, serial, branch, or current custodian..."
                                oninput="filterTransferModalAssets(this.value)">
                        </div>
                        <div class="border rounded bg-light p-2" style="max-height: 200px; overflow-y: auto;">
                            <?php foreach ($assets as $a): ?>
                                <?php
                                $aTag    = (string)($a['asset_tag'] ?? '');
                                $aPrev   = (string)($a['previous_asset_tag'] ?? '');
                                $aName   = (string)($a['name'] ?? '');
                                $aSerial = (string)($a['serial_number'] ?? '');
                                $aBr     = (string)($a['branch_code'] ?? '');
                                $aCust   = (string)($a['current_custodian'] ?? 'In Stock');
                                $aHay    = strtolower(trim("{$aTag} {$aPrev} {$aName} {$aSerial} {$aBr} {$aCust}"));
                                ?>
                                <label class="d-flex align-items-center justify-content-between gap-2 px-2 py-1.5 bg-white border rounded mb-1 small transfer-modal-asset-row"
                                    style="cursor: pointer;" data-search="<?= e($aHay) ?>">
                                    <span class="d-flex align-items-center gap-2 text-truncate">
                                        <input type="checkbox" class="form-check-input mt-0 transfer-asset-cb"
                                            name="asset_ids[]" value="<?= (int)$a['id'] ?>" onchange="updateTransferPickedCount()">
                                        <span class="font-monospace fw-bold text-primary"><?= e($aTag) ?></span>
                                        <span class="text-truncate"><?= e($aName) ?></span>
                                    </span>
                                    <span class="d-flex align-items-center gap-1 flex-shrink-0">
                                        <span class="badge text-bg-dark font-monospace"><?= e($aBr) ?></span>
                                        <span class="badge text-bg-light border text-secondary"><?= e($aCust) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small">2. Destination Branch *</label>
                            <select class="form-select form-select-sm" name="to_branch_id" required>
                                <option value="">Select Destination Office...</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text small">Permanent asset tags remain unchanged across branches.</div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold small">3. Assign New Custodian (Optional)</label>
                            <select class="form-select form-select-sm" name="to_employee_id">
                                <option value="">Leave Unassigned (In Stock at Destination)</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?= (int)$emp['id'] ?>">
                                        <?= e($emp['name']) ?> (<?= e($emp['employee_code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold small">4. Transfer Reason / Authorization Notes *</label>
                        <textarea class="form-control form-control-sm" name="reason" rows="2"
                            placeholder="e.g. Relocated to Dhaka Head Office IT Store; approved by IT Manager." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary fw-semibold" id="submitTransferModalBtn" disabled>
                        <i class="bi bi-check2-circle me-1"></i> Confirm Transfer
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function filterTransferRows() {
        const q = (document.getElementById('transferSearchInput')?.value || '').trim().toLowerCase();
        const fromBr = (document.getElementById('transferFromFilter')?.value || '').trim().toLowerCase();
        const toBr = (document.getElementById('transferToFilter')?.value || '').trim().toLowerCase();
        const mType = (document.getElementById('transferTypeFilter')?.value || '').trim().toLowerCase();

        let shown = 0;
        document.querySelectorAll('.transfer-log-row').forEach(row => {
            const hay = row.dataset.search || '';
            const rFrom = row.dataset.from || '';
            const rTo = row.dataset.to || '';
            const rType = row.dataset.type || '';
            const match = (q === '' || hay.includes(q)) &&
                          (fromBr === '' || rFrom === fromBr) &&
                          (toBr === '' || rTo === toBr) &&
                          (mType === '' || rType === mType);
            row.classList.toggle('d-none', !match);
            if (match) shown++;
        });

        const badge = document.getElementById('transferVisibleBadge');
        if (badge) {
            badge.textContent = shown + ' ' + (shown === 1 ? 'Transfer' : 'Transfers');
        }
    }

    function filterTransferModalAssets(query) {
        const q = (query || '').trim().toLowerCase();
        document.querySelectorAll('.transfer-modal-asset-row').forEach(row => {
            const hay = row.dataset.search || '';
            row.classList.toggle('d-none', q !== '' && !hay.includes(q));
            row.classList.toggle('d-flex', q === '' || hay.includes(q));
        });
    }

    function updateTransferPickedCount() {
        const cnt = document.querySelectorAll('.transfer-asset-cb:checked').length;
        const badge = document.getElementById('transferPickedBadge');
        const btn = document.getElementById('submitTransferModalBtn');
        if (badge) badge.textContent = cnt + ' selected';
        if (btn) btn.disabled = (cnt === 0);
    }
</script>