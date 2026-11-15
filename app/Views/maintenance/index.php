<?php

/** @var array<int, array<string, mixed>> $assets */
/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, array<string, mixed>> $tickets */
/** @var string $tab */
$assets  = $assets ?? [];
$vendors = $vendors ?? [];
$tickets = $tickets ?? [];
$tab     = $tab ?? 'open';
?>
<div class="row g-4 mb-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Open Repair Ticket</div>
            <div class="card-body">
                <form method="post" action="<?= url('maintenance-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Asset to Repair</label>
                        <select class="form-select" name="asset_id" required>
                            <option value="">Select Asset...</option>
                            <?php foreach ($assets as $a): ?>
                                <option value="<?= $a['id'] ?>"><?= e($a['asset_tag']) ?> — <?= e($a['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Asset status will switch to "maintenance".</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Issue Summary</label>
                        <input class="form-control" name="issue" placeholder="e.g. Broken screen hinge, fan noise" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Assign Repair Vendor (Optional)</label>
                        <select class="form-select" name="vendor_id">
                            <option value="">Internal / In-House Repair</option>
                            <?php foreach ($vendors as $v): ?>
                                <option value="<?= $v['id'] ?>"><?= e($v['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-8">
                            <label class="form-label">Estimated Cost</label>
                            <input class="form-control" type="number" step="0.01" name="cost" placeholder="0.00">
                        </div>
                        <div class="col-4">
                            <label class="form-label">Currency</label>
                            <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Detailed Notes / Symptoms</label>
                        <textarea class="form-control" name="description" rows="2"></textarea>
                    </div>
                    <button class="btn btn-primary w-100">Dispatch to Maintenance</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <ul class="nav nav-pills card-header-pills">
                    <li class="nav-item">
                        <a class="nav-link <?= $tab === 'open' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'open']) ?>">Active Tickets</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $tab === 'completed' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'completed']) ?>">Resolved History</a>
                    </li>
                </ul>
                <span class="badge bg-secondary"><?= count($tickets) ?> Records</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Ticket #</th>
                            <th>Asset</th>
                            <th>Issue &amp; Vendor</th>
                            <th>Cost</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">No tickets in this view.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($tickets as $t): ?>
                            <tr>
                                <td class="font-monospace fw-bold">#<?= $t['id'] ?></td>
                                <td>
                                    <a href="<?= url('asset', ['id' => $t['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($t['asset_tag']) ?></a>
                                    <div class="small text-secondary"><?= e($t['asset_name']) ?> (<?= e($t['branch_code']) ?>)</div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($t['issue']) ?></div>
                                    <div class="small text-secondary">
                                        Vendor: <?= e($t['vendor_name'] ?? 'In-House') ?> · Opened <?= e($t['opened_at']) ?>
                                    </div>
                                </td>
                                <td><?= $t['cost'] ? e($t['currency'] . ' ' . number_format((float)$t['cost'], 2)) : '—' ?></td>
                                <td>
                                    <?php
                                    $badgeClass = match ($t['status']) {
                                        'open'        => 'text-bg-warning',
                                        'in_progress' => 'text-bg-info',
                                        'completed'   => 'text-bg-success',
                                        'cancelled'   => 'text-bg-secondary',
                                        default       => 'text-bg-light',
                                    };
                                    ?>
                                    <span class="badge <?= $badgeClass ?> text-capitalize"><?= e(str_replace('_', ' ', $t['status'])) ?></span>
                                </td>
                                <td>
                                    <?php if ($t['status'] !== 'completed' && $t['status'] !== 'cancelled'): ?>
                                        <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#resolveModal<?= $t['id'] ?>">Resolve</button>
                                    <?php else: ?>
                                        <?php if ($t['invoice_att_id']): ?>
                                            <a href="<?= url('attachment', ['id' => $t['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Invoice</a>
                                        <?php else: ?>
                                            <span class="text-secondary small">Closed <?= e($t['closed_at'] ?? '') ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <div class="modal fade" id="resolveModal<?= $t['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold">Close Ticket #<?= $t['id'] ?> (<?= e($t['asset_tag']) ?>)</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="post" action="<?= url('maintenance-resolve') ?>" enctype="multipart/form-data">
                                                    <div class="modal-body text-start">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                                                        <input type="hidden" name="asset_id" value="<?= $t['asset_id'] ?>">

                                                        <div class="mb-3">
                                                            <label class="form-label">Service Outcome</label>
                                                            <select class="form-select" name="resolution" required>
                                                                <option value="repaired">Repaired &amp; Functional (Return to Available Pool)</option>
                                                                <option value="irreparable">Irreparable (Mark as Retired / Scrapped)</option>
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Post-Repair Condition</label>
                                                            <select class="form-select" name="condition_status">
                                                                <option value="good" selected>Good</option>
                                                                <option value="fair">Fair</option>
                                                                <option value="damaged">Damaged / Flawed</option>
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Final Actual Cost (<?= e($t['currency'] ?? 'USD') ?>)</label>
                                                            <input class="form-control" type="number" step="0.01" name="final_cost" value="<?= e($t['cost'] ?? '0.00') ?>" required>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Attach Repair Invoice / Receipt (PDF or Image)</label>
                                                            <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Completion / Work Notes</label>
                                                            <textarea class="form-control" name="completion_notes" rows="2" placeholder="Summary of work performed..."></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                        <button class="btn btn-success">Complete &amp; Return Asset</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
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