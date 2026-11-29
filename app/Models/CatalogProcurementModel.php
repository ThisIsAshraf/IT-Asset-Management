<?php

declare(strict_types=1);

namespace App\Models;

use App\Controllers\SettingsController;
use App\Services\DepreciationService;
use App\Services\UploadService;
use PDO;
use RuntimeException;
use Throwable;

final class CatalogProcurementModel
{
    public static function nextPoNumber(PDO $pdo, string $dateYmd): string
    {
        $prefix = SettingsController::getIdPrefix();
        $year   = date('Y', strtotime($dateYmd) ?: time());
        $base   = "{$prefix}-PO-{$year}-";

        $stmt = $pdo->prepare('SELECT po_number FROM purchases WHERE po_number LIKE ? ORDER BY id DESC');
        $stmt->execute([$base . '%']);
        $maxSeq = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $num) {
            $tail = substr((string)$num, strlen($base));
            if (ctype_digit($tail)) {
                $maxSeq = max($maxSeq, (int)$tail);
            }
        }
        return $base . str_pad((string)($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function ensureVendorColumns(PDO $pdo): void
    {
        $cols = $pdo->query('SHOW COLUMNS FROM vendors')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('branch_id', $cols, true)) {
            $pdo->exec('ALTER TABLE vendors ADD COLUMN branch_id BIGINT(20) UNSIGNED NULL AFTER name');
        }
        if (!in_array('vendor_type', $cols, true)) {
            $pdo->exec("ALTER TABLE vendors ADD COLUMN vendor_type ENUM('supplier','service','both') NOT NULL DEFAULT 'both' AFTER branch_id");
        }
        if (!in_array('payment_terms', $cols, true)) {
            $pdo->exec("ALTER TABLE vendors ADD COLUMN payment_terms VARCHAR(120) NULL AFTER address");
        }
        if (!in_array('tax_id', $cols, true)) {
            $pdo->exec("ALTER TABLE vendors ADD COLUMN tax_id VARCHAR(80) NULL AFTER payment_terms");
        }
        if (!in_array('website', $cols, true)) {
            $pdo->exec("ALTER TABLE vendors ADD COLUMN website VARCHAR(190) NULL AFTER tax_id");
        }
        if (!in_array('notes', $cols, true)) {
            $pdo->exec("ALTER TABLE vendors ADD COLUMN notes TEXT NULL AFTER website");
        }
        if (!in_array('is_active', $cols, true)) {
            $pdo->exec("ALTER TABLE vendors ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER notes");
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllCategories(PDO $pdo): array
    {
        return $pdo->query('
            SELECT c.*,
                   (SELECT COUNT(*) FROM assets WHERE category_id = c.id) AS asset_count,
                   (SELECT COUNT(*) FROM category_spec_definitions WHERE category_id = c.id) AS spec_count
            FROM asset_categories c
            ORDER BY c.code
        ')->fetchAll();
    }

    public static function createCategory(PDO $pdo, int $code, string $name, string $desc, ?int $requestedLifeMonths): int
    {
        $stmt = $pdo->prepare('
            INSERT INTO asset_categories(code, name, description, is_active)
            VALUES (?, ?, ?, 1)
        ');
        $stmt->execute([$code, $name, $desc !== '' ? $desc : null]);

        $id         = (int)$pdo->lastInsertId();
        $lifeMonths = max(1, min(360, $requestedLifeMonths ?? DepreciationService::getDefaultLifeMonths($code)));
        $sStmt      = $pdo->prepare('INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        $sStmt->execute(['category_lifespan_' . $code, (string)$lifeMonths]);

        return $id;
    }

    public static function toggleCategory(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE asset_categories SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
    }

    public static function updateCategoryLifespan(PDO $pdo, int $code, int $lifeMonths): void
    {
        $stmt = $pdo->prepare('INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        $stmt->execute(['category_lifespan_' . $code, (string)$lifeMonths]);
    }

    /**
     * @return array{cat: array<string, mixed>, fields: array<int, array<string, mixed>>}|null
     */
    public static function getCategoryWithFields(PDO $pdo, int $catId): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM asset_categories WHERE id = ?');
        $stmt->execute([$catId]);
        $cat = $stmt->fetch();

        if (!$cat) {
            return null;
        }

        $fStmt = $pdo->prepare('SELECT * FROM category_spec_definitions WHERE category_id = ? ORDER BY sort_order, id ASC');
        $fStmt->execute([$catId]);

        return [
            'cat'    => $cat,
            'fields' => $fStmt->fetchAll(),
        ];
    }

    public static function createSpecDefinition(PDO $pdo, int $catId, string $fieldLabel, string $fieldType, string $optionsRaw): void
    {
        $fieldName   = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '_', $fieldLabel));
        $optionsJson = null;

        if ($fieldType === 'select' && $optionsRaw !== '') {
            $opts        = array_map('trim', explode(',', $optionsRaw));
            $opts        = array_values(array_filter($opts, static fn($v) => $v !== ''));
            $optionsJson = !empty($opts) ? json_encode($opts) : null;
        }

        $stmt = $pdo->prepare('
            INSERT INTO category_spec_definitions(category_id, field_name, field_label, field_type, field_options, sort_order)
            VALUES (?, ?, ?, ?, ?, 0)
        ');
        $stmt->execute([$catId, $fieldName, $fieldLabel, $fieldType, $optionsJson]);
    }

    public static function deleteSpecDefinition(PDO $pdo, int $defId): void
    {
        $pdo->prepare('DELETE FROM category_spec_definitions WHERE id = ?')->execute([$defId]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllVendors(PDO $pdo): array
    {
        self::ensureVendorColumns($pdo);
        return $pdo->query("
            SELECT v.*, b.code AS branch_code, b.name AS branch_name,
                   (SELECT COUNT(*) FROM purchases WHERE vendor_id = v.id) AS po_count,
                   (SELECT COALESCE(SUM(total_amount), 0) FROM purchases WHERE vendor_id = v.id) AS po_spend,
                   (SELECT COUNT(*) FROM work_orders WHERE vendor_id = v.id) AS wo_count,
                   (SELECT COALESCE(SUM(total_amount), 0) FROM work_orders WHERE vendor_id = v.id AND purchase_id IS NULL AND status != 'cancelled') AS open_wo_spend,
                   (SELECT COUNT(*) FROM maintenance_records WHERE vendor_id = v.id) AS repair_count
            FROM vendors v
            LEFT JOIN branches b ON b.id = v.branch_id
            ORDER BY v.is_active DESC, v.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array{work_orders: array<int, array<string, mixed>>, purchases: array<int, array<string, mixed>>, repairs: array<int, array<string, mixed>>}>
     */
    public static function getVendorActivityMap(PDO $pdo): array
    {
        $map = [];

        $wos = $pdo->query('
            SELECT id, vendor_id, wo_number, wo_date, wo_mode, status, subject, currency, total_amount
            FROM work_orders
            WHERE vendor_id IS NOT NULL
            ORDER BY wo_date DESC, id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($wos as $w) {
            $vid = (int)$w['vendor_id'];
            $map[$vid] ??= ['work_orders' => [], 'purchases' => [], 'repairs' => []];
            if (count($map[$vid]['work_orders']) < 15) {
                $map[$vid]['work_orders'][] = $w;
            }
        }

        $pos = $pdo->query('
            SELECT id, vendor_id, po_number, purchase_date, currency, total_amount, notes
            FROM purchases
            WHERE vendor_id IS NOT NULL
            ORDER BY purchase_date DESC, id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pos as $p) {
            $vid = (int)$p['vendor_id'];
            $map[$vid] ??= ['work_orders' => [], 'purchases' => [], 'repairs' => []];
            if (count($map[$vid]['purchases']) < 15) {
                $map[$vid]['purchases'][] = $p;
            }
        }

        $reps = $pdo->query('
            SELECT m.id, m.vendor_id, m.issue, m.status, m.cost, m.currency, m.opened_at, a.asset_tag, a.name AS asset_name
            FROM maintenance_records m
            JOIN assets a ON a.id = m.asset_id
            WHERE m.vendor_id IS NOT NULL
            ORDER BY m.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($reps as $r) {
            $vid = (int)$r['vendor_id'];
            $map[$vid] ??= ['work_orders' => [], 'purchases' => [], 'repairs' => []];
            if (count($map[$vid]['repairs']) < 15) {
                $map[$vid]['repairs'][] = $r;
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function createVendor(PDO $pdo, array $input): int
    {
        self::ensureVendorColumns($pdo);

        $name         = trim((string)($input['name'] ?? ''));
        $branchId     = (int)($input['branch_id'] ?? 0) ?: null;
        $vendorType   = in_array($input['vendor_type'] ?? 'both', ['supplier', 'service', 'both'], true)
            ? (string)$input['vendor_type']
            : 'both';
        $contact      = trim((string)($input['contact_name'] ?? ''));
        $email        = trim((string)($input['email'] ?? ''));
        $phone        = trim((string)($input['phone'] ?? ''));
        $address      = trim((string)($input['address'] ?? ''));
        $paymentTerms = trim((string)($input['payment_terms'] ?? ''));
        $taxId        = trim((string)($input['tax_id'] ?? ''));
        $website      = trim((string)($input['website'] ?? ''));
        $notes        = trim((string)($input['notes'] ?? ''));

        $stmt = $pdo->prepare('
            INSERT INTO vendors(name, branch_id, vendor_type, contact_name, email, phone, address, payment_terms, tax_id, website, notes, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ');
        $stmt->execute([
            $name,
            $branchId,
            $vendorType,
            $contact !== '' ? $contact : null,
            $email !== '' ? $email : null,
            $phone !== '' ? $phone : null,
            $address !== '' ? $address : null,
            $paymentTerms !== '' ? $paymentTerms : null,
            $taxId !== '' ? $taxId : null,
            $website !== '' ? $website : null,
            $notes !== '' ? $notes : null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function updateVendor(PDO $pdo, int $id, array $input): void
    {
        self::ensureVendorColumns($pdo);

        $name         = trim((string)($input['name'] ?? ''));
        $branchId     = (int)($input['branch_id'] ?? 0) ?: null;
        $vendorType   = in_array($input['vendor_type'] ?? 'both', ['supplier', 'service', 'both'], true)
            ? (string)$input['vendor_type']
            : 'both';
        $contact      = trim((string)($input['contact_name'] ?? ''));
        $email        = trim((string)($input['email'] ?? ''));
        $phone        = trim((string)($input['phone'] ?? ''));
        $address      = trim((string)($input['address'] ?? ''));
        $paymentTerms = trim((string)($input['payment_terms'] ?? ''));
        $taxId        = trim((string)($input['tax_id'] ?? ''));
        $website      = trim((string)($input['website'] ?? ''));
        $notes        = trim((string)($input['notes'] ?? ''));
        $isActive     = !empty($input['is_active']) ? 1 : 0;

        $stmt = $pdo->prepare('
            UPDATE vendors
            SET name = ?, branch_id = ?, vendor_type = ?, contact_name = ?, email = ?, phone = ?,
                address = ?, payment_terms = ?, tax_id = ?, website = ?, notes = ?, is_active = ?
            WHERE id = ?
        ');
        $stmt->execute([
            $name,
            $branchId,
            $vendorType,
            $contact !== '' ? $contact : null,
            $email !== '' ? $email : null,
            $phone !== '' ? $phone : null,
            $address !== '' ? $address : null,
            $paymentTerms !== '' ? $paymentTerms : null,
            $taxId !== '' ? $taxId : null,
            $website !== '' ? $website : null,
            $notes !== '' ? $notes : null,
            $isActive,
            $id,
        ]);
    }

    public static function toggleVendorStatus(PDO $pdo, int $id): void
    {
        self::ensureVendorColumns($pdo);
        $pdo->prepare('UPDATE vendors SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
    }

    public static function mergeVendors(PDO $pdo, int $sourceVendorId, int $targetVendorId): void
    {
        if ($sourceVendorId <= 0 || $targetVendorId <= 0 || $sourceVendorId === $targetVendorId) {
            throw new RuntimeException('Please select two distinct vendors to merge.');
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE purchases SET vendor_id = ? WHERE vendor_id = ?')->execute([$targetVendorId, $sourceVendorId]);
            $pdo->prepare('UPDATE work_orders SET vendor_id = ? WHERE vendor_id = ?')->execute([$targetVendorId, $sourceVendorId]);
            $pdo->prepare('UPDATE maintenance_records SET vendor_id = ? WHERE vendor_id = ?')->execute([$targetVendorId, $sourceVendorId]);
            $pdo->prepare('DELETE FROM vendors WHERE id = ?')->execute([$sourceVendorId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function deleteVendor(PDO $pdo, int $id): void
    {
        $poCnt  = (int)$pdo->query("SELECT COUNT(*) FROM purchases WHERE vendor_id = {$id}")->fetchColumn();
        $woCnt  = (int)$pdo->query("SELECT COUNT(*) FROM work_orders WHERE vendor_id = {$id}")->fetchColumn();
        $repCnt = (int)$pdo->query("SELECT COUNT(*) FROM maintenance_records WHERE vendor_id = {$id}")->fetchColumn();

        if ($poCnt > 0 || $woCnt > 0 || $repCnt > 0) {
            throw new RuntimeException("Cannot delete vendor with linked records ({$poCnt} POs, {$woCnt} Work Orders, {$repCnt} Tickets). Merge it into another vendor or mark it Inactive instead.");
        }

        $pdo->prepare('DELETE FROM vendors WHERE id = ?')->execute([$id]);
    }

    /**
     * @return array{purchases: array<int, array<string, mixed>>, vendors: array<int, array<string, mixed>>, branches: array<int, array<string, mixed>>, nextPoNumber: string}
     */
    public static function getPurchasesAndVendors(PDO $pdo): array
    {
        $branches  = $pdo->query('SELECT id, code, name, currency_code FROM branches WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
        $vendors   = $pdo->query('SELECT id, name, branch_id FROM vendors ORDER BY name ASC')->fetchAll();
        $purchases = $pdo->query('
            SELECT p.*, v.name AS vendor_name, b.code AS branch_code, b.name AS branch_name, u.name AS user_name,
                   (SELECT COUNT(*) FROM assets WHERE purchase_id = p.id) AS asset_count,
                   (SELECT id FROM attachments WHERE entity_type="purchase" AND entity_id=p.id ORDER BY id DESC LIMIT 1) AS invoice_att_id
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            LEFT JOIN branches b ON b.id = p.branch_id
            LEFT JOIN users u ON u.id = p.created_by
            ORDER BY p.purchase_date DESC, p.id DESC
        ')->fetchAll();

        return [
            'purchases'    => $purchases,
            'vendors'      => $vendors,
            'branches'     => $branches,
            'nextPoNumber' => self::nextPoNumber($pdo, date('Y-m-d')),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $invoiceFile
     */
    public static function createPurchase(PDO $pdo, array $input, ?array $invoiceFile, int $userId): int
    {
        $defaultCurr  = \function_exists('base_currency') ? \base_currency() : 'BDT';
        $purchaseDate = !empty($input['purchase_date']) ? (string)$input['purchase_date'] : date('Y-m-d');
        $poNumber     = trim((string)($input['po_number'] ?? ''));
        if ($poNumber === '') {
            $poNumber = self::nextPoNumber($pdo, $purchaseDate);
        }
        $branchId     = (int)($input['branch_id'] ?? 0) ?: null;
        $vendorId     = (int)($input['vendor_id'] ?? 0) ?: null;
        $totalAmount  = is_numeric($input['total_amount'] ?? null) ? (float)$input['total_amount'] : null;
        $currency     = strtoupper(trim((string)($input['currency'] ?? $defaultCurr))) ?: $defaultCurr;
        $notes        = trim((string)($input['notes'] ?? ''));

        $stmt = $pdo->prepare('
            INSERT INTO purchases(po_number, branch_id, vendor_id, purchase_date, total_amount, currency, notes, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ');
        $stmt->execute([
            $poNumber,
            $branchId,
            $vendorId,
            $purchaseDate,
            $totalAmount,
            $currency,
            $notes !== '' ? $notes : null,
            $userId,
        ]);
        $id = (int)$pdo->lastInsertId();

        if ($invoiceFile !== null && ($invoiceFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            UploadService::store($invoiceFile, 'purchase', $id, 'invoice', $userId);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $invoiceFile
     */
    public static function updatePurchase(PDO $pdo, int $id, array $input, ?array $invoiceFile, int $userId): void
    {
        $defaultCurr  = \function_exists('base_currency') ? \base_currency() : 'BDT';
        $poNumber     = trim((string)($input['po_number'] ?? ''));
        $branchId     = (int)($input['branch_id'] ?? 0) ?: null;
        $vendorId     = (int)($input['vendor_id'] ?? 0) ?: null;
        $purchaseDate = !empty($input['purchase_date']) ? (string)$input['purchase_date'] : date('Y-m-d');
        $totalAmount  = is_numeric($input['total_amount'] ?? null) ? (float)$input['total_amount'] : null;
        $currency     = strtoupper(trim((string)($input['currency'] ?? $defaultCurr))) ?: $defaultCurr;
        $notes        = trim((string)($input['notes'] ?? ''));

        $stmt = $pdo->prepare('
            UPDATE purchases
            SET po_number = ?, branch_id = ?, vendor_id = ?, purchase_date = ?, total_amount = ?, currency = ?, notes = ?
            WHERE id = ?
        ');
        $stmt->execute([
            $poNumber !== '' ? $poNumber : null,
            $branchId,
            $vendorId,
            $purchaseDate,
            $totalAmount,
            $currency,
            $notes !== '' ? $notes : null,
            $id,
        ]);

        if ($invoiceFile !== null && ($invoiceFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            UploadService::store($invoiceFile, 'purchase', $id, 'invoice', $userId);
        }
    }
}
