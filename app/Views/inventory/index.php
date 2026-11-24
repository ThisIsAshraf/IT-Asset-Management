<?php

/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $sessions */
/** @var int $sid */
/** @var array<string, mixed>|null $session */
/** @var array<int, array<string, mixed>> $devices */
$branches = $branches ?? [];
$sessions = $sessions ?? [];
$sid      = (int)($sid ?? 0);
$session  = $session ?? null;
$devices  = $devices ?? [];

$totalDevices   = count($devices);
$verifiedCount  = 0;
$uncheckedCount = 0;
$issueCount     = 0;

foreach ($devices as $d) {
    if (empty($d['result'])) {
        $uncheckedCount++;
    } elseif ($d['result'] === 'verified') {
        $verifiedCount++;
    } else {
        $issueCount++;
    }
}
$checkedCount = $verifiedCount + $issueCount;
$progressPct  = $totalDevices > 0 ? (int)round(($checkedCount / $totalDevices) * 100) : 0;
$isClosed     = ($session && ($session['status'] ?? '') !== 'in_progress');
?>

<!-- Create New Inventory Session Card -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-clipboard2-check text-primary me-1"></i> Start New Physical Floor Audit Session</span>
        <?php if ($sid > 0): ?>
            <a href="<?= e(url('inventory')) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-list-ul me-1"></i> View All Audit Sessions (<?= count($sessions) ?>)
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="post" action="<?= url('inventory-create') ?>" class="row g-2">
            <?= csrf_field() ?>
            <div class="col-12 col-md-5">
                <input class="form-control" name="name" placeholder="e.g. Dhaka Office - Weekly Floor Audit (<?= date('M d, Y') ?>)" required>
            </div>
            <div class="col-12 col-md-4">
                <select class="form-select" name="branch_id" required>
                    <option value="">Select Branch Location...</option>
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-3">
                <button class="btn btn-primary w-100 fw-semibold">
                    <i class="bi bi-play-fill me-1"></i> Start Session
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($sid > 0 && $session): ?>
    <!-- Active / Selected Audit Session Workspace -->
    <div class="card shadow-sm mb-4 border-top border-4 <?= $isClosed ? 'border-success' : 'border-primary' ?>">
        <div class="card-header bg-white py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h5 class="fw-bold mb-0"><?= e($session['name']) ?></h5>
                        <span class="badge text-bg-dark font-monospace"><?= e($session['branch_code']) ?></span>
                        <?php if ($isClosed): ?>
                            <span class="badge text-bg-success"><i class="bi bi-lock-fill me-1"></i> Completed</span>
                        <?php else: ?>
                            <span class="badge text-bg-primary"><i class="bi bi-broadcast me-1"></i> In Progress</span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-secondary mt-1">
                        Started by <strong><?= e($session['starter_name'] ?? 'Admin') ?></strong> on <?= e(format_dt($session['started_at'])) ?>
                        <?php if (!empty($session['completed_at'])): ?>
                            &middot; Completed on <strong><?= e(format_dt($session['completed_at'])) ?></strong>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e(url('inventory-export-csv', ['session_id' => $sid])) ?>" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-filetype-csv me-1"></i> Export Audit CSV
                    </a>
                    <?php if (!$isClosed): ?>
                        <button type="button" class="btn btn-sm btn-success fw-semibold" data-bs-toggle="modal" data-bs-target="#completeAuditModal">
                            <i class="bi bi-check2-circle me-1"></i> Complete &amp; Lock Session
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Progress KPI Strip -->
            <div class="row g-2 mt-3">
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border bg-light">
                        <div class="small text-secondary">Audit Progress</div>
                        <div class="fw-bold"><?= $checkedCount ?> / <?= $totalDevices ?> (<?= $progressPct ?>%)</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border bg-success-subtle">
                        <div class="small text-success-emphasis">Verified Present</div>
                        <div class="fw-bold text-success-emphasis"><?= $verifiedCount ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border bg-secondary-subtle">
                        <div class="small text-secondary-emphasis">Unchecked Remaining</div>
                        <div class="fw-bold text-dark"><?= $uncheckedCount ?></div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border bg-warning-subtle">
                        <div class="small text-warning-emphasis">Discrepancies / Missing</div>
                        <div class="fw-bold text-warning-emphasis"><?= $issueCount ?></div>
                    </div>
                </div>
            </div>

            <div class="progress mt-2" style="height: 8px;">
                <div class="progress-bar bg-success" style="width: <?= $totalDevices > 0 ? round(($verifiedCount / $totalDevices) * 100) : 0 ?>%;"></div>
                <div class="progress-bar bg-warning" style="width: <?= $totalDevices > 0 ? round(($issueCount / $totalDevices) * 100) : 0 ?>%;"></div>
            </div>
        </div>

        <?php if (!$isClosed): ?>
            <!-- Rapid Barcode / Serial Scanner Bar -->
            <div class="card-body bg-light border-bottom py-3">
                <form method="post" action="<?= url('inventory-scan') ?>" class="row g-2 align-items-center">
                    <?= csrf_field() ?>
                    <input type="hidden" name="session_id" value="<?= $sid ?>">
                    <div class="col-12 col-md-6">
                        <div class="input-group">
                            <span class="input-group-text bg-dark text-white"><i class="bi bi-upc-scan"></i></span>
                            <input type="text" class="form-control font-monospace" name="scan_code" id="rapidAuditScanInput"
                                placeholder="Scan or type Asset Tag, Legacy Tag, or Serial # and press Enter..."
                                autofocus required>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <select name="condition_found" class="form-select">
                            <option value="good">Condition: Good</option>
                            <option value="new">Condition: New</option>
                            <option value="fair">Condition: Refurbished / Fair</option>
                            <option value="damaged">Condition: Damaged</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <button type="submit" class="btn btn-dark w-100 fw-semibold">
                            <i class="bi bi-check-lg me-1"></i> Quick Verify Scan
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Filter & Search Bar for Floor Devices -->
        <div class="card-body py-2.5 border-bottom bg-white">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control" id="auditFloorSearch"
                            placeholder="Filter by tag, device, serial, or custodian..."
                            oninput="filterAuditRows()">
                    </div>
                </div>
                <div class="col-12 col-md-7 d-flex flex-wrap gap-1 justify-content-md-end">
                    <button type="button" class="btn btn-sm btn-dark audit-pill-btn active" data-filter="all" onclick="setAuditFilter(this, 'all')">All (<?= $totalDevices ?>)</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary audit-pill-btn" data-filter="unchecked" onclick="setAuditFilter(this, 'unchecked')">Unchecked (<?= $uncheckedCount ?>)</button>
                    <button type="button" class="btn btn-sm btn-outline-success audit-pill-btn" data-filter="verified" onclick="setAuditFilter(this, 'verified')">Verified (<?= $verifiedCount ?>)</button>
                    <button type="button" class="btn btn-sm btn-outline-warning audit-pill-btn" data-filter="issue" onclick="setAuditFilter(this, 'issue')">Discrepancies (<?= $issueCount ?>)</button>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Asset Tag</th>
                        <th>Device &amp; Serial</th>
                        <th>Expected Custodian</th>
                        <th>Audit Status</th>
                        <?php if (!$isClosed): ?>
                            <th>Log / Update Verification</th>
                        <?php else: ?>
                            <th>Notes &amp; Auditor</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($devices)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-secondary py-4">No active assets registered in this branch.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($devices as $r): ?>
                        <?php
                        $res    = (string)($r['result'] ?? '');
                        $bucket = $res === '' ? 'unchecked' : ($res === 'verified' ? 'verified' : 'issue');
                        $hay    = strtolower(trim(
                            ($r['asset_tag'] ?? '') . ' ' .
                            ($r['previous_asset_tag'] ?? '') . ' ' .
                            ($r['name'] ?? '') . ' ' .
                            ($r['serial_number'] ?? '') . ' ' .
                            ($r['assigned_to'] ?? 'in stock')
                        ));
                        ?>
                        <tr class="audit-device-row" data-bucket="<?= e($bucket) ?>" data-search="<?= e($hay) ?>">
                            <td class="text-nowrap">
                                <a href="<?= url('asset', ['id' => $r['id']]) ?>" class="fw-bold font-monospace text-decoration-none">
                                    <?= e($r['asset_tag']) ?>
                                </a>
                                <?php if (!empty($r['previous_asset_tag'])): ?>
                                    <div class="small text-secondary font-monospace" style="font-size: 0.72rem;">Prev: <?= e($r['previous_asset_tag']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($r['name']) ?></div>
                                <div class="small text-secondary">
                                    <?= e($r['category_name'] ?? 'Hardware') ?>
                                    <?php if (!empty($r['serial_number'])): ?>
                                        &middot; <span class="font-monospace">SN: <?= e($r['serial_number']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if (!empty($r['assigned_to'])): ?>
                                    <span class="fw-semibold small"><?= e($r['assigned_to']) ?></span>
                                    <div class="small text-secondary font-monospace" style="font-size: 0.72rem;"><?= e($r['employee_code'] ?? '') ?></div>
                                <?php else: ?>
                                    <span class="badge text-bg-light border text-secondary">In Stock</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap">
                                <?php if ($res === 'verified'): ?>
                                    <span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i>Verified</span>
                                <?php elseif ($res === 'missing'): ?>
                                    <span class="badge text-bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Missing</span>
                                <?php elseif ($res !== ''): ?>
                                    <span class="badge text-bg-warning text-capitalize"><?= e(str_replace('_', ' ', $res)) ?></span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Unchecked</span>
                                <?php endif; ?>
                                <?php if (!empty($r['condition_found'])): ?>
                                    <div class="small text-secondary text-capitalize mt-0.5" style="font-size: 0.72rem;">
                                        Cond: <?= e($r['condition_found']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <?php if (!$isClosed): ?>
                                <td>
                                    <form method="post" action="<?= url('verify-asset') ?>" class="d-flex flex-wrap gap-1.5 align-items-center">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="session_id" value="<?= $sid ?>">
                                        <input type="hidden" name="asset_id" value="<?= (int)$r['id'] ?>">
                                        <select name="result" class="form-select form-select-sm" style="width: auto;">
                                            <option value="verified" <?= $res === 'verified' ? 'selected' : '' ?>>Verified</option>
                                            <option value="missing" <?= $res === 'missing' ? 'selected' : '' ?>>Missing</option>
                                            <option value="damaged" <?= $res === 'damaged' ? 'selected' : '' ?>>Damaged</option>
                                            <option value="location_mismatch" <?= $res === 'location_mismatch' ? 'selected' : '' ?>>Location Mismatch</option>
                                            <option value="assignment_mismatch" <?= $res === 'assignment_mismatch' ? 'selected' : '' ?>>Assignment Mismatch</option>
                                        </select>
                                        <select name="condition_found" class="form-select form-select-sm" style="width: auto;">
                                            <?php $cf = (string)($r['condition_found'] ?? 'good'); ?>
                                            <option value="good" <?= $cf === 'good' ? 'selected' : '' ?>>Good</option>
                                            <option value="new" <?= $cf === 'new' ? 'selected' : '' ?>>New</option>
                                            <option value="fair" <?= $cf === 'fair' ? 'selected' : '' ?>>Fair</option>
                                            <option value="damaged" <?= $cf === 'damaged' ? 'selected' : '' ?>>Damaged</option>
                                        </select>
                                        <input type="text" name="notes" class="form-control form-control-sm" style="width: 140px;"
                                            value="<?= e($r['notes'] ?? '') ?>" placeholder="Optional note...">
                                        <button class="btn btn-sm btn-primary">Save</button>
                                    </form>
                                </td>
                            <?php else: ?>
                                <td class="small">
                                    <div><?= e($r['notes'] ?? '—') ?></div>
                                    <?php if (!empty($r['verified_by_name'])): ?>
                                        <div class="text-secondary" style="font-size: 0.72rem;">By <?= e($r['verified_by_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Complete & Lock Session Modal -->
    <?php if (!$isClosed): ?>
        <div class="modal fade" id="completeAuditModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Complete &amp; Lock Audit Session</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="post" action="<?= url('inventory-complete') ?>">
                        <div class="modal-body">
                            <?= csrf_field() ?>
                            <input type="hidden" name="session_id" value="<?= $sid ?>">
                            <p class="small text-secondary">
                                Closing <strong><?= e($session['name']) ?></strong> locks verification entries for compliance reporting.
                                Currently <strong><?= $verifiedCount ?></strong> verified, <strong><?= $issueCount ?></strong> flagged, and <strong><?= $uncheckedCount ?></strong> unchecked.
                            </p>
                            <?php if ($uncheckedCount > 0): ?>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="mark_unchecked_missing" value="1" id="chkMarkMissing" checked>
                                    <label class="form-check-label small fw-semibold" for="chkMarkMissing">
                                        Automatically log all <?= $uncheckedCount ?> unchecked device(s) as <code>Missing</code> in this audit report
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="sync_asset_status_missing" value="1" id="chkSyncMissing">
                                    <label class="form-check-label small text-danger" for="chkSyncMissing">
                                        Also update those <?= $uncheckedCount ?> asset(s) to <strong>Missing</strong> status in the main Asset Register
                                    </label>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-sm btn-success fw-semibold">Finalize Audit Session</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Audit Sessions History & Resume Directory -->
<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clock-history text-secondary me-1"></i> Audit Sessions Directory</span>
        <span class="badge bg-secondary"><?= count($sessions) ?> Sessions</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Session Name</th>
                    <th>Branch</th>
                    <th>Progress</th>
                    <th>Status</th>
                    <th>Started</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sessions)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-4">No physical inventory audit sessions recorded yet. Start one above.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($sessions as $s): ?>
                    <?php
                    $exp = (int)($s['expected_count'] ?? 0);
                    $chk = (int)($s['checked_count'] ?? 0);
                    $iss = (int)($s['issue_count'] ?? 0);
                    ?>
                    <tr class="<?= (int)$s['id'] === $sid ? 'table-primary-subtle' : '' ?>">
                        <td class="fw-semibold">
                            <a href="<?= e(url('inventory', ['session_id' => $s['id']])) ?>" class="text-decoration-none">
                                <?= e($s['name']) ?>
                            </a>
                            <div class="small text-secondary">By <?= e($s['starter_name'] ?? 'Admin') ?></div>
                        </td>
                        <td><span class="badge text-bg-dark font-monospace"><?= e($s['branch_code']) ?></span> <?= e($s['branch_name']) ?></td>
                        <td class="small">
                            <strong><?= $chk ?></strong> / <?= $exp ?> checked
                            <?php if ($iss > 0): ?>
                                <span class="badge text-bg-warning ms-1"><?= $iss ?> issue<?= $iss === 1 ? '' : 's' ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($s['status'] === 'completed'): ?>
                                <span class="badge text-bg-success">Completed</span>
                            <?php elseif ($s['status'] === 'cancelled'): ?>
                                <span class="badge text-bg-secondary">Cancelled</span>
                            <?php else: ?>
                                <span class="badge text-bg-primary">In Progress</span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-nowrap"><?= e(format_dt($s['started_at'])) ?></td>
                        <td class="text-end text-nowrap">
                            <div class="btn-group btn-group-sm">
                                <a href="<?= e(url('inventory', ['session_id' => $s['id']])) ?>" class="btn btn-outline-primary">
                                    <?= $s['status'] === 'in_progress' ? 'Resume Audit' : 'View Report' ?>
                                </a>
                                <a href="<?= e(url('inventory-export-csv', ['session_id' => $s['id']])) ?>" class="btn btn-outline-secondary" title="Export CSV">
                                    <i class="bi bi-filetype-csv"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    let currentAuditFilter = 'all';

    function setAuditFilter(btn, bucket) {
        currentAuditFilter = bucket;
        document.querySelectorAll('.audit-pill-btn').forEach(b => {
            b.classList.remove('btn-dark', 'active');
            if (b.dataset.filter === 'verified') b.classList.add('btn-outline-success');
            else if (b.dataset.filter === 'issue') b.classList.add('btn-outline-warning');
            else b.classList.add('btn-outline-secondary');
        });
        btn.classList.remove('btn-outline-secondary', 'btn-outline-success', 'btn-outline-warning');
        btn.classList.add('btn-dark', 'active');
        filterAuditRows();
    }

    function filterAuditRows() {
        const q = (document.getElementById('auditFloorSearch')?.value || '').trim().toLowerCase();
        document.querySelectorAll('.audit-device-row').forEach(row => {
            const b = row.dataset.bucket || '';
            const hay = row.dataset.search || '';
            const okBucket = (currentAuditFilter === 'all' || b === currentAuditFilter);
            const okSearch = (q === '' || hay.includes(q));
            row.classList.toggle('d-none', !(okBucket && okSearch));
        });
    }
</script>