<?php

/** @var array<int, array<string, mixed>> $purchases */
/** @var array<int, array<string, mixed>> $vendors */
$purchases = $purchases ?? [];
$vendors   = $vendors ?? [];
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
                        <label class="form-label">Vendor</label>
                        <select class="form-select" name="vendor_id">
                            <option value="">Select Vendor...</option>
                            <?php foreach ($vendors as $v): ?>
                                <option value="<?= $v['id'] ?>"><?= e($v['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Purchase Date</label>
                        <input class="form-control" type="date" name="purchase_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label">Total Amount</label>
                            <input class="form-control" type="number" step="0.01" name="total_amount" placeholder="0.00">
                        </div>
                        <div class="col-4">
                            <label class="form-label">Currency</label>
                            <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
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
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Procurement History</span>
                <span class="badge bg-secondary"><?= count($purchases) ?> Records</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>PO Number</th>
                            <th>Vendor</th>
                            <th>Purchase Date</th>
                            <th>Total Amount</th>
                            <th>Linked Assets</th>
                            <th>Invoice</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($purchases)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">No purchase orders recorded yet.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($purchases as $p): ?>
                            <tr>
                                <td class="fw-bold font-monospace"><?= e($p['po_number'] ?? 'N/A') ?></td>
                                <td><?= e($p['vendor_name'] ?? 'Direct / Unspecified') ?></td>
                                <td><?= e($p['purchase_date']) ?></td>
                                <td><?= $p['total_amount'] ? e($p['currency'] . ' ' . number_format((float)$p['total_amount'], 2)) : '—' ?></td>
                                <td><span class="badge bg-light text-dark border"><?= $p['asset_count'] ?> Devices</span></td>
                                <td>
                                    <?php if ($p['invoice_att_id']): ?>
                                        <a href="<?= url('attachment', ['id' => $p['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                    <?php else: ?>
                                        <span class="text-secondary small">None</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>