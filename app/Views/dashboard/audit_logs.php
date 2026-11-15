<?php

/** @var array<int, array<string, mixed>> $logs */
/** @var array<int, string> $actions */
/** @var array<int, string> $entities */
/** @var string|null $typeCol */
/** @var string|null $idCol */
/** @var string|null $metaCol */
/** @var array<string, array<int, array<string, string>>> $entityMap */
/** @var int $totalRows */
/** @var int $totalPages */
/** @var int $currentPage */
/** @var int $perPage */
/** @var int $offset */
/** @var array<string, string> $baseFilterParams */
/** @var string $exportUrl */
/** @var bool $isSuperAdmin */
$logs             = $logs ?? [];
$actions          = $actions ?? [];
$entities         = $entities ?? [];
$typeCol          = $typeCol ?? null;
$idCol            = $idCol ?? null;
$metaCol          = $metaCol ?? null;
$entityMap        = $entityMap ?? [];
$totalRows        = $totalRows ?? 0;
$totalPages       = $totalPages ?? 1;
$currentPage      = $currentPage ?? 1;
$perPage          = $perPage ?? 25;
$offset           = $offset ?? 0;
$baseFilterParams = $baseFilterParams ?? [];
$exportUrl        = $exportUrl ?? '';
$isSuperAdmin     = $isSuperAdmin ?? false;
?>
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
                    $metaItems = \App\Controllers\DashboardReportController::formatAuditSummary($rawMeta, $entityMap);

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
                                'create'                    => 'success',
                                'update', 'update_settings' => 'primary',
                                'transfer'                  => 'primary',
                                'assign'                    => 'info',
                                'return', 'clearance_return' => 'warning',
                                'dispose_asset', 'clear_audit_logs', 'delete' => 'danger',
                                default                     => 'secondary',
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