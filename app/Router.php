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

        // 5. Catch-all guard for internal views
        Auth::requireLogin();

        self::render($page);
    }

    private static function handlePost(string $page): void
    {
        $pdo = Database::pdo();
        $currentUser = Auth::user();
        $uid = $currentUser ? (int)($currentUser['id'] ?? 0) : 0;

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
                self::assets();
                break;
            case 'asset-create':
                self::assetForm();
                break;
            case 'transfers':
                self::transfersView();
                break;
            case 'employees':
                self::employeesView();
                break;
            case 'employee':
                self::employeeDetail();
                break;
            case 'clearance':
                self::clearanceView();
                break;
            case 'warranties':
                self::warrantiesView();
                break;
            case 'branches':
                self::branchesView();
                break;
            case 'departments':
                self::departmentsView();
                break;
            case 'assignments':
                self::assignments();
                break;
            case 'maintenance':
                self::maintenance();
                break;
            case 'reports':
                self::reports();
                break;
            case 'users':
                Auth::requireRole(['Super Admin']);
                self::usersView();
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

    private static function assets(): void
    {
        $pdo = Database::pdo();
        $where = '1=1';
        $args = [];
        $search = trim($_GET['q'] ?? '');
        if ($search !== '') {
            $where = '(a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR e.name LIKE ?)';
            $args = ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"];
        }
        $s = $pdo->prepare("SELECT a.*, b.name as branch, b.code as branch_code, c.name as category, e.name as employee FROM assets a JOIN branches b ON b.id=a.branch_id JOIN asset_categories c ON c.id=a.category_id LEFT JOIN asset_assignments aa ON aa.asset_id=a.id AND aa.returned_at IS NULL LEFT JOIN employees e ON e.id=aa.employee_id WHERE {$where} ORDER BY a.id DESC");
        $s->execute($args);
        $rows = $s->fetchAll();

        self::layout('Asset Register', function () use ($rows, $search) { ?>
            <div class="d-flex justify-content-between mb-3">
                <form class="d-flex gap-2">
                    <input type="hidden" name="page" value="assets">
                    <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search asset ID, serial, employee...">
                    <button class="btn btn-outline-secondary">Search</button>
                </form>
                <div class="d-flex gap-2">
                    <a class="btn btn-outline-primary" href="<?= url('import') ?>">Bulk Import</a>
                    <a class="btn btn-primary" href="<?= url('asset-create') ?>">Add Asset</a>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Asset ID</th>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Branch</th>
                                <th>Assigned To</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><a href="<?= url('asset', ['id' => $r['id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a></td>
                                    <td><?= e($r['name']) ?></td>
                                    <td><?= e($r['category']) ?></td>
                                    <td><?= e($r['branch_code']) ?></td>
                                    <td><?= e($r['employee'] ?? '—') ?></td>
                                    <td><?= status_badge($r['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function assetForm(): void
    {
        $pdo = Database::pdo();
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $cats = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active=1 ORDER BY code')->fetchAll();
        $purchases = $pdo->query('SELECT p.id, p.po_number, p.purchase_date, v.name as vendor_name FROM purchases p LEFT JOIN vendors v ON v.id=p.vendor_id ORDER BY p.purchase_date DESC LIMIT 50')->fetchAll();

        self::layout('Register Asset', function () use ($branches, $cats, $purchases) { ?>
            <div class="card shadow-sm">
                <div class="card-body">
                    <form method="post" action="<?= url('asset-create') ?>">
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Asset Name</label>
                                <input class="form-control" name="name" placeholder="e.g. Dell Latitude 5450" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Office / Branch</label>
                                <select class="form-select" name="branch_id" required>
                                    <option value="">Select Branch...</option>
                                    <?php foreach ($branches as $b): ?>
                                        <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Category</label>
                                <select class="form-select" name="category_id" id="assetCategorySelector" onchange="fetchCategorySpecs(this.value)" required>
                                    <option value="">Select Category...</option>
                                    <?php foreach ($cats as $c): ?>
                                        <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (Code: <?= $c['code'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Manufacturer</label>
                                <input class="form-control" name="manufacturer" placeholder="e.g. Dell, HP, Apple">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Model</label>
                                <input class="form-control" name="model" placeholder="e.g. Latitude 5450">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Serial Number</label>
                                <input class="form-control font-monospace" name="serial_number" placeholder="e.g. 5CD2345XYZ">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Unit Cost</label>
                                <input class="form-control" type="number" step="0.01" name="unit_cost" placeholder="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Currency</label>
                                <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Initial Condition</label>
                                <select class="form-select" name="condition_status">
                                    <option value="new">New</option>
                                    <option value="good" selected>Good</option>
                                    <option value="fair">Fair</option>
                                    <option value="damaged">Damaged</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Linked Purchase Order (Optional)</label>
                                <select class="form-select" name="purchase_id">
                                    <option value="">None / Standalone Procurement</option>
                                    <?php foreach ($purchases as $p): ?>
                                        <option value="<?= $p['id'] ?>">
                                            <?= e($p['po_number'] ?? 'PO #' . $p['id']) ?> (<?= e($p['vendor_name'] ?? 'Vendor') ?> - <?= e($p['purchase_date']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12 d-none" id="dynamicSpecsContainer">
                                <div class="card bg-light border-secondary-subtle">
                                    <div class="card-header bg-white fw-bold">Category-Specific Specifications</div>
                                    <div class="card-body">
                                        <div class="row g-3" id="dynamicSpecsFields"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea class="form-control" name="notes" rows="2"></textarea>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary">Register Asset & Generate Unique Tag</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <script>
                function fetchCategorySpecs(categoryId) {
                    const container = document.getElementById('dynamicSpecsContainer');
                    const fields = document.getElementById('dynamicSpecsFields');
                    fields.innerHTML = '';

                    if (!categoryId) {
                        container.classList.add('d-none');
                        return;
                    }

                    fetch('?page=api-category-specs&category_id=' + categoryId)
                        .then(res => res.json())
                        .then(data => {
                            if (!data.specs || data.specs.length === 0) {
                                container.classList.add('d-none');
                                return;
                            }
                            container.classList.remove('d-none');
                            data.specs.forEach(s => {
                                const col = document.createElement('div');
                                col.className = 'col-md-4';

                                let inputHtml = '';
                                if (s.field_type === 'select' && s.options && s.options.length > 0) {
                                    inputHtml = `<select class="form-select" name="specs[${s.id}]">
                                        <option value="">Select ${s.field_label}...</option>
                                        ${s.options.map(opt => `<option value="${opt}">${opt}</option>`).join('')}
                                    </select>`;
                                } else if (s.field_type === 'number') {
                                    inputHtml = `<input type="number" step="any" class="form-control" name="specs[${s.id}]" placeholder="${s.field_label}">`;
                                } else {
                                    inputHtml = `<input type="text" class="form-control" name="specs[${s.id}]" placeholder="${s.field_label}">`;
                                }

                                col.innerHTML = `<label class="form-label small fw-semibold">${s.field_label}</label>${inputHtml}`;
                                fields.appendChild(col);
                            });
                        })
                        .catch(() => container.classList.add('d-none'));
                }
            </script>
        <?php });
    }



    private static function transfersView(): void
    {
        $pdo = Database::pdo();
        $sql = 'SELECT t.*, a.asset_tag, a.name as asset_name, fb.code as from_code, tb.code as to_code, fe.name as from_emp, te.name as to_emp, u.name as user_name FROM asset_transfers t JOIN assets a ON a.id=t.asset_id JOIN branches fb ON fb.id=t.from_branch_id JOIN branches tb ON tb.id=t.to_branch_id LEFT JOIN employees fe ON fe.id=t.from_employee_id LEFT JOIN employees te ON te.id=t.to_employee_id JOIN users u ON u.id=t.transferred_by ORDER BY t.transfer_date DESC';
        $rows = $pdo->query($sql)->fetchAll();

        self::layout('Global Asset Transfers Log', function () use ($rows) { ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                    <span>All Inter-Branch & Custody Transfers</span>
                    <span class="badge bg-secondary"><?= count($rows) ?> Transfers</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Asset Tag & Device</th>
                                <th>Branch Route</th>
                                <th>Custody Route</th>
                                <th>Reason</th>
                                <th>Transferred By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-4">No transfer activity recorded yet.</td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><?= e($r['transfer_date']) ?></td>
                                    <td>
                                        <a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a>
                                        <div class="small text-secondary"><?= e($r['asset_name']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge text-bg-light border font-monospace"><?= e($r['from_code']) ?></span>
                                        →
                                        <span class="badge text-bg-dark font-monospace"><?= e($r['to_code']) ?></span>
                                    </td>
                                    <td>
                                        <?= e($r['from_emp'] ?? 'In Stock') ?>
                                        →
                                        <strong><?= e($r['to_emp'] ?? 'In Stock') ?></strong>
                                    </td>
                                    <td><?= e($r['reason'] ?? '—') ?></td>
                                    <td><?= e($r['user_name']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }

    private static function employeesView(): void
    {
        $pdo = Database::pdo();
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll();
        $departments = $pdo->query('SELECT id, name FROM departments WHERE is_active=1 ORDER BY name')->fetchAll();

        $search = trim($_GET['q'] ?? '');
        $where = '1=1';
        $params = [];
        if ($search !== '') {
            $where = '(e.name LIKE ? OR e.employee_code LIKE ? OR e.email LIKE ? OR e.job_title LIKE ?)';
            $params = ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"];
        }

        $stmt = $pdo->prepare("SELECT e.*, d.name as department_name, b.name as branch_name, b.code as branch_code, (SELECT COUNT(*) FROM asset_assignments WHERE employee_id=e.id AND returned_at IS NULL) as active_assets FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN branches b ON b.id=e.branch_id WHERE {$where} ORDER BY e.id DESC");
        $stmt->execute($params);
        $employees = $stmt->fetchAll();

        self::layout('Employee Directory & Offboarding', function () use ($employees, $branches, $departments, $search) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register New Employee</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('employee-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Employee ID / Code</label>
                                    <input class="form-control" name="employee_code" placeholder="e.g. NSG-EMP-104" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. John Doe" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email Address</label>
                                    <input class="form-control" type="email" name="email" placeholder="john.doe@noorstaffing.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Phone Number</label>
                                    <input class="form-control" name="phone" placeholder="e.g. +1 555-0199">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Job Title / Designation</label>
                                    <input class="form-control" name="job_title" placeholder="e.g. Senior Recruiter">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Primary Office / Branch</label>
                                    <select class="form-select" name="branch_id">
                                        <option value="">Select Branch...</option>
                                        <?php foreach ($branches as $b): ?>
                                            <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Department</label>
                                    <select class="form-select" name="department_id">
                                        <option value="">Select Department...</option>
                                        <?php foreach ($departments as $d): ?>
                                            <option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn-primary w-100">Add Employee</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">Employee Roster (<?= count($employees) ?>)</span>
                            <form class="d-flex gap-2">
                                <input type="hidden" name="page" value="employees">
                                <input class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search employee...">
                                <button class="btn btn-sm btn-outline-secondary">Search</button>
                            </form>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Name</th>
                                        <th>Department / Role</th>
                                        <th>Branch</th>
                                        <th>Assigned Devices</th>
                                        <th>Status</th>
                                        <th>Clearance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($employees as $e): ?>
                                        <tr>
                                            <td><span class="badge text-bg-light border font-monospace"><?= e($e['employee_code']) ?></span></td>
                                            <td>
                                                <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="fw-bold text-decoration-none"><?= e($e['name']) ?></a>
                                                <div class="small text-secondary"><?= e($e['email'] ?? 'No email') ?></div>
                                            </td>
                                            <td>
                                                <div><?= e($e['job_title'] ?? 'Staff') ?></div>
                                                <div class="small text-secondary"><?= e($e['department_name'] ?? 'Unassigned') ?></div>
                                            </td>
                                            <td><?= e($e['branch_code'] ?? '—') ?></td>
                                            <td>
                                                <?php if ($e['active_assets'] > 0): ?>
                                                    <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="badge text-bg-primary text-decoration-none">
                                                        <?= $e['active_assets'] ?> Assigned
                                                    </a>
                                                <?php else: ?>
                                                    <span class="badge text-bg-light border text-secondary">0 Assets</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $stMap = ['active' => 'success', 'inactive' => 'secondary', 'terminated' => 'danger'];
                                                ?>
                                                <span class="badge text-bg-<?= $stMap[$e['status']] ?? 'secondary' ?>"><?= ucfirst($e['status']) ?></span>
                                            </td>
                                            <td>
                                                <a class="btn btn-sm btn-outline-danger" href="<?= url('clearance', ['id' => $e['id']]) ?>">
                                                    Offboarding
                                                </a>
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

    private static function employeeDetail(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT e.*, d.name as department_name, b.name as branch_name, b.code as branch_code FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN branches b ON b.id=e.branch_id WHERE e.id = ?');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            http_response_code(404);
            self::layout('Employee Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        $curStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name, a.status as asset_status, c.name as category_name FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN asset_categories c ON c.id=a.category_id WHERE aa.employee_id = ? AND aa.returned_at IS NULL ORDER BY aa.assigned_at DESC');
        $curStmt->execute([$id]);
        $activeAssets = $curStmt->fetchAll();

        $histStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name, c.name as category_name FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN asset_categories c ON c.id=a.category_id WHERE aa.employee_id = ? AND aa.returned_at IS NOT NULL ORDER BY aa.returned_at DESC');
        $histStmt->execute([$id]);
        $historyAssets = $histStmt->fetchAll();

        self::layout('Profile: ' . $emp['name'], function () use ($emp, $activeAssets, $historyAssets) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <h4 class="card-title fw-bold"><?= e($emp['name']) ?></h4>
                            <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Employee Code</span>
                                    <span class="font-monospace fw-bold"><?= e($emp['employee_code']) ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Branch</span>
                                    <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Department</span>
                                    <span><?= e($emp['department_name'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Email</span>
                                    <span><?= e($emp['email'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Phone</span>
                                    <span><?= e($emp['phone'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Employment Status</span>
                                    <span class="badge text-bg-<?= $emp['status'] === 'active' ? 'success' : 'secondary' ?>"><?= ucfirst($emp['status']) ?></span>
                                </li>
                            </ul>
                            <div class="mt-3">
                                <a class="btn btn-outline-danger w-100" href="<?= url('clearance', ['id' => $emp['id']]) ?>">
                                    Employee Clearance / Offboarding
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Currently Assigned Devices (<?= count($activeAssets) ?>)</span>
                            <a class="btn btn-sm btn-primary" href="<?= url('assignments') ?>">Assign More</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device Name</th>
                                        <th>Category</th>
                                        <th>Assigned Date</th>
                                        <th>Condition Out</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($activeAssets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-3">No devices currently in custody.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($activeAssets as $a): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $a['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($a['asset_tag']) ?></a></td>
                                            <td><?= e($a['asset_name']) ?></td>
                                            <td><?= e($a['category_name']) ?></td>
                                            <td><?= e($a['assigned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($a['condition_out']) ?></span></td>
                                            <td>
                                                <form method="post" action="<?= url('return-asset') ?>" class="d-flex gap-1">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                                    <input type="hidden" name="asset_id" value="<?= $a['asset_id'] ?>">
                                                    <select name="condition_in" class="form-select form-select-sm">
                                                        <option value="good">Good</option>
                                                        <option value="fair">Fair</option>
                                                        <option value="damaged">Damaged</option>
                                                    </select>
                                                    <button class="btn btn-sm btn-outline-danger">Return</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Device Custody History</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device</th>
                                        <th>Category</th>
                                        <th>Assigned</th>
                                        <th>Returned</th>
                                        <th>Return Condition</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($historyAssets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-3">No historical records.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($historyAssets as $h): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $h['asset_id']]) ?>" class="font-monospace"><?= e($h['asset_tag']) ?></a></td>
                                            <td><?= e($h['asset_name']) ?></td>
                                            <td><?= e($h['category_name']) ?></td>
                                            <td><?= e($h['assigned_at']) ?></td>
                                            <td><?= e($h['returned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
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

    private static function clearanceView(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $pdo = Database::pdo();

        $stmt = $pdo->prepare('SELECT e.*, d.name as department_name, b.name as branch_name, b.code as branch_code FROM employees e LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN branches b ON b.id=e.branch_id WHERE e.id = ?');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            http_response_code(404);
            self::layout('Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        $aStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name, c.name as category_name, a.serial_number FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN asset_categories c ON c.id=a.category_id WHERE aa.employee_id = ? AND aa.returned_at IS NULL');
        $aStmt->execute([$id]);
        $activeAssets = $aStmt->fetchAll();

        $hStmt = $pdo->prepare('SELECT aa.*, a.asset_tag, a.name as asset_name FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id WHERE aa.employee_id = ? AND aa.returned_at IS NOT NULL ORDER BY aa.returned_at DESC');
        $hStmt->execute([$id]);
        $historyAssets = $hStmt->fetchAll();

        $isCleared = empty($activeAssets);

        self::layout('IT Clearance: ' . $emp['name'], function () use ($emp, $activeAssets, $historyAssets, $isCleared) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <span class="badge text-bg-<?= $isCleared ? 'success' : 'danger' ?> float-end fs-6">
                                <?= $isCleared ? 'CLEARED' : 'ASSETS OUTSTANDING' ?>
                            </span>
                            <h4 class="card-title fw-bold"><?= e($emp['name']) ?></h4>
                            <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                            <ul class="list-group list-group-flush small">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Employee Code</span>
                                    <strong class="font-monospace"><?= e($emp['employee_code']) ?></strong>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Branch</span>
                                    <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span>Department</span>
                                    <span><?= e($emp['department_name'] ?? '—') ?></span>
                                </li>
                            </ul>

                            <hr>
                            <?php if ($isCleared): ?>
                                <a class="btn btn-outline-success w-100" href="<?= url('clearance-print', ['id' => $emp['id']]) ?>" target="_blank">
                                    Print Official Clearance Certificate
                                </a>
                            <?php else: ?>
                                <button class="btn btn-secondary w-100" disabled>Clear All Devices First</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Outstanding Devices In Custody (<?= count($activeAssets) ?>)</span>
                            <?php if (!$isCleared): ?>
                                <span class="badge text-bg-danger">Return Required</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php if (empty($activeAssets)): ?>
                                <div class="alert alert-success mb-0">
                                    <strong>No outstanding assets!</strong> This employee has returned all company IT equipment and is cleared from an IT perspective.
                                </div>
                            <?php else: ?>
                                <div class="table-responsive mb-3">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Asset ID</th>
                                                <th>Device</th>
                                                <th>Category</th>
                                                <th>Serial Number</th>
                                                <th>Assigned On</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($activeAssets as $a): ?>
                                                <tr>
                                                    <td><span class="font-monospace fw-bold"><?= e($a['asset_tag']) ?></span></td>
                                                    <td><?= e($a['asset_name']) ?></td>
                                                    <td><?= e($a['category_name']) ?></td>
                                                    <td class="font-monospace small"><?= e($a['serial_number'] ?? 'N/A') ?></td>
                                                    <td><?= e($a['assigned_at']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <form method="post" action="<?= url('clearance-batch-return') ?>" onsubmit="return confirm('Confirm batch return of all remaining assets? This will mark the employee as offboarded.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="employee_id" value="<?= $emp['id'] ?>">
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Clearance Handover Notes</label>
                                        <textarea class="form-control form-control-sm" name="clearance_notes" rows="2" placeholder="e.g. Returned in good condition with charger and bag." required></textarea>
                                    </div>
                                    <button class="btn btn-danger w-100">Process Complete Equipment Handover</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Handover & Return History</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset Tag</th>
                                        <th>Device</th>
                                        <th>Returned Date</th>
                                        <th>Condition</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($historyAssets)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-secondary py-3">No historical returns.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($historyAssets as $h): ?>
                                        <tr>
                                            <td><span class="font-monospace"><?= e($h['asset_tag']) ?></span></td>
                                            <td><?= e($h['asset_name']) ?></td>
                                            <td><?= e($h['returned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                                            <td class="small text-secondary"><?= e($h['return_notes'] ?? '—') ?></td>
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




    private static function warrantiesView(): void
    {
        $pdo = Database::pdo();
        $assets = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $warranties = $pdo->query('
            SELECT w.*, a.asset_tag, a.name AS asset_name, b.code AS branch_code,
                   DATEDIFF(w.expiry_date, CURDATE()) AS days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            JOIN branches b ON b.id = a.branch_id
            ORDER BY w.expiry_date ASC
        ')->fetchAll();

        self::layout('Warranty Policies & Expirations', function () use ($warranties, $assets) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register Asset Warranty</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('warranty-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Asset</label>
                                    <select class="form-select" name="asset_id" required>
                                        <option value="">Select Asset...</option>
                                        <?php foreach ($assets as $a): ?>
                                            <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Warranty Provider / OEM</label>
                                    <input class="form-control" name="provider" placeholder="e.g. Dell ProSupport, AppleCare">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Policy / Service Contract #</label>
                                    <input class="form-control font-monospace" name="policy_number" placeholder="e.g. DEL-PS-99214">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Start Date</label>
                                    <input class="form-control" type="date" name="start_date">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Expiry Date</label>
                                    <input class="form-control" type="date" name="expiry_date" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Coverage Terms & Notes</label>
                                    <textarea class="form-control" name="notes" rows="2" placeholder="e.g. Next business day on-site repair."></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Warranty Policy</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Tracked Hardware Warranties</span>
                            <span class="badge bg-secondary"><?= count($warranties) ?> Policies</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset Tag</th>
                                        <th>Device</th>
                                        <th>Provider</th>
                                        <th>Policy #</th>
                                        <th>Expiry Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($warranties)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No warranty contracts logged yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($warranties as $w): ?>
                                        <tr>
                                            <td><a href="<?= url('asset', ['id' => $w['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($w['asset_tag']) ?></a></td>
                                            <td><?= e($w['asset_name']) ?> <span class="badge text-bg-light border font-monospace"><?= e($w['branch_code']) ?></span></td>
                                            <td><?= e($w['provider'] ?? 'OEM') ?></td>
                                            <td class="font-monospace small"><?= e($w['policy_number'] ?? '—') ?></td>
                                            <td><?= e($w['expiry_date']) ?></td>
                                            <td>
                                                <?php
                                                $days = (int)$w['days_left'];
                                                if ($days < 0) {
                                                    echo '<span class="badge text-bg-danger">Expired</span>';
                                                } elseif ($days <= 30) {
                                                    echo "<span class=\"badge text-bg-warning\">{$days}d Left</span>";
                                                } else {
                                                    echo '<span class="badge text-bg-success">Active</span>';
                                                }
                                                ?>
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

    private static function branchesView(): void
    {
        $pdo = Database::pdo();
        $branches = $pdo->query('SELECT b.*, (SELECT COUNT(*) FROM assets WHERE branch_id=b.id) as asset_count, (SELECT COUNT(*) FROM employees WHERE branch_id=b.id) as employee_count FROM branches b ORDER BY b.country, b.name')->fetchAll();

        self::layout('Branch Management', function () use ($branches) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add New Branch</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('branch-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Branch Code (3-4 Letters)</label>
                                    <input class="form-control text-uppercase" name="code" placeholder="e.g. DHK, NYC, MNL" maxlength="8" required>
                                    <div class="form-text">Used for global Asset ID prefixes (e.g., NSG-DHK-...).</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Branch Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Dhaka Office" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Country</label>
                                    <input class="form-control" name="country" placeholder="e.g. Bangladesh" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">City</label>
                                    <input class="form-control" name="city" placeholder="e.g. Dhaka" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Office Address (Optional)</label>
                                    <textarea class="form-control" name="address" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Branch</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Registered Office Locations</span>
                            <span class="badge bg-secondary"><?= count($branches) ?> Branches</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Name</th>
                                        <th>Location</th>
                                        <th>Assets</th>
                                        <th>Staff</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($branches as $b): ?>
                                        <tr>
                                            <td><span class="badge text-bg-dark font-monospace"><?= e($b['code']) ?></span></td>
                                            <td class="fw-semibold"><?= e($b['name']) ?></td>
                                            <td><?= e($b['city']) ?>, <?= e($b['country']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $b['asset_count'] ?></span></td>
                                            <td><span class="badge bg-light text-dark border"><?= $b['employee_count'] ?></span></td>
                                            <td>
                                                <?= $b['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('branch-toggle') ?>" onsubmit="return confirm('Change status for this branch?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary">
                                                        <?= $b['is_active'] ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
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

    private static function departmentsView(): void
    {
        $pdo = Database::pdo();
        $departments = $pdo->query('SELECT d.*, (SELECT COUNT(*) FROM employees WHERE department_id=d.id) as employee_count FROM departments d ORDER BY d.name')->fetchAll();

        self::layout('Department Management', function () use ($departments) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add Department</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('department-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Department Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Information Technology" required>
                                </div>
                                <button class="btn btn-primary w-100">Save Department</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Company Departments</div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Department</th>
                                        <th>Assigned Staff</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($departments as $d): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($d['name']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $d['employee_count'] ?></span></td>
                                            <td>
                                                <?= $d['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('department-toggle') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $d['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary">
                                                        <?= $d['is_active'] ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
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

    private static function assignments(): void
    {
        $pdo = Database::pdo();
        $assets = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status='available' ORDER BY asset_tag")->fetchAll();
        $employees = $pdo->query("SELECT id, name, employee_code FROM employees WHERE status='active' ORDER BY name")->fetchAll();
        $rows = $pdo->query('SELECT aa.*, a.asset_tag, a.name as asset_name, e.name as employee, e.id as employee_id FROM asset_assignments aa JOIN assets a ON a.id=aa.asset_id JOIN employees e ON e.id=aa.employee_id WHERE aa.returned_at IS NULL ORDER BY aa.assigned_at DESC')->fetchAll();

        self::layout('Device Assignments', function () use ($assets, $employees, $rows) { ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white fw-bold">Assign Asset to Employee</div>
                <div class="card-body">
                    <form method="post" action="<?= url('assign') ?>">
                        <?= csrf_field() ?>
                        <div class="row g-2">
                            <div class="col-md-5">
                                <select class="form-select" name="asset_id" required>
                                    <option value="">Select Available Asset...</option>
                                    <?php foreach ($assets as $a): ?>
                                        <option value="<?= $a['id'] ?>"><?= e($a['asset_tag'] . ' — ' . $a['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <select class="form-select" name="employee_id" required>
                                    <option value="">Select Employee...</option>
                                    <?php foreach ($employees as $e): ?>
                                        <option value="<?= $e['id'] ?>"><?= e($e['name'] . ' (' . $e['employee_code'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button class="btn btn-primary w-100">Assign Device</button>
                            </div>
                        </div>
                        <input type="hidden" name="assigned_at" value="<?= date('Y-m-d') ?>">
                    </form>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold">Active Device Assignments</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Asset</th>
                                <th>Employee</th>
                                <th>Assigned Date</th>
                                <th>Condition</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($r['asset_tag']) ?></a> — <?= e($r['asset_name']) ?></td>
                                    <td><a href="<?= url('employee', ['id' => $r['employee_id']]) ?>"><?= e($r['employee']) ?></a></td>
                                    <td><?= e($r['assigned_at']) ?></td>
                                    <td><span class="badge text-bg-light border"><?= e($r['condition_out']) ?></span></td>
                                    <td>
                                        <form method="post" action="<?= url('return-asset') ?>" class="d-flex gap-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="assignment_id" value="<?= $r['id'] ?>">
                                            <input type="hidden" name="asset_id" value="<?= $r['asset_id'] ?>">
                                            <select name="condition_in" class="form-select form-select-sm">
                                                <option value="good">Good</option>
                                                <option value="fair">Fair</option>
                                                <option value="damaged">Damaged</option>
                                            </select>
                                            <button class="btn btn-sm btn-outline-danger">Return</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php });
    }



    private static function maintenance(): void
    {
        $pdo = Database::pdo();
        $assets = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status NOT IN ('retired') ORDER BY asset_tag ASC")->fetchAll();
        $vendors = $pdo->query("SELECT id, name FROM vendors ORDER BY name ASC")->fetchAll();

        $tab = $_GET['tab'] ?? 'open';
        $statusWhere = ($tab === 'completed') ? "m.status IN ('completed', 'cancelled')" : "m.status IN ('open', 'in_progress')";

        $stmt = $pdo->prepare("
            SELECT m.*, a.asset_tag, a.name as asset_name, b.code as branch_code, v.name as vendor_name, u.name as opener_name,
                   (SELECT id FROM attachments WHERE entity_type = 'maintenance' AND entity_id = m.id LIMIT 1) as invoice_att_id
            FROM maintenance_records m
            JOIN assets a ON a.id = m.asset_id
            JOIN branches b ON b.id = a.branch_id
            LEFT JOIN vendors v ON v.id = m.vendor_id
            LEFT JOIN users u ON u.id = m.created_by
            WHERE {$statusWhere}
            ORDER BY m.id DESC
        ");
        $stmt->execute();
        $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        self::layout('Maintenance & Repair Operations', function () use ($assets, $vendors, $tickets, $tab) { ?>
            <div class="row g-4 mb-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Open Repair Ticket</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('maintenance-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Asset to Repair</label>
                                    <select class="form-select" name="asset_id" required>
                                        <option value="">Select Asset...</option>
                                        <?php foreach ($assets as $a): ?>
                                            <option value="<?= $a['id'] ?>"><?= e($a['asset_tag']) ?> — <?= e($a['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Asset status will switch to "maintenance".</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Issue Summary</label>
                                    <input class="form-control" name="issue" placeholder="e.g. Broken screen hinge, fan noise" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Assign Repair Vendor (Optional)</label>
                                    <select class="form-select" name="vendor_id">
                                        <option value="">Internal / In-House Repair</option>
                                        <?php foreach ($vendors as $v): ?>
                                            <option value="<?= $v['id'] ?>"><?= e($v['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-8">
                                        <label class="form-label">Estimated Cost</label>
                                        <input class="form-control" type="number" step="0.01" name="cost" placeholder="0.00">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label">Currency</label>
                                        <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Detailed Notes / Symptoms</label>
                                    <textarea class="form-control" name="description" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Dispatch to Maintenance</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <ul class="nav nav-pills card-header-pills">
                                <li class="nav-item">
                                    <a class="nav-link <?= $tab === 'open' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'open']) ?>">Active Tickets</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link <?= $tab === 'completed' ? 'active' : '' ?>" href="<?= url('maintenance', ['tab' => 'completed']) ?>">Resolved History</a>
                                </li>
                            </ul>
                            <span class="badge bg-secondary"><?= count($tickets) ?> Records</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Ticket #</th>
                                        <th>Asset</th>
                                        <th>Issue & Vendor</th>
                                        <th>Cost</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($tickets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No tickets in this view.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($tickets as $t): ?>
                                        <tr>
                                            <td class="font-monospace fw-bold">#<?= $t['id'] ?></td>
                                            <td>
                                                <a href="<?= url('asset', ['id' => $t['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($t['asset_tag']) ?></a>
                                                <div class="small text-secondary"><?= e($t['asset_name']) ?> (<?= e($t['branch_code']) ?>)</div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?= e($t['issue']) ?></div>
                                                <div class="small text-secondary">
                                                    Vendor: <?= e($t['vendor_name'] ?? 'In-House') ?> · Opened <?= e($t['opened_at']) ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?= $t['cost'] ? e($t['currency'] . ' ' . number_format((float)$t['cost'], 2)) : '—' ?>
                                            </td>
                                            <td>
                                                <?php
                                                $badgeClass = match ($t['status']) {
                                                    'open' => 'text-bg-warning',
                                                    'in_progress' => 'text-bg-info',
                                                    'completed' => 'text-bg-success',
                                                    'cancelled' => 'text-bg-secondary',
                                                    default => 'text-bg-light'
                                                };
                                                ?>
                                                <span class="badge <?= $badgeClass ?> text-capitalize"><?= e(str_replace('_', ' ', $t['status'])) ?></span>
                                            </td>
                                            <td>
                                                <?php if ($t['status'] !== 'completed' && $t['status'] !== 'cancelled'): ?>
                                                    <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#resolveModal<?= $t['id'] ?>">Resolve</button>
                                                <?php else: ?>
                                                    <?php if ($t['invoice_att_id']): ?>
                                                        <a href="<?= url('attachment', ['id' => $t['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Invoice</a>
                                                    <?php else: ?>
                                                        <span class="text-secondary small">Closed <?= e($t['closed_at'] ?? '') ?></span>
                                                    <?php endif; ?>
                                                <?php endif; ?>

                                                <!-- Resolve Modal -->
                                                <div class="modal fade" id="resolveModal<?= $t['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h5 class="modal-title fw-bold">Close Ticket #<?= $t['id'] ?> (<?= e($t['asset_tag']) ?>)</h5>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="post" action="<?= url('maintenance-resolve') ?>" enctype="multipart/form-data">
                                                                <div class="modal-body text-start">
                                                                    <?= csrf_field() ?>
                                                                    <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                                                                    <input type="hidden" name="asset_id" value="<?= $t['asset_id'] ?>">

                                                                    <div class="mb-3">
                                                                        <label class="form-label">Service Outcome</label>
                                                                        <select class="form-select" name="resolution" required>
                                                                            <option value="repaired">Repaired & Functional (Return to Available Pool)</option>
                                                                            <option value="irreparable">Irreparable (Mark as Retired / Scrapped)</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Post-Repair Condition</label>
                                                                        <select class="form-select" name="condition_status">
                                                                            <option value="good" selected>Good</option>
                                                                            <option value="fair">Fair</option>
                                                                            <option value="damaged">Damaged / Flawed</option>
                                                                        </select>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Final Actual Cost (<?= e($t['currency'] ?? 'USD') ?>)</label>
                                                                        <input class="form-control" type="number" step="0.01" name="final_cost" value="<?= e($t['cost'] ?? '0.00') ?>" required>
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Attach Repair Invoice / Receipt (PDF or Image)</label>
                                                                        <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                                    </div>
                                                                    <div class="mb-3">
                                                                        <label class="form-label">Completion / Work Notes</label>
                                                                        <textarea class="form-control" name="completion_notes" rows="2" placeholder="Summary of work performed..."></textarea>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button class="btn btn-success">Complete & Return Asset</button>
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

    private static function settingsView(): void
    {
        Auth::requireRole(['Super Admin']);
        $pdo = Database::pdo();

        // Auto-create table if not yet migrated
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_settings (
                `key` VARCHAR(100) PRIMARY KEY,
                `value` TEXT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $defaults = [
            'app_name' => 'NSG IT Assets',
            'app_logo' => '',
            'sidebar_bg' => '#1e293b',
            'sidebar_text' => '#e2e8f0',
            'sidebar_active' => '#0284c7',
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => '587',
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_email' => 'it-alerts@noorstaffing.com',
            'smtp_from_name' => 'NSG Asset Desk',
        ];

        $ins = $pdo->prepare("INSERT IGNORE INTO system_settings (`key`, `value`) VALUES (?, ?)");
        foreach ($defaults as $k => $v) {
            $ins->execute([$k, $v]);
        }

        $settings = $pdo->query("SELECT `key`, `value` FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

        self::layout('System & Appearance Settings', function () use ($settings) { ?>
            <div class="row g-4">
                <div class="col-lg-7">
                    <form method="post" action="<?= url('settings-save') ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>

                        <!-- Branding & Appearance -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3">
                                <h6 class="mb-0 fw-bold">Branding & Sidebar Theme</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Application Title</label>
                                    <input class="form-control" name="app_name" value="<?= e($settings['app_name'] ?? 'NSG IT Assets') ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Current Logo</label>
                                    <div class="d-flex align-items-center gap-3">
                                        <?php if (!empty($settings['app_logo']) && file_exists(ROOT_PATH . '/public/' . $settings['app_logo'])): ?>
                                            <div class="p-2 border rounded bg-light">
                                                <img src="<?= e(APP_URL . '/' . $settings['app_logo']) ?>" alt="Logo" style="max-height: 48px;">
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="remove_logo" id="rmLogo" value="1">
                                                <label class="form-check-label text-danger" for="rmLogo">Remove logo and use text only</label>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-secondary small">No custom logo uploaded. Defaulting to system text.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Upload New Logo (PNG, SVG, JPG, WebP)</label>
                                    <input class="form-control" type="file" name="app_logo" accept="image/*">
                                </div>

                                <div class="row g-3 pt-2">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Sidebar Background</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_bg" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Text & Icon Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_text" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Active Link Highlight</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_active" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SMTP Email Configuration -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3">
                                <h6 class="mb-0 fw-bold">Outgoing SMTP Mail Configuration</h6>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-8">
                                        <label class="form-label fw-semibold">SMTP Host</label>
                                        <input class="form-control font-monospace" name="smtp_host" value="<?= e($settings['smtp_host'] ?? '') ?>" placeholder="e.g. smtp.gmail.com or mail.yourdomain.com">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Port</label>
                                        <input class="form-control font-monospace" type="number" name="smtp_port" value="<?= e($settings['smtp_port'] ?? '587') ?>" placeholder="587">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Username</label>
                                        <input class="form-control" name="smtp_username" value="<?= e($settings['smtp_username'] ?? '') ?>" placeholder="user@yourdomain.com">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Password</label>
                                        <input class="form-control" type="password" name="smtp_password" value="<?= e($settings['smtp_password'] ?? '') ?>" placeholder="••••••••••••">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Encryption</label>
                                        <select class="form-select" name="smtp_encryption">
                                            <option value="tls" <?= ($settings['smtp_encryption'] ?? '') === 'tls' ? 'selected' : '' ?>>TLS (Port 587)</option>
                                            <option value="ssl" <?= ($settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                                            <option value="none" <?= ($settings['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None (Port 25)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">From Email Address</label>
                                        <input class="form-control" type="email" name="smtp_from_email" value="<?= e($settings['smtp_from_email'] ?? '') ?>" placeholder="alerts@noorstaffing.com">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">From Display Name</label>
                                        <input class="form-control" name="smtp_from_name" value="<?= e($settings['smtp_from_name'] ?? '') ?>" placeholder="NSG Asset Management">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button class="btn btn-primary px-4">Save All Settings</button>
                    </form>
                </div>

                <!-- Test Email Panel -->
                <div class="col-lg-5">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3">
                            <h6 class="mb-0 fw-bold">Test SMTP Connection</h6>
                        </div>
                        <div class="card-body">
                            <p class="small text-secondary">Verify that your server can establish an active socket connection to the configured SMTP relay host.</p>
                            <form method="post" action="<?= url('settings-test-smtp') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Recipient Email for Testing</label>
                                    <input class="form-control" type="email" name="test_recipient" placeholder="your-email@noorstaffing.com" required>
                                </div>
                                <button class="btn btn-outline-secondary w-100">Send Test Ping</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
<?php });
    }
}
