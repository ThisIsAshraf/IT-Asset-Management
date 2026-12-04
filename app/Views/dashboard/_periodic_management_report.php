<?php

/** @var array<string, mixed> $mgmtReport */
/** @var array<int, array<string, mixed>> $branches */

$win           = $mgmtReport['window'] ?? [];
$presets       = $mgmtReport['presets'] ?? [];
$kpis          = $mgmtReport['kpis'] ?? [];
$snap          = $mgmtReport['snapshot'] ?? [];
$catActivity   = $mgmtReport['catActivity'] ?? [];
$branchSummary = $mgmtReport['branchSummary'] ?? [];
$timeline      = $mgmtReport['timeline'] ?? [];
$totalTimeline = (int)($mgmtReport['totalTimeline'] ?? 0);
$totalPages    = (int)($mgmtReport['totalPages'] ?? 1);
$currentPage   = (int)($mgmtReport['currentPage'] ?? 1);
$perPage       = (int)($mgmtReport['perPage'] ?? 15);
$offset        = (int)($mgmtReport['offset'] ?? 0);
$mgmtCurr      = (string)($mgmtReport['baseCurrency'] ?? 'USD');
$mgmtBranchId  = (int)($mgmtReport['branchId'] ?? 0);

$baseMgmtParams = array_filter([
    'tab'       => 'management',
    'period'    => (string)($win['preset'] ?? 'monthly'),
    'date_from' => (string)($win['date_from'] ?? ''),
    'date_to'   => (string)($win['date_to'] ?? ''),
    'branch_id' => $mgmtBranchId > 0 ? (string)$mgmtBranchId : '',
], static fn(string $v): bool => $v !== '');

$exportMgmtQuery = http_build_query($baseMgmtParams);
?>

<!-- Period & Branch Controls Bar -->
<div class="card shadow-sm mb-3 border-primary-subtle">
    <div class="card-body py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3 border-bottom">
            <div>
                <h6 class="fw-bold mb-0 text-dark">
                    <i class="bi bi-calendar2-range text-primary me-1"></i> <?= e($win['label'] ?? 'Periodic Management Report') ?>
                </h6>
                <small class="text-secondary">
                    Reporting Window: <strong><?= e($win['date_from'] ?? '') ?></strong> to <strong><?= e($win['date_to'] ?? '') ?></strong> (<?= (int)($win['days'] ?? 0) ?> days)
                </small>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="btn-group btn-group-sm" role="group" aria-label="Period stepping">
                    <a class="btn btn-outline-secondary"
                        href="<?= e(url('reports', ['tab' => 'management', 'period' => $win['preset'], 'date_from' => $win['prev_from'], 'date_to' => $win['prev_to'], 'branch_id' => $mgmtBranchId ?: null])) ?>"
                        title="Previous Period">
                        <i class="bi bi-chevron-left"></i> Prev
                    </a>
                    <a class="btn btn-outline-secondary"
                        href="<?= e(url('reports', ['tab' => 'management', 'period' => $win['preset'], 'branch_id' => $mgmtBranchId ?: null])) ?>"
                        title="Jump to Current Period">
                        Current
                    </a>
                    <a class="btn btn-outline-secondary"
                        href="<?= e(url('reports', ['tab' => 'management', 'period' => $win['preset'], 'date_from' => $win['next_from'], 'date_to' => $win['next_to'], 'branch_id' => $mgmtBranchId ?: null])) ?>"
                        title="Next Period">
                        Next <i class="bi bi-chevron-right"></i>
                    </a>
                </div>

                <a class="btn btn-sm btn-outline-success fw-semibold" href="<?= url('export-management-csv') . '&' . $exportMgmtQuery ?>">
                    <i class="bi bi-file-earmark-excel-fill me-1"></i> Excel (.xlsx)
                </a>
                <a class="btn btn-sm btn-primary fw-semibold" href="<?= url('export-management-pdf') . '&' . $exportMgmtQuery ?>">
                    <i class="bi bi-file-earmark-pdf-fill me-1"></i> Executive PDF
                </a>
            </div>
        </div>

        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="reports">
            <input type="hidden" name="tab" value="management">

            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Reporting Frequency</label>
                <select class="form-select form-select-sm fw-semibold" name="period" onchange="toggleMgmtCustomDates(this.value)">
                    <?php foreach ($presets as $pKey => $pLabel): ?>
                        <option value="<?= e($pKey) ?>" <?= ($win['preset'] ?? '') === $pKey ? 'selected' : '' ?>><?= e($pLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold text-secondary mb-1">From Date</label>
                <input type="date" class="form-control form-control-sm" id="mgmtDateFrom" name="date_from" value="<?= e($win['date_from'] ?? '') ?>">
            </div>

            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold text-secondary mb-1">To Date</label>
                <input type="date" class="form-control form-control-sm" id="mgmtDateTo" name="date_to" value="<?= e($win['date_to'] ?? '') ?>">
            </div>

            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small fw-semibold text-secondary mb-1">Office / Branch Scope</label>
                <select class="form-select form-select-sm" name="branch_id">
                    <option value="">All Branches (Company-Wide)</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $mgmtBranchId === (int)$b['id'] ? 'selected' : '' ?>>
                            <?= e($b['code']) ?> — <?= e($b['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-md-4 col-lg-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-dark w-100">Generate</button>
                <a class="btn btn-sm btn-outline-secondary" href="<?= url('reports', ['tab' => 'management']) ?>">Reset</a>
            </div>
        </form>

        <!-- Quick Frequency Pills -->
        <div class="d-flex flex-wrap align-items-center gap-1 mt-2 pt-2 border-top">
            <span class="small text-secondary me-1">Quick Switch:</span>
            <a class="btn btn-xs <?= ($win['preset'] ?? '') === 'weekly' ? 'btn-primary' : 'btn-outline-secondary' ?> py-0 px-2 small"
                href="<?= e(url('reports', ['tab' => 'management', 'period' => 'weekly', 'branch_id' => $mgmtBranchId ?: null])) ?>">This Week (7d)</a>
            <a class="btn btn-xs <?= ($win['preset'] ?? '') === 'bimonthly' ? 'btn-primary' : 'btn-outline-secondary' ?> py-0 px-2 small"
                href="<?= e(url('reports', ['tab' => 'management', 'period' => 'bimonthly', 'branch_id' => $mgmtBranchId ?: null])) ?>">Bi-Monthly (15d)</a>
            <a class="btn btn-xs <?= ($win['preset'] ?? '') === 'monthly' ? 'btn-primary' : 'btn-outline-secondary' ?> py-0 px-2 small"
                href="<?= e(url('reports', ['tab' => 'management', 'period' => 'monthly', 'branch_id' => $mgmtBranchId ?: null])) ?>">This Month</a>
            <a class="btn btn-xs <?= ($win['preset'] ?? '') === 'quarterly' ? 'btn-primary' : 'btn-outline-secondary' ?> py-0 px-2 small"
                href="<?= e(url('reports', ['tab' => 'management', 'period' => 'quarterly', 'branch_id' => $mgmtBranchId ?: null])) ?>">This Quarter</a>
        </div>
    </div>
</div>

<!-- Period Movement KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">New Registered</div>
                <div class="fs-4 fw-bold text-success">+<?= number_format((int)($kpis['new_assets'] ?? 0)) ?></div>
                <div class="text-secondary" style="font-size: 0.72rem;">
                    <?= e($mgmtCurr) ?> <?= number_format((float)($kpis['new_spend_base'] ?? 0), 2) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Assigned to Staff</div>
                <div class="fs-4 fw-bold text-primary"><?= number_format((int)($kpis['assignments'] ?? 0)) ?></div>
                <div class="text-secondary" style="font-size: 0.72rem;">Handovers issued</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Returned to Stock</div>
                <div class="fs-4 fw-bold text-info-emphasis"><?= number_format((int)($kpis['returns'] ?? 0)) ?></div>
                <div class="text-secondary" style="font-size: 0.72rem;">Clearances / returns</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card shadow-sm h-100 border-start border-4 border-secondary">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Branch Transfers</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format((int)($kpis['transfers'] ?? 0)) ?></div>
                <div class="text-secondary" style="font-size: 0.72rem;">Disposed: <?= number_format((int)($kpis['disposals'] ?? 0)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Maintenance</div>
                <div class="fs-4 fw-bold text-warning-emphasis"><?= number_format((int)($kpis['maint_opened'] ?? 0)) ?></div>
                <div class="text-secondary" style="font-size: 0.72rem;">
                    Closed: <?= (int)($kpis['maint_closed'] ?? 0) ?> &middot; <?= e($mgmtCurr) ?> <?= number_format((float)($kpis['maint_cost_base'] ?? 0), 2) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card shadow-sm h-100 border-start border-4 border-dark">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Procurement</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format((int)($kpis['wo_count'] ?? 0)) ?> <span class="fs-6 fw-normal text-secondary">WOs</span></div>
                <div class="text-secondary" style="font-size: 0.72rem;">
                    <?= e($mgmtCurr) ?> <?= number_format((float)($kpis['wo_spend_base'] ?? 0), 2) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Branch & Category Breakdown Tables -->
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white py-2.5 fw-bold small text-uppercase text-secondary">
                <i class="bi bi-building text-primary me-1"></i> Branch-by-Branch Fleet &amp; Period Movement
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Branch</th>
                            <th class="text-center">Total</th>
                            <th class="text-center">Available</th>
                            <th class="text-center">Assigned</th>
                            <th class="text-center text-success">New</th>
                            <th class="text-center text-primary">Out</th>
                            <th class="text-center text-info-emphasis">In</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($branchSummary as $bs): ?>
                            <tr>
                                <td class="ps-3">
                                    <span class="badge text-bg-light border font-monospace"><?= e($bs['code']) ?></span>
                                    <span class="small fw-semibold ms-1"><?= e($bs['name']) ?></span>
                                </td>
                                <td class="text-center fw-bold"><?= (int)$bs['total'] ?></td>
                                <td class="text-center text-success"><?= (int)$bs['available'] ?></td>
                                <td class="text-center text-primary"><?= (int)$bs['assigned'] ?></td>
                                <td class="text-center fw-semibold text-success">+<?= (int)$bs['period_new'] ?></td>
                                <td class="text-center fw-semibold text-primary"><?= (int)$bs['period_asg'] ?></td>
                                <td class="text-center fw-semibold text-info-emphasis"><?= (int)$bs['period_ret'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white py-2.5 fw-bold small text-uppercase text-secondary">
                <i class="bi bi-tags text-primary me-1"></i> Category Period Activity
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Category</th>
                            <th class="text-center">New</th>
                            <th class="text-center">Assigned</th>
                            <th class="text-center">Returned</th>
                            <th class="text-center">Repair</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($catActivity)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary small py-4">No category movement during this period.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($catActivity as $catName => $ca): ?>
                                <tr>
                                    <td class="ps-3 small fw-semibold"><?= e($catName) ?></td>
                                    <td class="text-center text-success fw-semibold">+<?= (int)$ca['registered'] ?></td>
                                    <td class="text-center text-primary"><?= (int)$ca['assigned'] ?></td>
                                    <td class="text-center text-info-emphasis"><?= (int)$ca['returned'] ?></td>
                                    <td class="text-center text-warning-emphasis"><?= (int)$ca['maint'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Paginated Chronological Period Activity Log -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-2.5 d-flex justify-content-between align-items-center">
        <span class="fw-bold small text-uppercase text-secondary">
            <i class="bi bi-clock-history text-primary me-1"></i> Period Activity Log
        </span>
        <span class="badge text-bg-light border text-dark"><?= number_format($totalTimeline) ?> events</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3">Date &amp; Time</th>
                    <th>Activity</th>
                    <th>Asset Tag</th>
                    <th>Device</th>
                    <th>Branch</th>
                    <th>Custodian / Vendor</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($timeline)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-secondary py-5">
                            No inventory registrations, assignments, returns, transfers, or repairs occurred in this period.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($timeline as $ev): ?>
                        <tr>
                            <td class="ps-3 small text-nowrap text-secondary"><?= e(substr((string)$ev['date'], 0, 16)) ?></td>
                            <td class="text-nowrap">
                                <span class="badge text-bg-<?= e($ev['badge']) ?>"><?= e($ev['event']) ?></span>
                            </td>
                            <td class="text-nowrap">
                                <a href="<?= url('asset', ['id' => $ev['asset_id']]) ?>" class="font-monospace fw-bold text-decoration-none">
                                    <?= e($ev['asset_tag']) ?>
                                </a>
                            </td>
                            <td class="small fw-semibold"><?= e($ev['asset']) ?></td>
                            <td><span class="badge text-bg-light border font-monospace"><?= e($ev['branch']) ?></span></td>
                            <td class="small"><?= e($ev['actor']) ?></td>
                            <td class="small text-secondary"><?= e($ev['detail']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2.5">
            <div class="small text-secondary">
                Showing <strong><?= $offset + 1 ?></strong>–<strong><?= min($offset + $perPage, $totalTimeline) ?></strong> of <strong><?= number_format($totalTimeline) ?></strong> events
            </div>
            <nav aria-label="Management report pagination">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(url('reports', array_merge($baseMgmtParams, ['mp' => max(1, $currentPage - 1)]))) ?>">Previous</a>
                    </li>
                    <?php for ($p = max(1, $currentPage - 2); $p <= min($totalPages, $currentPage + 2); $p++): ?>
                        <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e(url('reports', array_merge($baseMgmtParams, ['mp' => $p]))) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(url('reports', array_merge($baseMgmtParams, ['mp' => min($totalPages, $currentPage + 1)]))) ?>">Next</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<script>
    function toggleMgmtCustomDates(preset) {
        if (preset !== 'custom') {
            document.getElementById('mgmtDateFrom').value = '';
            document.getElementById('mgmtDateTo').value = '';
        }
    }
</script>