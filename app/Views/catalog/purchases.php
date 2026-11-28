<?php

/** @var array<int, array<string, mixed>> $purchases */
/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, array<string, mixed>> $branches */
$purchases  = $purchases ?? [];
$vendors    = $vendors ?? [];
$branches   = $branches ?? [];
$baseCurr   = function_exists('base_currency') ? base_currency() : 'BDT';
$currencies = function_exists('currency_rates') ? array_keys(currency_rates()) : [$baseCurr];
foreach ($branches as $br) {
    $bIso = strtoupper(trim((string)($br['currency_code'] ?? '')));
    if ($bIso !== '' && !in_array($bIso, $currencies, true)) {
        $currencies[] = $bIso;
    }
}
if (!in_array($baseCurr, $currencies, true)) {
    array_unshift($currencies, $baseCurr);
}
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Log New Purchase Order</div>
            <div class="card-body">
                <form method="post" action="<?= url('purchase-create') ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">PO / Invoice Number</label>
                        <input class="form-control font-monospace" name="po_number" placeholder="e.g. PO-2026-089">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Office / Branch</label>
                        <select class="form-select" name="branch_id" onchange="syncPoBranchCurrency(this, 'createPoCurrencySelect')">
                            <option value="" data-curr="<?= e($baseCurr) ?>">Global / All Offices</option>
                            <?php foreach ($branches as $br): ?>
                                <?php $bIso = strtoupper(trim((string)($br['currency_code'] ?? $baseCurr))) ?: $baseCurr; ?>
                                <option value="<?= (int)$br['id'] ?>" data-curr="<?= e($bIso) ?>">
                                    <?= e($br['code']) ?> — <?= e($br['name']) ?> (<?= e($bIso) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Vendor</label>
                        <select class="form-select" name="vendor_id">
                            <option value="">Select Vendor...</option>
                            <?php foreach ($vendors as $v): ?>
                                <option value="<?= (int)$v['id'] ?>"><?= e($v['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Purchase Date</label>
                        <input class="form-control" type="date" name="purchase_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label">Total Amount</label>
                            <input class="form-control" type="number" step="0.01" min="0" name="total_amount" placeholder="0.00">
                        </div>
                        <div class="col-5">
                            <label class="form-label">Currency</label>
                            <select class="form-select" name="currency" id="createPoCurrencySelect">
                                <?php foreach ($currencies as $iso): ?>
                                    <option value="<?= e($iso) ?>" <?= $iso === $baseCurr ? 'selected' : '' ?>>
                                        <?= e($iso) ?><?= $iso === $baseCurr ? ' (Base)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Upload Invoice (PDF / Photo)</label>
                        <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="2"></textarea>
                    </div>
                    <button class="btn btn-primary w-100">Save Purchase Record</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold">Procurement History</span>
                    <span class="badge bg-secondary" id="poVisibleCountBadge"><?= count($purchases) ?> Records</span>
                </div>
                <div class="d-flex gap-2">
                    <select class="form-select form-select-sm" id="poBranchFilter" onchange="filterPurchaseRows()" style="min-width: 170px;">
                        <option value="">All Offices / Branches</option>
                        <option value="0">Global / Unassigned</option>
                        <?php foreach ($branches as $br): ?>
                            <option value="<?= (int)$br['id'] ?>"><?= e($br['code']) ?> — <?= e($br['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" class="form-control form-control-sm" id="poSearchInput" placeholder="Search PO # or vendor..." oninput="filterPurchaseRows()" style="max-width: 200px;">
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>PO Number</th>
                            <th>Branch</th>
                            <th>Vendor</th>
                            <th>Purchase Date</th>
                            <th>Total Amount</th>
                            <th>Linked Assets</th>
                            <th>Invoice</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($purchases)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-secondary py-4">No purchase orders recorded yet.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($purchases as $p): ?>
                            <?php
                            $pBranch = (int)($p['branch_id'] ?? 0);
                            $pSearch = strtolower(trim(($p['po_number'] ?? '') . ' ' . ($p['vendor_name'] ?? '') . ' ' . ($p['branch_code'] ?? '')));
                            ?>
                            <tr class="po-history-row" data-branch="<?= $pBranch ?>" data-search="<?= e($pSearch) ?>">
                                <td class="fw-bold font-monospace"><?= e($p['po_number'] ?? 'N/A') ?></td>
                                <td><span class="badge text-bg-dark font-monospace"><?= e($p['branch_code'] ?: 'GLOBAL') ?></span></td>
                                <td><?= e($p['vendor_name'] ?? 'Direct / Unspecified') ?></td>
                                <td class="text-nowrap"><?= e($p['purchase_date']) ?></td>
                                <td class="text-nowrap"><?= $p['total_amount'] ? e($p['currency'] . ' ' . number_format((float)$p['total_amount'], 2)) : '—' ?></td>
                                <td><span class="badge bg-light text-dark border"><?= (int)$p['asset_count'] ?> Devices</span></td>
                                <td>
                                    <?php if ($p['invoice_att_id']): ?>
                                        <a href="<?= url('attachment', ['id' => (int)$p['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                    <?php else: ?>
                                        <span class="text-secondary small">None</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <button type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editPurchaseModal<?= (int)$p['id'] ?>">
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php foreach ($purchases as $p): ?>
    <?php
    $rowCurr = strtoupper(trim((string)($p['currency'] ?? $baseCurr))) ?: $baseCurr;
    $rowCurrencies = $currencies;
    if (!in_array($rowCurr, $rowCurrencies, true)) {
        $rowCurrencies[] = $rowCurr;
    }
    ?>
    <div class="modal fade" id="editPurchaseModal<?= (int)$p['id'] ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="post" action="<?= url('purchase-update') ?>" enctype="multipart/form-data" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Edit Purchase Order: <?= e($p['po_number'] ?? ('PO #' . $p['id'])) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">PO / Invoice Number</label>
                        <input class="form-control font-monospace" name="po_number" value="<?= e((string)($p['po_number'] ?? '')) ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Office / Branch</label>
                        <select class="form-select" name="branch_id">
                            <option value="">Global / All Offices</option>
                            <?php foreach ($branches as $br): ?>
                                <option value="<?= (int)$br['id'] ?>" <?= (int)$br['id'] === (int)($p['branch_id'] ?? 0) ? 'selected' : '' ?>>
                                    <?= e($br['code']) ?> — <?= e($br['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Vendor</label>
                        <select class="form-select" name="vendor_id">
                            <option value="">Select Vendor...</option>
                            <?php foreach ($vendors as $v): ?>
                                <option value="<?= (int)$v['id'] ?>" <?= (int)$v['id'] === (int)($p['vendor_id'] ?? 0) ? 'selected' : '' ?>>
                                    <?= e($v['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Purchase Date</label>
                        <input class="form-control" type="date" name="purchase_date" value="<?= e((string)($p['purchase_date'] ?? date('Y-m-d'))) ?>" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label">Total Amount</label>
                            <input class="form-control" type="number" step="0.01" min="0" name="total_amount"
                                value="<?= $p['total_amount'] !== null ? e((string)$p['total_amount']) : '' ?>" placeholder="0.00">
                        </div>
                        <div class="col-5">
                            <label class="form-label">Currency</label>
                            <select class="form-select" name="currency">
                                <?php foreach ($rowCurrencies as $iso): ?>
                                    <option value="<?= e($iso) ?>" <?= $iso === $rowCurr ? 'selected' : '' ?>>
                                        <?= e($iso) ?><?= $iso === $baseCurr ? ' (Base)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= $p['invoice_att_id'] ? 'Replace Invoice (PDF / Photo)' : 'Attach Invoice (PDF / Photo)' ?></label>
                        <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                        <?php if ($p['invoice_att_id']): ?>
                            <div class="form-text">
                                Current file: <a href="<?= url('attachment', ['id' => (int)$p['invoice_att_id']]) ?>" target="_blank">View existing invoice</a>. Leave empty to keep it.
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="2"><?= e((string)($p['notes'] ?? '')) ?></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
<?php endforeach; ?>

<script>
    function syncPoBranchCurrency(sel, targetId) {
        const opt = sel.options[sel.selectedIndex];
        const curr = (opt && opt.dataset && opt.dataset.curr) ? opt.dataset.curr : '';
        const target = document.getElementById(targetId);
        if (curr && target && Array.from(target.options).some(o => o.value === curr)) {
            target.value = curr;
        }
    }

    function filterPurchaseRows() {
        const branch = (document.getElementById('poBranchFilter')?.value || '').trim();
        const q = (document.getElementById('poSearchInput')?.value || '').trim().toLowerCase();
        let shown = 0;

        document.querySelectorAll('.po-history-row').forEach(row => {
            const rBr = row.dataset.branch || '';
            const hay = row.dataset.search || '';
            const ok = (branch === '' || rBr === branch) && (q === '' || hay.includes(q));
            row.classList.toggle('d-none', !ok);
            if (ok) shown++;
        });

        const badge = document.getElementById('poVisibleCountBadge');
        if (badge) badge.textContent = shown + ' Record' + (shown === 1 ? '' : 's');
    }
</script>