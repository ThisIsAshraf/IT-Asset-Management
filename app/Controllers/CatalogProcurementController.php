<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\CatalogProcurementModel;
use App\Router;
use Throwable;

/**
 * CatalogProcurementController
 *
 * Thin HTTP controller for asset categories, custom fields, vendors, and purchase orders.
 */
final class CatalogProcurementController extends BaseController
{
    /**
     * Render the Device Categories management screen (?page=categories).
     */
    public static function categoriesView(): void
    {
        self::requireAuth();

        self::view('catalog/categories', [
            'categories' => CatalogProcurementModel::getAllCategories(self::db()),
        ], 'Device Categories');
    }

    /**
     * Create a new asset category with a unique single-digit code (0-9) (?page=category-create).
     */
    public static function createCategory(): void
    {
        self::requireRoles(['Super Admin']);

        $code       = (int)($_POST['code'] ?? -1);
        $name       = trim((string)($_POST['name'] ?? ''));
        $desc       = trim((string)($_POST['description'] ?? ''));
        $lifeMonths = isset($_POST['useful_months']) ? (int)$_POST['useful_months'] : null;

        if ($code < 0 || $code > 9 || $name === '') {
            flash('danger', 'Category code must be a digit between 0 and 9, and name is required.');
            redirect(url('categories'));
            return;
        }

        try {
            $id = CatalogProcurementModel::createCategory(self::db(), $code, $name, $desc, $lifeMonths);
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

        $id = (int)($_POST['id'] ?? 0);
        CatalogProcurementModel::toggleCategory(self::db(), $id);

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

        $code       = (int)($_POST['code'] ?? -1);
        $lifeMonths = max(1, min(360, (int)($_POST['useful_months'] ?? 36)));

        if ($code >= 0 && $code <= 9) {
            CatalogProcurementModel::updateCategoryLifespan(self::db(), $code, $lifeMonths);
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
        $data  = CatalogProcurementModel::getCategoryWithFields(self::db(), $catId);

        if ($data === null) {
            http_response_code(404);
            Router::layout('Category Not Found', fn() => print('<div class="alert alert-danger">Category not found.</div>'));
            return;
        }

        self::view('catalog/category_fields', $data, 'Custom Fields: ' . $data['cat']['name']);
    }

    /**
     * Add a custom specification attribute field to a category (?page=spec-def-create).
     */
    public static function createSpecDef(): void
    {
        self::requireRoles(['Super Admin']);

        $catId      = (int)($_POST['category_id'] ?? 0);
        $fieldLabel = trim((string)($_POST['field_label'] ?? ''));
        $fieldType  = (string)($_POST['field_type'] ?? 'text');
        $optionsRaw = trim((string)($_POST['field_options'] ?? ''));

        if ($catId <= 0 || $fieldLabel === '') {
            flash('danger', 'Category and Field Label are required.');
            redirect(url('category-fields', ['id' => $catId]));
            return;
        }

        try {
            CatalogProcurementModel::createSpecDefinition(self::db(), $catId, $fieldLabel, $fieldType, $optionsRaw);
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

        $defId = (int)($_POST['spec_def_id'] ?? 0);
        $catId = (int)($_POST['category_id'] ?? 0);

        CatalogProcurementModel::deleteSpecDefinition(self::db(), $defId);
        flash('success', 'Custom specification field removed.');
        redirect(url('category-fields', ['id' => $catId]));
    }

    /**
     * Render the Vendor Directory screen (?page=vendors).
     */
    public static function vendorsView(): void
    {
        self::requireAuth();

        $pdo = self::db();
        self::view('catalog/vendors', [
            'vendors'     => CatalogProcurementModel::getAllVendors($pdo),
            'activityMap' => CatalogProcurementModel::getVendorActivityMap($pdo),
            'branches'    => $pdo->query('SELECT id, code, name, currency_code FROM branches WHERE is_active = 1 ORDER BY name ASC')->fetchAll(),
        ], 'Vendor Directory');
    }

    /**
     * Register a new hardware supplier or repair vendor (?page=vendor-create).
     */
    public static function createVendor(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') {
            flash('danger', 'Vendor company name is required.');
            redirect(url('vendors'));
            return;
        }

        try {
            $id = CatalogProcurementModel::createVendor(self::db(), $_POST);
            audit('create', 'vendor', $id, ['name' => $name]);
            flash('success', "Vendor [{$name}] registered successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create vendor: ' . $e->getMessage());
        }

        redirect(url('vendors'));
    }

    /**
     * Update an existing vendor's contact, address, terms, or status (?page=vendor-update).
     */
    public static function updateVendor(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id   = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        if ($id <= 0 || $name === '') {
            flash('danger', 'Valid vendor and company name are required.');
            redirect(url('vendors'));
            return;
        }

        try {
            CatalogProcurementModel::updateVendor(self::db(), $id, $_POST);
            audit('update', 'vendor', $id, ['name' => $name]);
            flash('success', "Vendor [{$name}] updated successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to update vendor: ' . $e->getMessage());
        }

        redirect(url('vendors'));
    }

    /**
     * Toggle active/inactive status for a vendor (?page=vendor-toggle).
     */
    public static function toggleVendor(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            CatalogProcurementModel::toggleVendorStatus(self::db(), $id);
            audit('toggle_status', 'vendor', $id);
            flash('success', 'Vendor status updated.');
        }

        redirect(url('vendors'));
    }

    /**
     * Merge a duplicate vendor record into a primary vendor (?page=vendor-merge).
     */
    public static function mergeVendor(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $sourceId = (int)($_POST['source_vendor_id'] ?? 0);
        $targetId = (int)($_POST['target_vendor_id'] ?? 0);

        try {
            CatalogProcurementModel::mergeVendors(self::db(), $sourceId, $targetId);
            audit('merge_vendor', 'vendor', $targetId, ['merged_from' => $sourceId]);
            flash('success', 'Duplicate vendor merged and all linked POs, Work Orders, and Tickets transferred.');
        } catch (Throwable $e) {
            flash('danger', 'Merge failed: ' . $e->getMessage());
        }

        redirect(url('vendors'));
    }

    /**
     * Delete a vendor with zero linked records (?page=vendor-delete).
     */
    public static function deleteVendor(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                CatalogProcurementModel::deleteVendor(self::db(), $id);
                audit('delete', 'vendor', $id);
                flash('success', 'Vendor removed from directory.');
            } catch (Throwable $e) {
                flash('danger', $e->getMessage());
            }
        }

        redirect(url('vendors'));
    }

    /**
     * Export the Vendor Directory and procurement summary as CSV (?page=vendors-export-csv).
     */
    public static function exportVendorsCsv(): void
    {
        self::requireAuth();

        $vendors = CatalogProcurementModel::getAllVendors(self::db());
        audit('export_vendors_csv', 'vendor', null, ['rows' => count($vendors)]);

        $filename = 'nsg_vendors_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Vendor ID',
            'Company Name',
            'Branch',
            'Category',
            'Status',
            'Account Representative',
            'Email',
            'Phone',
            'Address',
            'Payment Terms',
            'Tax / BIN ID',
            'Website',
            'Work Orders',
            'Purchase Orders',
            'Repair Tickets',
            'Total PO Spend',
            'Notes',
        ]);

        foreach ($vendors as $v) {
            fputcsv($out, [
                $v['id'] ?? '',
                $v['name'] ?? '',
                $v['branch_code'] ?? 'GLOBAL',
                ucfirst((string)($v['vendor_type'] ?? 'both')),
                ((int)($v['is_active'] ?? 1)) === 1 ? 'Active' : 'Inactive',
                $v['contact_name'] ?? '',
                $v['email'] ?? '',
                $v['phone'] ?? '',
                $v['address'] ?? '',
                $v['payment_terms'] ?? '',
                $v['tax_id'] ?? '',
                $v['website'] ?? '',
                $v['wo_count'] ?? 0,
                $v['po_count'] ?? 0,
                $v['repair_count'] ?? 0,
                number_format((float)($v['po_spend'] ?? 0), 2, '.', ''),
                $v['notes'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Render the Procurement & Purchase Orders screen (?page=purchases).
     */
    public static function purchasesView(): void
    {
        self::requireAuth();

        $data = CatalogProcurementModel::getPurchasesAndVendors(self::db());

        self::view('catalog/purchases', $data, 'Procurement & Purchase Orders');
    }

    /**
     * Log a new purchase order with optional invoice attachment (?page=purchase-create).
     */
    public static function createPurchase(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $poNumber = trim((string)($_POST['po_number'] ?? ''));

        try {
            $id = CatalogProcurementModel::createPurchase(
                self::db(),
                $_POST,
                $_FILES['invoice'] ?? null,
                self::userId()
            );
            audit('create', 'purchase', $id, ['po_number' => $poNumber]);
            flash('success', 'Purchase order created successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to create purchase: ' . $e->getMessage());
        }

        redirect(url('purchases'));
    }

    /**
     * Update an existing purchase order and attach/replace its invoice file (?page=purchase-update).
     */
    public static function updatePurchase(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id       = (int)($_POST['id'] ?? 0);
        $poNumber = trim((string)($_POST['po_number'] ?? ''));

        if ($id <= 0) {
            flash('danger', 'Invalid purchase order selected.');
            redirect(url('purchases'));
            return;
        }

        try {
            CatalogProcurementModel::updatePurchase(
                self::db(),
                $id,
                $_POST,
                $_FILES['invoice'] ?? null,
                self::userId()
            );
            audit('update', 'purchase', $id, ['po_number' => $poNumber]);
            flash('success', 'Purchase order updated successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to update purchase order: ' . $e->getMessage());
        }

        redirect(url('purchases'));
    }
}
