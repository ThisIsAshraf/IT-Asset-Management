<?php

/** @var array<string, mixed> $prop */
/** @var string $appName */
$pLocalCurr  = strtoupper((string)($prop['local_currency'] ?? 'BDT'));
$pTargetCurr = strtoupper((string)($prop['target_currency'] ?? 'USD'));
$pSameCurr   = ($pLocalCurr === $pTargetCurr);
$grouped     = $prop['grouped_items'] ?? [];
$extraCols   = $prop['custom_spec_columns'] ?? [];
$isLocked    = (int)($prop['approval_locked'] ?? 0) === 1;
$historyLogs = $prop['approval_history'] ?? [];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Approve Vendor Quotes — <?= e($prop['proposal_number']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>

<body class="bg-light">
    <div class="container-fluid py-4 py-md-5 px-3 px-lg-5" style="max-width: 1440px;">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-dark text-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <div class="small text-uppercase opacity-75"><?= e($appName) ?> &middot; Procurement Quote Review</div>
                    <h5 class="mb-0 fw-bold"><?= e($prop['title']) ?></h5>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($isLocked): ?>
                        <span class="badge bg-success fs-6"><i class="bi bi-lock-fill me-1"></i>Approved</span>
                    <?php endif; ?>
                    <span class="badge bg-primary font-monospace fs-6"><?= e($prop['proposal_number']) ?></span>
                </div>
            </div>

            <div class="card-body p-3 p-md-4">
                <?php if ($msg = flash('success')): ?>
                    <div class="alert alert-success"><?= e($msg) ?></div>
                <?php endif; ?>
                <?php if ($msg = flash('warning')): ?>
                    <div class="alert alert-warning"><?= e($msg) ?></div>
                <?php endif; ?>
                <?php if ($msg = flash('danger')): ?>
                    <div class="alert alert-danger"><?= e($msg) ?></div>
                <?php endif; ?>

                <?php if ($isLocked): ?>
                    <div class="alert alert-success border-success d-flex align-items-start gap-3 mb-4">
                        <i class="bi bi-patch-check-fill fs-3 text-success"></i>
                        <div>
                            <div class="fw-bold fs-6">Approval Recorded &amp; Link Locked</div>
                            <div class="small mt-1">
                                Approved by <strong><?= e($prop['approved_by_name'] ?? 'Management') ?></strong>
                                <?php if (!empty($prop['approved_at'])): ?>
                                    on <strong><?= e(date('M d, Y H:i', strtotime((string)$prop['approved_at']))) ?> UTC</strong>
                                <?php endif; ?>
                                <?php if (!empty($prop['approval_remarks'])): ?>
                                    &middot; Remarks: <em>"<?= e($prop['approval_remarks']) ?>"</em>
                                <?php endif; ?>
                            </div>
                            <div class="small text-secondary mt-2">
                                <i class="bi bi-info-circle me-1"></i>
                                For audit security, this link is now locked against further edits. If you need to change your selected model or vendor, please ask <strong><?= e($prop['requested_by']) ?></strong> (IT Procurement) to re-open and resend a new approval URL.
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="row g-2 small text-secondary mb-3 pb-3 border-bottom">
                    <div class="col-6 col-md-4"><strong>Requested By:</strong> <?= e($prop['requested_by']) ?></div>
                    <div class="col-6 col-md-4"><strong>Branch:</strong> <?= e($prop['branch_code'] ?: 'HQ') ?> (<?= e($pLocalCurr) ?>)</div>
                    <div class="col-12 col-md-4"><strong>Department:</strong> <?= e($prop['department_name'] ?: 'IT Operations') ?></div>
                </div>

                <?php if (!$isLocked): ?>
                    <form method="post" action="<?= url('approve-quotes-submit') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="token" value="<?= e($prop['approval_token']) ?>">
                    <?php endif; ?>

                    <?php foreach ($grouped as $groupName => $rows): ?>
                        <?php $isLaptopGroup = (stripos((string)$groupName, 'laptop') !== false); ?>
                        <div class="mb-4">
                            <div class="px-3 py-2 rounded-top fw-bold text-dark d-flex justify-content-between align-items-center"
                                style="background: <?= e((string)setting('quote_prop_group_bg', '#f8d7da')) ?>; border: 1px solid #cbd5e1; border-bottom: none;">
                                <span><i class="bi bi-box-seam me-1"></i> <?= e($groupName) ?></span>
                                <span class="small fw-normal text-secondary"><?= count($rows) ?> Vendor Option(s)</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover table-sm align-middle mb-0 bg-white">
                                    <thead class="table-light small">
                                        <tr>
                                            <th class="text-center" style="width: 72px;"><?= $isLocked ? 'Decision' : 'Select' ?></th>
                                            <th style="min-width: 155px;">Vendor</th>
                                            <th style="min-width: 220px;">Model / Product Link</th>
                                            <?php if ($isLaptopGroup): ?>
                                                <th style="min-width: 115px;">CPU</th>
                                                <th style="min-width: 105px;">RAM</th>
                                                <th style="min-width: 100px;">Storage</th>
                                                <th style="min-width: 90px;">Display</th>
                                                <th class="text-center" style="width: 72px;">LAN Port</th>
                                            <?php else: ?>
                                                <th style="min-width: 190px;">Specifications</th>
                                            <?php endif; ?>
                                            <?php foreach ($extraCols as $cName): ?>
                                                <th style="min-width: 95px;"><?= e($cName) ?></th>
                                            <?php endforeach; ?>
                                            <th class="text-center" style="width: 54px;">Qty</th>
                                            <th class="text-end" style="min-width: 105px;">Unit (<?= e($pLocalCurr) ?>)</th>
                                            <?php if (!$pSameCurr): ?>
                                                <th class="text-end" style="min-width: 98px;">Unit (<?= e($pTargetCurr) ?>)</th>
                                            <?php endif; ?>
                                            <th class="text-end" style="min-width: 112px;">Total (<?= e($pLocalCurr) ?>)</th>
                                            <?php if (!$pSameCurr): ?>
                                                <th class="text-end" style="min-width: 105px;">Total (<?= e($pTargetCurr) ?>)</th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rows as $r): ?>
                                            <?php
                                            $chk = (int)$r['is_approved'] === 1;
                                            $sd  = $r['spec_details'] ?? [];
                                            ?>
                                            <tr class="<?= $chk ? 'table-success' : '' ?>">
                                                <td class="text-center">
                                                    <?php if ($isLocked): ?>
                                                        <?php if ($chk): ?>
                                                            <span class="badge text-bg-success"><i class="bi bi-check-lg"></i> Approved</span>
                                                        <?php else: ?>
                                                            <span class="text-secondary small">—</span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <input type="checkbox" class="form-check-input" style="transform: scale(1.2);"
                                                            name="approved_item_ids[]" value="<?= (int)$r['id'] ?>" <?= $chk ? 'checked' : '' ?>>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="fw-bold small"><?= e($r['vendor_name']) ?></div>
                                                    <?php if (!empty($r['is_lowest'])): ?>
                                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle" style="font-size: 0.65rem;">Lowest Price</span>
                                                    <?php endif; ?>
                                                    <?php if ((int)$r['is_recommended'] === 1): ?>
                                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.65rem;">IT Recommended</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($r['product_url'])): ?>
                                                        <a href="<?= e($r['product_url']) ?>" target="_blank" rel="noopener" class="fw-semibold small text-decoration-none">
                                                            <?= e($r['model_name']) ?> <i class="bi bi-box-arrow-up-right small"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="fw-semibold small"><?= e($r['model_name']) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($isLaptopGroup): ?>
                                                    <td class="small"><?= e(($sd['cpu'] ?? '') !== '' ? $sd['cpu'] : '—') ?></td>
                                                    <td class="small"><?= e(($sd['ram'] ?? '') !== '' ? $sd['ram'] : '—') ?></td>
                                                    <td class="small"><?= e(($sd['storage'] ?? '') !== '' ? $sd['storage'] : '—') ?></td>
                                                    <td class="small"><?= e(($sd['display'] ?? '') !== '' ? $sd['display'] : '—') ?></td>
                                                    <td class="text-center small">
                                                        <?php $lan = trim((string)($sd['lan'] ?? '')); ?>
                                                        <?php if ($lan !== ''): ?>
                                                            <span class="badge <?= strcasecmp($lan, 'Yes') === 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($lan) ?></span>
                                                        <?php else: ?>
                                                            —
                                                        <?php endif; ?>
                                                    </td>
                                                <?php else: ?>
                                                    <td class="small text-secondary"><?= e(($sd['general'] ?? '') !== '' ? $sd['general'] : ($r['specs_summary'] ?? '—')) ?></td>
                                                <?php endif; ?>
                                                <?php foreach ($extraCols as $cName): ?>
                                                    <td class="small"><?= e($sd['extra'][$cName] ?? '—') ?></td>
                                                <?php endforeach; ?>
                                                <td class="text-center font-monospace small"><?= rtrim(rtrim(number_format((float)$r['quantity'], 2), '0'), '.') ?></td>
                                                <td class="text-end font-monospace small"><?= number_format((float)$r['unit_price_local'], 2) ?></td>
                                                <?php if (!$pSameCurr): ?>
                                                    <td class="text-end font-monospace small text-secondary"><?= number_format((float)$r['unit_price_hq'], 2) ?></td>
                                                <?php endif; ?>
                                                <td class="text-end font-monospace small fw-bold"><?= number_format((float)$r['total_local'], 2) ?></td>
                                                <?php if (!$pSameCurr): ?>
                                                    <td class="text-end font-monospace small text-primary fw-semibold"><?= number_format((float)$r['total_hq'], 2) ?></td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if ($isLocked): ?>
                        <div class="p-3 rounded bg-light border d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-dark">Approved Total:</span>
                            <span class="font-monospace fw-bold fs-6 text-success">
                                <?= e($pLocalCurr) ?> <?= number_format((float)$prop['approved_total_local'], 2) ?>
                                <?php if (!$pSameCurr): ?>
                                    (<?= e($pTargetCurr) ?> <?= number_format((float)$prop['approved_total_hq'], 2) ?>)
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php else: ?>
                        <div class="p-3 rounded bg-light border">
                            <div class="row g-3 align-items-end">
                                <div class="col-12 col-md-4">
                                    <label class="form-label fw-bold small">Your Full Name (Approver) *</label>
                                    <input class="form-control" name="approved_by_name" value="<?= e($prop['approved_by_name'] ?? '') ?>" placeholder="Enter your full name" required>
                                </div>
                                <div class="col-12 col-md-5">
                                    <label class="form-label fw-bold small">Approval Notes / Instructions</label>
                                    <input class="form-control" name="approval_remarks" value="<?= e($prop['approval_remarks'] ?? '') ?>" placeholder="Optional notes for IT / Accounts">
                                </div>
                                <div class="col-12 col-md-3">
                                    <button type="submit" class="btn btn-success w-100 fw-bold py-2">
                                        <i class="bi bi-check2-circle me-1"></i> Approve Selected Items
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>

                <?php if (!empty($historyLogs)): ?>
                    <div class="mt-4 pt-3 border-top">
                        <div class="small fw-bold text-uppercase text-secondary mb-2">
                            <i class="bi bi-clock-history me-1"></i> Approval Audit History
                        </div>
                        <ul class="list-group list-group-flush small">
                            <?php foreach (array_reverse($historyLogs) as $log): ?>
                                <li class="list-group-item px-0 py-1.5 d-flex justify-content-between flex-wrap gap-2">
                                    <span>
                                        <strong><?= e($log['action'] ?? '') ?></strong> by <strong><?= e($log['actor'] ?? '') ?></strong>
                                        <?php if (!empty($log['remarks'])): ?> — <em><?= e($log['remarks']) ?></em><?php endif; ?>
                                    </span>
                                    <span class="text-secondary font-monospace"><?= e($log['timestamp'] ?? '') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>

</html>