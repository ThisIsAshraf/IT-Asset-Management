<?php

declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

/**
 * AssetService
 * 
 * Encapsulates core asset lifecycle operations: atomic sequence tag generation,
 * asset registration with custom specifications, and validated asset metadata updates.
 */
final class AssetService
{
    /**
     * Format: NSG-{BRANCH_CODE}-{CATEGORY_CODE}{5-digit sequence}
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

            $tag = 'NSG-' . strtoupper($r['branch_code']) . '-' . (int)$r['category_code'] . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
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
     * Register a new asset, assign its permanent tag, save custom category specs, and log an audit event.
     */
    public static function create(array $d, int $userId): int
    {
        $pdo = Database::pdo();
        $tag = self::nextAssetTag($pdo, (int)$d['branch_id'], (int)$d['category_id']);

        $unitCost = (isset($d['unit_cost']) && $d['unit_cost'] !== '' && is_numeric($d['unit_cost']))
            ? (float)$d['unit_cost']
            : null;

        $s = $pdo->prepare('
            INSERT INTO assets(
                asset_tag, name, branch_id, category_id, unit_cost, currency,
                manufacturer, model, serial_number, status, condition_status,
                notes, created_by, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "available", ?, ?, ?, NOW(), NOW())
        ');

        $s->execute([
            $tag,
            trim((string)$d['name']),
            (int)$d['branch_id'],
            (int)$d['category_id'],
            $unitCost,
            strtoupper(trim((string)($d['currency'] ?? 'USD'))) ?: 'USD',
            !empty(trim((string)($d['manufacturer'] ?? ''))) ? trim((string)$d['manufacturer']) : null,
            !empty(trim((string)($d['model'] ?? ''))) ? trim((string)$d['model']) : null,
            !empty(trim((string)($d['serial_number'] ?? ''))) ? trim((string)$d['serial_number']) : null,
            $d['condition_status'] ?? 'good',
            !empty(trim((string)($d['notes'] ?? ''))) ? trim((string)$d['notes']) : null,
            $userId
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

        audit('create', 'asset', $id, ['asset_tag' => $tag]);
        return $id;
    }

    /**
     * Update an existing asset's editable fields (Name, Branch, Category, Manufacturer, Model, Serial Number, Cost, Currency, Condition, Notes).
     * Preserves the permanent `asset_tag` and validates that the serial number is not duplicated on another asset.
     */
    public static function update(int $id, array $d, int $userId): void
    {
        $pdo = Database::pdo();

        $name         = trim((string)($d['name'] ?? ''));
        $branchId     = (int)($d['branch_id'] ?? 0);
        $categoryId   = (int)($d['category_id'] ?? 0);
        $manufacturer = trim((string)($d['manufacturer'] ?? ''));
        $model        = trim((string)($d['model'] ?? ''));
        $serialNumber = trim((string)($d['serial_number'] ?? ''));
        $unitCost     = (isset($d['unit_cost']) && $d['unit_cost'] !== '' && is_numeric($d['unit_cost']))
            ? (float)$d['unit_cost']
            : null;
        $currency     = strtoupper(trim((string)($d['currency'] ?? 'USD'))) ?: 'USD';
        $condition    = $d['condition_status'] ?? 'good';
        $notes        = trim((string)($d['notes'] ?? ''));

        if ($id <= 0 || $name === '' || $branchId <= 0 || $categoryId <= 0) {
            throw new \InvalidArgumentException('Asset Name, Branch, and Category are required.');
        }

        // Prevent duplicate serial numbers across different assets
        if ($serialNumber !== '') {
            $dupStmt = $pdo->prepare('SELECT asset_tag FROM assets WHERE serial_number = ? AND id != ? LIMIT 1');
            $dupStmt->execute([$serialNumber, $id]);
            $existingTag = $dupStmt->fetchColumn();
            if ($existingTag) {
                throw new \RuntimeException("Serial number [{$serialNumber}] is already registered under asset [{$existingTag}].");
            }
        }

        $stmt = $pdo->prepare('
            UPDATE assets SET
                name = ?,
                branch_id = ?,
                category_id = ?,
                manufacturer = ?,
                model = ?,
                serial_number = ?,
                unit_cost = ?,
                currency = ?,
                condition_status = ?,
                notes = ?,
                updated_at = NOW()
            WHERE id = ?
        ');

        $stmt->execute([
            $name,
            $branchId,
            $categoryId,
            $manufacturer !== '' ? $manufacturer : null,
            $model !== '' ? $model : null,
            $serialNumber !== '' ? $serialNumber : null,
            $unitCost,
            $currency,
            $condition,
            $notes !== '' ? $notes : null,
            $id
        ]);

        audit('update', 'asset', $id, [
            'name'          => $name,
            'manufacturer'  => $manufacturer,
            'model'         => $model,
            'serial_number' => $serialNumber,
            'unit_cost'     => $unitCost,
            'currency'      => $currency,
            'updated_by'    => $userId
        ]);
    }
}
