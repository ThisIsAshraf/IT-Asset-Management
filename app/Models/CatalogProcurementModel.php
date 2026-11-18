<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\DepreciationService;
use App\Services\UploadService;
use PDO;

final class CatalogProcurementModel
{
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
        return $pdo->query('
            SELECT v.*, 
                   (SELECT COUNT(*) FROM purchases WHERE vendor_id = v.id) AS po_count,
                   (SELECT COUNT(*) FROM maintenance_records WHERE vendor_id = v.id) AS repair_count
            FROM vendors v
            ORDER BY v.name ASC
        ')->fetchAll();
    }

    public static function createVendor(PDO $pdo, string $name, string $contact, string $email, string $phone, string $address): int
    {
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

        return (int)$pdo->lastInsertId();
    }

    /**
     * @return array{purchases: array<int, array<string, mixed>>, vendors: array<int, array<string, mixed>>}
     */
    public static function getPurchasesAndVendors(PDO $pdo): array
    {
        $vendors   = $pdo->query('SELECT id, name FROM vendors ORDER BY name ASC')->fetchAll();
        $purchases = $pdo->query('
            SELECT p.*, v.name AS vendor_name, u.name AS user_name,
                   (SELECT COUNT(*) FROM assets WHERE purchase_id = p.id) AS asset_count,
                   (SELECT id FROM attachments WHERE entity_type="purchase" AND entity_id=p.id ORDER BY id DESC LIMIT 1) AS invoice_att_id
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            LEFT JOIN users u ON u.id = p.created_by
            ORDER BY p.purchase_date DESC, p.id DESC
        ')->fetchAll();

        return [
            'purchases' => $purchases,
            'vendors'   => $vendors,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $invoiceFile
     */
    public static function createPurchase(PDO $pdo, array $input, ?array $invoiceFile, int $userId): int
    {
        $defaultCurr = \function_exists('base_currency') ? \base_currency() : 'BDT';
        $poNumber     = trim((string)($input['po_number'] ?? ''));
        $vendorId     = (int)($input['vendor_id'] ?? 0) ?: null;
        $purchaseDate = !empty($input['purchase_date']) ? (string)$input['purchase_date'] : date('Y-m-d');
        $totalAmount  = is_numeric($input['total_amount'] ?? null) ? (float)$input['total_amount'] : null;
        $currency     = strtoupper(trim((string)($input['currency'] ?? $defaultCurr))) ?: $defaultCurr;
        $notes        = trim((string)($input['notes'] ?? ''));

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
            $userId,
        ]);
        $id = (int)$pdo->lastInsertId();

        if ($invoiceFile !== null && ($invoiceFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            UploadService::store($invoiceFile, 'purchase', $id, 'invoice', $userId);
        }

        return $id;
    }

    /**
     * Update an existing purchase order and optionally attach/replace its invoice file.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $invoiceFile
     */
    public static function updatePurchase(PDO $pdo, int $id, array $input, ?array $invoiceFile, int $userId): void
    {
        $defaultCurr = \function_exists('base_currency') ? \base_currency() : 'BDT';
        $poNumber     = trim((string)($input['po_number'] ?? ''));
        $vendorId     = (int)($input['vendor_id'] ?? 0) ?: null;
        $purchaseDate = !empty($input['purchase_date']) ? (string)$input['purchase_date'] : date('Y-m-d');
        $totalAmount  = is_numeric($input['total_amount'] ?? null) ? (float)$input['total_amount'] : null;
        $currency     = strtoupper(trim((string)($input['currency'] ?? $defaultCurr))) ?: $defaultCurr;
        $notes        = trim((string)($input['notes'] ?? ''));

        $stmt = $pdo->prepare('
            UPDATE purchases
            SET po_number = ?, vendor_id = ?, purchase_date = ?, total_amount = ?, currency = ?, notes = ?
            WHERE id = ?
        ');
        $stmt->execute([
            $poNumber !== '' ? $poNumber : null,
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
