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
                    <div class="card-header bg-warning-subtle fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span>System Alerts &amp; Action Items</span>
                        <span class="badge bg-warning text-dark"><?= count($alerts) ?> Pending</span>
                    </div>
                    <div class="list-group list-group-flush">
                        <?php foreach (array_slice($alerts, 0, 5) as $alt): ?>
                            <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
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
                <div class="col-12 col-lg-7">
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
                                            <td class="text-nowrap"><a href="<?= url('asset', ['id' => $r['id']]) ?>"><?= e($r['asset_tag']) ?></a></td>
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
                <div class="col-12 col-lg-5">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Quick Actions</div>
                        <div class="card-body d-grid gap-2">
                            <a class="btn btn-primary" href="<?= url('asset-create') ?>">Register New Asset</a>
                            <a class="btn btn-outline-primary" href="<?= url('purchases') ?>">Procurement &amp; POs</a>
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
                        <div class="col-12 col-md-2">
                            <label class="form-label small">Status</label>
                            <select class="form-select form-select-sm" name="status">
                                <option value="">All Statuses</option>
                                <?php foreach (['available' => 'Available', 'assigned' => 'Assigned', 'maintenance' => 'Maintenance', 'retired' => 'Retired', 'missing' => 'Missing'] as $k => $label): ?>
                                    <option value="<?= $k ?>" <?= (($_GET['status'] ?? '') === $k) ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-3 d-flex gap-2">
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

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <span class="fw-bold">Report Results (<?= count($rows) ?> records)</span>
                <div class="d-flex flex-wrap gap-2">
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
                                    <td class="text-nowrap"><span class="font-monospace fw-bold"><?= e($r['asset_tag']) ?></span></td>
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
                                    <td class="text-nowrap"><?= $r['unit_cost'] ? e($r['currency'] . ' ' . number_format((float)$r['unit_cost'], 2)) : '—' ?></td>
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
            'Timestamp (UTC)',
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
                                <th>Timestamp (UTC)</th>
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
                                    <span class="text-secondary">Timestamp (UTC)</span>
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
