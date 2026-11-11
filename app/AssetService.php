<?php

namespace App;

use PDO;
use Throwable;

final class AssetService
{
    /**
     * Format: NSG-{BRANCH_CODE}-{CATEGORY_CODE}{5-digit sequence}
     * Uses a locked counter row to avoid duplicate IDs during concurrent registrations.
     */
    public static function nextAssetTag(PDO $pdo, int $branchId, int $categoryId): string
    {
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT b.code branch_code, c.code category_code FROM branches b CROSS JOIN asset_categories c WHERE b.id=? AND c.id=? AND b.is_active=1 AND c.is_active=1');
            $q->execute([$branchId, $categoryId]);
            $r = $q->fetch();
            if (!$r) throw new \RuntimeException('Invalid or disabled branch/category.');

            $ins = $pdo->prepare('INSERT INTO asset_counters(branch_id, category_id, last_number) VALUES(?,?,0) ON DUPLICATE KEY UPDATE last_number=last_number');
            $ins->execute([$branchId, $categoryId]);

            $lock = $pdo->prepare('SELECT last_number FROM asset_counters WHERE branch_id=? AND category_id=? FOR UPDATE');
            $lock->execute([$branchId, $categoryId]);
            $n = (int)$lock->fetchColumn() + 1;

            if ($n > 99999) throw new \RuntimeException('Sequence limit reached for this branch/category pair.');

            $up = $pdo->prepare('UPDATE asset_counters SET last_number=? WHERE branch_id=? AND category_id=?');
            $up->execute([$n, $branchId, $categoryId]);

            $tag = 'NSG-' . strtoupper($r['branch_code']) . '-' . (int)$r['category_code'] . str_pad((string)$n, 5, '0', STR_PAD_LEFT);
            $pdo->commit();
            return $tag;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function create(array $d, int $userId): int
    {
        $pdo = Database::pdo();
        $tag = self::nextAssetTag($pdo, (int)$d['branch_id'], (int)$d['category_id']);

        $s = $pdo->prepare('INSERT INTO assets(
            asset_tag, name, branch_id, category_id, unit_cost, currency,
            manufacturer, model, serial_number, status, condition_status,
            notes, created_by, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "available", ?, ?, ?, NOW(), NOW())');

        $s->execute([
            $tag,
            $d['name'],
            (int)$d['branch_id'],
            (int)$d['category_id'],
            $d['unit_cost'] ?: null,
            strtoupper($d['currency'] ?? 'USD'),
            $d['manufacturer'] ?? null,
            $d['model'] ?? null,
            $d['serial_number'] ?? null,
            $d['condition_status'] ?? 'good',
            $d['notes'] ?? null,
            $userId
        ]);

        $id = (int)$pdo->lastInsertId();

        // Process dynamic category custom fields
        if (!empty($d['specs']) && is_array($d['specs'])) {
            $specStmt = $pdo->prepare('INSERT INTO asset_spec_values(asset_id, spec_def_id, field_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE field_value=VALUES(field_value)');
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
}
