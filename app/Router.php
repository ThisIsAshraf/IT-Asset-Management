<?php

namespace App;

use PDO;

final class Router
{
    public static function dispatch(): void
    {
        verify_csrf();
        $page = $_GET['page'] ?? 'dashboard';

        // 1. Process all form submissions first
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            self::handlePost($page);
            return;
        }

        // 2. Public / Guest GET Routes
        if ($page === 'login') {
            \App\Controllers\AuthController::showLogin();
            return;
        }

        // 3. User Session Actions
        if ($page === 'logout') {
            \App\Controllers\AuthController::logout();
            return;
        }

        // 4. APIs & Downloads
        if ($page === 'api-category-specs') {
            Auth::requireLogin();
            self::apiCategorySpecs();
            return;
        }

        if ($page === 'export-csv') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::csv();
        }

        if ($page === 'export-pdf') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::pdf();
        }

        if ($page === 'import-template') {
            Auth::requireLogin();
            ImportService::downloadTemplate();
        }

        if ($page === 'label') {
            \App\Controllers\LabelController::single();
            return;
        }

        if ($page === 'label-sheet') {
            \App\Controllers\LabelController::sheet();
            return;
        }

        if ($page === 'clearance-print') {
            \App\Controllers\AssignmentController::clearancePrint();
            return;
        }

        if ($page === 'scan') {
            Auth::requireLogin();
            self::scanner();
            return;
        }

        if ($page === 'api-lookup-tag') {
            Auth::requireLogin();
            self::apiLookupTag();
            return;
        }

        if ($page === 'api-alerts') {
            Auth::requireLogin();
            header('Content-Type: application/json');
            echo json_encode([
                'count'  => NotificationService::countPendingAlerts(),
                'alerts' => NotificationService::getActiveAlerts()
            ]);
            exit;
        }

        if ($page === 'audit-logs') {
            Auth::requireRole(['Super Admin', 'IT Administrator']);
            self::auditLogsView();
            return;
        }

        if ($page === 'attachment') {
            Auth::requireLogin();
            $attId = (int)($_GET['id'] ?? 0);
            UploadService::serve($attId);
        }

        if ($page === 'settings') {
            \App\Controllers\SettingsController::index();
            return;
        }

        if ($page === 'asset') {
            \App\Controllers\AssetController::show();
            return;
        }

        if ($page === 'categories') {
            \App\Controllers\CatalogProcurementController::categoriesView();
            return;
        }

        if ($page === 'vendors') {
            \App\Controllers\CatalogProcurementController::vendorsView();
            return;
        }

        if ($page === 'purchases') {
            \App\Controllers\CatalogProcurementController::purchasesView();
            return;
        }

        if ($page === 'inventory') {
            \App\Controllers\InventoryAuditController::index();
            return;
        }

        if ($page === 'import') {
            \App\Controllers\ImportController::index();
            return;
        }

        if ($page === 'category-fields') {
            \App\Controllers\CatalogProcurementController::categoryFieldsView();
            return;
        }

        if ($page === 'assets') {
            \App\Controllers\AssetController::index();
            return;
        }

        if ($page === 'asset-create') {
            \App\Controllers\AssetController::createForm();
            return;
        }

        if ($page === 'assignments') {
            \App\Controllers\AssignmentController::assignments();
            return;
        }

        if ($page === 'clearance') {
            \App\Controllers\AssignmentController::clearanceView();
            return;
        }

        if ($page === 'transfers') {
            \App\Controllers\AssetOperationController::transfersView();
            return;
        }

        if ($page === 'warranties') {
            \App\Controllers\AssetOperationController::warrantiesView();
            return;
        }

        if ($page === 'maintenance') {
            \App\Controllers\MaintenanceController::index();
            return;
        }

        if ($page === 'employees') {
            \App\Controllers\OrganizationController::employeesView();
            return;
        }

        if ($page === 'employee') {
            \App\Controllers\OrganizationController::employeeDetail();
            return;
        }

        if ($page === 'branches') {
            \App\Controllers\OrganizationController::branchesView();
            return;
        }

        if ($page === 'departments') {
            \App\Controllers\OrganizationController::departmentsView();
            return;
        }

        if ($page === 'users') {
            \App\Controllers\OrganizationController::usersView();
            return;
        }

        // 5. Catch-all guard for internal views
        Auth::requireLogin();

        self::render($page);
    }

    private static function handlePost(string $page): void
    {

        // --- AUTHENTICATION (GUEST ACTION) ---
        if ($page === 'login') {
            \App\Controllers\AuthController::login();
            return;
        }

        // --- USER & RBAC ACTIONS ---
        if ($page === 'user-create') {
            \App\Controllers\OrganizationController::createUser();
            return;
        }

        if ($page === 'user-toggle') {
            \App\Controllers\OrganizationController::toggleUser();
            return;
        }

        if ($page === 'user-reset-password') {
            \App\Controllers\OrganizationController::resetUserPassword();
            return;
        }

        // --- ASSET DISPOSAL / DECOMMISSION ACTION ---
        if ($page === 'asset-dispose') {
            \App\Controllers\AssetOperationController::dispose();
            return;
        }

        // --- VENDOR ACTIONS ---

        if ($page === 'vendor-create') {
            \App\Controllers\CatalogProcurementController::createVendor();
            return;
        }

        // --- PURCHASE ACTIONS ---
        if ($page === 'purchase-create') {
            \App\Controllers\CatalogProcurementController::createPurchase();
            return;
        }
        // --- WARRANTY ACTIONS ---
        if ($page === 'warranty-create') {
            \App\Controllers\AssetOperationController::createWarranty();
            return;
        }

        // --- SPECIFICATION DEFINITION ACTIONS ---
        if ($page === 'spec-def-create') {
            \App\Controllers\CatalogProcurementController::createSpecDef();
            return;
        }

        if ($page === 'spec-def-delete') {
            \App\Controllers\CatalogProcurementController::deleteSpecDef();
            return;
        }

        // --- EMPLOYEE CLEARANCE BATCH RETURN ---
        if ($page === 'clearance-batch-return') {
            \App\Controllers\AssignmentController::clearanceBatchReturn();
            return;
        }

        // --- BULK IMPORT ACTION ---
        if ($page === 'bulk-import') {
            \App\Controllers\ImportController::process();
            return;
        }

        // --- ASSET LIFECYCLE & ATTACHMENTS ---
        if ($page === 'transfer-asset') {
            \App\Controllers\AssetOperationController::transfer();
            return;
        }

        // --- ATTACHMENT ACTIONS ---
        if ($page === 'attachment-upload') {
            \App\Controllers\AssetOperationController::uploadAttachment();
            return;
        }

        if ($page === 'attachment-delete') {
            \App\Controllers\AssetOperationController::deleteAttachment();
            return;
        }

        if ($page === 'branch-create') {
            \App\Controllers\OrganizationController::createBranch();
            return;
        }

        if ($page === 'branch-toggle') {
            \App\Controllers\OrganizationController::toggleBranch();
            return;
        }

        // --- DEPARTMENT ACTIONS ---
        if ($page === 'department-create') {
            \App\Controllers\OrganizationController::createDepartment();
            return;
        }

        if ($page === 'department-toggle') {
            \App\Controllers\OrganizationController::toggleDepartment();
            return;
        }

        // --- CATEGORY ACTIONS ---
        if ($page === 'category-create') {
            \App\Controllers\CatalogProcurementController::createCategory();
            return;
        }

        if ($page === 'category-toggle') {
            \App\Controllers\CatalogProcurementController::toggleCategory();
            return;
        }

        // --- ORGANIZATION & DIRECTORY ACTIONS ---

        // --- EMPLOYEE ACTIONS ---
        if ($page === 'employee-create') {
            \App\Controllers\OrganizationController::createEmployee();
            return;
        }

        if ($page === 'employee-status') {
            \App\Controllers\OrganizationController::updateEmployeeStatus();
            return;
        }

        // --- ASSET ACTIONS ---
        if ($page === 'asset-create') {
            \App\Controllers\AssetController::store();
            return;
        }

        if ($page === 'asset-update') {
            \App\Controllers\AssetController::update();
            return;
        }

        if ($page === 'assign') {
            \App\Controllers\AssignmentController::assign();
            return;
        }

        if ($page === 'return-asset') {
            \App\Controllers\AssetOperationController::returnAsset();
            return;
        }

        if ($page === 'verify-asset') {
            \App\Controllers\MaintenanceController::verifyAsset();
            return;
        }

        if ($page === 'maintenance-create') {
            \App\Controllers\MaintenanceController::store();
            return;
        }

        // --- MAINTENANCE TICKET ACTIONS ---
        if ($page === 'maintenance-update') {
            \App\Controllers\MaintenanceController::update();
            return;
        }

        // --- SITE SETTINGS & BRANDING ---
        if ($page === 'settings-save') {
            \App\Controllers\SettingsController::save();
            return;
        }

        // --- SMTP TEST DISPATCH ACTION ---
        if ($page === 'settings-test-smtp') {
            \App\Controllers\SettingsController::sendTestMail();
            return;
        }
        if ($page === 'maintenance-resolve') {
            \App\Controllers\MaintenanceController::resolve();
            return;
        }

        // --- INVENTORY AUDIT SESSIONS ---
        if ($page === 'inventory-create') {
            \App\Controllers\InventoryAuditController::createSession();
            return;
        }

        redirect(url('dashboard'));
    }

    private static function apiCategorySpecs(): never
    {
        header('Content-Type: application/json');
        $catId = (int)($_GET['category_id'] ?? 0);
        $defs = Database::pdo()->prepare('SELECT id, field_name, field_label, field_type, field_options FROM category_spec_definitions WHERE category_id = ? ORDER BY sort_order, id ASC');
        $defs->execute([$catId]);
        $rows = $defs->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['options'] = $r['field_options'] ? json_decode($r['field_options'], true) : [];
            unset($r['field_options']);
        }

        echo json_encode(['specs' => $rows]);
        exit;
    }

    private static function render(string $page): void
    {
        switch ($page) {
            case 'dashboard':
                self::dashboard();
                break;
            case 'assets':
                \App\Controllers\AssetController::index();
                break;
            case 'asset-create':
                \App\Controllers\AssetController::createForm();
                break;
            case 'reports':
                self::reports();
                break;
            default:
                http_response_code(404);
                self::layout('Not Found', fn() => print('<div class="alert alert-warning">The requested page does not exist.</div>'));
        }
    }

    private static function dashboard(): void
    {
        $pdo = Database::pdo();
        $counts = [];
        foreach (['all' => 'SELECT COUNT(*) FROM assets', 'available' => "SELECT COUNT(*) FROM assets WHERE status='available'", 'assigned' => "SELECT COUNT(*) FROM assets WHERE status='assigned'", 'maintenance' => "SELECT COUNT(*) FROM assets WHERE status='maintenance'", 'retired' => "SELECT COUNT(*) FROM assets WHERE status='retired'", 'missing' => "SELECT COUNT(*) FROM assets WHERE status='missing'"] as $k => $q) {
            $counts[$k] = (int)$pdo->query($q)->fetchColumn();
        }

        $alerts = NotificationService::getActiveAlerts();

        self::layout('Dashboard', function () use ($counts, $alerts, $pdo) { ?>
            <div class="row g-3 mb-4">
                <?php foreach (['all' => 'Total Assets', 'available' => 'Available', 'assigned' => 'Assigned', 'maintenance' => 'Maintenance', 'retired' => 'Retired', 'missing' => 'Missing'] as $k => $label): ?>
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


    private static function reports(): void
    {
        require_once ROOT_PATH . '/app/Exports.php';
        $pdo = Database::pdo();

        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $categories = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active=1 ORDER BY code')->fetchAll();

        [$sql, $params] = Exports::buildFilterQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalCost = 0.0;
        $availCount = 0;
        $assignCount = 0;
        foreach ($rows as $r) {
            if ($r['unit_cost']) $totalCost += (float)$r['unit_cost'];
            if ($r['status'] === 'available') $availCount++;
            if ($r['status'] === 'assigned') $assignCount++;
        }

        $filterQuery = http_build_query([
            'branch_id'   => $_GET['branch_id'] ?? '',
            'category_id' => $_GET['category_id'] ?? '',
            'status'      => $_GET['status'] ?? '',
            'q'           => $_GET['q'] ?? ''
        ]);

        self::layout('Asset Reports & Analytics', function () use ($rows, $branches, $categories, $totalCost, $availCount, $assignCount, $filterQuery) { ?>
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



    private static function simpleTable(string $title, string $sql): void
    {
        $rows = Database::pdo()->query($sql)->fetchAll();
        self::layout($title, function () use ($rows) {
            if (!$rows) {
                echo '<div class="alert alert-info">No records found.</div>';
                return;
            } ?>
            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <?php foreach (array_keys($rows[0]) as $k): ?>
                                    <th><?= e(ucwords(str_replace('_', ' ', $k))) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <?php foreach ($r as $v): ?>
                                        <td><?= e($v ?? '') ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }


    public static function layout(string $title, callable $contentRenderer): void
    {
        $user = Auth::user();
        $isLoggedIn = (bool)$user;
        $activePage = $_GET['page'] ?? 'dashboard';

        // Load custom appearance from database
        $appName = setting('app_name', 'NSG IT Assets');
        $appLogo = setting('app_logo', '');
        $sidebarBg = setting('sidebar_bg', '#1e293b');
        $sidebarText = setting('sidebar_text', '#e2e8f0');
        $sidebarActive = setting('sidebar_active', '#0284c7');
        ?>
        <!DOCTYPE html>
        <html lang="en">

        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?= e($title) ?> — <?= e($appName) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
            <style>
                :root {
                    --sb-bg: <?= e($sidebarBg) ?>;
                    --sb-text: <?= e($sidebarText) ?>;
                    --sb-active: <?= e($sidebarActive) ?>;
                }

                body {
                    background-color: #f8fafc;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                }

                .app-wrapper {
                    display: flex;
                    min-height: 100vh;
                }

                .app-sidebar {
                    width: 260px;
                    background-color: var(--sb-bg);
                    color: var(--sb-text);
                    display: flex;
                    flex-direction: column;
                    flex-shrink: 0;
                    border-right: 1px solid rgba(0, 0, 0, 0.1);
                }

                .sidebar-brand {
                    padding: 1.25rem 1.5rem;
                    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
                    display: flex;
                    align-items: center;
                    gap: 0.75rem;
                    color: #fff;
                    text-decoration: none;
                }

                .sidebar-menu {
                    padding: 1rem 0;
                    overflow-y: auto;
                    flex-grow: 1;
                }

                .menu-header {
                    font-size: 0.7rem;
                    font-weight: 700;
                    text-transform: uppercase;
                    letter-spacing: 0.08em;
                    padding: 0.75rem 1.5rem 0.25rem;
                    color: rgba(255, 255, 255, 0.45);
                }

                .menu-item {
                    display: flex;
                    align-items: center;
                    padding: 0.55rem 1.5rem;
                    color: var(--sb-text);
                    text-decoration: none;
                    font-size: 0.88rem;
                    font-weight: 500;
                    transition: all 0.15s ease-in-out;
                }

                .menu-item i {
                    width: 22px;
                    font-size: 1.05rem;
                    margin-right: 0.75rem;
                    opacity: 0.8;
                }

                .menu-item:hover {
                    color: #ffffff;
                    background-color: rgba(255, 255, 255, 0.08);
                }

                .menu-item.active {
                    color: #ffffff;
                    background-color: var(--sb-active);
                    font-weight: 600;
                }

                .menu-item.active i {
                    opacity: 1;
                }

                .app-main {
                    flex-grow: 1;
                    display: flex;
                    flex-direction: column;
                    min-width: 0;
                }

                .top-navbar {
                    height: 64px;
                    background: #ffffff;
                    border-bottom: 1px solid #e2e8f0;
                    padding: 0 1.75rem;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                }

                .app-content {
                    padding: 1.75rem;
                    flex-grow: 1;
                }
            </style>
        </head>

        <body>
            <?php if ($isLoggedIn): ?>
                <div class="app-wrapper">
                    <!-- Vertical Left Sidebar -->
                    <aside class="app-sidebar">
                        <a href="<?= url('dashboard') ?>" class="sidebar-brand">
                            <?php
                            $logoFsPath = ROOT_PATH . '/public/' . ltrim($appLogo ?? '', '/');
                            if (!empty($appLogo) && file_exists($logoFsPath)):
                            ?>
                                <img src="/nsg_asset/public/<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 38px; max-width: 170px; object-fit: contain;">
                            <?php else: ?>
                                <i class="bi bi-cpu fs-4 text-primary"></i>
                                <span class="fw-bold tracking-tight"><?= e($appName) ?></span>
                            <?php endif; ?>
                        </a>

                        <div class="sidebar-menu">
                            <div class="menu-header">Overview</div>
                            <a href="<?= url('dashboard') ?>" class="menu-item <?= $activePage === 'dashboard' ? 'active' : '' ?>">
                                <i class="bi bi-speedometer2"></i> Dashboard
                            </a>

                            <div class="menu-header">Asset Operations</div>
                            <a href="<?= url('assets') ?>" class="menu-item <?= $activePage === 'assets' ? 'active' : '' ?>">
                                <i class="bi bi-laptop"></i> All Assets
                            </a>
                            <a href="<?= url('asset-create') ?>" class="menu-item <?= $activePage === 'asset-create' ? 'active' : '' ?>">
                                <i class="bi bi-plus-circle"></i> Register Asset
                            </a>
                            <a href="<?= url('assignments') ?>" class="menu-item <?= $activePage === 'assignments' ? 'active' : '' ?>">
                                <i class="bi bi-arrow-left-right"></i> Custody / Assignments
                            </a>
                            <a href="<?= url('transfers') ?>" class="menu-item <?= $activePage === 'transfers' ? 'active' : '' ?>">
                                <i class="bi bi-truck"></i> Branch Transfers
                            </a>
                            <a href="<?= url('scan') ?>" class="menu-item <?= $activePage === 'scan' ? 'active' : '' ?>">
                                <i class="bi bi-upc-scan"></i> Scan Barcode
                            </a>

                            <div class="menu-header">Procurement & Care</div>
                            <a href="<?= url('purchases') ?>" class="menu-item <?= $activePage === 'purchases' ? 'active' : '' ?>">
                                <i class="bi bi-cart3"></i> Procurement & POs
                            </a>
                            <a href="<?= url('warranties') ?>" class="menu-item <?= $activePage === 'warranties' ? 'active' : '' ?>">
                                <i class="bi bi-shield-check"></i> Warranties
                            </a>
                            <a href="<?= url('maintenance') ?>" class="menu-item <?= $activePage === 'maintenance' ? 'active' : '' ?>">
                                <i class="bi bi-tools"></i> Maintenance & Repairs
                            </a>
                            <a href="<?= url('inventory') ?>" class="menu-item <?= $activePage === 'inventory' ? 'active' : '' ?>">
                                <i class="bi bi-clipboard-check"></i> Audit Sessions
                            </a>

                            <div class="menu-header">Directory & Fleet</div>
                            <a href="<?= url('employees') ?>" class="menu-item <?= $activePage === 'employees' ? 'active' : '' ?>">
                                <i class="bi bi-people"></i> Employees
                            </a>
                            <a href="<?= url('branches') ?>" class="menu-item <?= $activePage === 'branches' ? 'active' : '' ?>">
                                <i class="bi bi-building"></i> Branches
                            </a>
                            <a href="<?= url('departments') ?>" class="menu-item <?= $activePage === 'departments' ? 'active' : '' ?>">
                                <i class="bi bi-diagram-3"></i> Departments
                            </a>
                            <a href="<?= url('categories') ?>" class="menu-item <?= $activePage === 'categories' ? 'active' : '' ?>">
                                <i class="bi bi-tags"></i> Categories & Specs
                            </a>
                            <a href="<?= url('vendors') ?>" class="menu-item <?= $activePage === 'vendors' ? 'active' : '' ?>">
                                <i class="bi bi-shop"></i> Vendors
                            </a>

                            <div class="menu-header">Data & Admin</div>
                            <a href="<?= url('reports') ?>" class="menu-item <?= $activePage === 'reports' ? 'active' : '' ?>">
                                <i class="bi bi-file-earmark-bar-graph"></i> Reports & Labels
                            </a>
                            <a href="<?= url('import') ?>" class="menu-item <?= $activePage === 'import' ? 'active' : '' ?>">
                                <i class="bi bi-file-earmark-spreadsheet"></i> Bulk Excel Import
                            </a>
                            <a href="<?= url('audit-logs') ?>" class="menu-item <?= $activePage === 'audit-logs' ? 'active' : '' ?>">
                                <i class="bi bi-clock-history"></i> Audit Trail
                            </a>
                            <?php if (($user['role'] ?? '') === 'Super Admin'): ?>
                                <a href="<?= url('users') ?>" class="menu-item <?= $activePage === 'users' ? 'active' : '' ?>">
                                    <i class="bi bi-person-lock"></i> User Accounts
                                </a>
                                <a href="<?= url('settings') ?>" class="menu-item <?= $activePage === 'settings' ? 'active' : '' ?>">
                                    <i class="bi bi-gear"></i> Site Settings
                                </a>
                            <?php endif; ?>
                        </div>
                    </aside>

                    <!-- Main Content Area -->
                    <div class="app-main">
                        <header class="top-navbar">
                            <div class="d-flex align-items-center gap-2">
                                <h5 class="mb-0 fw-bold text-dark"><?= e($title) ?></h5>
                            </div>
                            <div class="d-flex align-items-center gap-3">
                                <span class="badge bg-light text-dark border px-2 py-1">
                                    <i class="bi bi-person-circle me-1"></i> <?= e($user['name']) ?> (<?= e($user['role_name'] ?? 'Admin') ?>)
                                </span>
                                <a href="<?= url('logout') ?>" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-box-arrow-right"></i> Logout
                                </a>
                            </div>
                        </header>

                        <main class="app-content">
                            <?php if ($msg = flash('success')): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <?= e($msg) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            <?php if ($msg = flash('danger')): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <?= e($msg) ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>

                            <?php $contentRenderer(); ?>
                        </main>
                    </div>
                </div>
            <?php else: ?>
                <div class="container py-5">
                    <?php $contentRenderer(); ?>
                </div>
            <?php endif; ?>

            <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        </body>

        </html>
        <?php
    }


    private static function apiLookupTag(): never
    {
        header('Content-Type: application/json');
        $tag = trim($_GET['tag'] ?? '');
        $stmt = Database::pdo()->prepare("SELECT id, asset_tag, name, status FROM assets WHERE asset_tag = ? OR serial_number = ? LIMIT 1");
        $stmt->execute([$tag, $tag]);
        $asset = $stmt->fetch();

        echo json_encode([
            'found' => (bool)$asset,
            'asset' => $asset,
            'url'   => $asset ? url('asset', ['id' => $asset['id']]) : null
        ]);
        exit;
    }

    private static function scanner(): void
    {
        self::layout('Asset Barcode & QR Scanner', function () { ?>
            <div class="row justify-content-center">
                <div class="col-md-6 col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Live Camera Scanner</span>
                            <span class="badge bg-primary">QR & Code 128</span>
                        </div>
                        <div class="card-body text-center">
                            <div id="reader" style="width: 100%; min-height: 280px; border-radius: 8px; overflow: hidden; background: #000;"></div>
                            <div id="scanFeedback" class="alert alert-info mt-3 d-none">
                                Scanning active. Hold label in front of camera...
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Manual Tag / Serial Lookup</div>
                        <div class="card-body">
                            <form onsubmit="handleManualLookup(event)" class="d-flex gap-2">
                                <input class="form-control font-monospace text-uppercase" id="manualTagInput" placeholder="e.g. NSG-DHK-100001" required>
                                <button class="btn btn-primary">Find</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <script src="https://unpkg.com/html5-qrcode"></script>
            <script>
                function onScanSuccess(decodedText) {
                    let cleaned = decodedText.trim();
                    try {
                        let parsed = new URL(cleaned);
                        let id = parsed.searchParams.get('id');
                        if (id && parsed.searchParams.get('page') === 'asset') {
                            window.location.href = '?page=asset&id=' + id;
                            return;
                        }
                    } catch (e) {}

                    fetch('?page=api-lookup-tag&tag=' + encodeURIComponent(cleaned))
                        .then(r => r.json())
                        .then(res => {
                            if (res.found && res.url) {
                                window.location.href = res.url;
                            } else {
                                alert('Tag or serial not recognized: ' + cleaned);
                            }
                        });
                }

                function handleManualLookup(e) {
                    e.preventDefault();
                    let val = document.getElementById('manualTagInput').value.trim();
                    if (val) onScanSuccess(val);
                }

                let html5QrcodeScanner = new Html5QrcodeScanner(
                    "reader", {
                        fps: 10,
                        qrbox: {
                            width: 250,
                            height: 180
                        },
                        aspectRatio: 1.0
                    },
                    false
                );
                html5QrcodeScanner.render(onScanSuccess);
            </script>
        <?php });
    }

    private static function auditLogsView(): void
    {
        $pdo = Database::pdo();

        $cols = $pdo->query("SHOW COLUMNS FROM audit_logs")->fetchAll(\PDO::FETCH_COLUMN);
        $typeCol = in_array('entity_type', $cols, true) ? 'entity_type' : (in_array('target_type', $cols, true) ? 'target_type' : (in_array('table_name', $cols, true) ? 'table_name' : null));
        $idCol = in_array('entity_id', $cols, true) ? 'entity_id' : (in_array('target_id', $cols, true) ? 'target_id' : (in_array('row_id', $cols, true) ? 'row_id' : null));

        $where = ['1=1'];
        $params = [];

        $action = trim($_GET['action_filter'] ?? '');
        if ($action !== '' && in_array('action', $cols, true)) {
            $where[] = 'al.action = ?';
            $params[] = $action;
        }

        $entity = trim($_GET['entity_filter'] ?? '');
        if ($entity !== '' && $typeCol) {
            $where[] = "al.`{$typeCol}` = ?";
            $params[] = $entity;
        }

        $search = trim($_GET['q'] ?? '');
        if ($search !== '') {
            $where[] = '(u.name LIKE ? OR al.ip_address LIKE ? OR al.details LIKE ?)';
            $params = array_merge($params, ["%$search%", "%$search%", "%$search%"]);
        }

        $sql = "SELECT al.*, u.name as user_name, u.email as user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY al.id DESC
                LIMIT 150";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $actions = in_array('action', $cols, true)
            ? $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN)
            : [];

        $entities = $typeCol
            ? $pdo->query("SELECT DISTINCT `{$typeCol}` FROM audit_logs ORDER BY `{$typeCol}` ASC")->fetchAll(PDO::FETCH_COLUMN)
            : [];

        self::layout('System Audit Trail', function () use ($logs, $actions, $entities, $typeCol, $idCol) { ?>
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
                                            'create' => 'success',
                                            'transfer' => 'primary',
                                            'assign' => 'info',
                                            'return' => 'warning',
                                            'dispose_asset' => 'danger',
                                            default => 'secondary'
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

    private static function usersView(): void
    {
        Auth::requireRole(['Super Admin']);
        $pdo = Database::pdo();

        $users = $pdo->query('
            SELECT u.*, r.name as role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            ORDER BY u.id ASC
        ')->fetchAll();

        $roles = $pdo->query('SELECT id, name FROM roles ORDER BY id ASC')->fetchAll();

        self::layout('User & Access Management', function () use ($users, $roles) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Create User Account</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('user-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Alex Johnson" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email Address (Login)</label>
                                    <input class="form-control" type="email" name="email" placeholder="alex@noorstaffing.com" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Password</label>
                                    <input class="form-control" type="password" name="password" minlength="6" placeholder="Min 6 characters" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Role Permission</label>
                                    <select class="form-select" name="role_id" required>
                                        <option value="">Select Role...</option>
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn-primary w-100">Create Account</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>System Operators & Administrators</span>
                            <span class="badge bg-secondary"><?= count($users) ?> Accounts</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Name & Email</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $u): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold"><?= e($u['name']) ?></div>
                                                <div class="small text-secondary"><?= e($u['email']) ?></div>
                                            </td>
                                            <td>
                                                <span class="badge <?= $u['role_name'] === 'Super Admin' ? 'text-bg-danger' : 'text-bg-primary' ?>">
                                                    <?= e($u['role_name']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?= $u['is_active']
                                                    ? '<span class="badge text-bg-success">Active</span>'
                                                    : '<span class="badge text-bg-secondary">Disabled</span>'
                                                ?>
                                            </td>
                                            <td>
                                                <div class="d-flex gap-1">
                                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#pwModal<?= $u['id'] ?>">Password</button>
                                                    <?php if ((int)$u['id'] !== (int)Auth::user()['id']): ?>
                                                        <form method="post" action="<?= url('user-toggle') ?>" onsubmit="return confirm('Toggle status for this account?');">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <button class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                                <?= $u['is_active'] ? 'Disable' : 'Enable' ?>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="modal fade" id="pwModal<?= $u['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog modal-sm">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h6 class="modal-title fw-bold">Reset Password</h6>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="post" action="<?= url('user-reset-password') ?>">
                                                                <div class="modal-body">
                                                                    <?= csrf_field() ?>
                                                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                                    <div class="mb-3">
                                                                        <label class="form-label small">New Password for <?= e($u['name']) ?></label>
                                                                        <input class="form-control form-control-sm" type="password" name="new_password" minlength="6" placeholder="Min 6 characters" required>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button class="btn btn-sm btn-primary">Update</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
<?php });
    }
}
