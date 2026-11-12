<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use App\UploadService;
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

        Router::layout('Device Categories', function () use ($categories) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">New Asset Category</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('category-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Single-Digit Code (0-9)</label>
                                    <input class="form-control" type="number" min="0" max="9" name="code" placeholder="e.g. 5" required>
                                    <div class="form-text">Permanent identifier for Asset IDs (e.g., Code 1 = Laptops).</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Category Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Tablet" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Description (Optional)</label>
                                    <textarea class="form-control" name="description" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Create Category</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Registered Categories</div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Category Name</th>
                                        <th>Description</th>
                                        <th>Custom Specs</th>
                                        <th>Total Assets</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categories as $c): ?>
                                        <tr>
                                            <td><span class="badge text-bg-primary fs-6"><?= $c['code'] ?></span></td>
                                            <td class="fw-semibold"><?= e($c['name']) ?></td>
                                            <td class="text-secondary small"><?= e($c['description'] ?? '—') ?></td>
                                            <td>
                                                <a href="<?= url('category-fields', ['id' => $c['id']]) ?>" class="btn btn-sm btn-outline-primary">
                                                    <?= $c['spec_count'] ?> Fields &raquo;
                                                </a>
                                            </td>
                                            <td><span class="badge bg-light text-dark border"><?= $c['asset_count'] ?></span></td>
                                            <td>
                                                <?= $c['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('category-toggle') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary" <?= $c['asset_count'] > 0 ? 'title="Assets exist under this category"' : '' ?>>
                                                        <?= $c['is_active'] ? 'Disable' : 'Enable' ?>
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

        Router::layout('Custom Fields: ' . $cat['name'], function () use ($cat, $fields) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add Custom Specification Field</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('spec-def-create') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">

                                <div class="mb-3">
                                    <label class="form-label">Field Label</label>
                                    <input class="form-control" name="field_label" placeholder="e.g. RAM, Screen Size, Panel Type" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Input Type</label>
                                    <select class="form-select" name="field_type" id="fieldTypeSelect" onchange="toggleSelectOptions(this.value)">
                                        <option value="text">Text Field</option>
                                        <option value="number">Numeric Value</option>
                                        <option value="select">Dropdown Selection</option>
                                    </select>
                                </div>
                                <div class="mb-3 d-none" id="fieldOptionsBox">
                                    <label class="form-label">Dropdown Options (Comma separated)</label>
                                    <input class="form-control" name="field_options" placeholder="e.g. 8GB, 16GB, 32GB, 64GB">
                                    <div class="form-text">Separate allowable dropdown choices with commas.</div>
                                </div>
                                <button class="btn btn-primary w-100">Add Field</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Configured Specification Fields for <?= e($cat['name']) ?></span>
                            <a href="<?= url('categories') ?>" class="btn btn-sm btn-outline-secondary">Back to Categories</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Field Label</th>
                                        <th>Attribute Key</th>
                                        <th>Type</th>
                                        <th>Dropdown Options</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($fields)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-secondary py-4">No custom specification fields configured for this category yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($fields as $f): ?>
                                        <tr>
                                            <td class="fw-bold"><?= e($f['field_label']) ?></td>
                                            <td><span class="font-monospace small text-secondary"><?= e($f['field_name']) ?></span></td>
                                            <td><span class="badge text-bg-light border text-capitalize"><?= e($f['field_type']) ?></span></td>
                                            <td class="small">
                                                <?php
                                                if ($f['field_options']) {
                                                    $opts = json_decode($f['field_options'], true);
                                                    echo e(implode(', ', $opts));
                                                } else {
                                                    echo '—';
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('spec-def-delete') ?>" onsubmit="return confirm('Delete this custom attribute field? Existing values will be deleted.');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="spec_def_id" value="<?= $f['id'] ?>">
                                                    <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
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
            <script>
                function toggleSelectOptions(type) {
                    const box = document.getElementById('fieldOptionsBox');
                    if (type === 'select') {
                        box.classList.remove('d-none');
                    } else {
                        box.classList.add('d-none');
                    }
                }
            </script>
        <?php });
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

        Router::layout('Vendor Directory', function () use ($vendors) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register Hardware Supplier</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('vendor-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Vendor Company Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Dell Direct, CDW, Star Tech" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Account Representative / Contact</label>
                                    <input class="form-control" name="contact_name" placeholder="e.g. Jane Smith">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email</label>
                                    <input class="form-control" type="email" name="email" placeholder="sales@vendor.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Phone</label>
                                    <input class="form-control" name="phone" placeholder="e.g. +1 800-555-0199">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Office Address</label>
                                    <textarea class="form-control" name="address" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Vendor</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Approved Suppliers & Maintenance Vendors</span>
                            <span class="badge bg-secondary"><?= count($vendors) ?> Vendors</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Vendor Name</th>
                                        <th>Representative</th>
                                        <th>Contact Details</th>
                                        <th>Purchases</th>
                                        <th>Repairs</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($vendors)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-secondary py-4">No vendors registered yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($vendors as $v): ?>
                                        <tr>
                                            <td class="fw-bold"><?= e($v['name']) ?></td>
                                            <td><?= e($v['contact_name'] ?? '—') ?></td>
                                            <td>
                                                <div class="small"><?= e($v['email'] ?? 'No email') ?></div>
                                                <div class="small text-secondary"><?= e($v['phone'] ?? '') ?></div>
                                            </td>
                                            <td><span class="badge bg-light text-dark border"><?= $v['po_count'] ?> POs</span></td>
                                            <td><span class="badge bg-light text-dark border"><?= $v['repair_count'] ?> Tickets</span></td>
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

        Router::layout('Procurement & Purchase Orders', function () use ($purchases, $vendors) { ?>
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Log New Purchase Order</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('purchase-create') ?>" enctype="multipart/form-data">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">PO / Invoice Number</label>
                                    <input class="form-control font-monospace" name="po_number" placeholder="e.g. PO-2026-089">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Vendor</label>
                                    <select class="form-select" name="vendor_id">
                                        <option value="">Select Vendor...</option>
                                        <?php foreach ($vendors as $v): ?>
                                            <option value="<?= $v['id'] ?>"><?= e($v['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Purchase Date</label>
                                    <input class="form-control" type="date" name="purchase_date" value="<?= date('Y-m-d') ?>" required>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-8">
                                        <label class="form-label">Total Amount</label>
                                        <input class="form-control" type="number" step="0.01" name="total_amount" placeholder="0.00">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label">Currency</label>
                                        <input class="form-control text-uppercase" name="currency" value="USD" maxlength="3">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Upload Invoice (PDF / Photo)</label>
                                    <input class="form-control" type="file" name="invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Notes</label>
                                    <textarea class="form-control" name="notes" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Purchase Record</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Procurement History</span>
                            <span class="badge bg-secondary"><?= count($purchases) ?> Records</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>PO Number</th>
                                        <th>Vendor</th>
                                        <th>Purchase Date</th>
                                        <th>Total Amount</th>
                                        <th>Linked Assets</th>
                                        <th>Invoice</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($purchases)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-4">No purchase orders recorded yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($purchases as $p): ?>
                                        <tr>
                                            <td class="fw-bold font-monospace"><?= e($p['po_number'] ?? 'N/A') ?></td>
                                            <td><?= e($p['vendor_name'] ?? 'Direct / Unspecified') ?></td>
                                            <td><?= e($p['purchase_date']) ?></td>
                                            <td><?= $p['total_amount'] ? e($p['currency'] . ' ' . number_format((float)$p['total_amount'], 2)) : '—' ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $p['asset_count'] ?> Devices</span></td>
                                            <td>
                                                <?php if ($p['invoice_att_id']): ?>
                                                    <a href="<?= url('attachment', ['id' => $p['invoice_att_id']]) ?>" target="_blank" class="btn btn-sm btn-outline-primary">View</a>
                                                <?php else: ?>
                                                    <span class="text-secondary small">None</span>
                                                <?php endif; ?>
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
