<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Controllers\SettingsController;
use PDO;
use Throwable;

/**
 * AssetService
 *
 * Encapsulates core asset lifecycle operations: atomic sequence tag generation,
 * asset registration with custom specifications & legacy tag tracking, and validated updates.
 */
final class AssetService
{
    /**
     * Format: {ORG_PREFIX}-{BRANCH_CODE}-{CATEGORY_CODE}{5-digit sequence}
     * Uses a row-level pessimistic lock (`FOR UPDATE`) to prevent duplicate tags under concurrency.
     */
    public static function nextAssetTag(PDO $pdo, int $branchId, int $categoryId): string
    {
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('
                SELECT b.code AS branch_code, c.code AS category_code
                FROM branches b
                CROSS JOIN asset_categories c
                WHERE b.id = ? AND c.id = ? AND b.is_active = 1 AND c.is_active = 1
            ');
            $q->execute([$branchId, $categoryId]);
            $r = $q->fetch();
            if (!$r) {
                throw new \RuntimeException('Invalid or disabled branch/category.');
            }

            $ins = $pdo->prepare('
                INSERT INTO asset_counters(branch_id, category_id, last_number)
                VALUES (?, ?, 0)
                ON DUPLICATE KEY UPDATE last_number = last_number
            ');
            $ins->execute([$branchId, $categoryId]);

            $lock = $pdo->prepare('
                SELECT last_number
                FROM asset_counters
                WHERE branch_id = ? AND category_id = ?
                FOR UPDATE
            ');
            $lock->execute([$branchId, $categoryId]);
            $n = (int)$lock->fetchColumn() + 1;

            if ($n > 99999) {
                throw new \RuntimeException('Sequence limit reached for this branch/category pair.');
            }

            $up = $pdo->prepare('
                UPDATE asset_counters
                SET last_number = ?
                WHERE branch_id = ? AND category_id = ?
            ');
            $up->execute([$n, $branchId, $categoryId]);

            $prefix = SettingsController::getIdPrefix();
            $tag    = $prefix . '-' . strtoupper($r['branch_code']) . '-' . (int)$r['category_code'] . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
            $pdo->commit();
            return $tag;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Register a new asset, assign its permanent tag, handle optional base currency conversion,
     * store optional previous asset tag & custom useful lifespan, save custom category specs, and log an audit event.
     */
    public static function create(array $d, int $userId): int
    {
        $pdo = Database::pdo();
        $tag = self::nextAssetTag($pdo, (int)$d['branch_id'], (int)$d['category_id']);

        $baseCurrency = SettingsController::getBaseCurrency();
        $rates        = SettingsController::getCurrencyRates();

        $currency = strtoupper(trim((string)($d['currency'] ?? $baseCurrency))) ?: $baseCurrency;
        $unitCost = (isset($d['unit_cost']) && $d['unit_cost'] !== '' && is_numeric($d['unit_cost']))
            ? (float)$d['unit_cost']
            : null;

        $notes = trim((string)($d['notes'] ?? ''));

        // Optional automatic conversion into Base Currency upon registration
        if ($unitCost !== null && !empty($d['convert_to_base']) && $currency !== $baseCurrency) {
            if (isset($rates[$currency]) && $rates[$currency] > 0) {
                $originalCost     = $unitCost;
                $originalCurrency = $currency;
                $unitCost         = round($originalCost / $rates[$currency], 2);
                $currency         = $baseCurrency;

                $convNote = sprintf(
                    '[Converted from %s %s @ rate %s]',
                    $originalCurrency,
                    number_format($originalCost, 2),
                    rtrim(rtrim(number_format((float)$rates[$originalCurrency], 4, '.', ''), '0'), '.')
                );
                $notes = $notes !== '' ? ($notes . "\n" . $convNote) : $convNote;
            }
        }

        $prevTag          = trim((string)($d['previous_asset_tag'] ?? ''));
        $purchaseId       = (isset($d['purchase_id']) && (int)$d['purchase_id'] > 0) ? (int)$d['purchase_id'] : null;
        $usefulLifeMonths = (isset($d['useful_life_months']) && $d['useful_life_months'] !== '' && (int)$d['useful_life_months'] > 0)
            ? max(1, min(360, (int)$d['useful_life_months']))
            : null;

        $s = $pdo->prepare('
            INSERT INTO assets(
                asset_tag, previous_asset_tag, name, branch_id, category_id, purchase_id,
                unit_cost, currency, useful_life_months, manufacturer, model, serial_number,
                status, condition_status, notes, created_by, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "available", ?, ?, ?, NOW(), NOW())
        ');

        $s->execute([
            $tag,
            $prevTag !== '' ? $prevTag : null,
            trim((string)$d['name']),
            (int)$d['branch_id'],
            (int)$d['category_id'],
            $purchaseId,
            $unitCost,
            $currency,
            $usefulLifeMonths,
            !empty(trim((string)($d['manufacturer'] ?? ''))) ? trim((string)$d['manufacturer']) : null,
            !empty(trim((string)($d['model'] ?? ''))) ? trim((string)$d['model']) : null,
            !empty(trim((string)($d['serial_number'] ?? ''))) ? trim((string)$d['serial_number']) : null,
            $d['condition_status'] ?? 'good',
            $notes !== '' ? $notes : null,
            $userId,
        ]);

        $id = (int)$pdo->lastInsertId();

        // Process dynamic category custom fields
        if (!empty($d['specs']) && is_array($d['specs'])) {
            $specStmt = $pdo->prepare('
                INSERT INTO asset_spec_values(asset_id, spec_def_id, field_value)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE field_value = VALUES(field_value)
            ');
            foreach ($d['specs'] as $defId => $val) {
                $trimmed = trim((string)$val);
                if ($trimmed !== '') {
                    $specStmt->execute([$id, (int)$defId, $trimmed]);
                }
            }
        }

        audit('create', 'asset', $id, [
            'asset_tag'          => $tag,
            'previous_asset_tag' => $prevTag !== '' ? $prevTag : null,
            'useful_life_months' => $usefulLifeMonths,
        ]);
        return $id;
    }

    /**
     * Update an existing asset's editable fields (including Previous Asset Tag, Linked PO & custom lifespan).
     */
    public static function update(int $id, array $d, int $userId): void
    {
        if ($id <= 0) {
            throw new \InvalidArgumentException('Invalid asset ID.');
        }

        $pdo     = Database::pdo();
        $curStmt = $pdo->prepare('SELECT serial_number, purchase_id FROM assets WHERE id = ? LIMIT 1');
        $curStmt->execute([$id]);
        $currentAsset = $curStmt->fetch(PDO::FETCH_ASSOC);
        if (!$currentAsset) {
            throw new \RuntimeException('Asset record not found.');
        }

        // Fast-path: Quick Link / Unlink Purchase Order modal
        if (!empty($d['po_only'])) {
            $purchaseId = (isset($d['purchase_id']) && (int)$d['purchase_id'] > 0) ? (int)$d['purchase_id'] : null;
            $pdo->prepare('UPDATE assets SET purchase_id = ?, updated_at = NOW() WHERE id = ?')->execute([$purchaseId, $id]);

            audit('link_po', 'asset', $id, [
                'previous_purchase_id' => $currentAsset['purchase_id'] !== null ? (int)$currentAsset['purchase_id'] : null,
                'purchase_id'          => $purchaseId,
                'updated_by'           => $userId,
            ]);
            return;
        }

        $baseCurrency = SettingsController::getBaseCurrency();

        $name         = trim((string)($d['name'] ?? ''));
        $prevTag      = trim((string)($d['previous_asset_tag'] ?? ''));
        $branchId     = (int)($d['branch_id'] ?? 0);
        $categoryId   = (int)($d['category_id'] ?? 0);
        $purchaseId   = (isset($d['purchase_id']) && (int)$d['purchase_id'] > 0) ? (int)$d['purchase_id'] : null;
        $manufacturer = trim((string)($d['manufacturer'] ?? ''));
        $model        = trim((string)($d['model'] ?? ''));
        $serialNumber = trim((string)($d['serial_number'] ?? ''));
        $unitCost     = (isset($d['unit_cost']) && $d['unit_cost'] !== '' && is_numeric($d['unit_cost']))
            ? (float)$d['unit_cost']
            : null;
        $currency         = strtoupper(trim((string)($d['currency'] ?? $baseCurrency))) ?: $baseCurrency;
        $usefulLifeMonths = (isset($d['useful_life_months']) && $d['useful_life_months'] !== '' && (int)$d['useful_life_months'] > 0)
            ? max(1, min(360, (int)$d['useful_life_months']))
            : null;
        $condition = $d['condition_status'] ?? 'good';
        $notes     = trim((string)($d['notes'] ?? ''));

        if ($name === '' || $branchId <= 0 || $categoryId <= 0) {
            throw new \InvalidArgumentException('Asset Name, Branch, and Category are required.');
        }

        // Only enforce serial uniqueness if the serial number was actively changed to a new non-empty value
        $existingSerial  = trim((string)($currentAsset['serial_number'] ?? ''));
        $serialWasEdited = ($serialNumber !== '' && strcasecmp($serialNumber, $existingSerial) !== 0);

        if ($serialWasEdited && empty($d['allow_duplicate_serial'])) {
            $dupStmt = $pdo->prepare('SELECT asset_tag FROM assets WHERE serial_number = ? AND id != ? LIMIT 1');
            $dupStmt->execute([$serialNumber, $id]);
            $existingTag = $dupStmt->fetchColumn();
            if ($existingTag) {
                throw new \RuntimeException("Serial number [{$serialNumber}] is already registered under asset [{$existingTag}].");
            }
        }

        $stmt = $pdo->prepare('
            UPDATE assets SET
                previous_asset_tag = ?,
                name = ?,
                branch_id = ?,
                category_id = ?,
                purchase_id = ?,
                manufacturer = ?,
                model = ?,
                serial_number = ?,
                unit_cost = ?,
                currency = ?,
                useful_life_months = ?,
                condition_status = ?,
                notes = ?,
                updated_at = NOW()
            WHERE id = ?
        ');

        $stmt->execute([
            $prevTag !== '' ? $prevTag : null,
            $name,
            $branchId,
            $categoryId,
            $purchaseId,
            $manufacturer !== '' ? $manufacturer : null,
            $model !== '' ? $model : null,
            $serialNumber !== '' ? $serialNumber : null,
            $unitCost,
            $currency,
            $usefulLifeMonths,
            $condition,
            $notes !== '' ? $notes : null,
            $id,
        ]);

        audit('update', 'asset', $id, [
            'name'               => $name,
            'previous_asset_tag' => $prevTag !== '' ? $prevTag : null,
            'purchase_id'        => $purchaseId,
            'manufacturer'       => $manufacturer,
            'model'              => $model,
            'serial_number'      => $serialNumber,
            'unit_cost'          => $unitCost,
            'currency'           => $currency,
            'useful_life_months' => $usefulLifeMonths,
            'updated_by'         => $userId,
        ]);
    }
}
