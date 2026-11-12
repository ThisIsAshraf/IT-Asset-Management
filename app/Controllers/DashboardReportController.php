<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exports;
use App\NotificationService;
use App\Router;
use PDO;

/**
 * DashboardReportController
 * 
 * Handles executive metrics, filtered asset analytics, and audit log inspection:
 * - Overview dashboard & active alerts (`dashboard`)
 * - Asset inventory reports & export links (`reports`)
 * - Immutable system audit trail (`auditLogsView`)
 */
final class DashboardReportController extends BaseController
{
    /**
     * Render the main Dashboard overview (?page=dashboard).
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

        $alerts = NotificationService::getActiveAlerts();

        Router::layout('Dashboard', function () use ($counts, $alerts, $pdo) { ?>
            <div class="row g-3 mb-4">
                <?php foreach (
                    [
                        'all'         => 'Total Assets',
                        'available'   => 'Available',
                        'assigned'    => 'Assigned',
                        'maintenance' => 'Maintenance',
                        'retired'     => 'Retired',
                        'missing'     => 'Missing',
                    ] as $k => $label
                ): ?>
                    <div class="col-6 col-lg-2">
                        <div class="card metric shadow-sm">
                            <div class="card-body">
                                <div class="text-secondary small"><?= e($label) ?></div>
                                <div class="fs-2 fw-bold"><?= $counts[$k] ?></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($alerts)): ?>
                <div class="card shadow-sm mb-4 border-warning">
                    <div class="card-header bg-warning-subtle fw-bold d-flex justify-content-between align-items-center">
                        <span>System Alerts & Action Items</span>
                        <span class="badge bg-warning text-dark"><?= count($alerts) ?> Pending</span>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach (array_slice($alerts, 0, 5) as $alt): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge text-bg-<?= $alt['type'] ?> me-2"><?= e($alt['category']) ?></span>
                                    <strong><?= e($alt['title']) ?></strong>
                                    <div class="small text-secondary"><?= e($alt['message']) ?></div>
                                </div>
                                <a href="<?= $alt['link'] ?>" class="btn btn-sm btn-outline-secondary">Review</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Recently Registered Assets</div>
                        <div class="table-responsive">
                            <table class="table mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device</th>
                                        <th>Branch</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pdo->query("SELECT a.id, a.asset_tag, a.name, a.status, b.code FROM assets a JOIN branches b ON b.id=a.branch_id ORDER BY a.id DESC LIMIT 8") as $r): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $r['id']]) ?>"><?= e($r['asset_tag']) ?></a></td>
                                            <td><?= e($r['name']) ?></td>
                                            <td><span class="badge text-bg-light border font-monospace"><?= e($r['code']) ?></span></td>
                                            <td><?= status_badge($r['status']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Quick Actions</div>
                        <div class="card-body d-grid gap-2">
                            <a class="btn btn-primary" href="<?= url('asset-create') ?>">Register New Asset</a>
                            <a class="btn btn-outline-primary" href="<?= url('purchases') ?>">Procurement & POs</a>
                            <a class="btn btn-outline-primary" href="<?= url('warranties') ?>">Track Warranties</a>
                            <a class="btn btn-outline-primary" href="<?= url('import') ?>">Bulk Excel / CSV Import</a>
                            <a class="btn btn-outline-primary" href="<?= url('employees') ?>">Employee Offboarding</a>
                            <a class="btn btn-outline-secondary" href="<?= url('reports') ?>">Generate Reports</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    /**
     * Render filtered Asset Reports & Analytics (?page=reports).
     */
    public static function reports(): void
    {
        self::requireAuth();
        require_once ROOT_PATH . '/app/Exports.php';

        $pdo        = self::db();
        $branches   = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $categories = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active=1 ORDER BY code')->fetchAll();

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
            'branch_id'   => $_GET['branch_id'] ?? '',
            'category_id' => $_GET['category_id'] ?? '',
            'status'      => $_GET['status'] ?? '',
            'q'           => $_GET['q'] ?? '',
        ]);

        Router::layout('Asset Reports & Analytics', function () use ($rows, $branches, $categories, $totalCost, $availCount, $assignCount, $filterQuery) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <input type="hidden" name="page" value="reports">

                        <div class="col-md-3">
                            <label class="form-label small">Search Keyword</label>
                            <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Tag, name, serial, staff...">
                        </div>
                        <div class="col-md-2">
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
                        <div class="col-md-2">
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
                        <div class="col-md-2">
                            <label class="form-label small">Status</label>
                            <select class="form-select form-select-sm" name="status">
                                <option value="">All Statuses</option>
                                <?php foreach (['available' => 'Available', 'assigned' => 'Assigned', 'maintenance' => 'Maintenance', 'retired' => 'Retired', 'missing' => 'Missing'] as $k => $label): ?>
                                    <option value="<?= $k ?>" <?= (($_GET['status'] ?? '') === $k) ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <button class="btn btn-sm btn-primary w-100">Filter</button>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('reports') ?>">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="card metric shadow-sm">
                        <div class="card-body">
                            <div class="text-secondary small">Filtered Assets</div>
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

            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="fw-bold">Report Results (<?= count($rows) ?> records)</span>
                <div class="d-flex gap-2">
                    <a class="btn btn-sm btn-outline-dark" href="<?= url('label-sheet') . '&' . $filterQuery ?>" target="_blank">Print Label Sheet</a>
                    <a class="btn btn-sm btn-outline-primary" href="<?= url('export-csv') . '&' . $filterQuery ?>">Download CSV</a>
                    <a class="btn btn-sm btn-primary" href="<?= url('export-pdf') . '&' . $filterQuery ?>">Download PDF Report</a>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Asset ID</th>
                                <th>Device Name</th>
                                <th>Category</th>
                                <th>Branch</th>
                                <th>Serial Number</th>
                                <th>Assigned To</th>
                                <th>Unit Cost</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-secondary py-4">No assets match your search or filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><span class="font-monospace fw-bold"><?= e($r['asset_tag']) ?></span></td>
                                    <td><?= e($r['name']) ?></td>
                                    <td><?= e($r['category']) ?></td>
                                    <td><span class="badge text-bg-light border font-monospace"><?= e($r['branch_code']) ?></span></td>
                                    <td class="font-monospace small"><?= e($r['serial_number'] ?? '—') ?></td>
                                    <td>
                                        <?php if (!empty($r['assigned_to'])): ?>
                                            <span class="fw-semibold"><?= e($r['assigned_to']) ?></span>
                                        <?php else: ?>
                                            <span class="text-secondary">In Stock</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $r['unit_cost'] ? e($r['currency'] . ' ' . number_format((float)$r['unit_cost'], 2)) : '—' ?></td>
                                    <td><?= status_badge($r['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    /**
     * Render the immutable System Audit Trail (?page=audit-logs).
     */
    public static function auditLogsView(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo     = self::db();
        $cols    = $pdo->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
        $typeCol = in_array('entity_type', $cols, true) ? 'entity_type' : (in_array('target_type', $cols, true) ? 'target_type' : (in_array('table_name', $cols, true) ? 'table_name' : null));
        $idCol   = in_array('entity_id', $cols, true) ? 'entity_id' : (in_array('target_id', $cols, true) ? 'target_id' : (in_array('row_id', $cols, true) ? 'row_id' : null));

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
            $where[] = '(u.name LIKE ? OR al.ip_address LIKE ? OR al.details LIKE ?)';
            $params  = array_merge($params, ["%$search%", "%$search%", "%$search%"]);
        }

        $sql = 'SELECT al.*, u.name as user_name, u.email as user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY al.id DESC
                LIMIT 150';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $actions = in_array('action', $cols, true)
            ? $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN)
            : [];

        $entities = $typeCol
            ? $pdo->query("SELECT DISTINCT `{$typeCol}` FROM audit_logs ORDER BY `{$typeCol}` ASC")->fetchAll(PDO::FETCH_COLUMN)
            : [];

        Router::layout('System Audit Trail', function () use ($logs, $actions, $entities, $typeCol, $idCol) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <form method="get" class="row g-2 align-items-end">
                        <input type="hidden" name="page" value="audit-logs">

                        <div class="col-md-4">
                            <label class="form-label small">Search Keyword</label>
                            <input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="User name, IP, or details...">
                        </div>
                        <div class="col-md-3">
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
                        <div class="col-md-3">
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
                        <div class="col-md-2 d-flex gap-2">
                            <button class="btn btn-sm btn-primary w-100">Filter</button>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('audit-logs') ?>">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>Audit Events (Showing Latest <?= count($logs) ?> Entries)</span>
                    <span class="badge bg-secondary font-monospace">Immutable Log</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.88rem;">
                        <thead>
                            <tr>
                                <th style="width: 14%;">Timestamp (UTC)</th>
                                <th style="width: 16%;">Actor</th>
                                <th style="width: 12%;">Action</th>
                                <th style="width: 14%;">Target</th>
                                <th style="width: 32%;">Payload / Details</th>
                                <th style="width: 12%;">IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-4">No audit events found.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($logs as $l): ?>
                                <tr>
                                    <td class="font-monospace text-secondary small"><?= e($l['created_at']) ?></td>
                                    <td>
                                        <strong><?= e($l['user_name'] ?? 'System') ?></strong>
                                        <div class="small text-secondary"><?= e($l['user_email'] ?? '') ?></div>
                                    </td>
                                    <td>
                                        <?php
                                        $actionName = $l['action'] ?? 'log';
                                        $badge = match ($actionName) {
                                            'create'        => 'success',
                                            'transfer'      => 'primary',
                                            'assign'        => 'info',
                                            'return'        => 'warning',
                                            'dispose_asset' => 'danger',
                                            default         => 'secondary',
                                        };
                                        ?>
                                        <span class="badge text-bg-<?= $badge ?> text-capitalize"><?= e(str_replace('_', ' ', $actionName)) ?></span>
                                    </td>
                                    <td>
                                        <?php if ($typeCol && isset($l[$typeCol])): ?>
                                            <span class="fw-semibold text-uppercase font-monospace"><?= e($l[$typeCol]) ?></span>
                                            <?php if ($idCol && isset($l[$idCol])): ?>
                                                <span class="badge text-bg-light border font-monospace">#<?= (int)$l[$idCol] ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-secondary">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($l['details'])): ?>
                                            <code class="text-break" style="font-size: 0.75rem;"><?= e($l['details']) ?></code>
                                        <?php else: ?>
                                            <span class="text-secondary">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="font-monospace small text-secondary"><?= e($l['ip_address'] ?? '127.0.0.1') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
<?php });
    }
}
