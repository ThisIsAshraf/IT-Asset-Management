<?php

/**
 * @var array $a
 * @var array $deprec
 * @var array|null $disposal
 * @var array $specs
 * @var array $warranties
 * @var array $attachments
 * @var array $transfers
 * @var array $branches
 * @var array $employees
 * @var array $purchases
 * @var array $assetAuditLogs
 */
$currStatus = strtolower(trim((string)($a['status'] ?? 'available')));
$stages = [
    'registered'  => ['label' => 'Registered',  'icon' => 'bi-plus-circle',  'done' => true, 'active' => false],
    'available'   => ['label' => 'In Stock',    'icon' => 'bi-box-seam',     'done' => in_array($currStatus, ['available', 'assigned', 'maintenance', 'retired', 'missing'], true), 'active' => $currStatus === 'available'],
    'assigned'    => ['label' => 'Assigned',    'icon' => 'bi-person-check', 'done' => in_array($currStatus, ['assigned', 'retired'], true), 'active' => $currStatus === 'assigned'],
    'maintenance' => ['label' => 'Maintenance', 'icon' => 'bi-tools',        'done' => $currStatus === 'maintenance', 'active' => $currStatus === 'maintenance'],
    'retired'     => ['label' => $currStatus === 'missing' ? 'Missing' : 'Decommissioned', 'icon' => 'bi-archive', 'done' => in_array($currStatus, ['retired', 'missing'], true), 'active' => in_array($currStatus, ['retired', 'missing'], true)],
];
?>
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3 mb-3">
    <div>
        <h3 class="fw-bold mb-1 fs-4 fs-md-3 text-break"><?= e($a['name']) ?></h3>
        <div class="text-secondary small">
            <span class="font-monospace fw-semibold text-dark"><?= e($a['asset_tag']) ?></span> · <?= e($a['category']) ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 w-100 w-lg-auto">
        <button class="btn btn-sm btn-md-normal btn-outline-secondary flex-fill flex-sm-grow-0" data-bs-toggle="modal" data-bs-target="#editAssetModal">
            <i class="bi bi-pencil-square me-1"></i> Edit Asset
        </button>
        <button class="btn btn-sm btn-md-normal btn-primary flex-fill flex-sm-grow-0" data-bs-toggle="modal" data-bs-target="#transferModal">
            <i class="bi bi-arrow-left-right me-1"></i> Transfer Asset
        </button>
        <button class="btn btn-sm btn-md-normal btn-outline-success flex-fill flex-sm-grow-0" data-bs-toggle="modal" data-bs-target="#warrantyModal">
            + Add Warranty
        </button>
        <a class="btn btn-sm btn-md-normal btn-outline-primary flex-fill flex-sm-grow-0" href="<?= url('label', ['id' => $a['id']]) ?>">
            <i class="bi bi-qr-code me-1"></i> Print Asset Label
        </a>
        <?php if ($a['status'] !== 'retired' && $a['status'] !== 'missing'): ?>
            <button class="btn btn-sm btn-md-normal btn-outline-danger flex-fill flex-sm-grow-0" data-bs-toggle="modal" data-bs-target="#disposeModal">
                Decommission / Dispose
            </button>
        <?php endif; ?>
    </div>

    <?php if (!empty($_GET['edit'])): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const modalEl = document.getElementById('editAssetModal');
                if (modalEl && typeof bootstrap !== 'undefined') {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            });
        </script>
    <?php endif; ?>
</div>

<!-- Primary Asset Summary Card -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-3">
            <div class="col-12 col-sm-6 col-md-4">
                <div class="text-secondary small">Asset Tag (Permanent)</div>
                <strong class="font-monospace fs-5 text-break"><?= e($a['asset_tag']) ?></strong>
                <?php if (!empty($a['previous_asset_tag'])): ?>
                    <div class="small text-secondary mt-1">
                        Previous Tag: <span class="badge text-bg-light border font-monospace"><?= e($a['previous_asset_tag']) ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-6 col-md-4">
                <div class="text-secondary small">Lifecycle Status</div>
                <div><?= status_badge($a['status']) ?></div>
            </div>
            <div class="col-6 col-md-4">
                <div class="text-secondary small">Condition</div>
                <div class="text-capitalize fw-medium">
                    <?= ($a['condition_status'] ?? '') === 'fair' ? 'Refurbished / Fair' : e($a['condition_status']) ?>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-md-4">
                <div class="text-secondary small">Current Custody</div>
                <div>
                    <?php if (!empty($a['employee'])): ?>
                        <a href="<?= url('employee', ['id' => $a['employee_id']]) ?>" class="fw-bold"><?= e($a['employee']) ?></a>
                    <?php else: ?>
                        <span class="text-secondary">Unallocated (In Stock)</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-6 col-md-4">
                <div class="text-secondary small">Manufacturer / Model</div>
                <div class="text-break"><?= e($a['manufacturer'] ?? '—') ?> <?= e($a['model'] ?? '') ?></div>
            </div>
            <div class="col-6 col-md-4">
                <div class="text-secondary small">Serial Number</div>
                <div class="font-monospace text-break"><?= e($a['serial_number'] ?? 'N/A') ?></div>
            </div>
            <div class="col-12 col-sm-6 col-md-4">
                <div class="text-secondary small">Current Office / Branch</div>
                <span class="badge text-bg-dark font-monospace"><?= e($a['branch_code']) ?></span> <?= e($a['branch']) ?>
            </div>
            <div class="col-6 col-md-4">
                <div class="text-secondary small">Unit Cost</div>
                <div><?= \App\Controllers\AssetController::formatCurrencyDisplay($a['unit_cost'] !== null ? (float)$a['unit_cost'] : null, $a['currency'] ?? 'USD') ?></div>
            </div>
            <div class="col-6 col-md-4">
                <div class="text-secondary small">Procurement / PO</div>
                <div class="text-break d-flex flex-wrap align-items-center gap-1">
                    <?php if (!empty($a['po_number'])): ?>
                        <span class="font-monospace fw-semibold"><?= e($a['po_number']) ?></span>
                        <span class="text-secondary small">(<?= e($a['vendor_name'] ?? 'Vendor') ?>)</span>
                        <?php if (!empty($a['po_attachment_id'])): ?>
                            <a href="<?= url('attachment', ['id' => $a['po_attachment_id']]) ?>" target="_blank" class="badge text-bg-primary text-decoration-none ms-1">
                                <i class="bi bi-file-earmark-text me-1"></i>Invoice
                            </a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-decoration-none" data-bs-toggle="modal" data-bs-target="#linkPoModal">Change</button>
                    <?php else: ?>
                        <span class="text-secondary">Direct Purchase</span>
                        <button type="button" class="btn btn-link btn-sm p-0 ms-1 text-decoration-none" data-bs-toggle="modal" data-bs-target="#linkPoModal">Link PO</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($a['notes'])): ?>
                <div class="col-12">
                    <div class="text-secondary small">Notes</div>
                    <div class="text-break"><?= nl2br(e($a['notes'])) ?></div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Asset Lifecycle Status & Stage Tracker -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-arrow-repeat text-primary me-1"></i> Asset Lifecycle Status</span>
        <div class="d-flex align-items-center gap-2 small fw-normal text-secondary">
            <span>Registered: <strong class="text-dark"><?= e(format_dt($a['created_at'])) ?></strong></span>
            <span>&middot;</span>
            <span>Age: <strong class="text-dark"><?= (int)$deprec['age_months'] ?> mo</strong></span>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-2 text-center">
            <?php foreach ($stages as $stKey => $st): ?>
                <?php
                $badgeStyle = 'border bg-light text-secondary';
                if ($st['active']) {
                    $badgeStyle = in_array($currStatus, ['retired', 'missing'], true)
                        ? 'border-danger bg-danger-subtle text-danger-emphasis fw-bold'
                        : ($currStatus === 'maintenance'
                            ? 'border-warning bg-warning-subtle text-warning-emphasis fw-bold'
                            : 'border-primary bg-primary-subtle text-primary-emphasis fw-bold');
                } elseif ($st['done']) {
                    $badgeStyle = 'border-success-subtle bg-success-subtle text-success-emphasis';
                }
                ?>
                <div class="col-6 col-md">
                    <div class="p-2 rounded-3 <?= $badgeStyle ?>">
                        <i class="bi <?= e($st['icon']) ?> d-block fs-5 mb-1"></i>
                        <div class="small"><?= e($st['label']) ?></div>
                        <div style="font-size: 0.68rem;">
                            <?php if ($st['active']): ?>
                                Current Stage
                            <?php elseif ($st['done']): ?>
                                Completed
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Straight-Line Depreciation & Valuation Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-graph-down-arrow text-primary me-1"></i> Straight-Line Depreciation &amp; Valuation</span>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge text-bg-light border text-dark"><?= e($deprec['policy_basis'] ?? 'Category Standard') ?></span>
            <span class="badge bg-secondary"><?= (int)$deprec['useful_months'] ?> Months Lifespan</span>
        </div>
    </div>
    <div class="card-body">
        <?php if ($deprec['initial_cost'] > 0.0): ?>
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Initial Asset Cost</div>
                    <div class="fs-6 fs-md-5 fw-bold"><?= \App\Controllers\AssetController::formatCurrencyDisplay((float)$deprec['initial_cost'], $a['currency'] ?? 'USD', false) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Current Book Value</div>
                    <div class="fs-6 fs-md-5 fw-bold text-success"><?= \App\Controllers\AssetController::formatCurrencyDisplay((float)$deprec['current_value'], $a['currency'] ?? 'USD', false) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Accumulated Depreciation</div>
                    <div class="fs-6 fs-md-5 fw-bold text-danger"><?= \App\Controllers\AssetController::formatCurrencyDisplay((float)$deprec['accumulated'], $a['currency'] ?? 'USD', false) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Monthly Rate</div>
                    <div class="fs-6 fs-md-5 fw-bold"><?= \App\Controllers\AssetController::formatCurrencyDisplay((float)$deprec['monthly_rate'], $a['currency'] ?? 'USD', false) ?></div>
                </div>
            </div>
            <div class="text-secondary small mb-1">
                Depreciation Progress: <strong><?= $deprec['depreciated_pct'] ?>%</strong>
                (Age: <?= $deprec['age_months'] ?> of <?= $deprec['useful_months'] ?> months · Salvage Floor: <?= (int)($deprec['salvage_pct'] ?? 10) ?>%)
            </div>
            <div class="progress" style="height: 10px;">
                <div class="progress-bar bg-warning" role="progressbar" style="width: <?= $deprec['depreciated_pct'] ?>%;"></div>
            </div>
        <?php else: ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="fw-semibold text-dark">Purchase Cost Not Recorded</div>
                    <div class="small text-secondary">
                        This asset has no unit cost entered yet (Age: <strong><?= (int)$deprec['age_months'] ?></strong> of <strong><?= (int)$deprec['useful_months'] ?></strong> months). Add a unit cost to compute live book value and monthly depreciation.
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editAssetModal">
                    <i class="bi bi-currency-dollar me-1"></i> Set Unit Cost
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($disposal): ?>
    <div class="card shadow-sm mb-4 border-danger">
        <div class="card-header bg-danger-subtle fw-bold text-danger">
            Decommissioned / Disposed Asset Record
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Disposal Date</div>
                    <div class="fw-semibold"><?= e($disposal['disposal_date']) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Method</div>
                    <span class="badge text-bg-danger text-uppercase"><?= e(str_replace('_', ' ', $disposal['disposal_method'])) ?></span>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Salvage / Recovered Value</div>
                    <div class="fw-bold"><?= e($disposal['currency']) ?> <?= number_format((float)$disposal['salvage_value'], 2) ?></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="text-secondary small">Authorized By</div>
                    <div><?= e($disposal['user_name']) ?></div>
                </div>
                <div class="col-12">
                    <div class="text-secondary small">Reason / Authorization Notes</div>
                    <div class="p-2 border rounded bg-light text-break"><?= nl2br(e($disposal['reason'])) ?></div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($specs)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white fw-bold">Hardware Specifications (<?= e($a['category']) ?>)</div>
        <div class="card-body">
            <div class="row g-3">
                <?php foreach ($specs as $sp): ?>
                    <div class="col-6 col-md-3">
                        <div class="text-secondary small"><?= e($sp['field_label']) ?></div>
                        <div class="fw-semibold text-break"><?= e($sp['field_value'] ?? '—') ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Warranty Coverage</span>
        <button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#warrantyModal">+ Add Warranty</button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Provider</th>
                    <th>Policy #</th>
                    <th>Start Date</th>
                    <th>Expiry Date</th>
                    <th>Coverage Notes</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($warranties)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-3">No warranty policies registered for this device.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($warranties as $w): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($w['provider'] ?? 'OEM') ?></td>
                        <td class="font-monospace small"><?= e($w['policy_number'] ?? '—') ?></td>
                        <td class="text-nowrap"><?= e($w['start_date'] ?? '—') ?></td>
                        <td class="text-nowrap"><?= e($w['expiry_date']) ?></td>
                        <td class="small"><?= e($w['notes'] ?? '—') ?></td>
                        <td>
                            <?php
                            $exp = strtotime($w['expiry_date']);
                            $now = time();
                            if ($exp < $now) {
                                echo '<span class="badge text-bg-danger">Expired</span>';
                            } elseif ($exp - $now <= 30 * 86400) {
                                echo '<span class="badge text-bg-warning">Expiring Soon</span>';
                            } else {
                                echo '<span class="badge text-bg-success">Active</span>';
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Quick Link / Change Purchase Order Modal -->
<div class="modal fade" id="linkPoModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Link Purchase Order: <?= e($a['asset_tag']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('asset-update') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="asset_id" value="<?= (int)$a['id'] ?>">
                    <input type="hidden" name="po_only" value="1">
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Purchase Order / Invoice</label>
                        <select class="form-select" name="purchase_id">
                            <option value="">Direct Purchase / Unlink PO</option>
                            <?php foreach (($purchases ?? []) as $po): ?>
                                <option value="<?= (int)$po['id'] ?>" <?= (int)($a['purchase_id'] ?? 0) === (int)$po['id'] ? 'selected' : '' ?>>
                                    <?= e($po['po_number']) ?> — <?= e($po['vendor_name'] ?? 'Vendor') ?> (<?= e($po['purchase_date']) ?>)<?= !empty($po['has_invoice']) ? ' [Invoice Attached]' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Associates this asset with the selected procurement PO and its attached vendor invoice.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Linked PO</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="disposeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Decommission / Dispose Asset</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('asset-dispose') ?>" onsubmit="return confirm('Retiring this asset will permanently release active assignments and seal its tag. Continue?');">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label">Disposal Method</label>
                        <select class="form-select" name="disposal_method" required>
                            <option value="scrapped">Scrapped / Damaged Beyond Repair</option>
                            <option value="recycled">E-Waste Recycled</option>
                            <option value="sold">Sold / Salvaged</option>
                            <option value="donated">Donated</option>
                            <option value="lost_stolen">Lost or Stolen</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label">Salvage / Sale Recovery</label>
                            <input class="form-control" type="number" step="0.01" name="salvage_value" value="0.00">
                        </div>
                        <div class="col-4">
                            <label class="form-label">Currency</label>
                            <input class="form-control text-uppercase" name="currency" value="<?= e($a['currency'] ?: 'USD') ?>" maxlength="3">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason &amp; Authorization Notes</label>
                        <textarea class="form-control" name="reason" rows="3" placeholder="Provide formal business justification and approval details..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-danger">Confirm Decommissioning</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="warrantyModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Add Warranty: <?= e($a['asset_tag']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('warranty-create') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">
                    <input type="hidden" name="redirect_to_asset" value="1">
                    <div class="mb-3">
                        <label class="form-label">Provider / OEM</label>
                        <input class="form-control" name="provider" placeholder="e.g. Dell ProSupport, AppleCare">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Policy / Contract #</label>
                        <input class="form-control font-monospace" name="policy_number">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Start Date</label>
                        <input class="form-control" type="date" name="start_date">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Expiry Date</label>
                        <input class="form-control" type="date" name="expiry_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Coverage Terms &amp; Notes</label>
                        <textarea class="form-control" name="notes" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-success">Save Policy</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="transferModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Transfer Asset: <?= e($a['asset_tag']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('transfer-asset') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label">Destination Branch</label>
                        <select class="form-select" name="to_branch_id" required>
                            <?php foreach ($branches as $b): ?>
                                <option value="<?= $b['id'] ?>" <?= $b['id'] == $a['branch_id'] ? 'selected' : '' ?>>
                                    <?= e($b['name']) ?> (<?= e($b['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">The permanent Asset Tag will remain unchanged.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-flex justify-content-between align-items-center" for="transferEmployeeSelect">
                            <span>Assign to Employee (Optional)</span>
                            <span class="small text-secondary fw-normal" id="transferEmployeeCount"><?= count($employees) ?> available</span>
                        </label>
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text"
                                class="form-control"
                                id="transferEmployeeSearch"
                                placeholder="Search employee name, ID code, or room..."
                                autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary d-none" id="transferEmployeeClear" title="Clear search">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                        <select class="form-select" name="to_employee_id" id="transferEmployeeSelect">
                            <option value="">Leave Unassigned (In Stock)</option>
                            <?php foreach ($employees as $emp): ?>
                                <option value="<?= $emp['id'] ?>" <?= ($a['employee_id'] == $emp['id']) ? 'selected' : '' ?>>
                                    <?= e($emp['name']) ?> (<?= e($emp['employee_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Transfer Reason / Authorization</label>
                        <textarea class="form-control" name="reason" rows="2" placeholder="e.g. Relocated to Dhaka office; assigned to new recruitment lead." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Confirm Transfer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function() {
        const modalEl = document.getElementById('transferModal');
        const searchInput = document.getElementById('transferEmployeeSearch');
        const clearBtn = document.getElementById('transferEmployeeClear');
        const selectEl = document.getElementById('transferEmployeeSelect');
        const countEl = document.getElementById('transferEmployeeCount');

        if (!searchInput || !selectEl) return;

        const allOptions = Array.from(selectEl.options).map(opt => ({
            value: opt.value,
            text: opt.textContent,
            searchText: opt.textContent.toLowerCase(),
        }));
        const totalEmployees = Math.max(0, allOptions.length - 1);

        function applyEmployeeFilter() {
            const query = searchInput.value.trim().toLowerCase();
            const currentVal = selectEl.value;

            if (clearBtn) {
                clearBtn.classList.toggle('d-none', query === '');
            }

            selectEl.innerHTML = '';
            let matchCount = 0;

            allOptions.forEach(item => {
                const isPlaceholder = (item.value === '');
                const isMatch = query === '' || item.searchText.includes(query);

                if (isPlaceholder || isMatch) {
                    const opt = document.createElement('option');
                    opt.value = item.value;
                    opt.textContent = item.text;
                    if (item.value === currentVal) {
                        opt.selected = true;
                    }
                    selectEl.appendChild(opt);
                    if (!isPlaceholder) {
                        matchCount++;
                    }
                }
            });

            // If user typed a query and current selection is filtered out, highlight the first match
            if (query !== '' && selectEl.value !== currentVal && selectEl.options.length > 1) {
                selectEl.selectedIndex = 1;
            }

            if (countEl) {
                countEl.textContent = query === '' ?
                    totalEmployees + ' available' :
                    matchCount + ' of ' + totalEmployees + ' match' + (matchCount === 1 ? '' : 'es');
            }
        }

        searchInput.addEventListener('input', applyEmployeeFilter);
        searchInput.addEventListener('keydown', function(ev) {
            if (ev.key === 'Enter') {
                ev.preventDefault();
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                searchInput.value = '';
                applyEmployeeFilter();
                searchInput.focus();
            });
        }

        if (modalEl) {
            modalEl.addEventListener('hidden.bs.modal', function() {
                if (searchInput.value !== '') {
                    searchInput.value = '';
                    applyEmployeeFilter();
                }
            });
        }
    })();
</script>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Transfer &amp; Relocation History</span>
        <span class="badge bg-secondary"><?= count($transfers) ?> Moves</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Route (From → To)</th>
                    <th>Custody (From → To)</th>
                    <th>Reason / Notes</th>
                    <th>Authorized By</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transfers)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-secondary py-3">No transfer history recorded for this asset.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($transfers as $tr): ?>
                    <tr>
                        <td class="text-nowrap small"><?= e($tr['transfer_date']) ?></td>
                        <td class="text-nowrap">
                            <span class="badge text-bg-light border font-monospace"><?= e($tr['from_branch_code']) ?></span>
                            →
                            <span class="badge text-bg-dark font-monospace"><?= e($tr['to_branch_code']) ?></span>
                        </td>
                        <td>
                            <?= e($tr['from_emp_name'] ?? 'In Stock') ?>
                            →
                            <strong><?= e($tr['to_emp_name'] ?? 'In Stock') ?></strong>
                        </td>
                        <td><?= e($tr['reason'] ?? '—') ?></td>
                        <td class="text-nowrap"><?= e($tr['user_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Asset Audit Event History -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Audit Trail Log</span>
        <span class="badge bg-secondary"><?= count($assetAuditLogs ?? []) ?> Logged Events</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0" style="font-size: 0.85rem;">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Action</th>
                    <th>Actor</th>
                    <th>IP</th>
                    <th>Snapshot Payload</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assetAuditLogs)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-secondary py-3">No audit trail records for this asset.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach (($assetAuditLogs ?? []) as $log): ?>
                    <tr>
                        <td class="font-monospace text-secondary small text-nowrap"><?= e(format_dt($log['created_at'])) ?></td>
                        <td><span class="badge text-bg-light border text-capitalize"><?= e(str_replace('_', ' ', $log['action'])) ?></span></td>
                        <td class="text-nowrap"><?= e($log['user_name'] ?? 'System') ?></td>
                        <td class="font-monospace small"><?= e($log['ip_address'] ?? '—') ?></td>
                        <td class="text-break" style="min-width: 220px;"><code><?= e($log['details'] ?? '—') ?></code></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Attach Photo or Invoice</div>
            <div class="card-body">
                <form method="post" action="<?= url('attachment-upload') ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="entity_type" value="asset">
                    <input type="hidden" name="entity_id" value="<?= $a['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label">Attachment Type</label>
                        <select class="form-select" name="file_role" required>
                            <option value="photo">Device Photograph</option>
                            <option value="invoice">Purchase Invoice</option>
                            <option value="document">Warranty / Manual / Document</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Select File (JPG, PNG, WebP, PDF)</label>
                        <input class="form-control" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" capture="environment" required>
                        <div class="form-text">Max file size: <?= (int)($_ENV['UPLOAD_MAX_MB'] ?? 8) ?>MB</div>
                    </div>
                    <button class="btn btn-primary w-100">Upload Attachment</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <?php
            $hasPoInvoice = !empty($a['po_attachment_id']);
            $totalFilesCount = count($attachments) + ($hasPoInvoice ? 1 : 0);
            ?>
            <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Uploaded Files &amp; Photos</span>
                <span class="badge bg-secondary"><?= $totalFilesCount ?> Files</span>
            </div>
            <div class="card-body">
                <?php if ($totalFilesCount === 0): ?>
                    <div class="text-center text-secondary py-4">No attachments uploaded yet for this asset.</div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php if ($hasPoInvoice): ?>
                            <div class="col-12 col-sm-6 col-xl-4">
                                <div class="card h-100 border-primary-subtle bg-primary-subtle bg-opacity-10">
                                    <?php if (str_starts_with((string)($a['po_attachment_mime'] ?? ''), 'image/')): ?>
                                        <a href="<?= url('attachment', ['id' => $a['po_attachment_id']]) ?>" target="_blank">
                                            <img src="<?= url('attachment', ['id' => $a['po_attachment_id']]) ?>" class="card-img-top" style="height: 140px; object-fit: cover;" alt="<?= e($a['po_attachment_name'] ?? 'PO Invoice') ?>">
                                        </a>
                                    <?php else: ?>
                                        <div class="d-flex align-items-center justify-content-center bg-light text-primary" style="height: 140px;">
                                            <span class="fs-1 font-monospace">PDF</span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="card-body p-2 d-flex flex-column justify-content-between">
                                        <div>
                                            <span class="badge text-bg-primary mb-1">Linked PO Invoice (<?= e($a['po_number'] ?? 'PO') ?>)</span>
                                            <div class="small fw-bold text-truncate" title="<?= e($a['po_attachment_name'] ?? 'PO Invoice') ?>"><?= e($a['po_attachment_name'] ?? 'PO Invoice') ?></div>
                                            <div class="text-secondary" style="font-size: 0.75rem;"><?= round(((int)($a['po_attachment_size'] ?? 0)) / 1024, 1) ?> KB · <?= e($a['vendor_name'] ?? 'Procurement') ?></div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                            <a href="<?= url('attachment', ['id' => $a['po_attachment_id']]) ?>" target="_blank" class="btn btn-sm btn-primary">View Invoice</a>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#linkPoModal">Change PO</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php foreach ($attachments as $att): ?>
                            <div class="col-12 col-sm-6 col-xl-4">
                                <div class="card h-100 border">
                                    <?php if (str_starts_with($att['mime_type'], 'image/')): ?>
                                        <a href="<?= url('attachment', ['id' => $att['id']]) ?>" target="_blank">
                                            <img src="<?= url('attachment', ['id' => $att['id']]) ?>" class="card-img-top" style="height: 140px; object-fit: cover;" alt="<?= e($att['original_name']) ?>">
                                        </a>
                                    <?php else: ?>
                                        <div class="d-flex align-items-center justify-content-center bg-light text-secondary" style="height: 140px;">
                                            <span class="fs-1 font-monospace">PDF</span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="card-body p-2 d-flex flex-column justify-content-between">
                                        <div>
                                            <span class="badge text-bg-light border text-capitalize mb-1"><?= e($att['file_role']) ?></span>
                                            <div class="small fw-bold text-truncate" title="<?= e($att['original_name']) ?>"><?= e($att['original_name']) ?></div>
                                            <div class="text-secondary" style="font-size: 0.75rem;"><?= round($att['file_size'] / 1024, 1) ?> KB · <?= e($att['created_at']) ?></div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                            <a href="<?= url('attachment', ['id' => $att['id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                            <form method="post" action="<?= url('attachment-delete') ?>" onsubmit="return confirm('Delete this attachment permanently?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="attachment_id" value="<?= $att['id'] ?>">
                                                <input type="hidden" name="asset_id" value="<?= $a['id'] ?>">
                                                <button class="btn btn-sm btn-outline-danger">Delete</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Edit Asset Details Modal -->
<?php
$editCats      = \App\Database::pdo()->query('SELECT id, name, code FROM asset_categories WHERE is_active = 1 ORDER BY code ASC')->fetchAll();
$currencyRates = \App\Controllers\SettingsController::getCurrencyRates();
?>
<div class="modal fade" id="editAssetModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Edit Asset: <?= e($a['asset_tag']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="<?= url('asset-update') ?>">
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="asset_id" value="<?= (int)$a['id'] ?>">

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Previous / Legacy Asset Tag <span class="text-secondary fw-normal small">(Optional)</span></label>
                            <input class="form-control font-monospace" name="previous_asset_tag" value="<?= e($a['previous_asset_tag'] ?? '') ?>" placeholder="e.g. OLD-IT-0421">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Linked Purchase Order / Invoice <span class="text-secondary fw-normal small">(Optional)</span></label>
                            <select class="form-select" name="purchase_id">
                                <option value="">Direct Purchase / None</option>
                                <?php foreach (($purchases ?? []) as $po): ?>
                                    <option value="<?= (int)$po['id'] ?>" <?= (int)($a['purchase_id'] ?? 0) === (int)$po['id'] ? 'selected' : '' ?>>
                                        <?= e($po['po_number']) ?> — <?= e($po['vendor_name'] ?? 'Vendor') ?> (<?= e($po['purchase_date']) ?>)<?= !empty($po['has_invoice']) ? ' [Invoice Attached]' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Asset Name</label>
                            <input class="form-control" name="name" value="<?= e($a['name']) ?>" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Office / Branch</label>
                            <select class="form-select" name="branch_id" required>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= $b['id'] ?>" <?= $b['id'] == $a['branch_id'] ? 'selected' : '' ?>>
                                        <?= e($b['name']) ?> (<?= e($b['code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Category</label>
                            <select class="form-select" name="category_id" required>
                                <?php foreach ($editCats as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $c['id'] == $a['category_id'] ? 'selected' : '' ?>>
                                        <?= e($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-semibold">Manufacturer</label>
                            <input class="form-control" name="manufacturer" value="<?= e($a['manufacturer'] ?? '') ?>">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label fw-semibold">Model</label>
                            <input class="form-control" name="model" value="<?= e($a['model'] ?? '') ?>">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label fw-semibold">Serial Number</label>
                            <input class="form-control font-monospace" name="serial_number" value="<?= e($a['serial_number'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Unit Cost</label>
                            <input class="form-control" type="number" step="0.01" name="unit_cost" value="<?= e($a['unit_cost'] ?? '') ?>">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Currency</label>
                            <select class="form-select" name="currency">
                                <?php foreach (array_keys($currencyRates) as $currCode): ?>
                                    <option value="<?= e($currCode) ?>" <?= strtoupper($a['currency'] ?? 'USD') === $currCode ? 'selected' : '' ?>>
                                        <?= e($currCode) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Condition</label>
                            <select class="form-select" name="condition_status">
                                <option value="new" <?= ($a['condition_status'] ?? '') === 'new' ? 'selected' : '' ?>>New</option>
                                <option value="good" <?= ($a['condition_status'] ?? '') === 'good' ? 'selected' : '' ?>>Good</option>
                                <option value="fair" <?= ($a['condition_status'] ?? '') === 'fair' ? 'selected' : '' ?>>Refurbished / Fair</option>
                                <option value="damaged" <?= ($a['condition_status'] ?? '') === 'damaged' ? 'selected' : '' ?>>Damaged</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Lifespan (Mo)</label>
                            <input class="form-control" type="number" min="1" max="360" name="useful_life_months" value="<?= e($a['useful_life_months'] ?? '') ?>" placeholder="Auto">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-semibold">Notes</label>
                        <textarea class="form-control" name="notes" rows="2"><?= e($a['notes'] ?? '') ?></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>