<?php

/** @var array<int, array<string, mixed>> $visibleAlerts */
/** @var string $orgPrefix */
/** @var bool $canAssetsView */
/** @var bool $canAssetsManage */
/** @var bool $canAssignments */
/** @var bool $canAllocations */
/** @var bool $canTransfers */
/** @var bool $canProcView */
/** @var bool $canExpenses */
/** @var bool $canWarranties */
/** @var bool $canAudit */
/** @var bool $canDirectory */
/** @var bool $canReports */

$visibleAlerts = $visibleAlerts ?? [];
$auditCount    = 0;
$warrantyCount = 0;
$offboardCount = 0;

foreach ($visibleAlerts as $aItem) {
    $c = strtolower(trim((string)($aItem['category'] ?? '')));
    if ($c === 'audit') {
        $auditCount++;
    } elseif ($c === 'warranty') {
        $warrantyCount++;
    } elseif ($c === 'offboarding') {
        $offboardCount++;
    }
}
?>
<style>
    .wl-filter-pill {
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #475569;
        font-size: 0.74rem;
        font-weight: 600;
        padding: 0.22rem 0.65rem;
        border-radius: 999px;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .wl-filter-pill:hover {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
    }

    .wl-filter-pill.active {
        background: #1e293b;
        border-color: #1e293b;
        color: #ffffff;
    }

    .wl-alert-row {
        transition: background-color 0.15s ease;
    }

    .wl-alert-row:hover {
        background-color: #f8fafc;
    }

    .ops-grid-2col {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.55rem;
    }

    @media (max-width: 575.98px) {
        .ops-grid-2col {
            grid-template-columns: 1fr;
        }
    }

    .ops-compact-tile {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        padding: 0.55rem 0.7rem;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
        text-decoration: none;
        color: #0f172a;
        transition: all 0.15s ease;
    }

    .ops-compact-tile:hover {
        border-color: #93c5fd;
        background: #f8fafc;
        transform: translateY(-1px);
        box-shadow: 0 3px 10px rgba(15, 23, 42, 0.05);
        color: #0f172a;
    }

    .ops-compact-icon {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
    }
</style>
<!-- 4. Balanced Action Queue / Watchlist & 2-Column Permission-Scoped Operations -->
<div class="row g-4 mb-4 align-items-stretch">
    <!-- Left Column: Filterable & Paginated Watchlist -->
    <div class="col-12 col-lg-7">
        <div class="card modern-card shadow-sm h-100 d-flex flex-column">
            <div class="card-header bg-white py-3 px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold text-dark">Action Items &amp; Watchlist</span>
                    <span class="badge rounded-pill text-bg-<?= empty($visibleAlerts) ? 'success' : 'warning' ?>">
                        <?= count($visibleAlerts) ?> Pending
                    </span>
                </div>
                <a href="<?= url('notifications') ?>" class="small text-decoration-none fw-semibold">
                    Notification Center <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <?php if (!empty($visibleAlerts)): ?>
                <div class="px-3 px-md-4 py-2 bg-light border-bottom d-flex flex-wrap align-items-center gap-1.5">
                    <button type="button" class="wl-filter-pill active" data-wl-cat="all" onclick="filterWatchlistAlerts('all', this)">
                        All (<?= count($visibleAlerts) ?>)
                    </button>
                    <?php if ($auditCount > 0): ?>
                        <button type="button" class="wl-filter-pill" data-wl-cat="audit" onclick="filterWatchlistAlerts('audit', this)">
                            Audit Overdue (<?= $auditCount ?>)
                        </button>
                    <?php endif; ?>
                    <?php if ($warrantyCount > 0): ?>
                        <button type="button" class="wl-filter-pill" data-wl-cat="warranty" onclick="filterWatchlistAlerts('warranty', this)">
                            Warranties (<?= $warrantyCount ?>)
                        </button>
                    <?php endif; ?>
                    <?php if ($offboardCount > 0): ?>
                        <button type="button" class="wl-filter-pill" data-wl-cat="offboarding" onclick="filterWatchlistAlerts('offboarding', this)">
                            Offboarding (<?= $offboardCount ?>)
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="list-group list-group-flush flex-grow-1" id="dashboardWatchlistContainer">
                <?php if (empty($visibleAlerts)): ?>
                    <div class="p-4 text-center text-secondary my-auto">
                        <i class="bi bi-shield-check fs-3 text-success d-block mb-1"></i>
                        No watchlist alerts require action under your assigned role permissions.
                    </div>
                <?php else: ?>
                    <?php foreach ($visibleAlerts as $alt): ?>
                        <?php
                        $altCat  = strtolower(trim((string)($alt['category'] ?? '')));
                        $canLink = ($altCat === 'warranty' && $canAssetsView)
                            || ($altCat === 'offboarding' && $canAssignments)
                            || ($altCat === 'audit' && $canAudit);
                        $iconCls = match ($altCat) {
                            'warranty'    => 'bi-shield-exclamation',
                            'offboarding' => 'bi-person-exclamation',
                            default       => 'bi-clipboard-data',
                        };
                        $badgeTone = e((string)($alt['type'] ?? 'primary'));
                        ?>
                        <div class="list-group-item px-3 px-md-4 py-2.5 d-flex justify-content-between align-items-center gap-2 wl-alert-row"
                            data-category="<?= e($altCat) ?>">
                            <div class="d-flex align-items-start gap-2.5 min-w-0">
                                <span class="badge rounded-3 p-2 text-bg-<?= $badgeTone ?>-subtle text-<?= $badgeTone ?> border flex-shrink-0 mt-0.5">
                                    <i class="bi <?= $iconCls ?>"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="fw-semibold text-dark text-truncate" style="font-size: 0.88rem;"><?= e($alt['title']) ?></div>
                                    <div class="small text-secondary text-truncate"><?= e($alt['message']) ?></div>
                                </div>
                            </div>
                            <?php if ($canLink): ?>
                                <a href="<?= e($alt['link']) ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 flex-shrink-0">Review</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if (!empty($visibleAlerts)): ?>
                <div class="card-footer bg-white py-2 px-3 px-md-4 d-flex justify-content-between align-items-center small text-secondary">
                    <span id="wlPageSummary">Showing 1–<?= min(5, count($visibleAlerts)) ?> of <?= count($visibleAlerts) ?></span>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary py-0 px-2" id="wlPrevBtn" onclick="changeWatchlistPage(-1)">
                            <i class="bi bi-chevron-left"></i> Prev
                        </button>
                        <button type="button" class="btn btn-outline-secondary py-0 px-2" id="wlNextBtn" onclick="changeWatchlistPage(1)">
                            Next <i class="bi bi-chevron-right"></i>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Compact 2-Column Operations Launchpad -->
    <div class="col-12 col-lg-5">
        <div class="card modern-card shadow-sm h-100">
            <div class="card-header bg-white py-3 px-3 px-md-4 fw-bold text-dark">
                Authorized Operations &amp; Workflows
            </div>
            <div class="card-body p-3">
                <?php $hasAnyTile = false; ?>
                <div class="ops-grid-2col">
                    <?php if ($canAssetsManage): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('asset-create') ?>">
                            <span class="ops-compact-icon bg-primary-subtle text-primary"><i class="bi bi-plus-circle-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Register Hardware</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Auto-tag <?= e($orgPrefix) ?> &amp; QR</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canAssetsView && !$canAssetsManage): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('assets') ?>">
                            <span class="ops-compact-icon bg-primary-subtle text-primary"><i class="bi bi-laptop-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Asset Register</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Browse fleet inventory</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canAssignments): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('assignments') ?>">
                            <span class="ops-compact-icon text-primary" style="background:#e0e7ff;"><i class="bi bi-person-badge-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Assign / Handover</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Issue &amp; e-sign link</div>
                            </div>
                        </a>
                        <a class="ops-compact-tile" href="<?= url('clearance') ?>">
                            <span class="ops-compact-icon bg-danger-subtle text-danger"><i class="bi bi-person-check-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">IT Clearance</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Offboard &amp; return</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canAllocations): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('allocation-forms') ?>">
                            <span class="ops-compact-icon bg-info-subtle text-info-emphasis"><i class="bi bi-file-earmark-check-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Allocation Forms</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Custody PDF &amp; sign-off</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canTransfers): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('transfers') ?>">
                            <span class="ops-compact-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-truck"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Branch Transfers</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Relocate &amp; gate pass</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canProcView): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('quote-proposals') ?>">
                            <span class="ops-compact-icon bg-primary-subtle text-primary"><i class="bi bi-kanban-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Quote Comparisons</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Vendor quote matrices</div>
                            </div>
                        </a>
                        <a class="ops-compact-tile" href="<?= url('work-orders') ?>">
                            <span class="ops-compact-icon bg-info-subtle text-info-emphasis"><i class="bi bi-file-earmark-richtext-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Vendor Work Orders</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Service &amp; repair WOs</div>
                            </div>
                        </a>
                        <a class="ops-compact-tile" href="<?= url('purchases') ?>">
                            <span class="ops-compact-icon bg-success-subtle text-success"><i class="bi bi-cart-check-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Purchase Orders</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">POs &amp; stock intake</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canProcView || $canExpenses): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('requisitions-expenses') ?>">
                            <span class="ops-compact-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-receipt-cutoff"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Requisitions &amp; Exp.</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Approvals &amp; claims</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canWarranties): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('warranties') ?>">
                            <span class="ops-compact-icon bg-success-subtle text-success"><i class="bi bi-shield-check"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Warranties &amp; Care</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">OEM policies &amp; tickets</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canAudit): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('inventory') ?>">
                            <span class="ops-compact-icon bg-primary-subtle text-primary"><i class="bi bi-clipboard-check-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Audit Sessions</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Floor QR verification</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canDirectory): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('employees') ?>">
                            <span class="ops-compact-icon bg-secondary-subtle text-dark"><i class="bi bi-people-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Directory &amp; Fleet</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Staff, branches &amp; depts</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if ($canReports): ?>
                        <?php $hasAnyTile = true; ?>
                        <a class="ops-compact-tile" href="<?= url('reports') ?>">
                            <span class="ops-compact-icon bg-success-subtle text-success"><i class="bi bi-bar-chart-line-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Reports &amp; Labels</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">Dept, Excel, PDF &amp; QR</div>
                            </div>
                        </a>
                    <?php endif; ?>

                    <?php if (!$hasAnyTile): ?>
                        <a class="ops-compact-tile" href="<?= url('notifications') ?>">
                            <span class="ops-compact-icon bg-primary-subtle text-primary"><i class="bi bi-bell-fill"></i></span>
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">Notification Center</div>
                                <div class="text-secondary text-truncate" style="font-size: 0.72rem;">View inbox &amp; alerts</div>
                            </div>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function() {
        const PAGE_SIZE = 5;
        let currentCat = 'all';
        let currentPage = 1;

        function renderWatchlist() {
            const rows = Array.from(document.querySelectorAll('#dashboardWatchlistContainer .wl-alert-row'));
            if (rows.length === 0) return;

            const matching = rows.filter(r => currentCat === 'all' || r.dataset.category === currentCat);
            const totalPages = Math.max(1, Math.ceil(matching.length / PAGE_SIZE));
            if (currentPage > totalPages) currentPage = totalPages;
            if (currentPage < 1) currentPage = 1;

            const startIdx = (currentPage - 1) * PAGE_SIZE;
            const endIdx = startIdx + PAGE_SIZE;

            rows.forEach(r => {
                r.classList.add('d-none');
                r.classList.remove('d-flex');
            });

            matching.slice(startIdx, endIdx).forEach(r => {
                r.classList.remove('d-none');
                r.classList.add('d-flex');
            });

            const summary = document.getElementById('wlPageSummary');
            if (summary) {
                summary.textContent = matching.length === 0 ?
                    '0 alerts' :
                    ('Showing ' + (startIdx + 1) + '–' + Math.min(endIdx, matching.length) + ' of ' + matching.length);
            }

            const prevBtn = document.getElementById('wlPrevBtn');
            const nextBtn = document.getElementById('wlNextBtn');
            if (prevBtn) prevBtn.disabled = (currentPage <= 1);
            if (nextBtn) nextBtn.disabled = (currentPage >= totalPages);
        }

        window.filterWatchlistAlerts = function(cat, btnEl) {
            currentCat = cat;
            currentPage = 1;
            document.querySelectorAll('.wl-filter-pill').forEach(p => p.classList.remove('active'));
            if (btnEl) btnEl.classList.add('active');
            renderWatchlist();
        };

        window.changeWatchlistPage = function(delta) {
            currentPage += delta;
            renderWatchlist();
        };

        document.addEventListener('DOMContentLoaded', renderWatchlist);
        renderWatchlist();
    })();
</script>