<?php

/** @var array<int, array<string, mixed>> $assets */
/** @var array<int, array<string, mixed>> $vendors */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $tickets */
/** @var string $tab */
/** @var string $baseCurrency */
/** @var array<int, string> $currencies */
/** @var array{open: int, in_progress: int, completed: int, spend_base: float} $kpis */

$assets       = $assets ?? [];
$vendors      = $vendors ?? [];
$branches     = $branches ?? [];
$tickets      = $tickets ?? [];
$tab          = $tab ?? 'open';
$baseCurrency = $baseCurrency ?? \App\Controllers\SettingsController::getBaseCurrency();
$currencies   = !empty($currencies) ? $currencies : [$baseCurrency];
$kpis         = $kpis ?? ['open' => 0, 'in_progress' => 0, 'completed' => 0, 'spend_base' => 0.0];
?>

<!-- Executive KPI Strip -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Open Repair Tickets</div>
                <div class="fs-4 fw-bold text-warning-emphasis"><?= number_format($kpis['open']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-info">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">In Progress / At Vendor</div>
                <div class="fs-4 fw-bold text-info-emphasis"><?= number_format($kpis['in_progress']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Resolved History</div>
                <div class="fs-4 fw-bold text-success"><?= number_format($kpis['completed']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body py-2.5 px-3">
                <div class="text-secondary small fw-medium">Total Repair Spend (<?= e($baseCurrency) ?>)</div>
                <div class="fs-4 fw-bold text-primary font-monospace"><?= e($baseCurrency) ?> <?= number_format($kpis['spend_base'], 2) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Left Column: Open Repair Ticket Form -->
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 fw-bold">
                <i class="bi bi-wrench-adjustable text-primary me-1"></i> Open Repair Ticket
            </div>
            <div class="card-body">
                <form method="post" action="<?= url('maintenance-create') ?>">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Asset to Repair *</label>
                        <div class="input-group input-group-sm mb-1.5">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="maintAssetSearch"
                                placeholder="Filter asset by tag, model, serial, or branch..."
                                oninput="filterMaintAssets(this.value)">
                        </div>
                        <select class="form-select form-select-sm" name="asset_id" id="maintAssetSelect" size="4"
                            onchange="syncMaintAssetCurrency(this)" required>
                            <?php foreach ($assets as $a): ?>
                                <?php
                                $aCurr = strtoupper(trim((string)($a['branch_currency'] ?? $baseCurrency))) ?: $baseCurrency;
                                $aHay  = strtolower(trim(($a['asset_tag'] ?? '') . ' ' . ($a['name'] ?? '') . ' ' . ($a['serial_number'] ?? '') . ' ' . ($a['branch_code'] ?? '')));
                                ?>
                                <option value="<?= (int)$a['id'] ?>"
                                    data-curr="<?= e($aCurr) ?>"
                                    data-search="<?= e($aHay) ?>">
                                    <?= e($a['asset_tag']) ?> — <?= e($a['name']) ?><?= !empty($a['branch_code']) ? ' [' . e($a['branch_code']) . ']' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Selecting an asset auto-selects its branch currency and switches status to <code>maintenance</code>.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Issue Summary *</label>
                        <input class="form-control form-control-sm" name="issue" placeholder="e.g. Broken screen hinge, battery swelling, fan noise" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label fw-semibold small mb-1">Assign Repair Vendor</label>
                            <select class="form-select form-select-sm" name="vendor_id">
                                <option value="">Internal / In-House Repair</option>
                                <?php foreach ($vendors as $v): ?>
                                    <option value="<?= (int)$v['id'] ?>"><?= e($v['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5">
                            <label class="form-label fw-semibold small mb-1">Initial Status</label>
                            <select class="form-select form-select-sm" name="status">
                                <option value="open">Open</option>
                                <option value="in_progress">In Progress</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-7">
                            <label class="form-label fw-semibold small mb-1">Estimated Cost</label>
                            <input class="form-control form-control-sm font-monospace" type="number" step="0.01" min="0" name="cost" placeholder="0.00">
                        </div>
                        <div class="col-5">
                            <label class="form-label fw-semibold small mb-1">Currency</label>
                            <select class="form-select form-select-sm font-monospace" name="currency" id="maintCreateCurrency">
                                <?php foreach ($currencies as $iso): ?>
                                    <option value="<?= e($iso) ?>" <?= $iso === $baseCurrency ? 'selected' : '' ?>>
                                        <?= e($iso) ?><?= $iso === $baseCurrency ? ' (Base)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Opened Date</label>
                        <input type="date" class="form-control form-control-sm" name="opened_at" value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small mb-1">Detailed Notes / Symptoms</label>
                        <textarea class="form-control form-control-sm" name="description" rows="2" placeholder="Diagnostic notes, warranty check, accessories sent..."></textarea>
                    </div>

                    <button class="btn btn-primary btn-sm w-100 fw-semibold py-2">
                        <i class="bi bi-send-check me-1"></i> Dispatch to Maintenance
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Active Tickets & Resolved History -->
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-2.5">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <ul class="nav nav-pills card-header-pills gap-1">
                        <li class="nav-item">
                            <a class="nav-link py-1 px-3 small fw-semibold <?= $tab === 'open' ? 'active' : 'text-dark' ?>"
                                href="<?= url('maintenance', ['tab' => 'open']) ?>">
                                Active Tickets
                                <span class="badge <?= $tab === 'open' ? 'bg-white text-primary' : 'bg-secondary' ?> ms-1"><?= $kpis['open'] + $kpis['in_progress'] ?></span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link py-1 px-3 small fw-semibold <?= $tab === 'completed' ? 'active' : 'text-dark' ?>"
                                href="<?= url('maintenance', ['tab' => 'completed']) ?>">
                                Resolved History
                                <span class="badge <?= $tab === 'completed' ? 'bg-white text-primary' : 'bg-secondary' ?> ms-1"><?= $kpis['completed'] ?></span>
                            </a>
                        </li>
                    </ul>
                    <span class="badge bg-secondary" id="maintVisibleBadge"><?= count($tickets) ?> Records</span>
                </div>

                <!-- Search, Branch & Pagination Filter Bar -->
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="maintSearchInput"
                                placeholder="Search ticket #, asset tag, issue, or vendor..."
                                oninput="renderMaintPage(1)">
                        </div>
                    </div>
                    <div class="col-6 col-md-4">
                        <select class="form-select form-select-sm" id="maintBranchFilter" onchange="renderMaintPage(1)">
                            <option value="">All Offices / Branches</option>
                            <?php foreach ($branches as $br): ?>
                                <option value="<?= (int)$br['id'] ?>"><?= e($br['code']) ?> — <?= e($br['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <select class="form-select form-select-sm" id="maintPerPageSelect" onchange="renderMaintPage(1)">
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
                    <thead class="table-light">
                        <tr>
                            <th>Ticket #</th>
                            <th>Branch</th>
                            <th>Asset</th>
                            <th>Issue &amp; Vendor</th>
                            <th>Cost</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-5">No maintenance tickets in this view.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($tickets as $t): ?>
                            <?php
                            $tBranch = (int)($t['branch_id'] ?? 0);
                            $tSearch = strtolower(trim(
                                '#' . ($t['id'] ?? '') . ' ' .
                                    ($t['asset_tag'] ?? '') . ' ' .
                                    ($t['asset_name'] ?? '') . ' ' .
                                    ($t['branch_code'] ?? '') . ' ' .
                                    ($t['issue'] ?? '') . ' ' .
                                    ($t['vendor_name'] ?? 'in-house') . ' ' .
                                    ($t['status'] ?? '')
                            ));
                            $tCurr = strtoupper(trim((string)($t['currency'] ?? $baseCurrency))) ?: $baseCurrency;
                            $rowCurrencies = $currencies;
                            if (!in_array($tCurr, $rowCurrencies, true)) {
                                $rowCurrencies[] = $tCurr;
                            }
                            ?>
                            <tr class="maint-ticket-row" data-branch="<?= $tBranch ?>" data-search="<?= e($tSearch) ?>">
                                <td class="font-monospace fw-bold">#<?= (int)$t['id'] ?></td>
                                <td class="text-nowrap">
                                    <span class="badge text-bg-dark font-monospace"><?= e($t['branch_code'] ?: 'GLOBAL') ?></span>
                                </td>
                                <td>
                                    <a href="<?= url('asset', ['id' => $t['asset_id']]) ?>" class="fw-bold font-monospace text-decoration-none"><?= e($t['asset_tag']) ?></a>
                                    <div class="small text-secondary"><?= e($t['asset_name']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($t['issue']) ?></div>
                                    <div class="small text-secondary">
                                        Vendor: <?= e($t['vendor_name'] ?? 'In-House') ?> &middot; Opened <?= e($t['opened_at']) ?>
                                    </div>
                                    <?php if (!empty($t['description'])): ?>
                                        <div class="small text-secondary fst-italic mt-0.5" style="max-width: 280px; white-space: pre-line; font-size: 0.74rem;"><?= e(mb_strimwidth((string)$t['description'], 0, 120, '...')) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap font-monospace">
                                    <?= $t['cost'] ? e($tCurr . ' ' . number_format((float)$t['cost'], 2)) : '—' ?>
                                </td>
                                <td class="text-nowrap">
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
                                <td class="text-end text-nowrap">
                                    <?php if ($t['status'] !== 'completed' && $t['status'] !== 'cancelled'): ?>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-secondary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editTicketModal<?= (int)$t['id'] ?>"
                                                title="Update Status, Vendor, Cost or Progress Notes">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>
                                            <button type="button" class="btn btn-success"
                                                data-bs-toggle="modal"
                                                data-bs-target="#resolveModal<?= (int)$t['id'] ?>">
                                                Resolve
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <?php if ($t['invoice_att_id']): ?>
                                            <a href="<?= url('attachment', ['id' => $t['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-file-earmark-text me-1"></i>Invoice
                                            </a>
                                        <?php else: ?>
                                            <span class="text-secondary small">Closed <?= e($t['closed_at'] ?? '') ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2 small" id="maintPaginationFooter"></div>
        </div>
    </div>
</div>

<!-- Modals for Active Tickets (Edit & Resolve) -->
<?php foreach ($tickets as $t): ?>
    <?php if ($t['status'] !== 'completed' && $t['status'] !== 'cancelled'): ?>
        <?php
        $tCurr = strtoupper(trim((string)($t['currency'] ?? $baseCurrency))) ?: $baseCurrency;
        $rowCurrencies = $currencies;
        if (!in_array($tCurr, $rowCurrencies, true)) {
            $rowCurrencies[] = $tCurr;
        }
        ?>
        <!-- Edit / Progress Update Modal -->
        <div class="modal fade" id="editTicketModal<?= (int)$t['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form method="post" action="<?= url('maintenance-update') ?>" class="modal-content">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ticket_id" value="<?= (int)$t['id'] ?>">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Update Ticket #<?= (int)$t['id'] ?> (<?= e($t['asset_tag']) ?>)</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-start">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Ticket Status</label>
                            <select class="form-select form-select-sm" name="status">
                                <option value="open" <?= $t['status'] === 'open' ? 'selected' : '' ?>>Open (Awaiting Dispatch)</option>
                                <option value="in_progress" <?= $t['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress / At Vendor</option>
                                <option value="cancelled">Cancel Ticket (Restore Asset Status)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Assigned Vendor</label>
                            <select class="form-select form-select-sm" name="vendor_id">
                                <option value="">Internal / In-House Repair</option>
                                <?php foreach ($vendors as $v): ?>
                                    <option value="<?= (int)$v['id'] ?>" <?= (int)$v['id'] === (int)($t['vendor_id'] ?? 0) ? 'selected' : '' ?>>
                                        <?= e($v['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label fw-semibold small">Updated Cost Estimate</label>
                                <input class="form-control form-control-sm font-monospace" type="number" step="0.01" min="0" name="cost"
                                    value="<?= $t['cost'] !== null ? e((string)$t['cost']) : '' ?>" placeholder="0.00">
                            </div>
                            <div class="col-5">
                                <label class="form-label fw-semibold small">Currency</label>
                                <select class="form-select form-select-sm font-monospace" name="currency">
                                    <?php foreach ($rowCurrencies as $iso): ?>
                                        <option value="<?= e($iso) ?>" <?= $iso === $tCurr ? 'selected' : '' ?>><?= e($iso) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="mb-0">
                            <label class="form-label fw-semibold small">Append Progress Note (Optional)</label>
                            <textarea class="form-control form-control-sm" name="notes" rows="2" placeholder="e.g. Vendor quoted motherboard replacement, awaiting parts..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold">Save Ticket Update</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Resolve / Close Ticket Modal -->
        <div class="modal fade" id="resolveModal<?= (int)$t['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form method="post" action="<?= url('maintenance-resolve') ?>" enctype="multipart/form-data" class="modal-content">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ticket_id" value="<?= (int)$t['id'] ?>">
                    <input type="hidden" name="asset_id" value="<?= (int)$t['asset_id'] ?>">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Close Ticket #<?= (int)$t['id'] ?> (<?= e($t['asset_tag']) ?>)</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-start">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Service Outcome</label>
                            <select class="form-select form-select-sm" name="resolution" required>
                                <option value="repaired">Repaired &amp; Functional (Restore to Custodian / Available Pool)</option>
                                <option value="irreparable">Irreparable (Mark as Retired / Scrapped)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Post-Repair Condition</label>
                            <select class="form-select form-select-sm" name="condition_status">
                                <option value="good" selected>Good</option>
                                <option value="fair">Fair</option>
                                <option value="damaged">Damaged / Flawed</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Final Actual Cost (<?= e($tCurr) ?>)</label>
                            <input class="form-control form-control-sm font-monospace" type="number" step="0.01" min="0" name="final_cost"
                                value="<?= e($t['cost'] ?? '0.00') ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small">Attach Repair Invoice / Receipt (PDF or Image)</label>
                            <input class="form-control form-control-sm" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                        </div>
                        <div class="mb-0">
                            <label class="form-label fw-semibold small">Completion / Work Notes</label>
                            <textarea class="form-control form-control-sm" name="completion_notes" rows="2" placeholder="Summary of work performed..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-success fw-semibold">Complete &amp; Close Ticket</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<script>
    let currentMaintPage = 1;

    function filterMaintAssets(query) {
        const q = (query || '').trim().toLowerCase();
        const sel = document.getElementById('maintAssetSelect');
        if (!sel) return;
        Array.from(sel.options).forEach(opt => {
            const hay = opt.dataset.search || '';
            opt.hidden = (q !== '' && !hay.includes(q));
        });
    }

    function syncMaintAssetCurrency(sel) {
        const opt = sel.options[sel.selectedIndex];
        const curr = (opt && opt.dataset && opt.dataset.curr) ? opt.dataset.curr : '';
        const currSel = document.getElementById('maintCreateCurrency');
        if (curr && currSel && Array.from(currSel.options).some(o => o.value === curr)) {
            currSel.value = curr;
        }
    }

    function renderMaintPage(page) {
        const rows = Array.from(document.querySelectorAll('.maint-ticket-row'));
        const footer = document.getElementById('maintPaginationFooter');
        const badge = document.getElementById('maintVisibleBadge');
        if (rows.length === 0) {
            if (footer) footer.innerHTML = '';
            return;
        }

        const q = (document.getElementById('maintSearchInput')?.value || '').trim().toLowerCase();
        const branch = (document.getElementById('maintBranchFilter')?.value || '').trim();
        const perVal = document.getElementById('maintPerPageSelect')?.value || '10';

        const matched = rows.filter(row => {
            const rBr = row.dataset.branch || '';
            const hay = row.dataset.search || '';
            return (branch === '' || rBr === branch) && (q === '' || hay.includes(q));
        });

        const total = matched.length;
        const perPage = perVal === 'all' ? Math.max(1, total) : Math.max(1, parseInt(perVal, 10) || 10);
        const totalPages = Math.max(1, Math.ceil(total / perPage));
        currentMaintPage = Math.min(Math.max(1, page || 1), totalPages);

        const startIdx = (currentMaintPage - 1) * perPage;
        const endIdx = perVal === 'all' ? total : Math.min(total, startIdx + perPage);

        rows.forEach(r => r.classList.add('d-none'));
        matched.slice(startIdx, endIdx).forEach(r => r.classList.remove('d-none'));

        if (badge) badge.textContent = total + ' Record' + (total === 1 ? '' : 's');

        if (footer) {
            if (total === 0) {
                footer.innerHTML = '<span class="text-secondary">No tickets match the selected filters.</span>';
                return;
            }
            let btns = '';
            if (perVal !== 'all' && totalPages > 1) {
                btns += `<div class="btn-group btn-group-sm">`;
                btns += `<button type="button" class="btn btn-outline-secondary" ${currentMaintPage <= 1 ? 'disabled' : ''} onclick="renderMaintPage(${currentMaintPage - 1})">&laquo; Prev</button>`;
                for (let p = 1; p <= totalPages; p++) {
                    if (p === 1 || p === totalPages || Math.abs(p - currentMaintPage) <= 1) {
                        btns += `<button type="button" class="btn ${p === currentMaintPage ? 'btn-primary' : 'btn-outline-secondary'}" onclick="renderMaintPage(${p})">${p}</button>`;
                    } else if (Math.abs(p - currentMaintPage) === 2) {
                        btns += `<button type="button" class="btn btn-outline-secondary disabled">…</button>`;
                    }
                }
                btns += `<button type="button" class="btn btn-outline-secondary" ${currentMaintPage >= totalPages ? 'disabled' : ''} onclick="renderMaintPage(${currentMaintPage + 1})">Next &raquo;</button>`;
                btns += `</div>`;
            }
            footer.innerHTML = `<span class="text-secondary">Showing <strong>${startIdx + 1}–${endIdx}</strong> of <strong>${total}</strong> Tickets</span>${btns}`;
        }
    }

    document.addEventListener('DOMContentLoaded', () => renderMaintPage(1));
</script>