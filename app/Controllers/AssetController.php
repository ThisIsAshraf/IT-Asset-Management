<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use App\AssetService;
use App\DepreciationService;
use PDO;
use Throwable;

/**
 * AssetController
 * 
 * Handles asset detail rendering, new asset registration, inline asset metadata editing,
 * and live multi-currency conversions based on SettingsController exchange rates.
 */
final class AssetController extends BaseController
{
    /**
     * Render the single Asset Overview & Lifecycle page (?page=asset&id=X).
     * Migrated from Router::assetDetail() to keep Router.php clean.
     */
    public static function show(): void
    {
        self::requireAuth();
        $id  = (int)($_GET['id'] ?? 0);
        $pdo = self::db();

        // 1. Fetch primary asset record with branch, category, custody, and PO joins
        $s = $pdo->prepare('
            SELECT a.*, c.code AS category_code, b.name AS branch, b.code AS branch_code, c.name AS category,
                   e.name AS employee, e.id AS employee_id, p.po_number, p.purchase_date, v.name AS vendor_name
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            LEFT JOIN purchases p ON p.id = a.purchase_id
            LEFT JOIN vendors v ON v.id = p.vendor_id
            WHERE a.id = ?
        ');
        $s->execute([$id]);
        $a = $s->fetch();

        if (!$a) {
            http_response_code(404);
            \App\Router::layout('Asset Not Found', fn() => print('<div class="alert alert-danger">Asset not found.</div>'));
            return;
        }

        // 2. Calculate straight-line depreciation
        $cost      = (float)($a['unit_cost'] ?? 0);
        $startDate = $a['purchase_date'] ?: $a['created_at'];
        $deprec    = DepreciationService::calculate($cost, $startDate, (int)$a['category_code']);

        // 3. Fetch disposal record (if retired/disposed)
        $dispStmt = $pdo->prepare('SELECT d.*, u.name AS user_name FROM asset_disposals d JOIN users u ON u.id = d.authorized_by WHERE d.asset_id = ?');
        $dispStmt->execute([$id]);
        $disposal = $dispStmt->fetch() ?: null;

        // 4. Fetch category-specific hardware specs
        $specStmt = $pdo->prepare('
            SELECT d.field_label, d.field_type, v.field_value
            FROM category_spec_definitions d
            LEFT JOIN asset_spec_values v ON v.spec_def_id = d.id AND v.asset_id = ?
            WHERE d.category_id = ?
            ORDER BY d.sort_order, d.id ASC
        ');
        $specStmt->execute([$id, $a['category_id']]);
        $specs = $specStmt->fetchAll();

        // 5. Fetch warranty policies
        $wStmt = $pdo->prepare('SELECT * FROM warranties WHERE asset_id = ? ORDER BY expiry_date DESC');
        $wStmt->execute([$id]);
        $warranties = $wStmt->fetchAll();

        // 6. Fetch uploaded photos & documents
        $attStmt = $pdo->prepare('SELECT at.*, u.name AS uploader_name FROM attachments at JOIN users u ON u.id = at.uploaded_by WHERE at.entity_type = "asset" AND at.entity_id = ? ORDER BY at.id DESC');
        $attStmt->execute([$id]);
        $attachments = $attStmt->fetchAll();

        // 7. Fetch branch/custody transfer history
        $tStmt = $pdo->prepare('
            SELECT t.*, fb.name AS from_branch_name, fb.code AS from_branch_code,
                   tb.name AS to_branch_name, tb.code AS to_branch_code,
                   fe.name AS from_emp_name, te.name AS to_emp_name, u.name AS user_name
            FROM asset_transfers t
            JOIN branches fb ON fb.id = t.from_branch_id
            JOIN branches tb ON tb.id = t.to_branch_id
            LEFT JOIN employees fe ON fe.id = t.from_employee_id
            LEFT JOIN employees te ON te.id = t.to_employee_id
            JOIN users u ON u.id = t.transferred_by
            WHERE t.asset_id = ?
            ORDER BY t.transfer_date DESC
        ');
        $tStmt->execute([$id]);
        $transfers = $tStmt->fetchAll();

        // 8. Fetch asset-specific audit trail logs
        try {
            $cols    = $pdo->query("SHOW COLUMNS FROM audit_logs")->fetchAll(PDO::FETCH_COLUMN);
            $typeCol = in_array('entity_type', $cols, true) ? 'entity_type' : (in_array('target_type', $cols, true) ? 'target_type' : (in_array('table_name', $cols, true) ? 'table_name' : null));
            $idCol   = in_array('entity_id', $cols, true) ? 'entity_id' : (in_array('target_id', $cols, true) ? 'target_id' : (in_array('row_id', $cols, true) ? 'row_id' : null));

            if ($typeCol && $idCol) {
                $auditStmt = $pdo->prepare("SELECT al.*, u.name AS user_name FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.`{$typeCol}` = 'asset' AND al.`{$idCol}` = ? ORDER BY al.id DESC LIMIT 30");
                $auditStmt->execute([$id]);
                $assetAuditLogs = $auditStmt->fetchAll();
            } else {
                $auditStmt = $pdo->prepare("SELECT al.*, u.name AS user_name FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id WHERE al.details LIKE ? ORDER BY al.id DESC LIMIT 30");
                $auditStmt->execute(['%"asset_id":' . $id . '%']);
                $assetAuditLogs = $auditStmt->fetchAll();
            }
        } catch (Throwable $e) {
            $assetAuditLogs = [];
        }

        // 9. Lookup lists for Transfer & Edit modals
        $branches  = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $employees = $pdo->query('SELECT id, name, employee_code FROM employees WHERE status = "active" ORDER BY name')->fetchAll();

        // 10. Render inside the existing Router::layout() shell
        \App\Router::layout($a['asset_tag'], function () use (
            $a,
            $cost,
            $deprec,
            $disposal,
            $specs,
            $warranties,
            $attachments,
            $transfers,
            $branches,
            $employees,
            $assetAuditLogs
        ) {
            require ROOT_PATH . '/app/Views/assets/detail.php';
        });
    }

    /**
     * Process POST request to register a new asset (?page=asset-create).
     */
    public static function store(): void
    {
        self::requireAuth();

        try {
            $id = AssetService::create($_POST, self::userId());
            flash('success', 'Asset registered successfully.');
            redirect(url('asset', ['id' => $id]));
        } catch (Throwable $e) {
            flash('danger', 'Could not register asset: ' . $e->getMessage());
            redirect(url('asset-create'));
        }
    }

    /**
     * Process POST request to update an existing asset's details (?page=asset-update).
     */
    public static function update(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);
        $assetId = (int)($_POST['asset_id'] ?? 0);

        try {
            AssetService::update($assetId, $_POST, self::userId());
            flash('success', 'Asset information updated successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Could not update asset: ' . $e->getMessage());
        }

        redirect(url('asset', ['id' => $assetId]));
    }

    /**
     * Format an asset's unit cost along with automatic approximate conversions
     * using the dynamic exchange rate table configured in System Settings.
     */
    public static function formatCurrencyDisplay(?float $amount, string $currency): string
    {
        if ($amount === null || $amount <= 0) {
            return '—';
        }

        $currency = strtoupper(trim($currency ?: 'USD'));
        $rates    = SettingsController::getCurrencyRates();
        $primary  = e($currency . ' ' . number_format($amount, 2));

        // Case 1: Stored in USD -> show conversion into all configured foreign currencies
        if ($currency === 'USD') {
            $conversions = [];
            foreach ($rates as $code => $rate) {
                if ($code !== 'USD' && $rate > 0) {
                    $conversions[] = number_format($amount * $rate, 2) . ' ' . e($code);
                }
            }
            if (!empty($conversions)) {
                return $primary . ' <span class="text-secondary small">(≈ ' . implode(' / ', $conversions) . ')</span>';
            }
            return $primary;
        }

        // Case 2: Stored in a configured non-USD currency -> show USD base equivalent
        if (isset($rates[$currency]) && $rates[$currency] > 0) {
            $usdEquivalent = number_format($amount / $rates[$currency], 2);
            return $primary . ' <span class="text-secondary small">(≈ $' . $usdEquivalent . ' USD)</span>';
        }

        return $primary;
    }

    /**
     * Render the Asset Register list view (?page=assets).
     */
    public static function index(): void
    {
        self::requireAuth();

        $pdo    = self::db();
        $where  = '1=1';
        $args   = [];
        $search = trim((string)($_GET['q'] ?? ''));

        if ($search !== '') {
            $where = '(a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR e.name LIKE ?)';
            $args  = ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"];
        }

        $s = $pdo->prepare("
            SELECT a.*, b.name AS branch, b.code AS branch_code, c.name AS category, e.name AS employee
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            WHERE {$where}
            ORDER BY a.id DESC
        ");
        $s->execute($args);
        $rows = $s->fetchAll();

        Router::layout('Asset Register', function () use ($rows, $search) { ?>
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

    /**
     * Render the Register Asset form (?page=asset-create).
     */
    public static function createForm(): void
    {
        self::requireAuth();

        $pdo       = self::db();
        $branches  = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $cats      = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active = 1 ORDER BY code')->fetchAll();
        $purchases = $pdo->query('
            SELECT p.id, p.po_number, p.purchase_date, v.name AS vendor_name
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            ORDER BY p.purchase_date DESC
            LIMIT 50
        ')->fetchAll();

        Router::layout('Register Asset', function () use ($branches, $cats, $purchases) { ?>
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
}
