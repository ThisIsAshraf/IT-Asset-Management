<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use App\Services\UploadService;
use Throwable;

/**
 * CatalogProcurementController
 * 
 * Manages asset taxonomy, approved hardware suppliers, and procurement orders:
 * - Asset categories view & lifecycle (`categoriesView`, `createCategory`, `toggleCategory`)
 * - Vendor / supplier directory (`vendorsView`, `createVendor`)
 * - Purchase orders & invoice attachments (`purchasesView`, `createPurchase`)
 */
final class CatalogProcurementController extends BaseController
{
    /**
     * Render the Device Categories management screen (?page=categories).
     */
    public static function categoriesView(): void
    {
        self::requireAuth();

        $pdo        = self::db();
        $categories = $pdo->query('
            SELECT c.*,
                   (SELECT COUNT(*) FROM assets WHERE category_id = c.id) AS asset_count,
                   (SELECT COUNT(*) FROM category_spec_definitions WHERE category_id = c.id) AS spec_count
            FROM asset_categories c
            ORDER BY c.code
        ')->fetchAll();

        self::view('catalog/categories', [
            'categories' => $categories,
        ], 'Device Categories');
    }

    /**
     * Create a new asset category with a unique single-digit code (0-9) (?page=category-create).
     */
    public static function createCategory(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo  = self::db();
        $code = (int)($_POST['code'] ?? -1);
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));

        if ($code < 0 || $code > 9 || $name === '') {
            flash('danger', 'Category code must be a digit between 0 and 9, and name is required.');
            redirect(url('categories'));
            return;
        }

        try {
            $stmt = $pdo->prepare('
                INSERT INTO asset_categories(code, name, description, is_active)
                VALUES (?, ?, ?, 1)
            ');
            $stmt->execute([$code, $name, $desc !== '' ? $desc : null]);

            $id = (int)$pdo->lastInsertId();
            $lifeMonths = max(1, min(360, (int)($_POST['useful_months'] ?? \App\Services\DepreciationService::getDefaultLifeMonths($code))));
            $sStmt = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
            $sStmt->execute(['category_lifespan_' . $code, (string)$lifeMonths]);
            audit('create', 'category', $id, ['code' => $code, 'name' => $name]);
            flash('success', "Category [{$code} - {$name}] created.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create category: ' . $e->getMessage());
        }

        redirect(url('categories'));
    }

    /**
     * Enable or disable an asset category (?page=category-toggle).
     */
    public static function toggleCategory(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo = self::db();
        $id  = (int)($_POST['id'] ?? 0);

        $stmt = $pdo->prepare('UPDATE asset_categories SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$id]);

        audit('toggle_status', 'category', $id);
        flash('success', 'Category status updated.');
        redirect(url('categories'));
    }

    /**
     * Update depreciation useful lifespan (in months) for a category (?page=category-lifespan).
     */
    public static function updateCategoryLifespan(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo        = self::db();
        $code       = (int)($_POST['code'] ?? -1);
        $lifeMonths = max(1, min(360, (int)($_POST['useful_months'] ?? 36)));

        if ($code >= 0 && $code <= 9) {
            $stmt = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
            $stmt->execute(['category_lifespan_' . $code, (string)$lifeMonths]);

            audit('update_lifespan', 'category', $code, ['useful_months' => $lifeMonths]);
            flash('success', "Depreciation lifespan for Category Code {$code} updated to {$lifeMonths} months.");
        }

        redirect(url('categories'));
    }

    /**
     * Render custom specification field definitions for a category (?page=category-fields&id=X).
     */
    public static function categoryFieldsView(): void
    {
        self::requireRoles(['Super Admin']);

        $catId = (int)($_GET['id'] ?? 0);
        $pdo   = self::db();

        $stmt = $pdo->prepare('SELECT * FROM asset_categories WHERE id = ?');
        $stmt->execute([$catId]);
        $cat = $stmt->fetch();

        if (!$cat) {
            http_response_code(404);
            Router::layout('Category Not Found', fn() => print('<div class="alert alert-danger">Category not found.</div>'));
            return;
        }

        $fStmt = $pdo->prepare('SELECT * FROM category_spec_definitions WHERE category_id = ? ORDER BY sort_order, id ASC');
        $fStmt->execute([$catId]);
        $fields = $fStmt->fetchAll();

        self::view('catalog/category_fields', [
            'cat'    => $cat,
            'fields' => $fields,
        ], 'Custom Fields: ' . $cat['name']);
    }

    /**
     * Add a custom specification attribute field to a category (?page=spec-def-create).
     */
    public static function createSpecDef(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo        = self::db();
        $catId      = (int)($_POST['category_id'] ?? 0);
        $fieldLabel = trim((string)($_POST['field_label'] ?? ''));
        $fieldType  = (string)($_POST['field_type'] ?? 'text');
        $optionsRaw = trim((string)($_POST['field_options'] ?? ''));

        if ($catId <= 0 || $fieldLabel === '') {
            flash('danger', 'Category and Field Label are required.');
            redirect(url('category-fields', ['id' => $catId]));
            return;
        }

        $fieldName   = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '_', $fieldLabel));
        $optionsJson = null;

        if ($fieldType === 'select' && $optionsRaw !== '') {
            $opts        = array_map('trim', explode(',', $optionsRaw));
            $opts        = array_values(array_filter($opts, static fn($v) => $v !== ''));
            $optionsJson = !empty($opts) ? json_encode($opts) : null;
        }

        try {
            $stmt = $pdo->prepare('
                INSERT INTO category_spec_definitions(category_id, field_name, field_label, field_type, field_options, sort_order)
                VALUES (?, ?, ?, ?, ?, 0)
            ');
            $stmt->execute([$catId, $fieldName, $fieldLabel, $fieldType, $optionsJson]);
            flash('success', "Custom field [{$fieldLabel}] added to category.");
        } catch (Throwable $e) {
            flash('danger', 'Could not add field: ' . $e->getMessage());
        }

        redirect(url('category-fields', ['id' => $catId]));
    }

    /**
     * Delete a custom specification attribute field (?page=spec-def-delete).
     */
    public static function deleteSpecDef(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo   = self::db();
        $defId = (int)($_POST['spec_def_id'] ?? 0);
        $catId = (int)($_POST['category_id'] ?? 0);

        $pdo->prepare('DELETE FROM category_spec_definitions WHERE id = ?')->execute([$defId]);
        flash('success', 'Custom specification field removed.');
        redirect(url('category-fields', ['id' => $catId]));
    }

    /**
     * Render the Vendor Directory screen (?page=vendors).
     */
    public static function vendorsView(): void
    {
        self::requireAuth();

        $pdo     = self::db();
        $vendors = $pdo->query('
            SELECT v.*, 
                   (SELECT COUNT(*) FROM purchases WHERE vendor_id = v.id) AS po_count,
                   (SELECT COUNT(*) FROM maintenance_records WHERE vendor_id = v.id) AS repair_count
            FROM vendors v
            ORDER BY v.name ASC
        ')->fetchAll();

        self::view('catalog/vendors', [
            'vendors' => $vendors,
        ], 'Vendor Directory');
    }

    /**
     * Register a new hardware supplier or repair vendor (?page=vendor-create).
     */
    public static function createVendor(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo     = self::db();
        $name    = trim((string)($_POST['name'] ?? ''));
        $contact = trim((string)($_POST['contact_name'] ?? ''));
        $email   = trim((string)($_POST['email'] ?? ''));
        $phone   = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));

        if ($name === '') {
            flash('danger', 'Vendor company name is required.');
            redirect(url('vendors'));
            return;
        }

        try {
            $stmt = $pdo->prepare('
                INSERT INTO vendors(name, contact_name, email, phone, address, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ');
            $stmt->execute([
                $name,
                $contact !== '' ? $contact : null,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $address !== '' ? $address : null,
            ]);

            $id = (int)$pdo->lastInsertId();
            audit('create', 'vendor', $id, ['name' => $name]);
            flash('success', "Vendor [{$name}] created successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create vendor: ' . $e->getMessage());
        }

        redirect(url('vendors'));
    }

    /**
     * Render the Procurement & Purchase Orders screen (?page=purchases).
     */
    public static function purchasesView(): void
    {
        self::requireAuth();

        $pdo       = self::db();
        $vendors   = $pdo->query('SELECT id, name FROM vendors ORDER BY name ASC')->fetchAll();
        $purchases = $pdo->query('
            SELECT p.*, v.name AS vendor_name, u.name AS user_name,
                   (SELECT COUNT(*) FROM assets WHERE purchase_id = p.id) AS asset_count,
                   (SELECT id FROM attachments WHERE entity_type="purchase" AND entity_id=p.id LIMIT 1) AS invoice_att_id
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            LEFT JOIN users u ON u.id = p.created_by
            ORDER BY p.purchase_date DESC, p.id DESC
        ')->fetchAll();

        self::view('catalog/purchases', [
            'purchases' => $purchases,
            'vendors'   => $vendors,
        ], 'Procurement & Purchase Orders');
    }

    /**
     * Log a new purchase order with optional invoice attachment (?page=purchase-create).
     */
    public static function createPurchase(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo          = self::db();
        $uid          = self::userId();
        $poNumber     = trim((string)($_POST['po_number'] ?? ''));
        $vendorId     = (int)($_POST['vendor_id'] ?? 0) ?: null;
        $purchaseDate = !empty($_POST['purchase_date']) ? (string)$_POST['purchase_date'] : date('Y-m-d');
        $totalAmount  = is_numeric($_POST['total_amount'] ?? null) ? (float)$_POST['total_amount'] : null;
        $currency     = strtoupper(trim((string)($_POST['currency'] ?? 'USD'))) ?: 'USD';
        $notes        = trim((string)($_POST['notes'] ?? ''));

        try {
            $stmt = $pdo->prepare('
                INSERT INTO purchases(po_number, vendor_id, purchase_date, total_amount, currency, notes, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ');
            $stmt->execute([
                $poNumber !== '' ? $poNumber : null,
                $vendorId,
                $purchaseDate,
                $totalAmount,
                $currency,
                $notes !== '' ? $notes : null,
                $uid,
            ]);
            $id = (int)$pdo->lastInsertId();

            if (isset($_FILES['invoice']) && $_FILES['invoice']['error'] === UPLOAD_ERR_OK) {
                UploadService::store($_FILES['invoice'], 'purchase', $id, 'invoice', $uid);
            }

            audit('create', 'purchase', $id, ['po_number' => $poNumber]);
            flash('success', 'Purchase order created successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to create purchase: ' . $e->getMessage());
        }

        redirect(url('purchases'));
    }
}
