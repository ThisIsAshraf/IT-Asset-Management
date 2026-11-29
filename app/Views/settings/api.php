<?php

/** @var array<int, array<string, mixed>> $apiKeys */
/** @var array<int, array<string, mixed>> $apiRoles */
/** @var array<string, string> $apiScopes */
/** @var array<int, array<string, mixed>> $apiLogs */
/** @var int $apiLogsTotal */
/** @var int $apiLogsPage */
/** @var int $apiLogsPerPage */

$apiKeys        = $apiKeys ?? [];
$apiRoles       = $apiRoles ?? [];
$apiScopes      = $apiScopes ?? [];
$apiLogs        = $apiLogs ?? [];
$apiLogsTotal   = (int)($apiLogsTotal ?? count($apiLogs));
$apiLogsPage    = max(1, (int)($apiLogsPage ?? 1));
$apiLogsPerPage = max(10, (int)($apiLogsPerPage ?? 20));
$apiLogsPages   = max(1, (int)ceil($apiLogsTotal / $apiLogsPerPage));

$newPlainKey = $_SESSION['new_api_plain_key'] ?? null;
$newKeyName  = $_SESSION['new_api_key_name'] ?? '';
unset($_SESSION['new_api_plain_key'], $_SESSION['new_api_key_name']);

$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$apiBaseUrl = "{$scheme}://{$host}{$scriptDir}/api/v1";
?>

<?php if ($newPlainKey): ?>
    <div class="alert alert-warning border-warning shadow-sm mb-4">
        <div class="d-flex justify-content-between align-items-start gap-3">
            <div class="w-100">
                <h6 class="fw-bold mb-1"><i class="bi bi-shield-exclamation me-1"></i> Copy Your New API Token Now (<?= e($newKeyName) ?>)</h6>
                <p class="small mb-2">For security, this secret token is hashed with SHA-256 and will <strong>never be displayed again</strong>.</p>
                <div class="input-group">
                    <input type="text" class="form-control font-monospace fw-bold bg-white" id="generatedApiToken" value="<?= e($newPlainKey) ?>" readonly>
                    <button class="btn btn-dark" type="button" onclick="navigator.clipboard.writeText(document.getElementById('generatedApiToken').value); this.innerHTML='<i class=\'bi bi-check2\'></i> Copied';">
                        <i class="bi bi-clipboard"></i> Copy Token
                    </button>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Left Column: Issue New RBAC API Key + Live Endpoint Reference -->
    <div class="col-lg-5">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-plus-circle text-primary me-1"></i> Generate New API Key</h6>
            </div>
            <div class="card-body">
                <form method="post" action="<?= e(url('settings-api-create')) ?>">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Integration / Client Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="name" placeholder="e.g., Mobile Scanner App, SAP ERP Sync, HR Portal" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold">RBAC Role <span class="text-danger">*</span></label>
                            <select class="form-select" name="role_id" required>
                                <?php foreach ($apiRoles as $r): ?>
                                    <option value="<?= (int)$r['id'] ?>"><?= e($r['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold">Rate Limit (Req / Min)</label>
                            <input type="number" class="form-control" name="rate_limit_per_min" value="120" min="10" max="10000">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Granular Permission Scopes</label>
                        <div class="border rounded p-2 bg-light" style="max-height: 210px; overflow-y: auto;">
                            <?php foreach ($apiScopes as $scopeKey => $scopeDesc): ?>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" name="scopes[]" value="<?= e($scopeKey) ?>" id="sc_<?= e(str_replace(':', '_', $scopeKey)) ?>" checked>
                                    <label class="form-check-label small" for="sc_<?= e(str_replace(':', '_', $scopeKey)) ?>">
                                        <code class="fw-semibold"><?= e($scopeKey) ?></code> — <?= e($scopeDesc) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-7">
                            <label class="form-label small fw-semibold">Allowed IP Allowlist (Optional)</label>
                            <input type="text" class="form-control form-control-sm" name="allowed_ips" placeholder="e.g., 192.168.68.10, 10.0.0.5">
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label small fw-semibold">Expiry Date (Optional)</label>
                            <input type="date" class="form-control form-control-sm" name="expires_at">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-key-fill me-1"></i> Generate API Key
                    </button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-code-slash text-primary me-1"></i> REST API v1 Quick Reference</h6>
            </div>
            <div class="card-body small">
                <div class="mb-2">
                    <span class="fw-semibold">Base URL:</span>
                    <code class="d-block bg-light border rounded p-2 mt-1 user-select-all"><?= e($apiBaseUrl) ?></code>
                </div>
                <div class="mb-2">
                    <span class="fw-semibold">Example cURL Request:</span>
                    <pre class="bg-dark text-light rounded p-2 mt-1 mb-2 small"><code>curl -H "Authorization: Bearer YOUR_TOKEN" \
  "<?= e($apiBaseUrl) ?>/assets?page=1&per_page=25"</code></pre>
                </div>
                <div class="fw-semibold mb-1">Available Endpoints:</div>
                <ul class="list-unstyled font-monospace small mb-0 text-secondary">
                    <li><span class="badge bg-success-subtle text-success">GET</span> /health &bull; /openapi.json</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /assets &bull; /assets/{id-or-tag}</li>
                    <li><span class="badge bg-primary-subtle text-primary">POST</span> /assets &bull; <span class="badge bg-warning-subtle text-dark">PATCH</span> /assets/{id}</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /assignments</li>
                    <li><span class="badge bg-primary-subtle text-primary">POST</span> /assignments/assign &bull; /assignments/return</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /employees &bull; /employees/{id-or-code}</li>
                    <li><span class="badge bg-primary-subtle text-primary">POST</span> /employees</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /branches &bull; /departments &bull; /categories</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /purchases &bull; <span class="badge bg-primary-subtle text-primary">POST</span> /purchases</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /quote-proposals &bull; /work-orders</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /requisitions &bull; /expenses &bull; /vendors</li>
                    <li><span class="badge bg-success-subtle text-success">GET</span> /reports/summary</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Right Column: Active API Keys & Paginated Request Audit Log -->
    <div class="col-lg-7">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-shield-check text-primary me-1"></i> Issued API Keys &amp; RBAC Policies</h6>
                <span class="badge bg-light text-dark border"><?= count($apiKeys) ?> Key<?= count($apiKeys) === 1 ? '' : 's' ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Client / Prefix</th>
                            <th>RBAC Role &amp; Scopes</th>
                            <th>Usage</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($apiKeys)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-4">
                                    No API keys created yet. Generate a key on the left to integrate mobile apps, ERP, or CRM systems.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($apiKeys as $k): ?>
                                <?php $kScopes = json_decode((string)($k['scopes'] ?? '[]'), true) ?: []; ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold small"><?= e($k['name']) ?></div>
                                        <code class="small text-secondary"><?= e($k['key_prefix']) ?></code>
                                    </td>
                                    <td>
                                        <span class="badge bg-dark mb-1"><?= e($k['role_name']) ?></span>
                                        <div class="small text-secondary"><?= count($kScopes) ?> scope(s) &bull; <?= (int)$k['rate_limit_per_min'] ?>/min</div>
                                    </td>
                                    <td class="small text-secondary">
                                        <div><?= number_format((int)$k['request_count']) ?> reqs</div>
                                        <div style="font-size:0.75rem;"><?= !empty($k['last_used_at']) ? e(format_dt($k['last_used_at'])) : 'Never used' ?></div>
                                    </td>
                                    <td>
                                        <?php if ((int)$k['is_active'] === 1): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Revoked</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editApiKeyModal<?= (int)$k['id'] ?>" title="Edit RBAC & Scopes">
                                            <i class="bi bi-sliders"></i>
                                        </button>
                                        <form method="post" action="<?= e(url('settings-api-toggle')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning text-dark" title="<?= (int)$k['is_active'] === 1 ? 'Revoke Key' : 'Enable Key' ?>">
                                                <i class="bi <?= (int)$k['is_active'] === 1 ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                            </button>
                                        </form>
                                        <form method="post" action="<?= e(url('settings-api-delete')) ?>" class="d-inline" onsubmit="return confirm('Permanently delete API key <?= e($k['name']) ?>? Historical telemetry logs will be preserved for audit compliance.');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Key">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Paginated API Request Telemetry Log + CSV Export & Retention Purge -->
        <div class="card shadow-sm" id="apiTelemetryCard">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="mb-0 fw-bold"><i class="bi bi-activity text-primary me-1"></i> API Request Telemetry</h6>
                    <div class="small text-secondary">
                        <?= number_format($apiLogsTotal) ?> total logged call<?= $apiLogsTotal === 1 ? '' : 's' ?>
                        <?php if ($apiLogsTotal > 0): ?>
                            &bull; Page <?= $apiLogsPage ?> of <?= $apiLogsPages ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($apiLogsTotal > 0): ?>
                        <a href="<?= e(url('settings-api-logs-csv')) ?>" class="btn btn-sm btn-outline-success">
                            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
                        </a>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#clearApiLogsModal">
                            <i class="bi bi-trash3 me-1"></i> Clear Logs
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Time</th>
                            <th>Key</th>
                            <th>Request</th>
                            <th>Status</th>
                            <th>IP / Latency</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($apiLogs)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-4">No API requests logged yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($apiLogs as $lg): ?>
                                <?php
                                $sc    = (int)$lg['status_code'];
                                $keyId = isset($lg['api_key_id']) && $lg['api_key_id'] !== null ? (int)$lg['api_key_id'] : 0;
                                ?>
                                <tr>
                                    <td class="text-nowrap text-secondary"><?= e(format_dt($lg['created_at'])) ?></td>
                                    <td class="text-nowrap">
                                        <?php if (!empty($lg['key_name'])): ?>
                                            <span class="fw-medium"><?= e((string)$lg['key_name']) ?></span>
                                        <?php elseif ($keyId > 0): ?>
                                            <span class="text-muted fst-italic" title="Historical log from deleted API key #<?= $keyId ?>">Deleted Key (#<?= $keyId ?>)</span>
                                        <?php else: ?>
                                            <span class="text-secondary">Unauthenticated</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-monospace" style="max-width: 260px; overflow-x: auto;">
                                        <strong><?= e($lg['method']) ?></strong> <?= e($lg['endpoint']) ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $sc < 300 ? 'bg-success' : ($sc < 500 ? 'bg-warning text-dark' : 'bg-danger') ?>"><?= $sc ?></span>
                                    </td>
                                    <td class="text-nowrap text-secondary"><?= e((string)$lg['ip_address']) ?> (<?= (int)$lg['duration_ms'] ?>ms)</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($apiLogsPages > 1): ?>
                <div class="card-footer bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-secondary">
                        Showing <?= (($apiLogsPage - 1) * $apiLogsPerPage) + 1 ?>–<?= min($apiLogsTotal, $apiLogsPage * $apiLogsPerPage) ?> of <?= number_format($apiLogsTotal) ?>
                    </div>
                    <nav aria-label="API telemetry pagination">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $apiLogsPage <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('settings', ['tab' => 'api', 'log_page' => max(1, $apiLogsPage - 1)])) ?>#apiTelemetryCard">&laquo; Prev</a>
                            </li>
                            <?php
                            $startP = max(1, $apiLogsPage - 2);
                            $endP   = min($apiLogsPages, $apiLogsPage + 2);
                            for ($p = $startP; $p <= $endP; $p++):
                            ?>
                                <li class="page-item <?= $p === $apiLogsPage ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= e(url('settings', ['tab' => 'api', 'log_page' => $p])) ?>#apiTelemetryCard"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $apiLogsPage >= $apiLogsPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= e(url('settings', ['tab' => 'api', 'log_page' => min($apiLogsPages, $apiLogsPage + 1)])) ?>#apiTelemetryCard">Next &raquo;</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Clear / Prune Telemetry Logs Modal -->
<div class="modal fade api-rbac-modal" id="clearApiLogsModal" tabindex="-1" aria-labelledby="clearApiLogsLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-white shadow">
            <form method="post" action="<?= e(url('settings-api-logs-clear')) ?>">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h6 class="modal-title fw-bold" id="clearApiLogsLabel"><i class="bi bi-trash3 text-danger me-1"></i> Prune or Clear API Telemetry Logs</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-secondary mb-3">
                        API telemetry logs are preserved even after keys are deleted so you maintain a complete audit trail. Tip: export a CSV backup before purging.
                    </p>
                    <label class="form-label small fw-semibold" for="logRetentionSelect">Retention Action</label>
                    <select class="form-select" id="logRetentionSelect" name="older_than_days">
                        <option value="90">Delete logs older than 90 days</option>
                        <option value="30">Delete logs older than 30 days</option>
                        <option value="7">Delete logs older than 7 days</option>
                        <option value="0">Delete ALL telemetry logs (Reset table)</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Confirm Purge</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit RBAC Modals (Rendered outside table/card containers to prevent backdrop z-index trapping) -->
<?php foreach ($apiKeys as $k): ?>
    <?php
    $kid     = (int)$k['id'];
    $kScopes = json_decode((string)($k['scopes'] ?? '[]'), true) ?: [];
    ?>
    <div class="modal fade api-rbac-modal" id="editApiKeyModal<?= $kid ?>" tabindex="-1" aria-labelledby="editApiKeyLabel<?= $kid ?>" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content bg-white shadow">
                <form method="post" action="<?= e(url('settings-api-update')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $kid ?>">
                    <div class="modal-header">
                        <h6 class="modal-title fw-bold" id="editApiKeyLabel<?= $kid ?>">Edit RBAC Policy: <?= e($k['name']) ?></h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold" for="editRole<?= $kid ?>">RBAC Role</label>
                                <select class="form-select" id="editRole<?= $kid ?>" name="role_id">
                                    <?php foreach ($apiRoles as $r): ?>
                                        <option value="<?= (int)$r['id'] ?>" <?= (int)$r['id'] === (int)$k['role_id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold" for="editRate<?= $kid ?>">Rate Limit (Req/Min)</label>
                                <input type="number" class="form-control" id="editRate<?= $kid ?>" name="rate_limit_per_min" value="<?= (int)$k['rate_limit_per_min'] ?>" min="10" max="10000">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="editIps<?= $kid ?>">Allowed IPs (Comma-separated)</label>
                            <input type="text" class="form-control form-control-sm" id="editIps<?= $kid ?>" name="allowed_ips" value="<?= e((string)($k['allowed_ips'] ?? '')) ?>" placeholder="Leave blank to allow any IP">
                        </div>
                        <label class="form-label small fw-semibold">Permitted Scopes</label>
                        <div class="border rounded p-2 bg-light" style="max-height: 230px; overflow-y: auto;">
                            <?php foreach ($apiScopes as $sKey => $sDesc): ?>
                                <?php $chkId = 'edit_sc_' . $kid . '_' . str_replace(':', '_', $sKey); ?>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="checkbox" name="scopes[]" value="<?= e($sKey) ?>" id="<?= e($chkId) ?>" <?= in_array($sKey, $kScopes, true) ? 'checked' : '' ?>>
                                    <label class="form-check-label small" for="<?= e($chkId) ?>"><code><?= e($sKey) ?></code> — <?= e($sDesc) ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save RBAC Policy</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.api-rbac-modal').forEach(function(modalEl) {
            document.body.appendChild(modalEl);
        });
    });
</script>