<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use App\Services\AssetService;
use App\Services\DepreciationService;
use Throwable;
use PDO;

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
            Router::layout('Asset Not Found', fn() => print('<div class="alert alert-danger">Asset not found.</div>'));
            return;
        }

        // 2. Calculate straight-line depreciation (respects condition & per-asset lifespan override)
        $cost       = (float)($a['unit_cost'] ?? 0);
        $startDate  = $a['purchase_date'] ?: $a['created_at'];
        $customLife = !empty($a['useful_life_months']) ? (int)$a['useful_life_months'] : null;
        $deprec     = DepreciationService::calculate(
            $cost,
            $startDate,
            (int)$a['category_code'],
            (string)($a['condition_status'] ?? 'good'),
            $customLife
        );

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
            $typeCol = in_array('entity', $cols, true) ? 'entity'
                : (in_array('entity_type', $cols, true) ? 'entity_type'
                    : (in_array('target_type', $cols, true) ? 'target_type' : null));
            $idCol   = in_array('entity_id', $cols, true) ? 'entity_id'
                : (in_array('target_id', $cols, true) ? 'target_id' : null);
            $metaCol = in_array('metadata', $cols, true) ? 'metadata'
                : (in_array('details', $cols, true) ? 'details' : null);

            $metaSelect = $metaCol ? "al.`{$metaCol}` AS details" : "NULL AS details";

            if ($typeCol && $idCol) {
                $auditStmt = $pdo->prepare("
                    SELECT al.*, {$metaSelect}, u.name AS user_name
                    FROM audit_logs al
                    LEFT JOIN users u ON u.id = al.user_id
                    WHERE al.`{$typeCol}` = 'asset' AND al.`{$idCol}` = ?
                    ORDER BY al.id DESC
                    LIMIT 30
                ");
                $auditStmt->execute([$id]);
                $assetAuditLogs = $auditStmt->fetchAll();
            } elseif ($metaCol) {
                $auditStmt = $pdo->prepare("
                    SELECT al.*, {$metaSelect}, u.name AS user_name
                    FROM audit_logs al
                    LEFT JOIN users u ON u.id = al.user_id
                    WHERE al.`{$metaCol}` LIKE ?
                    ORDER BY al.id DESC
                    LIMIT 30
                ");
                $auditStmt->execute(['%"asset_id":' . $id . '%']);
                $assetAuditLogs = $auditStmt->fetchAll();
            } else {
                $assetAuditLogs = [];
            }
        } catch (Throwable $e) {
            $assetAuditLogs = [];
        }

        // 9. Lookup lists for Transfer & Edit modals
        $branches  = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $employees = $pdo->query('SELECT id, name, employee_code FROM employees WHERE status = "active" ORDER BY name')->fetchAll();

        // 10. Render inside view shell
        self::view('assets/detail', [
            'a'              => $a,
            'cost'           => $cost,
            'deprec'         => $deprec,
            'disposal'       => $disposal,
            'specs'          => $specs,
            'warranties'     => $warranties,
            'attachments'    => $attachments,
            'transfers'      => $transfers,
            'branches'       => $branches,
            'employees'      => $employees,
            'assetAuditLogs' => $assetAuditLogs,
        ], $a['asset_tag']);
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
     * using the configured Base Currency and exchange rate table in System Settings.
     */
    public static function formatCurrencyDisplay(?float $amount, string $currency, bool $inline = true): string
    {
        if ($amount === null || $amount <= 0) {
            return '—';
        }

        $base     = SettingsController::getBaseCurrency();
        $currency = strtoupper(trim($currency ?: $base));
        $rates    = SettingsController::getCurrencyRates();
        $primary  = e($currency . ' ' . number_format($amount, 2));

        // Respect global Multi-Currency Display toggle in Site Settings -> Currency & Rates
        if (!SettingsController::isMultiCurrencyEnabled()) {
            return $primary;
        }

        // Convert primary amount into Base Currency first
        $amountInBase = null;
        if ($currency === $base) {
            $amountInBase = $amount;
        } elseif (isset($rates[$currency]) && $rates[$currency] > 0) {
            $amountInBase = $amount / $rates[$currency];
        }

        if ($amountInBase === null) {
            return $primary;
        }

        // Convert into EVERY other configured currency in the system
        $conversions = [];
        foreach ($rates as $code => $rate) {
            if ($code !== $currency && $rate > 0) {
                $conversions[] = number_format($amountInBase * $rate, 2) . ' ' . e($code);
            }
        }

        if (empty($conversions)) {
            return $primary;
        }

        $joined = implode(' / ', $conversions);
        if ($inline) {
            return $primary . ' <span class="text-secondary small">(≈ ' . $joined . ')</span>';
        }
        return $primary . '<div class="text-secondary fw-normal" style="font-size: 0.75rem;">≈ ' . $joined . '</div>';
    }

    /**
     * Render the paginated Asset Register list view (?page=assets).
     */
    public static function index(): void
    {
        self::requireAuth();

        $pdo         = self::db();
        $whereParts  = ['1=1'];
        $args        = [];
        $search      = trim((string)($_GET['q'] ?? ''));
        $status      = trim((string)($_GET['status'] ?? ''));
        $branchId    = (int)($_GET['branch_id'] ?? 0);
        $categoryId  = (int)($_GET['category_id'] ?? 0);

        if ($search !== '') {
            $whereParts[] = '(a.asset_tag LIKE ? OR a.previous_asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR a.manufacturer LIKE ? OR a.model LIKE ? OR e.name LIKE ?)';
            $term         = "%{$search}%";
            $args         = array_merge($args, [$term, $term, $term, $term, $term, $term, $term]);
        }

        if ($status !== '' && in_array($status, ['available', 'assigned', 'maintenance', 'retired', 'missing'], true)) {
            $whereParts[] = 'a.status = ?';
            $args[]       = $status;
        }

        if ($branchId > 0) {
            $whereParts[] = 'a.branch_id = ?';
            $args[]       = $branchId;
        }

        if ($categoryId > 0) {
            $whereParts[] = 'a.category_id = ?';
            $args[]       = $categoryId;
        }

        $whereSql = implode(' AND ', $whereParts);


        // Pagination setup (minimum 10, selectable 10 / 20 / 50 / 100)
        $allowedPerPage = [10, 20, 50, 100];
        $rawPerPage     = (int)($_GET['per_page'] ?? 10);
        $perPage        = in_array($rawPerPage, $allowedPerPage, true) ? $rawPerPage : 10;
        $currentPage    = max(1, (int)($_GET['p'] ?? 1));

        $countStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM assets a
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            WHERE {$whereSql}
        ");
        $countStmt->execute($args);
        $totalRows  = (int)$countStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset = ($currentPage - 1) * $perPage;

        $s = $pdo->prepare("
            SELECT a.*, b.name AS branch, b.code AS branch_code, c.name AS category, e.name AS employee
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            WHERE {$whereSql}
            ORDER BY a.id DESC
            LIMIT {$perPage} OFFSET {$offset}
        ");
        $s->execute($args);
        $rows = $s->fetchAll();

        $branches   = $pdo->query('SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $categories = $pdo->query('SELECT id, code, name FROM asset_categories WHERE is_active = 1 ORDER BY name')->fetchAll();

        $baseFilterParams = array_filter([
            'q'           => $search,
            'status'      => $status,
            'branch_id'   => $branchId > 0 ? (string)$branchId : '',
            'category_id' => $categoryId > 0 ? (string)$categoryId : '',
        ], static fn(string $v): bool => $v !== '');

        self::view('assets/index', [
            'rows'             => $rows,
            'branches'         => $branches,
            'categories'       => $categories,
            'search'           => $search,
            'statusFilter'     => $status,
            'branchFilter'     => $branchId,
            'categoryFilter'   => $categoryId,
            'totalRows'        => $totalRows,
            'totalPages'       => $totalPages,
            'currentPage'      => $currentPage,
            'perPage'          => $perPage,
            'offset'           => $offset,
            'baseFilterParams' => $baseFilterParams,
        ], 'Asset Register');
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

        self::view('assets/create', [
            'branches'  => $branches,
            'cats'      => $cats,
            'purchases' => $purchases,
        ], 'Register Asset');
    }
}
