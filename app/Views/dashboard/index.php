<?php

/** @var array<string, int> $counts */
/** @var int $damagedCount */
/** @var float $totalFleetValue */
/** @var float|null $totalInitialCost */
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

use App\Auth;
use App\Controllers\SettingsController;

$counts          = $counts ?? ['all' => 0, 'available' => 0, 'assigned' => 0, 'maintenance' => 0, 'retired' => 0, 'missing' => 0];
$damagedCount    = (int)($damagedCount ?? 0);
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
$orgPrefix       = SettingsController::getIdPrefix();
$currentUser     = Auth::user() ?? [];

// Granular RBAC Permission Flags
$canDashboardView = Auth::can('dashboard.view');
$canAssetsView    = Auth::can('assets.view') || Auth::can('assets.manage');
$canAssetsManage  = Auth::can('assets.manage');
$canAssignments   = Auth::can('assignments.manage');
$canAllocations   = Auth::can('allocations.manage');
$canTransfers     = Auth::can('transfers.manage');
$canProcView      = Auth::can('procurement.view') || Auth::can('procurement.manage');
$canProcManage    = Auth::can('procurement.manage');
$canExpenses      = Auth::can('expenses.manage');
$canWarranties    = Auth::can('warranties.manage');
$canAudit         = Auth::can('inventory.audit');
$canDirectory     = Auth::can('directory.view') || Auth::can('directory.manage');
$canReports       = Auth::can('reports.export');
$canFleetValue    = $canDashboardView && ($canProcView || $canReports || Auth::can('settings.manage'));

// Filter Action Items & Watchlist alerts strictly by module permission
$visibleAlerts = array_values(array_filter($alerts, static function (array $alt) use ($canWarranties, $canAssignments, $canAudit): bool {
    $cat = strtolower(trim((string)($alt['category'] ?? '')));
    return match ($cat) {
        'warranty'    => $canWarranties,
        'offboarding' => $canAssignments,
        'audit'       => $canAudit,
        default       => false,
    };
}));

$resolveCatVisual = static function (string $name): array {
    $n = strtolower(trim($name));
    return match (true) {
        str_contains($n, 'laptop') || str_contains($n, 'macbook')   => ['icon' => 'bi-laptop',           'bg' => '#eef2ff', 'fg' => '#4338ca'],
        str_contains($n, 'desktop') || str_contains($n, 'pc')       => ['icon' => 'bi-pc-display',       'bg' => '#f0fdf4', 'fg' => '#15803d'],
        str_contains($n, 'monitor') || str_contains($n, 'display')  => ['icon' => 'bi-display',          'bg' => '#ecfeff', 'fg' => '#0e7490'],
        str_contains($n, 'headphone') || str_contains($n, 'headset') => ['icon' => 'bi-headphones',       'bg' => '#fdf4ff', 'fg' => '#a21caf'],
        str_contains($n, 'keyboard') || str_contains($n, 'mouse')   => ['icon' => 'bi-keyboard',         'bg' => '#fffbeb', 'fg' => '#b45309'],
        str_contains($n, 'camera') || str_contains($n, 'webcam')    => ['icon' => 'bi-camera-video',     'bg' => '#fef2f2', 'fg' => '#b91c1c'],
        str_contains($n, 'tv') || str_contains($n, 'screen')        => ['icon' => 'bi-tv',               'bg' => '#f5f3ff', 'fg' => '#6d28d9'],
        str_contains($n, 'phone') || str_contains($n, 'mobile') || str_contains($n, 'tablet') => ['icon' => 'bi-phone', 'bg' => '#eff6ff', 'fg' => '#1d4ed8'],
        str_contains($n, 'printer') || str_contains($n, 'scanner')  => ['icon' => 'bi-printer',          'bg' => '#f8fafc', 'fg' => '#334155'],
        str_contains($n, 'network') || str_contains($n, 'router') || str_contains($n, 'switch') => ['icon' => 'bi-router', 'bg' => '#ecfdf5', 'fg' => '#047857'],
        default                                                     => ['icon' => 'bi-cpu',              'bg' => '#f1f5f9', 'fg' => '#475569'],
    };
};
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

    .cat-icon-badge {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.05rem;
        flex-shrink: 0;
    }

    .cat-grid-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
    }

    .cat-grid-card:hover {
        transform: translateY(-2px);
        border-color: #94a3b8;
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }

    .cat-mini-metric {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 6px 4px;
        border-radius: 8px;
        background: #f8fafc;
        border: 1px solid #f1f5f9;
        text-decoration: none;
        transition: background 0.12s ease, border-color 0.12s ease;
    }

    a.cat-mini-metric:hover {
        background: #eef2ff;
        border-color: #c7d2fe;
    }

    .cat-stat-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 36px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 700;
        text-decoration: none;
        transition: transform 0.12s ease, opacity 0.12s ease;
    }

    a.cat-stat-pill:hover {
        transform: scale(1.06);
        opacity: 0.92;
    }

    .cat-stacked-bar {
        height: 7px;
        border-radius: 999px;
        background: #e2e8f0;
        overflow: hidden;
        display: flex;
        min-width: 90px;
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
            <i class="bi bi-shield-check text-primary me-1"></i> Role: <strong><?= e((string)($currentUser['role'] ?? 'Operator')) ?></strong>
        </span>
        <span class="small text-secondary">
            Timezone: <strong><?= e(app_timezone()) ?></strong>
        </span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canDashboardView && $canAssetsView): ?>
            <a href="<?= url('assets', ['status' => 'maintenance']) ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                Damaged: <strong class="text-danger"><?= $damagedCount ?></strong> &middot;
                Retired: <strong><?= $counts['retired'] ?></strong> &middot;
                Missing: <strong><?= $counts['missing'] ?></strong>
            </a>
        <?php endif; ?>

        <?php if ($canAssetsManage): ?>
            <a href="<?= url('asset-create') ?>" class="btn btn-sm btn-primary rounded-pill px-3">
                <i class="bi bi-plus-lg me-1"></i> Register Asset
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($canDashboardView): ?>
    <!-- 1. Executive Dark KPI Cards (Shown only to roles with `dashboard.view`) -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 <?= $canFleetValue ? 'col-xl-3' : 'col-xl-4' ?>">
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

        <div class="col-12 col-sm-6 <?= $canFleetValue ? 'col-xl-3' : 'col-xl-4' ?>">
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

        <div class="col-12 col-sm-6 <?= $canFleetValue ? 'col-xl-3' : 'col-xl-4' ?>">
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

        <?php if ($canFleetValue): ?>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card kpi-hero-card variant-amber shadow-sm h-100">
                    <div class="card-body p-3 p-md-4">
                        <div class="small text-white-50 fw-semibold mb-1">Active Fleet Net Book Value</div>
                        <div class="fs-2 fw-bold mb-2 text-truncate"><?= e($baseCurrency) ?> <?= number_format($totalFleetValue, 0) ?></div>
                        <div class="d-flex justify-content-between small text-white-50 mb-1">
                            <span>Initial Cost: <?= e($baseCurrency) ?> <?= number_format($totalInitialCost ?? $totalFleetValue, 0) ?></span>
                            <span>Maint./Miss: <?= $counts['maintenance'] + $counts['missing'] ?></span>
                        </div>
                        <div class="kpi-progress">
                            <div class="kpi-progress-bar" style="width: <?= max(6, $maintenancePct) ?>%; background: #fbbf24;"></div>
                        </div>
                        <i class="bi bi-currency-dollar kpi-hero-icon"></i>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- 2. Interactive Category-Wise Stock & Lifecycle Matrix -->
    <div class="card modern-card shadow-sm mb-4">
        <div class="card-header bg-white py-3 px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="mb-0 fw-bold text-dark">
                    <i class="bi bi-grid-3x3-gap-fill text-primary me-1"></i> Hardware Stock &amp; Status by Category
                </h6>
                <small class="text-secondary">
                    <?php if ($canAssetsView && $canAssetsManage): ?>
                        Click any count to drill into filtered assets, or use <strong>+</strong> to register stock
                    <?php elseif ($canAssetsView): ?>
                        Click any count to drill into filtered assets
                    <?php else: ?>
                        Executive fleet stock summary by category
                    <?php endif; ?>
                </small>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="text" id="dashCategorySearch" class="form-control form-control-sm" style="width: 185px;" placeholder="Filter category...">
                <div class="btn-group btn-group-sm" role="group" aria-label="Category view mode">
                    <button type="button" class="btn btn-outline-primary active" id="btnCatViewCards" onclick="setCatViewMode('cards')">
                        <i class="bi bi-grid-fill me-1"></i> Cards
                    </button>
                    <button type="button" class="btn btn-outline-primary" id="btnCatViewTable" onclick="setCatViewMode('table')">
                        <i class="bi bi-table me-1"></i> Table
                    </button>
                </div>
            </div>
        </div>

        <?php if (empty($catRows)): ?>
            <div class="card-body text-center text-secondary py-4">No asset categories configured yet.</div>
        <?php else: ?>
            <?php
            $sumTotal   = 0;
            $sumAvail   = 0;
            $sumAssign  = 0;
            $sumMaint   = 0;
            $sumDamaged = 0;
            $sumOther   = 0;
            foreach ($catRows as $cr) {
                $sumTotal   += (int)$cr['cnt'];
                $sumAvail   += (int)$cr['available_cnt'];
                $sumAssign  += (int)$cr['assigned_cnt'];
                $sumMaint   += (int)$cr['maintenance_cnt'];
                $sumDamaged += (int)$cr['damaged_cnt'];
                $sumOther   += (int)$cr['retired_missing_cnt'];
            }
            ?>

            <!-- VIEW A: Visual Category Cards Grid -->
            <div class="card-body p-3 px-md-4" id="catCardsContainer">
                <div class="row g-3">
                    <?php foreach ($catRows as $cr): ?>
                        <?php
                        $catId   = (int)$cr['id'];
                        $tot     = (int)$cr['cnt'];
                        $avail   = (int)$cr['available_cnt'];
                        $assign  = (int)$cr['assigned_cnt'];
                        $maint   = (int)$cr['maintenance_cnt'];
                        $damaged = (int)$cr['damaged_cnt'];
                        $other   = (int)$cr['retired_missing_cnt'];
                        $vis     = $resolveCatVisual((string)$cr['name']);

                        $denom     = max(1, $tot);
                        $pctAvail  = round(($avail / $denom) * 100, 1);
                        $pctAssign = round(($assign / $denom) * 100, 1);
                        $pctMaint  = round(($maint / $denom) * 100, 1);
                        $pctOther  = max(0, 100 - ($pctAvail + $pctAssign + $pctMaint));

                        $branchChips = [];
                        if (!empty($cr['branch_mix'])) {
                            foreach (explode('|', (string)$cr['branch_mix']) as $pair) {
                                [$bCode, $bVal] = array_pad(explode(':', $pair, 2), 2, '0');
                                $branchChips[]  = $bCode . ': ' . $bVal;
                            }
                        }
                        ?>
                        <div class="col-12 col-sm-6 col-lg-4 col-xl-3 dash-cat-item" data-name="<?= e(strtolower((string)$cr['name'])) ?>">
                            <div class="cat-grid-card p-3 h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <span class="cat-icon-badge" style="background: <?= e($vis['bg']) ?>; color: <?= e($vis['fg']) ?>;">
                                                <i class="bi <?= e($vis['icon']) ?>"></i>
                                            </span>
                                            <div class="min-w-0">
                                                <?php if ($canAssetsView): ?>
                                                    <a href="<?= url('assets', ['category_id' => $catId]) ?>" class="fw-bold text-dark text-decoration-none d-block text-truncate">
                                                        <?= e($cr['name']) ?>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="fw-bold text-dark d-block text-truncate"><?= e($cr['name']) ?></span>
                                                <?php endif; ?>
                                                <div class="small text-secondary">
                                                    <?= !empty($branchChips) ? e(implode(' · ', $branchChips)) : 'No units yet' ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                            <?php if ($tot === 0): ?>
                                                <span class="badge text-bg-light border text-secondary">Empty</span>
                                            <?php elseif ($avail === 0): ?>
                                                <span class="badge text-bg-danger-subtle text-danger-emphasis border border-danger-subtle">0 Stock</span>
                                            <?php elseif ($avail <= 2): ?>
                                                <span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle">Low Stock</span>
                                            <?php else: ?>
                                                <span class="badge text-bg-success-subtle text-success-emphasis border border-success-subtle">In Stock</span>
                                            <?php endif; ?>
                                            <?php if ($canAssetsManage): ?>
                                                <a href="<?= url('asset-create', ['category_id' => $catId]) ?>" class="btn btn-sm btn-light border py-0 px-1.5" title="Register new <?= e($cr['name']) ?>">
                                                    <i class="bi bi-plus"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="row g-1 my-2">
                                        <div class="col-3">
                                            <?php if ($canAssetsView): ?>
                                                <a href="<?= url('assets', ['category_id' => $catId]) ?>" class="cat-mini-metric">
                                                    <span class="fw-bold text-dark"><?= $tot ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">Total</span>
                                                </a>
                                            <?php else: ?>
                                                <div class="cat-mini-metric">
                                                    <span class="fw-bold text-dark"><?= $tot ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">Total</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-3">
                                            <?php if ($canAssetsView): ?>
                                                <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'available']) ?>" class="cat-mini-metric">
                                                    <span class="fw-bold <?= $avail > 0 ? 'text-success' : 'text-secondary' ?>"><?= $avail ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">In Stock</span>
                                                </a>
                                            <?php else: ?>
                                                <div class="cat-mini-metric">
                                                    <span class="fw-bold <?= $avail > 0 ? 'text-success' : 'text-secondary' ?>"><?= $avail ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">In Stock</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-3">
                                            <?php if ($canAssetsView): ?>
                                                <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'assigned']) ?>" class="cat-mini-metric">
                                                    <span class="fw-bold <?= $assign > 0 ? 'text-primary' : 'text-secondary' ?>"><?= $assign ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">Assigned</span>
                                                </a>
                                            <?php else: ?>
                                                <div class="cat-mini-metric">
                                                    <span class="fw-bold <?= $assign > 0 ? 'text-primary' : 'text-secondary' ?>"><?= $assign ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">Assigned</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-3">
                                            <?php if ($canAssetsView): ?>
                                                <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'maintenance']) ?>" class="cat-mini-metric">
                                                    <span class="fw-bold <?= ($maint + $damaged) > 0 ? 'text-danger' : 'text-secondary' ?>"><?= $maint + $damaged ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">Repair/Dmg</span>
                                                </a>
                                            <?php else: ?>
                                                <div class="cat-mini-metric">
                                                    <span class="fw-bold <?= ($maint + $damaged) > 0 ? 'text-danger' : 'text-secondary' ?>"><?= $maint + $damaged ?></span>
                                                    <span class="text-secondary" style="font-size: 0.68rem;">Repair/Dmg</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="pt-1">
                                    <div class="cat-stacked-bar w-100" title="In Stock: <?= $avail ?> | Assigned: <?= $assign ?> | Repair: <?= $maint ?> | Retired/Missing: <?= $other ?>">
                                        <?php if ($avail > 0): ?><div style="width: <?= $pctAvail ?>%; background: #10b981;"></div><?php endif; ?>
                                        <?php if ($assign > 0): ?><div style="width: <?= $pctAssign ?>%; background: #4f46e5;"></div><?php endif; ?>
                                        <?php if ($maint > 0): ?><div style="width: <?= $pctMaint ?>%; background: #f59e0b;"></div><?php endif; ?>
                                        <?php if ($other > 0): ?><div style="width: <?= $pctOther ?>%; background: #94a3b8;"></div><?php endif; ?>
                                    </div>
                                    <div class="d-flex justify-content-between mt-1" style="font-size: 0.7rem;">
                                        <span class="text-secondary"><?= $tot > 0 ? (int)round(($assign / $tot) * 100) : 0 ?>% deployed</span>
                                        <?php if ($damaged > 0): ?>
                                            <span class="text-danger fw-semibold"><?= $damaged ?> damaged</span>
                                        <?php elseif ($other > 0): ?>
                                            <span class="text-secondary"><?= $other ?> retired/missing</span>
                                        <?php else: ?>
                                            <span class="text-success">Healthy condition</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- VIEW B: Compact Matrix Table -->
            <div class="table-responsive d-none" id="catTableContainer">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3 ps-md-4">Asset Category</th>
                            <th class="text-center">Total Fleet</th>
                            <th class="text-center">In Stock (Available)</th>
                            <th class="text-center">Assigned</th>
                            <th class="text-center">In Repair / Maint.</th>
                            <th class="text-center">Damaged Condition</th>
                            <th class="text-center">Retired / Missing</th>
                            <th class="pe-3 pe-md-4" style="min-width: 140px;">Allocation Mix</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($catRows as $cr): ?>
                            <?php
                            $catId   = (int)$cr['id'];
                            $tot     = (int)$cr['cnt'];
                            $avail   = (int)$cr['available_cnt'];
                            $assign  = (int)$cr['assigned_cnt'];
                            $maint   = (int)$cr['maintenance_cnt'];
                            $damaged = (int)$cr['damaged_cnt'];
                            $other   = (int)$cr['retired_missing_cnt'];
                            $vis     = $resolveCatVisual((string)$cr['name']);

                            $denom     = max(1, $tot);
                            $pctAvail  = round(($avail / $denom) * 100, 1);
                            $pctAssign = round(($assign / $denom) * 100, 1);
                            $pctMaint  = round(($maint / $denom) * 100, 1);
                            $pctOther  = max(0, 100 - ($pctAvail + $pctAssign + $pctMaint));
                            ?>
                            <tr class="dash-cat-row" data-name="<?= e(strtolower((string)$cr['name'])) ?>">
                                <td class="ps-3 ps-md-4">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="cat-icon-badge" style="width: 30px; height: 30px; font-size: 0.9rem; background: <?= e($vis['bg']) ?>; color: <?= e($vis['fg']) ?>;">
                                            <i class="bi <?= e($vis['icon']) ?>"></i>
                                        </span>
                                        <?php if ($canAssetsView): ?>
                                            <a href="<?= url('assets', ['category_id' => $catId]) ?>" class="fw-bold text-dark text-decoration-none">
                                                <?= e($cr['name']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="fw-bold text-dark"><?= e($cr['name']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <?php if ($canAssetsView): ?>
                                        <a href="<?= url('assets', ['category_id' => $catId]) ?>" class="cat-stat-pill bg-dark-subtle text-dark border">
                                            <?= number_format($tot) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="cat-stat-pill bg-dark-subtle text-dark border"><?= number_format($tot) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($avail > 0): ?>
                                        <?php if ($canAssetsView): ?>
                                            <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'available']) ?>" class="cat-stat-pill bg-success-subtle text-success-emphasis border border-success-subtle">
                                                <?= number_format($avail) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="cat-stat-pill bg-success-subtle text-success-emphasis border border-success-subtle"><?= number_format($avail) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary small">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($assign > 0): ?>
                                        <?php if ($canAssetsView): ?>
                                            <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'assigned']) ?>" class="cat-stat-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                                                <?= number_format($assign) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="cat-stat-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= number_format($assign) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary small">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($maint > 0): ?>
                                        <?php if ($canAssetsView): ?>
                                            <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'maintenance']) ?>" class="cat-stat-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                <?= number_format($maint) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="cat-stat-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle"><?= number_format($maint) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary small">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($damaged > 0): ?>
                                        <?php if ($canWarranties): ?>
                                            <a href="<?= url('maintenance') ?>" class="cat-stat-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle">
                                                <?= number_format($damaged) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="cat-stat-pill bg-danger-subtle text-danger-emphasis border border-danger-subtle"><?= number_format($damaged) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary small">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($other > 0): ?>
                                        <?php if ($canAssetsView): ?>
                                            <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'retired']) ?>" class="cat-stat-pill bg-secondary-subtle text-secondary-emphasis border">
                                                <?= number_format($other) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="cat-stat-pill bg-secondary-subtle text-secondary-emphasis border"><?= number_format($other) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary small">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-3 pe-md-4">
                                    <div class="cat-stacked-bar">
                                        <?php if ($avail > 0): ?><div style="width: <?= $pctAvail ?>%; background: #10b981;"></div><?php endif; ?>
                                        <?php if ($assign > 0): ?><div style="width: <?= $pctAssign ?>%; background: #4f46e5;"></div><?php endif; ?>
                                        <?php if ($maint > 0): ?><div style="width: <?= $pctMaint ?>%; background: #f59e0b;"></div><?php endif; ?>
                                        <?php if ($other > 0): ?><div style="width: <?= $pctOther ?>%; background: #94a3b8;"></div><?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Shared Summary Footer Bar -->
            <div class="card-footer bg-light py-2.5 px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                <div class="d-flex flex-wrap gap-3">
                    <span><strong>Total Fleet:</strong> <?= number_format($sumTotal) ?></span>
                    <span class="text-success"><strong>In Stock:</strong> <?= number_format($sumAvail) ?></span>
                    <span class="text-primary"><strong>Assigned:</strong> <?= number_format($sumAssign) ?></span>
                    <span class="text-warning-emphasis"><strong>In Repair:</strong> <?= number_format($sumMaint) ?></span>
                    <span class="text-danger"><strong>Damaged:</strong> <?= number_format($sumDamaged) ?></span>
                    <span class="text-secondary"><strong>Retired/Missing:</strong> <?= number_format($sumOther) ?></span>
                </div>
                <div class="d-flex align-items-center gap-3 text-secondary">
                    <span><i class="bi bi-circle-fill text-success me-1" style="font-size: 0.55rem;"></i>Available</span>
                    <span><i class="bi bi-circle-fill text-primary me-1" style="font-size: 0.55rem;"></i>Assigned</span>
                    <span><i class="bi bi-circle-fill text-warning me-1" style="font-size: 0.55rem;"></i>Repair</span>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- 3. Interactive Analytics Overview Chart -->
    <div class="card modern-card shadow-sm mb-4">
        <div class="card-header bg-white border-0 pt-3 px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="mb-0 fw-bold text-dark">Fleet Overview &amp; Distribution</h6>
                <small class="text-secondary" id="chartSubtitle">Category breakdown by Available, Assigned &amp; Maintenance status</small>
            </div>
            <select class="form-select form-select-sm" id="dashboardChartMode" style="width: auto; min-width: 220px;" onchange="switchDashboardChart(this.value)">
                <option value="category_status">Category Stock vs. Assigned</option>
                <option value="monthly">Assets Added (12 Months)</option>
                <option value="branch">Assets by Branch</option>
            </select>
        </div>
        <div class="card-body px-3 px-md-4 pb-3">
            <div style="height: 235px; width: 100%;">
                <canvas id="fleetOverviewChart"></canvas>
            </div>
        </div>
    </div>
<?php else: ?>
    <!-- Zero-Trust Workspace Banner for Roles Without `dashboard.view` -->
    <div class="card modern-card shadow-sm mb-4 border-primary-subtle">
        <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold text-dark mb-1">Welcome, <?= e((string)($currentUser['name'] ?? 'Operator')) ?></h5>
                <p class="text-secondary small mb-0">
                    Executive fleet inventory metrics and financial valuations are restricted for your role (<strong><?= e((string)($currentUser['role'] ?? 'Operator')) ?></strong>). Use your authorized module shortcuts below.
                </p>
            </div>
            <a href="<?= url('notifications') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                <i class="bi bi-bell me-1"></i> Open Notification Center
            </a>
        </div>
    </div>
<?php endif; ?>

<!-- 4. Split Action Queue / Watchlist & Permission-Scoped Operations -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-7">
        <div class="card modern-card shadow-sm h-100">
            <div class="card-header bg-white py-3 px-3 px-md-4 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold">Action Items &amp; Watchlist</span>
                    <span class="badge rounded-pill text-bg-<?= empty($visibleAlerts) ? 'success' : 'warning' ?>"><?= count($visibleAlerts) ?></span>
                </div>
                <a href="<?= url('notifications') ?>" class="small text-decoration-none fw-semibold">Notification Center <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($visibleAlerts)): ?>
                    <div class="p-4 text-center text-secondary">
                        <i class="bi bi-shield-check fs-3 text-success d-block mb-1"></i>
                        No watchlist alerts require action under your assigned role permissions.
                    </div>
                <?php else: ?>
                    <?php foreach (array_slice($visibleAlerts, 0, 5) as $alt): ?>
                        <?php
                        $altCat  = strtolower(trim((string)($alt['category'] ?? '')));
                        $canLink = ($altCat === 'warranty' && $canAssetsView)
                            || ($altCat === 'offboarding' && $canAssignments)
                            || ($altCat === 'audit' && $canAudit);
                        ?>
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
                            <?php if ($canLink): ?>
                                <a href="<?= e($alt['link']) ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3">Review</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card modern-card shadow-sm h-100">
            <div class="card-header bg-white py-3 px-3 px-md-4 fw-bold">Authorized Operations &amp; Workflows</div>
            <div class="card-body p-3 px-md-4 d-grid gap-2">
                <?php $hasAnyTile = false; ?>

                <?php if ($canAssetsManage): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('asset-create') ?>">
                        <i class="bi bi-plus-circle-fill bg-primary-subtle text-primary"></i>
                        <div>
                            <div>Register New Hardware</div>
                            <div class="small text-secondary fw-normal">Auto-generate <?= e($orgPrefix) ?> tag &amp; barcode</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canAssetsView && !$canAssetsManage): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('assets') ?>">
                        <i class="bi bi-laptop-fill bg-primary-subtle text-primary"></i>
                        <div>
                            <div>Browse Asset Register</div>
                            <div class="small text-secondary fw-normal">Inspect hardware inventory &amp; lifecycle status</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canAssignments): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('assignments') ?>">
                        <i class="bi bi-person-badge-fill text-primary" style="background:#e0e7ff;"></i>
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
                <?php endif; ?>

                <?php if ($canAllocations): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('allocation-forms') ?>">
                        <i class="bi bi-file-earmark-check-fill bg-info-subtle text-info-emphasis"></i>
                        <div>
                            <div>Allocation &amp; Sign-Off Forms</div>
                            <div class="small text-secondary fw-normal">Issue custody certificates &amp; digital sign-offs</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canTransfers): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('transfers') ?>">
                        <i class="bi bi-truck bg-warning-subtle text-warning-emphasis"></i>
                        <div>
                            <div>Branch Transfers</div>
                            <div class="small text-secondary fw-normal">Relocate hardware between branch offices</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canProcView): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('quote-proposals') ?>">
                        <i class="bi bi-kanban-fill bg-primary-subtle text-primary"></i>
                        <div>
                            <div>Quote Comparisons</div>
                            <div class="small text-secondary fw-normal">Review vendor proposals &amp; pricing matrices</div>
                        </div>
                    </a>
                    <a class="quick-tile" href="<?= url('work-orders') ?>">
                        <i class="bi bi-file-earmark-richtext-fill bg-info-subtle text-info-emphasis"></i>
                        <div>
                            <div>Vendor Work Orders</div>
                            <div class="small text-secondary fw-normal">View &amp; manage vendor work orders</div>
                        </div>
                    </a>
                    <a class="quick-tile" href="<?= url('purchases') ?>">
                        <i class="bi bi-cart-check-fill bg-success-subtle text-success"></i>
                        <div>
                            <div>Procurement &amp; Purchase Orders</div>
                            <div class="small text-secondary fw-normal">Track purchase orders &amp; vendor deliveries</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canProcView || $canExpenses): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('requisitions-expenses') ?>">
                        <i class="bi bi-receipt-cutoff bg-warning-subtle text-warning-emphasis"></i>
                        <div>
                            <div>Requisitions &amp; Expenses</div>
                            <div class="small text-secondary fw-normal">Manage purchase requisitions &amp; expense claims</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canWarranties): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('warranties') ?>">
                        <i class="bi bi-shield-check bg-success-subtle text-success"></i>
                        <div>
                            <div>Warranties &amp; Maintenance</div>
                            <div class="small text-secondary fw-normal">Track OEM warranty coverage &amp; repairs</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canAudit): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('inventory') ?>">
                        <i class="bi bi-clipboard-check-fill bg-primary-subtle text-primary"></i>
                        <div>
                            <div>Audit Sessions</div>
                            <div class="small text-secondary fw-normal">Conduct physical floor verification audits</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canDirectory): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('employees') ?>">
                        <i class="bi bi-people-fill bg-secondary-subtle text-dark"></i>
                        <div>
                            <div>Corporate Directory</div>
                            <div class="small text-secondary fw-normal">View employees, branches &amp; vendors</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if ($canReports): ?>
                    <?php $hasAnyTile = true; ?>
                    <a class="quick-tile" href="<?= url('reports') ?>">
                        <i class="bi bi-bar-chart-line-fill bg-success-subtle text-success"></i>
                        <div>
                            <div>Custom Reports &amp; Bulk Labels</div>
                            <div class="small text-secondary fw-normal">Export PDF/CSV or print QR sticker sheets</div>
                        </div>
                    </a>
                <?php endif; ?>

                <?php if (!$hasAnyTile): ?>
                    <a class="quick-tile" href="<?= url('notifications') ?>">
                        <i class="bi bi-bell-fill bg-primary-subtle text-primary"></i>
                        <div>
                            <div>Notification Center</div>
                            <div class="small text-secondary fw-normal">View alerts and inbox updates</div>
                        </div>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- 5. Modernized Recently Registered Assets Table (Shown only when `dashboard.view` AND `assets.view` are granted) -->
<?php if ($canDashboardView && $canAssetsView): ?>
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
                        $costDisp = ($canFleetValue && $r['unit_cost'] !== null && (float)$r['unit_cost'] > 0)
                            ? ($r['currency'] ?? $baseCurrency) . ' ' . number_format((float)$r['unit_cost'], 2)
                            : 'Restricted';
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
                                    data-label-url="<?= e($canReports ? url('label', ['id' => $r['id']]) : '') ?>">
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
                <?php if ($canReports): ?>
                    <a href="#" id="qpLabelLink" target="_blank" class="btn btn-outline-secondary">
                        <i class="bi bi-upc-scan me-1"></i> Print Asset Sticker
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ($canDashboardView): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
        (function() {
            window.setCatViewMode = function(mode) {
                const cardsBox = document.getElementById('catCardsContainer');
                const tableBox = document.getElementById('catTableContainer');
                const btnCards = document.getElementById('btnCatViewCards');
                const btnTable = document.getElementById('btnCatViewTable');
                if (!cardsBox || !tableBox) return;

                if (mode === 'table') {
                    cardsBox.classList.add('d-none');
                    tableBox.classList.remove('d-none');
                    btnCards.classList.remove('active');
                    btnTable.classList.add('active');
                } else {
                    tableBox.classList.add('d-none');
                    cardsBox.classList.remove('d-none');
                    btnTable.classList.remove('active');
                    btnCards.classList.add('active');
                }
            };

            const catSearchInput = document.getElementById('dashCategorySearch');
            if (catSearchInput) {
                catSearchInput.addEventListener('input', function() {
                    const term = catSearchInput.value.trim().toLowerCase();
                    document.querySelectorAll('.dash-cat-item, .dash-cat-row').forEach(el => {
                        const hay = el.dataset.name || '';
                        el.classList.toggle('d-none', term !== '' && !hay.includes(term));
                    });
                });
            }

            const catLabels = <?= json_encode(array_column($catRows, 'name')) ?>;
            const catAvail = <?= json_encode(array_map('intval', array_column($catRows, 'available_cnt'))) ?>;
            const catAssigned = <?= json_encode(array_map('intval', array_column($catRows, 'assigned_cnt'))) ?>;
            const catMaint = <?= json_encode(array_map('intval', array_column($catRows, 'maintenance_cnt'))) ?>;

            const modes = {
                category_status: {
                    subtitle: 'Category breakdown by Available, Assigned & Maintenance status',
                    labels: catLabels,
                    stacked: true,
                    showLegend: true,
                    datasets: [{
                            label: 'In Stock (Available)',
                            data: catAvail,
                            backgroundColor: '#10b981',
                            borderRadius: 4,
                            maxBarThickness: 42
                        },
                        {
                            label: 'Assigned',
                            data: catAssigned,
                            backgroundColor: '#4f46e5',
                            borderRadius: 4,
                            maxBarThickness: 42
                        },
                        {
                            label: 'In Repair / Maint.',
                            data: catMaint,
                            backgroundColor: '#f59e0b',
                            borderRadius: 4,
                            maxBarThickness: 42
                        }
                    ]
                },
                monthly: {
                    subtitle: 'Monthly asset registrations over the past 12 months',
                    labels: <?= json_encode($monthLabels) ?>,
                    stacked: false,
                    showLegend: false,
                    datasets: [{
                        label: 'Assets Added',
                        data: <?= json_encode(array_values($monthCounts)) ?>,
                        backgroundColor: '#4f46e5',
                        borderRadius: 6,
                        maxBarThickness: 42
                    }]
                },
                branch: {
                    subtitle: 'Total registered hardware across office locations',
                    labels: <?= json_encode(array_map(static fn($b) => $b['code'] . ' (' . $b['name'] . ')', $branchRows)) ?>,
                    stacked: false,
                    showLegend: false,
                    datasets: [{
                        label: 'Assets in Branch',
                        data: <?= json_encode(array_map('intval', array_column($branchRows, 'cnt'))) ?>,
                        backgroundColor: '#059669',
                        borderRadius: 6,
                        maxBarThickness: 42
                    }]
                }
            };

            const ctx = document.getElementById('fleetOverviewChart');
            let chartInstance = null;

            if (ctx && typeof Chart !== 'undefined') {
                chartInstance = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: modes.category_status.labels,
                        datasets: modes.category_status.datasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: true,
                                position: 'top',
                                labels: {
                                    boxWidth: 12
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                stacked: true,
                                ticks: {
                                    precision: 0,
                                    color: '#64748b'
                                },
                                grid: {
                                    color: '#f1f5f9'
                                }
                            },
                            x: {
                                stacked: true,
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
                const cfg = modes[mode] || modes.category_status;
                document.getElementById('chartSubtitle').textContent = cfg.subtitle;
                if (chartInstance) {
                    chartInstance.data.labels = cfg.labels;
                    chartInstance.data.datasets = cfg.datasets;
                    chartInstance.options.plugins.legend.display = cfg.showLegend;
                    chartInstance.options.scales.x.stacked = cfg.stacked;
                    chartInstance.options.scales.y.stacked = cfg.stacked;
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
                    const labelBtn = document.getElementById('qpLabelLink');
                    if (labelBtn) {
                        labelBtn.href = this.dataset.labelUrl || '#';
                    }
                });
            });
        })();
    </script>
<?php endif; ?>