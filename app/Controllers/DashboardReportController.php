<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exports;
use App\NotificationService;
use App\Router;
use PDO;
use Throwable;

/**
 * DashboardReportController
 * 
 * Handles executive metrics, filtered asset analytics, and audit log inspection:
 * - Overview dashboard & active alerts (`dashboard`)
 * - Asset inventory reports & export links (`reports`)
 * - System audit trail with pagination, CSV export, and Super Admin purge (`auditLogsView`, `exportAuditCsv`, `clearAuditLogs`)
 */
final class DashboardReportController extends BaseController
{
    /**
     * Render the main Dashboard overview (?page=dashboard).
     */
    /**
     * Render the modernized Executive Dashboard overview (?page=dashboard).
     */
    public static function dashboard(): void
    {
        self::requireAuth();

        $pdo    = self::db();
        $counts = [];
        $queries = [
            'all'         => 'SELECT COUNT(*) FROM assets',
            'available'   => "SELECT COUNT(*) FROM assets WHERE status='available'",
            'assigned'    => "SELECT COUNT(*) FROM assets WHERE status='assigned'",
            'maintenance' => "SELECT COUNT(*) FROM assets WHERE status='maintenance'",
            'retired'     => "SELECT COUNT(*) FROM assets WHERE status='retired'",
            'missing'     => "SELECT COUNT(*) FROM assets WHERE status='missing'",
        ];

        foreach ($queries as $k => $q) {
            $counts[$k] = (int)$pdo->query($q)->fetchColumn();
        }

        // Financial valuation & utilization metrics
        $baseCurrency = SettingsController::getBaseCurrency();
        $rates        = SettingsController::getCurrencyRates();
        $costRows     = $pdo->query('SELECT unit_cost, currency FROM assets WHERE unit_cost IS NOT NULL AND unit_cost > 0')->fetchAll(PDO::FETCH_ASSOC);
        $totalFleetValue = 0.0;
        foreach ($costRows as $cr) {
            $amt  = (float)$cr['unit_cost'];
            $curr = strtoupper(trim((string)($cr['currency'] ?: $baseCurrency)));
            if ($curr === $baseCurrency) {
                $totalFleetValue += $amt;
            } elseif (isset($rates[$curr]) && $rates[$curr] > 0) {
                $totalFleetValue += ($amt / $rates[$curr]);
            } else {
                $totalFleetValue += $amt;
            }
        }

        $activeFleet     = max(1, $counts['all'] - $counts['retired']);
        $utilizationPct  = $counts['all'] > 0 ? (int)round(($counts['assigned'] / $activeFleet) * 100) : 0;
        $availablePct    = $counts['all'] > 0 ? (int)round(($counts['available'] / $activeFleet) * 100) : 0;
        $maintenancePct  = $counts['all'] > 0 ? (int)round((($counts['maintenance'] + $counts['missing']) / $activeFleet) * 100) : 0;

        // Monthly acquisitions over the last 12 months
        $monthLabels = [];
        $monthCounts = [];
        for ($i = 11; $i >= 0; $i--) {
            $ym               = date('Y-m', strtotime("-{$i} months"));
            $monthLabels[]    = date('M', strtotime($ym . '-01'));
            $monthCounts[$ym] = 0;
        }
        $mStmt = $pdo->query("
            SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt
            FROM assets
            WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
            GROUP BY ym
        ");
        foreach ($mStmt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
            if (isset($monthCounts[$mr['ym']])) {
                $monthCounts[$mr['ym']] = (int)$mr['cnt'];
            }
        }

        // Category & Branch breakdown for chart switcher
        $catRows = $pdo->query('
            SELECT c.name, COUNT(a.id) AS cnt
            FROM asset_categories c
            LEFT JOIN assets a ON a.category_id = c.id
            GROUP BY c.id, c.name
            HAVING cnt > 0
            ORDER BY cnt DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $branchRows = $pdo->query('
            SELECT b.code, b.name, COUNT(a.id) AS cnt
            FROM branches b
            LEFT JOIN assets a ON a.branch_id = b.id
            GROUP BY b.id, b.code, b.name
            ORDER BY cnt DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        // Recent assets with custodian, serial, and specs for Quick-Peek drawer
        $recentAssets = $pdo->query("
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.manufacturer, a.model,
                   a.status, a.condition_status, a.unit_cost, a.currency, a.created_at,
                   b.code AS branch_code, b.name AS branch_name,
                   c.name AS category_name, e.name AS employee_name, e.employee_code
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            ORDER BY a.id DESC
            LIMIT 8
        ")->fetchAll(PDO::FETCH_ASSOC);

        $alerts = NotificationService::getActiveAlerts();

        Router::layout('Dashboard', function () use (
            $counts,
            $totalFleetValue,
            $baseCurrency,
            $utilizationPct,
            $availablePct,
            $maintenancePct,
            $monthLabels,
            $monthCounts,
            $catRows,
            $branchRows,
            $recentAssets,
            $alerts
        ) { ?>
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
        <?php });
    }

    /**
     * Render filtered Asset Reports & Analytics (?page=reports).
     */
    /**
     * Render filtered Asset Reports & Analytics (?page=reports).
     */
    /**
     * Render filtered Asset Reports & Analytics (?page=reports).
     */
    public static function reports(): void
    {
        self::requireAuth();
        require_once ROOT_PATH . '/app/Exports.php';

        $pdo          = self::db();
        $branches     = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $categories   = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active=1 ORDER BY code')->fetchAll();
        $reportType   = Exports::getReportType();
        $reportTypes  = Exports::REPORT_TYPES;
        $allColumns   = Exports::AVAILABLE_COLUMNS;
        $selectedCols = Exports::getSelectedColumns();
        $needsDep     = in_array('accum_deprec', $selectedCols, true) || in_array('book_value', $selectedCols, true);

        [$sql, $params] = Exports::buildFilterQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalCost   = 0.0;
        $availCount  = 0;
        $assignCount = 0;

        foreach ($rows as $r) {
            if ($r['unit_cost']) {
                $totalCost += (float)$r['unit_cost'];
            }
            if ($r['status'] === 'available') {
                $availCount++;
            }
            if ($r['status'] === 'assigned') {
                $assignCount++;
            }
        }

        $filterQuery = http_build_query([
            'report_type' => $reportType,
            'branch_id'   => $_GET['branch_id'] ?? '',
            'category_id' => $_GET['category_id'] ?? '',
            'status'      => $_GET['status'] ?? '',
            'q'           => $_GET['q'] ?? '',
            'cols'        => implode(',', $selectedCols),
        ]);

        $labelSheetBaseUrl = url('label-sheet');

        Router::layout('Asset Reports & Analytics', function () use (
            $rows,
            $branches,
            $categories,
            $totalCost,
            $availCount,
            $assignCount,
            $filterQuery,
            $reportType,
            $reportTypes,
            $allColumns,
            $selectedCols,
            $needsDep,
            $labelSheetBaseUrl
        ) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="get" id="reportFilterForm">
                        <input type="hidden" name="page" value="reports">

                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-md-3">
                                <label class="form-label small">Report Type</label>
                                <select class="form-select form-select-sm fw-semibold" name="report_type" onchange="handleReportTypeChange(this.value)">
                                    <?php foreach ($reportTypes as $rtKey => $rtLabel): ?>
                                        <option value="<?= e($rtKey) ?>" <?= $reportType === $rtKey ? 'selected' : '' ?>>
                                            <?= e($rtLabel) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-3">
                                <label class="form-label small">Search Keyword</label>
                                <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Tag, name, serial, staff...">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small">Branch</label>
                                <select class="form-select form-select-sm" name="branch_id">
                                    <option value="">All Branches</option>
                                    <?php foreach ($branches as $b): ?>
                                        <option value="<?= $b['id'] ?>" <?= (($_GET['branch_id'] ?? '') == $b['id']) ? 'selected' : '' ?>>
                                            <?= e($b['code']) ?> — <?= e($b['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small">Category</label>
                                <select class="form-select form-select-sm" name="category_id">
                                    <option value="">All Categories</option>
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?= $c['id'] ?>" <?= (($_GET['category_id'] ?? '') == $c['id']) ? 'selected' : '' ?>>
                                            <?= e($c['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-2 d-flex gap-2">
                                <button class="btn btn-sm btn-primary w-100">Generate</button>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= url('reports') ?>">Reset</a>
                            </div>
                        </div>

                        <!-- Column Picker Toggle & Collapsible Drawer -->
                        <div class="mt-3 pt-2 border-top">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#reportColumnPicker" aria-expanded="false">
                                    <i class="bi bi-layout-three-columns me-1"></i> Select Report Columns (<?= count($selectedCols) ?> of <?= count($allColumns) ?> active)
                                </button>
                                <span class="small text-secondary">Selected columns apply automatically to on-screen table, CSV, and PDF exports.</span>
                            </div>

                            <div class="collapse mt-2" id="reportColumnPicker">
                                <div class="p-3 bg-light border rounded">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <span class="small fw-bold text-dark">Check Columns to Include:</span>
                                        <div class="d-flex flex-wrap gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="applyColPreset('all')">Select All</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="applyColPreset('default')">Default Columns</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="applyColPreset('valuation')">Valuation Columns</button>
                                            <button type="submit" class="btn btn-sm btn-primary py-0 px-2 ms-1">Apply Columns</button>
                                        </div>
                                    </div>
                                    <div class="row g-2">
                                        <?php foreach ($allColumns as $cKey => $cMeta): ?>
                                            <?php $isChecked = in_array($cKey, $selectedCols, true); ?>
                                            <div class="col-6 col-sm-4 col-md-3">
                                                <label class="d-flex align-items-center gap-2 small bg-white border rounded px-2 py-1 mb-0" style="cursor: pointer;">
                                                    <input type="checkbox"
                                                        class="form-check-input mt-0 report-col-cb"
                                                        name="cols[]"
                                                        value="<?= e($cKey) ?>"
                                                        data-default="<?= !empty($cMeta['default']) ? '1' : '0' ?>"
                                                        data-valuation="<?= !empty($cMeta['valuation']) ? '1' : '0' ?>"
                                                        <?= $isChecked ? 'checked' : '' ?>>
                                                    <span class="text-truncate"><?= e($cMeta['label']) ?></span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Matching Assets</div>
                            <div class="fs-4 fw-bold"><?= count($rows) ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Available in Stock</div>
                            <div class="fs-4 fw-bold text-success"><?= $availCount ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Assigned to Staff</div>
                            <div class="fs-4 fw-bold text-primary"><?= $assignCount ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Total Inventory Cost</div>
                            <div class="fs-4 fw-bold">$<?= number_format($totalCost, 2) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <span class="fw-bold"><?= e($reportTypes[$reportType]) ?></span>
                    <span class="text-secondary small ms-1">(<?= count($rows) ?> records)</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-dark" id="printSelectedLabelsBtn" disabled onclick="openSelectedLabels()">
                        <i class="bi bi-qr-code me-1"></i> Print Selected Labels (<span id="selectedLabelCount">0</span>)
                    </button>
                    <a class="btn btn-sm btn-outline-dark" href="<?= url('label-sheet') . '&' . $filterQuery ?>" target="_blank">
                        Print All Labels
                    </a>
                    <a class="btn btn-sm btn-outline-primary" href="<?= url('export-csv') . '&' . $filterQuery ?>">
                        <i class="bi bi-filetype-csv me-1"></i> Download CSV
                    </a>
                    <a class="btn btn-sm btn-primary" href="<?= url('export-pdf') . '&' . $filterQuery ?>">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF Report
                    </a>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 36px;">
                                    <input class="form-check-input" type="checkbox" id="selectAllReportAssets" title="Select all rows for label printing">
                                </th>
                                <?php foreach ($selectedCols as $colKey): ?>
                                    <th><?= e($allColumns[$colKey]['label']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="<?= count($selectedCols) + 1 ?>" class="text-center text-secondary py-4">No assets match your selected report type or filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <?php
                                $dep = null;
                                if ($needsDep) {
                                    $cost      = (float)($r['unit_cost'] ?? 0);
                                    $startDate = $r['purchase_date'] ?: $r['created_at'];
                                    $dep       = \App\DepreciationService::calculate($cost, $startDate, (int)$r['category_code']);
                                }
                                ?>
                                <tr>
                                    <td>
                                        <input class="form-check-input report-asset-cb" type="checkbox" value="<?= (int)$r['id'] ?>">
                                    </td>
                                    <?php foreach ($selectedCols as $colKey): ?>
                                        <?php if ($colKey === 'asset_tag'): ?>
                                            <td class="text-nowrap">
                                                <a href="<?= url('asset', ['id' => $r['id']]) ?>" class="font-monospace fw-bold text-decoration-none"><?= e($r['asset_tag']) ?></a>
                                            </td>
                                        <?php elseif ($colKey === 'branch_code'): ?>
                                            <td><span class="badge text-bg-light border font-monospace"><?= e($r['branch_code']) ?></span></td>
                                        <?php elseif ($colKey === 'serial_number'): ?>
                                            <td class="font-monospace small"><?= e($r['serial_number'] ?? '—') ?></td>
                                        <?php elseif ($colKey === 'assigned_to'): ?>
                                            <td>
                                                <?php if (!empty($r['assigned_to'])): ?>
                                                    <span class="fw-semibold"><?= e($r['assigned_to']) ?></span>
                                                <?php else: ?>
                                                    <span class="text-secondary">In Stock</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php elseif ($colKey === 'status'): ?>
                                            <td><?= status_badge($r['status']) ?></td>
                                        <?php elseif ($colKey === 'book_value'): ?>
                                            <td class="text-nowrap fw-bold text-success"><?= e(Exports::formatCellPlain($r, $colKey, $dep)) ?></td>
                                        <?php elseif ($colKey === 'accum_deprec'): ?>
                                            <td class="text-nowrap text-danger"><?= e(Exports::formatCellPlain($r, $colKey, $dep)) ?></td>
                                        <?php else: ?>
                                            <td class="<?= in_array($colKey, ['unit_cost', 'assigned_at', 'created_at'], true) ? 'text-nowrap' : '' ?>">
                                                <?= e(Exports::formatCellPlain($r, $colKey, $dep)) ?>
                                            </td>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <script>
                function applyColPreset(preset) {
                    document.querySelectorAll('.report-col-cb').forEach(cb => {
                        if (preset === 'all') {
                            cb.checked = true;
                        } else if (preset === 'valuation') {
                            cb.checked = (cb.dataset.valuation === '1');
                        } else {
                            cb.checked = (cb.dataset.default === '1');
                        }
                    });
                }

                function handleReportTypeChange(type) {
                    if (type === 'valuation') {
                        applyColPreset('valuation');
                    }
                    document.getElementById('reportFilterForm').submit();
                }

                (function() {
                    const selectAll = document.getElementById('selectAllReportAssets');
                    const checkboxes = document.querySelectorAll('.report-asset-cb');
                    const btn = document.getElementById('printSelectedLabelsBtn');
                    const countSpan = document.getElementById('selectedLabelCount');

                    function syncSelectionCount() {
                        const checked = document.querySelectorAll('.report-asset-cb:checked');
                        countSpan.textContent = checked.length;
                        btn.disabled = (checked.length === 0);
                        if (selectAll) {
                            selectAll.checked = (checkboxes.length > 0 && checked.length === checkboxes.length);
                        }
                    }

                    if (selectAll) {
                        selectAll.addEventListener('change', function() {
                            checkboxes.forEach(cb => {
                                cb.checked = selectAll.checked;
                            });
                            syncSelectionCount();
                        });
                    }

                    checkboxes.forEach(cb => cb.addEventListener('change', syncSelectionCount));

                    window.openSelectedLabels = function() {
                        const ids = [];
                        document.querySelectorAll('.report-asset-cb:checked').forEach(cb => ids.push(cb.value));
                        if (ids.length === 0) return;
                        window.open('<?= e($labelSheetBaseUrl) ?>&asset_ids=' + encodeURIComponent(ids.join(',')), '_blank');
                    };
                })();
            </script>
        <?php });
    }

    /**
     * Resolve audit_logs schema columns and build shared filter SQL.
     */
    private static function buildAuditQuery(PDO $pdo): array
    {
        $cols    = $pdo->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
        $typeCol = in_array('entity', $cols, true) ? 'entity'
            : (in_array('entity_type', $cols, true) ? 'entity_type'
                : (in_array('target_type', $cols, true) ? 'target_type' : null));
        $idCol   = in_array('entity_id', $cols, true) ? 'entity_id'
            : (in_array('target_id', $cols, true) ? 'target_id' : null);
        $metaCol = in_array('metadata', $cols, true) ? 'metadata'
            : (in_array('details', $cols, true) ? 'details' : null);

        $where  = ['1=1'];
        $params = [];

        $action = trim((string)($_GET['action_filter'] ?? ''));
        if ($action !== '' && in_array('action', $cols, true)) {
            $where[]  = 'al.action = ?';
            $params[] = $action;
        }

        $entity = trim((string)($_GET['entity_filter'] ?? ''));
        if ($entity !== '' && $typeCol) {
            $where[]  = "al.`{$typeCol}` = ?";
            $params[] = $entity;
        }

        $search = trim((string)($_GET['q'] ?? ''));
        if ($search !== '') {
            $searchParts = ['u.name LIKE ?', 'u.email LIKE ?', 'al.ip_address LIKE ?', 'al.action LIKE ?'];
            $params      = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"]);

            if ($typeCol) {
                $searchParts[] = "al.`{$typeCol}` LIKE ?";
                $params[]      = "%{$search}%";
            }
            if ($metaCol) {
                $searchParts[] = "al.`{$metaCol}` LIKE ?";
                $params[]      = "%{$search}%";
            }
            $where[] = '(' . implode(' OR ', $searchParts) . ')';
        }

        return [
            'where'   => implode(' AND ', $where),
            'params'  => $params,
            'cols'    => $cols,
            'typeCol' => $typeCol,
            'idCol'   => $idCol,
            'metaCol' => $metaCol,
        ];
    }

    /**
     * Resolve human-readable labels & URLs for entities referenced in audit logs.
     */
    private static function buildEntityLookupMap(PDO $pdo): array
    {
        $map = [
            'asset'      => [],
            'employee'   => [],
            'branch'     => [],
            'department' => [],
            'user'       => [],
            'category'   => [],
            'vendor'     => [],
        ];

        try {
            foreach ($pdo->query('SELECT id, asset_tag, name FROM assets')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['asset'][(int)$r['id']] = [
                    'label' => $r['asset_tag'] . ' — ' . $r['name'],
                    'url'   => url('asset', ['id' => $r['id']]),
                ];
            }
            foreach ($pdo->query('SELECT id, employee_code, name FROM employees')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['employee'][(int)$r['id']] = [
                    'label' => $r['name'] . ' (' . $r['employee_code'] . ')',
                    'url'   => url('employee', ['id' => $r['id']]),
                ];
            }
            foreach ($pdo->query('SELECT id, code, name FROM branches')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['branch'][(int)$r['id']] = [
                    'label' => $r['name'] . ' (' . $r['code'] . ')',
                    'url'   => url('branches'),
                ];
            }
            foreach ($pdo->query('SELECT id, name FROM departments')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['department'][(int)$r['id']] = [
                    'label' => $r['name'],
                    'url'   => url('departments'),
                ];
            }
            foreach ($pdo->query('SELECT id, name, email FROM users')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['user'][(int)$r['id']] = [
                    'label' => $r['name'] . ' <' . $r['email'] . '>',
                    'url'   => url('users'),
                ];
            }
            foreach ($pdo->query('SELECT id, name FROM asset_categories')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['category'][(int)$r['id']] = [
                    'label' => $r['name'],
                    'url'   => url('categories'),
                ];
            }
            foreach ($pdo->query('SELECT id, name FROM vendors')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['vendor'][(int)$r['id']] = [
                    'label' => $r['name'],
                    'url'   => url('vendors'),
                ];
            }
        } catch (Throwable $e) {
            // Gracefully ignore if any lookup table is missing
        }

        return $map;
    }

    /**
     * Format JSON metadata into readable summary items & enrich IDs where possible.
     */
    private static function formatAuditSummary(string $rawMeta, array $entityMap): array
    {
        if ($rawMeta === '' || $rawMeta === '[]' || $rawMeta === '{}') {
            return [];
        }

        $decoded = json_decode($rawMeta, true);
        if (!is_array($decoded)) {
            return [['key' => 'Note', 'val' => $rawMeta]];
        }

        $items = [];
        foreach ($decoded as $k => $v) {
            $label = ucwords(str_replace('_', ' ', (string)$k));
            if (is_array($v)) {
                $valStr = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($v)) {
                $valStr = $v ? 'Yes' : 'No';
            } elseif ($v === null || $v === '') {
                continue;
            } else {
                $valStr = (string)$v;
                // Enrich known foreign key IDs inside metadata
                if ($k === 'employee_id' && isset($entityMap['employee'][(int)$v])) {
                    $label  = 'Employee';
                    $valStr = $entityMap['employee'][(int)$v]['label'];
                } elseif ($k === 'asset_id' && isset($entityMap['asset'][(int)$v])) {
                    $label  = 'Asset';
                    $valStr = $entityMap['asset'][(int)$v]['label'];
                } elseif (($k === 'branch_id' || $k === 'to_branch_id' || $k === 'from_branch_id') && isset($entityMap['branch'][(int)$v])) {
                    $valStr = $entityMap['branch'][(int)$v]['label'];
                } elseif ($k === 'updated_by' && isset($entityMap['user'][(int)$v])) {
                    $valStr = $entityMap['user'][(int)$v]['label'];
                }
            }

            $items[] = ['key' => $label, 'val' => $valStr];
        }

        return $items;
    }

    /**
     * Export filtered Audit Logs as CSV (?page=export-audit-csv).
     */
    public static function exportAuditCsv(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo       = self::db();
        $qInfo     = self::buildAuditQuery($pdo);
        $entityMap = self::buildEntityLookupMap($pdo);
        $typeCol   = $qInfo['typeCol'];
        $idCol     = $qInfo['idCol'];
        $metaCol   = $qInfo['metaCol'];

        $sql = 'SELECT al.*, u.name AS user_name, u.email AS user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE ' . $qInfo['where'] . '
                ORDER BY al.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($qInfo['params']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        audit('export_audit_csv', 'audit_logs', null, ['exported_rows' => count($rows)]);

        $filename = 'nsg_audit_trail_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Log ID',
            'Timestamp (' . tz_label() . ')',
            'Actor Name',
            'Actor Email',
            'Action',
            'Target Entity',
            'Target Record ID',
            'Resolved Target Details',
            'Event Summary',
            'Raw Metadata JSON',
            'IP Address',
        ]);

        foreach ($rows as $r) {
            $entType  = $typeCol ? strtolower(trim((string)($r[$typeCol] ?? ''))) : '';
            $entId    = ($idCol && isset($r[$idCol]) && $r[$idCol] !== null) ? (int)$r[$idCol] : null;
            $rawMeta  = $metaCol ? trim((string)($r[$metaCol] ?? '')) : '';
            $resolved = ($entType !== '' && $entId !== null && isset($entityMap[$entType][$entId]))
                ? $entityMap[$entType][$entId]['label']
                : ($entId !== null ? "#{$entId}" : '');

            $summaryParts = [];
            foreach (self::formatAuditSummary($rawMeta, $entityMap) as $item) {
                $summaryParts[] = $item['key'] . ': ' . $item['val'];
            }

            fputcsv($out, [
                $r['id'] ?? '',
                $r['created_at'] ?? '',
                $r['user_name'] ?? 'System',
                $r['user_email'] ?? '',
                $r['action'] ?? '',
                $entType,
                $entId ?? '',
                $resolved,
                implode(' | ', $summaryParts),
                $rawMeta,
                $r['ip_address'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Clear Audit Logs (?page=audit-logs-clear) — Restricted strictly to Super Admin.
     */
    public static function clearAuditLogs(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo   = self::db();
        $scope = trim((string)($_POST['clear_scope'] ?? 'all'));
        $uid   = self::userId();

        if ($scope === 'older_90') {
            $stmt = $pdo->prepare('DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)');
            $stmt->execute();
            $deleted = $stmt->rowCount();
            audit('clear_audit_logs', 'audit_logs', null, ['scope' => 'older_than_90_days', 'deleted_count' => $deleted, 'cleared_by' => $uid]);
            flash('success', "Purged {$deleted} audit log entries older than 90 days.");
        } elseif ($scope === 'older_30') {
            $stmt = $pdo->prepare('DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)');
            $stmt->execute();
            $deleted = $stmt->rowCount();
            audit('clear_audit_logs', 'audit_logs', null, ['scope' => 'older_than_30_days', 'deleted_count' => $deleted, 'cleared_by' => $uid]);
            flash('success', "Purged {$deleted} audit log entries older than 30 days.");
        } else {
            $count = (int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            $pdo->exec('DELETE FROM audit_logs');
            audit('clear_audit_logs', 'audit_logs', null, ['scope' => 'all_entries', 'deleted_count' => $count, 'cleared_by' => $uid]);
            flash('success', "All {$count} historical audit log entries have been cleared.");
        }

        redirect(url('audit-logs'));
    }

    /**
     * Render the System Audit Trail (?page=audit-logs) with pagination, rich details, CSV export, and Super Admin clear option.
     */
    public static function auditLogsView(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo       = self::db();
        $qInfo     = self::buildAuditQuery($pdo);
        $entityMap = self::buildEntityLookupMap($pdo);
        $cols      = $qInfo['cols'];
        $typeCol   = $qInfo['typeCol'];
        $idCol     = $qInfo['idCol'];
        $metaCol   = $qInfo['metaCol'];

        // Pagination setup
        $perPage    = 25;
        $currentPage = max(1, (int)($_GET['p'] ?? 1));

        $countSql = 'SELECT COUNT(*)
                     FROM audit_logs al
                     LEFT JOIN users u ON u.id = al.user_id
                     WHERE ' . $qInfo['where'];
        $cStmt = $pdo->prepare($countSql);
        $cStmt->execute($qInfo['params']);
        $totalRows  = (int)$cStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset = ($currentPage - 1) * $perPage;

        $sql = 'SELECT al.*, u.name AS user_name, u.email AS user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE ' . $qInfo['where'] . "
                ORDER BY al.id DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($qInfo['params']);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $actions = in_array('action', $cols, true)
            ? $pdo->query('SELECT DISTINCT action FROM audit_logs WHERE action IS NOT NULL AND action <> "" ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN)
            : [];

        $entities = $typeCol
            ? $pdo->query("SELECT DISTINCT `{$typeCol}` FROM audit_logs WHERE `{$typeCol}` IS NOT NULL AND `{$typeCol}` <> '' ORDER BY `{$typeCol}` ASC")->fetchAll(PDO::FETCH_COLUMN)
            : [];

        $baseFilterParams = [
            'q'             => $_GET['q'] ?? '',
            'action_filter' => $_GET['action_filter'] ?? '',
            'entity_filter' => $_GET['entity_filter'] ?? '',
        ];
        $exportUrl    = url('export-audit-csv', $baseFilterParams);
        $isSuperAdmin = (($_SESSION['user']['role'] ?? '') === 'Super Admin');

        Router::layout('System Audit Trail', function () use (
            $logs,
            $actions,
            $entities,
            $typeCol,
            $idCol,
            $metaCol,
            $entityMap,
            $totalRows,
            $totalPages,
            $currentPage,
            $perPage,
            $offset,
            $baseFilterParams,
            $exportUrl,
            $isSuperAdmin
        ) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <input type="hidden" name="page" value="audit-logs">

                        <div class="col-12 col-md-4">
                            <label class="form-label small">Search Keyword</label>
                            <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="User, IP, action, asset tag, details...">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">Action Type</label>
                            <select class="form-select form-select-sm" name="action_filter">
                                <option value="">All Actions</option>
                                <?php foreach ($actions as $act): ?>
                                    <option value="<?= e($act) ?>" <?= (($_GET['action_filter'] ?? '') === $act) ? 'selected' : '' ?>>
                                        <?= e(ucwords(str_replace('_', ' ', $act))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">Target Entity</label>
                            <select class="form-select form-select-sm" name="entity_filter">
                                <option value="">All Entities</option>
                                <?php foreach ($entities as $ent): ?>
                                    <option value="<?= e($ent) ?>" <?= (($_GET['entity_filter'] ?? '') === $ent) ? 'selected' : '' ?>>
                                        <?= e(ucfirst($ent)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-2 d-flex gap-2">
                            <button class="btn btn-sm btn-primary w-100">Filter</button>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('audit-logs') ?>">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="fw-bold">Audit Events</span>
                        <span class="text-secondary small ms-2">
                            (Showing <?= $totalRows > 0 ? ($offset + 1) : 0 ?>–<?= min($offset + $perPage, $totalRows) ?> of <?= $totalRows ?> total)
                        </span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a href="<?= e($exportUrl) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-filetype-csv me-1"></i> Export CSV
                        </a>
                        <?php if ($isSuperAdmin): ?>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#clearAuditModal">
                                <i class="bi bi-trash3 me-1"></i> Clear Audit Log
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.87rem;">
                        <thead>
                            <tr>
                                <th>Timestamp (<?= e(tz_label()) ?>)</th>
                                <th>Actor</th>
                                <th>Action</th>
                                <th>Target Record</th>
                                <th>Event Details &amp; Payload</th>
                                <th>IP Address</th>
                                <th class="text-end">Inspect</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-secondary py-4">No audit events match your filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($logs as $l): ?>
                                <?php
                                $entType   = $typeCol ? strtolower(trim((string)($l[$typeCol] ?? ''))) : '';
                                $entId     = ($idCol && isset($l[$idCol]) && $l[$idCol] !== null) ? (int)$l[$idCol] : null;
                                $rawMeta   = $metaCol ? trim((string)($l[$metaCol] ?? '')) : '';
                                $resolved  = ($entType !== '' && $entId !== null && isset($entityMap[$entType][$entId]))
                                    ? $entityMap[$entType][$entId]
                                    : null;
                                $metaItems = self::formatAuditSummary($rawMeta, $entityMap);

                                $prettyJson = $rawMeta;
                                if ($rawMeta !== '') {
                                    $decodedJson = json_decode($rawMeta, true);
                                    if (is_array($decodedJson)) {
                                        $prettyJson = json_encode($decodedJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                                    }
                                }
                                ?>
                                <tr>
                                    <td class="font-monospace text-secondary small text-nowrap"><?= e($l['created_at']) ?></td>
                                    <td class="text-nowrap">
                                        <strong><?= e($l['user_name'] ?? 'System') ?></strong>
                                        <div class="small text-secondary"><?= e($l['user_email'] ?? 'Automated / CLI') ?></div>
                                    </td>
                                    <td class="text-nowrap">
                                        <?php
                                        $actionName = $l['action'] ?? 'log';
                                        $badge = match ($actionName) {
                                            'create'        => 'success',
                                            'update', 'update_settings' => 'primary',
                                            'transfer'      => 'primary',
                                            'assign'        => 'info',
                                            'return', 'clearance_return' => 'warning',
                                            'dispose_asset', 'clear_audit_logs', 'delete' => 'danger',
                                            default         => 'secondary',
                                        };
                                        ?>
                                        <span class="badge text-bg-<?= $badge ?> text-capitalize"><?= e(str_replace('_', ' ', $actionName)) ?></span>
                                    </td>
                                    <td>
                                        <?php if ($entType !== ''): ?>
                                            <div class="d-flex flex-wrap align-items-center gap-1">
                                                <span class="badge text-bg-dark text-uppercase font-monospace"><?= e($entType) ?></span>
                                                <?php if ($entId !== null): ?>
                                                    <span class="badge text-bg-light border font-monospace">#<?= $entId ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ($resolved): ?>
                                                <div class="small mt-1">
                                                    <a href="<?= e($resolved['url']) ?>" class="fw-semibold text-decoration-none"><?= e($resolved['label']) ?></a>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-secondary">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($metaItems)): ?>
                                            <div class="d-flex flex-wrap gap-1">
                                                <?php foreach ($metaItems as $item): ?>
                                                    <span class="badge text-bg-light border text-dark fw-normal text-wrap text-start">
                                                        <strong class="text-secondary"><?= e($item['key']) ?>:</strong> <?= e($item['val']) ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-secondary small">No extra metadata recorded</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-monospace small text-secondary text-nowrap"><?= e($l['ip_address'] ?? '127.0.0.1') ?></td>
                                    <td class="text-end text-nowrap">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-secondary inspect-audit-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#inspectAuditModal"
                                            data-id="<?= (int)($l['id'] ?? 0) ?>"
                                            data-time="<?= e($l['created_at'] ?? '') ?>"
                                            data-actor="<?= e(($l['user_name'] ?? 'System') . (!empty($l['user_email']) ? ' (' . $l['user_email'] . ')' : '')) ?>"
                                            data-action="<?= e(ucwords(str_replace('_', ' ', $actionName))) ?>"
                                            data-target="<?= e(strtoupper($entType) . ($entId !== null ? ' #' . $entId : '') . ($resolved ? ' — ' . $resolved['label'] : '')) ?>"
                                            data-ip="<?= e($l['ip_address'] ?? '127.0.0.1') ?>"
                                            data-json="<?= e($prettyJson !== '' ? $prettyJson : '{}') ?>">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <?php if ($totalPages > 1): ?>
                    <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small text-secondary">
                            Page <strong><?= $currentPage ?></strong> of <strong><?= $totalPages ?></strong>
                        </div>
                        <nav aria-label="Audit log pagination">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('audit-logs', array_merge($baseFilterParams, ['p' => max(1, $currentPage - 1)]))) ?>">Previous</a>
                                </li>
                                <?php
                                $startPage = max(1, $currentPage - 2);
                                $endPage   = min($totalPages, $currentPage + 2);
                                for ($pg = $startPage; $pg <= $endPage; $pg++):
                                ?>
                                    <li class="page-item <?= $pg === $currentPage ? 'active' : '' ?>">
                                        <a class="page-link" href="<?= e(url('audit-logs', array_merge($baseFilterParams, ['p' => $pg]))) ?>"><?= $pg ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                    <a class="page-link" href="<?= e(url('audit-logs', array_merge($baseFilterParams, ['p' => min($totalPages, $currentPage + 1)]))) ?>">Next</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Inspect Full Event Modal -->
            <div class="modal fade" id="inspectAuditModal" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Audit Event #<span id="audModalId"></span></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <ul class="list-group list-group-flush small mb-3">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Timestamp (<?= e(tz_label()) ?>)</span>
                                    <span class="font-monospace fw-semibold" id="audModalTime"></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Actor</span>
                                    <span class="fw-semibold" id="audModalActor"></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Action</span>
                                    <span class="badge text-bg-dark" id="audModalAction"></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Target</span>
                                    <span class="fw-semibold text-end" id="audModalTarget"></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Source IP</span>
                                    <span class="font-monospace" id="audModalIp"></span>
                                </li>
                            </ul>
                            <label class="form-label small fw-bold">Raw Metadata Payload</label>
                            <pre class="bg-light border rounded p-2 small mb-0" style="max-height: 220px; overflow-y: auto;"><code id="audModalJson"></code></pre>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($isSuperAdmin): ?>
                <!-- Super Admin Clear Audit Log Modal -->
                <div class="modal fade" id="clearAuditModal" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle me-1"></i> Clear Audit Trail Logs</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <form method="post" action="<?= url('audit-logs-clear') ?>" onsubmit="return confirm('This action permanently deletes selected audit records and logs this purge event. Continue?');">
                                <div class="modal-body">
                                    <?= csrf_field() ?>
                                    <p class="small text-secondary">
                                        As a <strong>Super Admin</strong>, you can archive/clear historical audit records. Recommend exporting a CSV backup first.
                                    </p>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Retention / Purge Scope</label>
                                        <select class="form-select" name="clear_scope">
                                            <option value="older_90">Delete entries older than 90 days</option>
                                            <option value="older_30">Delete entries older than 30 days</option>
                                            <option value="all">Purge ALL audit log entries</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-danger">Confirm Purge</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <script>
                document.querySelectorAll('.inspect-audit-btn').forEach(btn => {
                    btn.addEventListener('click', function() {
                        document.getElementById('audModalId').textContent = this.dataset.id || '';
                        document.getElementById('audModalTime').textContent = this.dataset.time || '';
                        document.getElementById('audModalActor').textContent = this.dataset.actor || '';
                        document.getElementById('audModalAction').textContent = this.dataset.action || '';
                        document.getElementById('audModalTarget').textContent = this.dataset.target || '—';
                        document.getElementById('audModalIp').textContent = this.dataset.ip || '';
                        document.getElementById('audModalJson').textContent = this.dataset.json || '{}';
                    });
                });
            </script>
<?php });
    }
}
