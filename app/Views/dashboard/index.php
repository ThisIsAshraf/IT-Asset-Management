<?php

/** @var array<string, int> $counts */
/** @var float $totalFleetValue */
/** @var string $baseCurrency */
/** @var int $utilizationPct */
/** @var int $availablePct */
/** @var int $maintenancePct */
/** @var array<int, string> $monthLabels */
/** @var array<string, int> $monthCounts */
/** @var array<int, array<string, mixed>> $catRows */
/** @var array<int, array<string, mixed>> $branchRows */
/** @var array<int, array<string, mixed>> $recentAssets */
/** @var array<int, array<string, mixed>> $alerts */
$counts          = $counts ?? ['all' => 0, 'available' => 0, 'assigned' => 0, 'maintenance' => 0, 'retired' => 0, 'missing' => 0];
$totalFleetValue = $totalFleetValue ?? 0.0;
$baseCurrency    = $baseCurrency ?? 'USD';
$utilizationPct  = $utilizationPct ?? 0;
$availablePct    = $availablePct ?? 0;
$maintenancePct  = $maintenancePct ?? 0;
$monthLabels     = $monthLabels ?? [];
$monthCounts     = $monthCounts ?? [];
$catRows         = $catRows ?? [];
$branchRows      = $branchRows ?? [];
$recentAssets    = $recentAssets ?? [];
$alerts          = $alerts ?? [];
?>
<style>
    .kpi-hero-card {
        background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);
        color: #ffffff;
        border: none;
        border-radius: 14px;
        position: relative;
        overflow: hidden;
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }

    .kpi-hero-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 24px rgba(30, 27, 75, 0.18) !important;
    }

    .kpi-hero-card.variant-slate {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    }

    .kpi-hero-card.variant-emerald {
        background: linear-gradient(135deg, #064e3b 0%, #047857 100%);
    }

    .kpi-hero-card.variant-amber {
        background: linear-gradient(135deg, #451a03 0%, #78350f 100%);
    }

    .kpi-hero-icon {
        position: absolute;
        right: 16px;
        bottom: 14px;
        font-size: 2.6rem;
        opacity: 0.16;
        pointer-events: none;
    }

    .kpi-progress {
        height: 5px;
        background: rgba(255, 255, 255, 0.16);
        border-radius: 999px;
        overflow: hidden;
    }

    .kpi-progress-bar {
        height: 100%;
        border-radius: 999px;
        background: #38bdf8;
    }

    .modern-card {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        background: #ffffff;
    }

    .quick-tile {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #0f172a;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.87rem;
        transition: all 0.15s ease;
    }

    .quick-tile:hover {
        background: #eef2ff;
        border-color: #818cf8;
        color: #3730a3;
    }

    .quick-tile i {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
    }

    .avatar-chip {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: #e0e7ff;
        color: #3730a3;
        font-size: 0.72rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
</style>

<!-- Top Toolbar Subtitle & Quick Status Strip -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge rounded-pill text-bg-light border px-3 py-2 text-secondary">
            <i class="bi bi-check-circle-fill text-success me-1"></i> Fleet Sync Active
        </span>
        <span class="small text-secondary">
            Showing live metrics in <strong><?= e(app_timezone()) ?></strong>
        </span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= url('assets', ['q' => '']) ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
            Retired: <strong><?= $counts['retired'] ?></strong> &middot; Missing: <strong><?= $counts['missing'] ?></strong>
        </a>
        <a href="<?= url('asset-create') ?>" class="btn btn-sm btn-primary rounded-pill px-3">
            <i class="bi bi-plus-lg me-1"></i> Register Asset
        </a>
    </div>
</div>

<!-- 1. Executive Dark KPI Cards (4-Column Grid) -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card kpi-hero-card variant-slate shadow-sm h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-white-50 fw-semibold mb-1">Total Assets</div>
                <div class="fs-2 fw-bold mb-2"><?= number_format($counts['all']) ?></div>
                <div class="d-flex justify-content-between small text-white-50 mb-1">
                    <span>Active Fleet</span>
                    <span>100%</span>
                </div>
                <div class="kpi-progress">
                    <div class="kpi-progress-bar" style="width: 100%; background: #38bdf8;"></div>
                </div>
                <i class="bi bi-hdd-stack kpi-hero-icon"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card kpi-hero-card shadow-sm h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-white-50 fw-semibold mb-1">Utilization Rate</div>
                <div class="fs-2 fw-bold mb-2"><?= number_format($counts['assigned']) ?> <span class="fs-6 fw-normal text-white-50">Assigned</span></div>
                <div class="d-flex justify-content-between small text-white-50 mb-1">
                    <span>Deployed to Staff</span>
                    <span><?= $utilizationPct ?>%</span>
                </div>
                <div class="kpi-progress">
                    <div class="kpi-progress-bar" style="width: <?= $utilizationPct ?>%; background: #818cf8;"></div>
                </div>
                <i class="bi bi-graph-up-arrow kpi-hero-icon"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card kpi-hero-card variant-emerald shadow-sm h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-white-50 fw-semibold mb-1">Available Stock Pool</div>
                <div class="fs-2 fw-bold mb-2"><?= number_format($counts['available']) ?> <span class="fs-6 fw-normal text-white-50">Ready</span></div>
                <div class="d-flex justify-content-between small text-white-50 mb-1">
                    <span>Ready for Issue</span>
                    <span><?= $availablePct ?>%</span>
                </div>
                <div class="kpi-progress">
                    <div class="kpi-progress-bar" style="width: <?= $availablePct ?>%; background: #34d399;"></div>
                </div>
                <i class="bi bi-box-seam kpi-hero-icon"></i>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card kpi-hero-card variant-amber shadow-sm h-100">
            <div class="card-body p-3 p-md-4">
                <div class="small text-white-50 fw-semibold mb-1">Fleet Valuation</div>
                <div class="fs-2 fw-bold mb-2 text-truncate"><?= e($baseCurrency) ?> <?= number_format($totalFleetValue, 0) ?></div>
                <div class="d-flex justify-content-between small text-white-50 mb-1">
                    <span>Maint. / Missing: <?= $counts['maintenance'] + $counts['missing'] ?></span>
                    <span><?= $maintenancePct ?>%</span>
                </div>
                <div class="kpi-progress">
                    <div class="kpi-progress-bar" style="width: <?= max(6, $maintenancePct) ?>%; background: #fbbf24;"></div>
                </div>
                <i class="bi bi-currency-dollar kpi-hero-icon"></i>
            </div>
        </div>
    </div>
</div>

<!-- 2. Interactive Analytics Overview Chart -->
<div class="card modern-card shadow-sm mb-4">
    <div class="card-header bg-white border-0 pt-3 px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h6 class="mb-0 fw-bold text-dark">Fleet Overview &amp; Distribution</h6>
            <small class="text-secondary" id="chartSubtitle">Monthly asset registrations over the past 12 months</small>
        </div>
        <select class="form-select form-select-sm" id="dashboardChartMode" style="width: auto; min-width: 190px;" onchange="switchDashboardChart(this.value)">
            <option value="monthly">Assets Added (12 Months)</option>
            <option value="category">Assets by Category</option>
            <option value="branch">Assets by Branch</option>
        </select>
    </div>
    <div class="card-body px-3 px-md-4 pb-3">
        <div style="height: 230px; width: 100%;">
            <canvas id="fleetOverviewChart"></canvas>
        </div>
    </div>
</div>

<!-- 3. Split Action Queue / Notifications & Quick Launch -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-7">
        <div class="card modern-card shadow-sm h-100">
            <div class="card-header bg-white py-3 px-3 px-md-4 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold">Action Items &amp; Watchlist</span>
                    <span class="badge rounded-pill text-bg-<?= empty($alerts) ? 'success' : 'warning' ?>"><?= count($alerts) ?></span>
                </div>
                <a href="<?= url('warranties') ?>" class="small text-decoration-none fw-semibold">View All <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($alerts)): ?>
                    <div class="p-4 text-center text-secondary">
                        <i class="bi bi-shield-check fs-3 text-success d-block mb-1"></i>
                        All warranties and audit schedules are up to date.
                    </div>
                <?php else: ?>
                    <?php foreach (array_slice($alerts, 0, 5) as $alt): ?>
                        <div class="list-group-item px-3 px-md-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="d-flex align-items-start gap-3">
                                <span class="badge rounded-3 p-2 text-bg-<?= e($alt['type']) ?>-subtle text-<?= e($alt['type']) ?> border">
                                    <i class="bi <?= ($alt['category'] ?? '') === 'Warranty' ? 'bi-shield-exclamation' : 'bi-clipboard-data' ?>"></i>
                                </span>
                                <div>
                                    <div class="fw-semibold text-dark"><?= e($alt['title']) ?></div>
                                    <div class="small text-secondary"><?= e($alt['message']) ?></div>
                                </div>
                            </div>
                            <a href="<?= e($alt['link']) ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">Review</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card modern-card shadow-sm h-100">
            <div class="card-header bg-white py-3 px-3 px-md-4 fw-bold">Operations &amp; Workflows</div>
            <div class="card-body p-3 px-md-4 d-grid gap-2">
                <a class="quick-tile" href="<?= url('asset-create') ?>">
                    <i class="bi bi-plus-circle-fill bg-primary-subtle text-primary"></i>
                    <div>
                        <div>Register New Hardware</div>
                        <div class="small text-secondary fw-normal">Auto-generate NSG tag &amp; barcode</div>
                    </div>
                </a>
                <a class="quick-tile" href="<?= url('assignments') ?>">
                    <i class="bi bi-person-badge-fill bg-indigo-subtle text-primary" style="background:#e0e7ff;"></i>
                    <div>
                        <div>Assign / Handover Custody</div>
                        <div class="small text-secondary fw-normal">Check out equipment &amp; send e-sign link</div>
                    </div>
                </a>
                <a class="quick-tile" href="<?= url('clearance') ?>">
                    <i class="bi bi-person-check-fill bg-danger-subtle text-danger"></i>
                    <div>
                        <div>IT Clearance &amp; Offboarding</div>
                        <div class="small text-secondary fw-normal">Batch return devices &amp; print certificate</div>
                    </div>
                </a>
                <a class="quick-tile" href="<?= url('reports') ?>">
                    <i class="bi bi-bar-chart-line-fill bg-success-subtle text-success"></i>
                    <div>
                        <div>Custom Reports &amp; Bulk Labels</div>
                        <div class="small text-secondary fw-normal">Export PDF/CSV or print QR sticker sheets</div>
                    </div>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- 4. Modernized Recently Registered Assets Table with Quick-Peek Drawer -->
<div class="card modern-card shadow-sm">
    <div class="card-header bg-white py-3 px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <span class="fw-bold">Recently Registered Assets</span>
            <span class="text-secondary small ms-2">Click Quick Peek for instant hardware specs</span>
        </div>
        <a href="<?= url('assets') ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3">All Assets</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3 ps-md-4">Asset Tag</th>
                    <th>Device &amp; Category</th>
                    <th>Custodian</th>
                    <th>Branch</th>
                    <th>Status</th>
                    <th class="text-end pe-3 pe-md-4">Inspect</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentAssets)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-4">No assets registered yet.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($recentAssets as $r): ?>
                    <?php
                    $empName  = $r['employee_name'] ?? '';
                    $initials = $empName !== '' ? strtoupper(substr($empName, 0, 1)) : '';
                    $costDisp = ($r['unit_cost'] !== null && (float)$r['unit_cost'] > 0)
                        ? ($r['currency'] ?? $baseCurrency) . ' ' . number_format((float)$r['unit_cost'], 2)
                        : '—';
                    ?>
                    <tr>
                        <td class="ps-3 ps-md-4 text-nowrap">
                            <a href="<?= url('asset', ['id' => $r['id']]) ?>" class="fw-bold font-monospace text-decoration-none"><?= e($r['asset_tag']) ?></a>
                        </td>
                        <td>
                            <div class="fw-semibold text-dark"><?= e($r['name']) ?></div>
                            <div class="small text-secondary"><?= e($r['category_name']) ?><?= !empty($r['serial_number']) ? ' &middot; S/N: ' . e($r['serial_number']) : '' ?></div>
                        </td>
                        <td>
                            <?php if ($empName !== ''): ?>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="avatar-chip"><?= e($initials) ?></span>
                                    <span class="small fw-semibold"><?= e($empName) ?></span>
                                </div>
                            <?php else: ?>
                                <span class="small text-secondary">In Stock</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge text-bg-light border font-monospace"><?= e($r['branch_code']) ?></span></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="text-end pe-3 pe-md-4 text-nowrap">
                            <button type="button"
                                class="btn btn-sm btn-outline-secondary rounded-pill px-2 quick-peek-btn"
                                data-bs-toggle="offcanvas"
                                data-bs-target="#assetQuickPeekDrawer"
                                data-id="<?= (int)$r['id'] ?>"
                                data-tag="<?= e($r['asset_tag']) ?>"
                                data-name="<?= e($r['name']) ?>"
                                data-category="<?= e($r['category_name']) ?>"
                                data-make="<?= e(trim(($r['manufacturer'] ?? '') . ' ' . ($r['model'] ?? '')) ?: '—') ?>"
                                data-serial="<?= e($r['serial_number'] ?? '—') ?>"
                                data-branch="<?= e($r['branch_name'] . ' (' . $r['branch_code'] . ')') ?>"
                                data-custodian="<?= e($empName !== '' ? $empName . ' (' . ($r['employee_code'] ?? '') . ')' : 'Unassigned (In Stock)') ?>"
                                data-status="<?= e(ucfirst($r['status'])) ?>"
                                data-condition="<?= e(ucfirst($r['condition_status'] ?? 'Good')) ?>"
                                data-cost="<?= e($costDisp) ?>"
                                data-created="<?= e(format_dt($r['created_at'])) ?>"
                                data-url="<?= e(url('asset', ['id' => $r['id']])) ?>"
                                data-label-url="<?= e(url('label', ['id' => $r['id']])) ?>">
                                <i class="bi bi-layout-sidebar-inset-reverse me-1"></i> Quick Peek
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Slide-Over Asset Quick-Peek Offcanvas Drawer -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="assetQuickPeekDrawer">
    <div class="offcanvas-header border-bottom">
        <div>
            <span class="badge text-bg-dark font-monospace mb-1" id="qpTag"></span>
            <h5 class="offcanvas-title fw-bold mb-0" id="qpName"></h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
        <ul class="list-group list-group-flush small mb-4">
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Category</span>
                <span class="fw-semibold" id="qpCategory"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Manufacturer / Model</span>
                <span class="fw-semibold" id="qpMake"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Serial Number</span>
                <span class="font-monospace fw-semibold" id="qpSerial"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Branch Location</span>
                <span class="fw-semibold" id="qpBranch"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Current Custodian</span>
                <span class="fw-semibold text-end" id="qpCustodian"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Lifecycle Status</span>
                <span class="badge text-bg-primary" id="qpStatus"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Physical Condition</span>
                <span class="fw-semibold" id="qpCondition"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Purchase Cost</span>
                <span class="fw-semibold" id="qpCost"></span>
            </li>
            <li class="list-group-item d-flex justify-content-between px-0">
                <span class="text-secondary">Registered</span>
                <span class="font-monospace text-secondary" id="qpCreated"></span>
            </li>
        </ul>
        <div class="d-grid gap-2">
            <a href="#" id="qpFullLink" class="btn btn-primary">
                <i class="bi bi-box-arrow-up-right me-1"></i> Open Full Asset Record
            </a>
            <a href="#" id="qpLabelLink" target="_blank" class="btn btn-outline-secondary">
                <i class="bi bi-upc-scan me-1"></i> Print Asset Sticker
            </a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    (function() {
        const datasets = {
            monthly: {
                subtitle: 'Monthly asset registrations over the past 12 months',
                labels: <?= json_encode($monthLabels) ?>,
                values: <?= json_encode(array_values($monthCounts)) ?>,
                label: 'Assets Added',
                color: '#4f46e5'
            },
            category: {
                subtitle: 'Total registered hardware grouped by category',
                labels: <?= json_encode(array_column($catRows, 'name')) ?>,
                values: <?= json_encode(array_map('intval', array_column($catRows, 'cnt'))) ?>,
                label: 'Assets in Category',
                color: '#0284c7'
            },
            branch: {
                subtitle: 'Total registered hardware across office locations',
                labels: <?= json_encode(array_map(static fn($b) => $b['code'] . ' (' . $b['name'] . ')', $branchRows)) ?>,
                values: <?= json_encode(array_map('intval', array_column($branchRows, 'cnt'))) ?>,
                label: 'Assets in Branch',
                color: '#059669'
            }
        };

        const ctx = document.getElementById('fleetOverviewChart');
        let chartInstance = null;

        if (ctx && typeof Chart !== 'undefined') {
            chartInstance = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: datasets.monthly.labels,
                    datasets: [{
                        label: datasets.monthly.label,
                        data: datasets.monthly.values,
                        backgroundColor: datasets.monthly.color,
                        borderRadius: 6,
                        maxBarThickness: 42
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                color: '#64748b'
                            },
                            grid: {
                                color: '#f1f5f9'
                            }
                        },
                        x: {
                            ticks: {
                                color: '#64748b'
                            },
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
        }

        window.switchDashboardChart = function(mode) {
            const cfg = datasets[mode] || datasets.monthly;
            document.getElementById('chartSubtitle').textContent = cfg.subtitle;
            if (chartInstance) {
                chartInstance.data.labels = cfg.labels;
                chartInstance.data.datasets[0].label = cfg.label;
                chartInstance.data.datasets[0].data = cfg.values;
                chartInstance.data.datasets[0].backgroundColor = cfg.color;
                chartInstance.update();
            }
        };

        document.querySelectorAll('.quick-peek-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.getElementById('qpTag').textContent = this.dataset.tag || '';
                document.getElementById('qpName').textContent = this.dataset.name || '';
                document.getElementById('qpCategory').textContent = this.dataset.category || '';
                document.getElementById('qpMake').textContent = this.dataset.make || '—';
                document.getElementById('qpSerial').textContent = this.dataset.serial || '—';
                document.getElementById('qpBranch').textContent = this.dataset.branch || '';
                document.getElementById('qpCustodian').textContent = this.dataset.custodian || '';
                document.getElementById('qpStatus').textContent = this.dataset.status || '';
                document.getElementById('qpCondition').textContent = this.dataset.condition || '';
                document.getElementById('qpCost').textContent = this.dataset.cost || '—';
                document.getElementById('qpCreated').textContent = this.dataset.created || '';
                document.getElementById('qpFullLink').href = this.dataset.url || '#';
                document.getElementById('qpLabelLink').href = this.dataset.labelUrl || '#';
            });
        });
    })();
</script>