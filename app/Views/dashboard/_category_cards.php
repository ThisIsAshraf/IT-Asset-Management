<!-- VIEW A: Visual Category Cards Grid -->
<div class="card-body p-3 px-md-4" id="catCardsContainer">
    <div class="row g-3">
        <?php foreach ($catRows as $cr): ?>
            <?php
            $catId       = (int)$cr['id'];
            $tot         = (int)$cr['cnt'];
            $avail       = (int)$cr['available_cnt'];
            $assign      = (int)$cr['assigned_cnt'];
            $maint       = (int)$cr['maintenance_cnt'];
            $damaged     = (int)$cr['damaged_cnt'];
            $repairOrDmg = (int)($cr['repair_or_damaged_cnt'] ?? ($maint + $damaged));
            $other       = (int)$cr['retired_missing_cnt'];
            $active      = max(0, $tot - $other);
            $vis         = $resolveCatVisual((string)$cr['name']);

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

            $activeDeployPct = $active > 0 ? (int)round(($assign / $active) * 100) : 0;
            $totalDeployPct  = $tot > 0 ? (int)round(($assign / $tot) * 100) : 0;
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
                                    <div class="small text-secondary text-truncate">
                                        <?= !empty($branchChips) ? implode(' &middot; ', array_map('e', $branchChips)) : 'No units yet' ?>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                <?php if ($tot === 0): ?>
                                    <span class="badge text-bg-light border text-secondary">Empty</span>
                                <?php elseif ($active === 0): ?>
                                    <span class="badge text-bg-secondary-subtle text-secondary-emphasis border">No Active</span>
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

                        <div class="d-flex justify-content-between align-items-center small px-1 mb-1" style="font-size: 0.72rem;">
                            <?php if ($canAssetsView): ?>
                                <a href="<?= url('assets', ['category_id' => $catId]) ?>" class="text-decoration-none text-dark fw-semibold" title="View all <?= $tot ?> <?= e($cr['name']) ?> asset(s)">
                                    Total: <?= number_format($tot) ?>
                                </a>
                            <?php else: ?>
                                <span class="text-dark fw-semibold">Total: <?= number_format($tot) ?></span>
                            <?php endif; ?>
                            <?php if ($tot === 0): ?>
                                <span class="text-secondary">No assets</span>
                            <?php elseif ($other > 0): ?>
                                <span class="text-secondary"><?= number_format($active) ?> active</span>
                            <?php else: ?>
                                <span class="text-success">All active</span>
                            <?php endif; ?>
                        </div>

                        <div class="row g-1 mb-2">
                            <div class="col-3">
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'available']) ?>" class="cat-mini-metric" title="Available in stock pool">
                                        <span class="fw-bold <?= $avail > 0 ? 'text-success' : 'text-secondary' ?>"><?= $avail ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">In Stock</span>
                                    </a>
                                <?php else: ?>
                                    <div class="cat-mini-metric">
                                        <span class="fw-bold <?= $avail > 0 ? 'text-success' : 'text-secondary' ?>"><?= $avail ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">In Stock</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-3">
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'assigned']) ?>" class="cat-mini-metric" title="Assigned to employees">
                                        <span class="fw-bold <?= $assign > 0 ? 'text-primary' : 'text-secondary' ?>"><?= $assign ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">Assigned</span>
                                    </a>
                                <?php else: ?>
                                    <div class="cat-mini-metric">
                                        <span class="fw-bold <?= $assign > 0 ? 'text-primary' : 'text-secondary' ?>"><?= $assign ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">Assigned</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-3">
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'repair_damaged']) ?>" class="cat-mini-metric" title="Active assets in Maintenance or marked Damaged">
                                        <span class="<?= $repairOrDmg > 0 ? 'fw-bold' : 'fw-bold text-secondary' ?>"<?= $repairOrDmg > 0 ? ' style="color: #ca8a04;"' : '' ?>><?= $repairOrDmg ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">Repair</span>
                                    </a>
                                <?php else: ?>
                                    <div class="cat-mini-metric">
                                        <span class="<?= $repairOrDmg > 0 ? 'fw-bold' : 'fw-bold text-secondary' ?>"<?= $repairOrDmg > 0 ? ' style="color: #ca8a04;"' : '' ?>><?= $repairOrDmg ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">Repair</span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-3">
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'retired_missing']) ?>" class="cat-mini-metric" title="Decommissioned (Retired) or Missing assets">
                                        <span class="fw-bold <?= $other > 0 ? 'text-danger' : 'text-secondary' ?>"><?= $other ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">Ret/Miss</span>
                                    </a>
                                <?php else: ?>
                                    <div class="cat-mini-metric">
                                        <span class="fw-bold <?= $other > 0 ? 'text-danger' : 'text-secondary' ?>"><?= $other ?></span>
                                        <span class="text-secondary text-nowrap" style="font-size: 0.65rem;">Ret/Miss</span>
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
                        <div class="d-flex justify-content-between gap-1 mt-1" style="font-size: 0.7rem;">
                            <?php if ($other > 0): ?>
                                <span class="text-secondary" title="<?= $assign ?> assigned of <?= $active ?> active unit(s)"><?= $activeDeployPct ?>% of active</span>
                            <?php else: ?>
                                <span class="text-secondary"><?= $totalDeployPct ?>% deployed</span>
                            <?php endif; ?>

                            <?php if ($damaged > 0): ?>
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'damaged']) ?>" class="text-danger fw-semibold text-decoration-none"><?= $damaged ?> damaged</a>
                                <?php else: ?>
                                    <span class="text-danger fw-semibold"><?= $damaged ?> damaged</span>
                                <?php endif; ?>
                            <?php elseif ($maint > 0): ?>
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'maintenance']) ?>" class="fw-semibold text-decoration-none" style="color: #ca8a04;"><?= $maint ?> in repair</a>
                                <?php else: ?>
                                    <span class="fw-semibold" style="color: #ca8a04;"><?= $maint ?> in repair</span>
                                <?php endif; ?>
                            <?php elseif ($other > 0): ?>
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets', ['category_id' => $catId, 'status' => 'retired_missing']) ?>" class="text-danger fw-semibold text-decoration-none"><?= $other ?> retired/missing</a>
                                <?php else: ?>
                                    <span class="text-danger fw-semibold"><?= $other ?> retired/missing</span>
                                <?php endif; ?>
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
