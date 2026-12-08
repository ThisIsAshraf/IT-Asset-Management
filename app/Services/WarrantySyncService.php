<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

final class WarrantySyncService
{
    /**
     * Retrieve Admin Panel configured default warranty durations (in months).
     *
     * @return array{
     *   laptop_months: int,
     *   laptop_adapter_months: int,
     *   include_laptop_adapter: bool,
     *   monitor_months: int,
     *   headphone_months: int,
     *   keyboard_mouse_months: int,
     *   default_other_months: int
     * }
     */
    public static function getWarrantyRules(): array
    {
        return [
            'laptop_months'          => max(1, (int)setting('warranty_laptop_months', '24')),
            'laptop_adapter_months'  => max(1, (int)setting('warranty_laptop_adapter_months', '12')),
            'include_laptop_adapter' => (string)setting('warranty_include_laptop_adapter', '1') === '1',
            'monitor_months'         => max(1, (int)setting('warranty_monitor_months', '36')),
            'headphone_months'       => max(1, (int)setting('warranty_headphone_months', '12')),
            'keyboard_mouse_months'  => max(1, (int)setting('warranty_keyboard_mouse_months', '12')),
            'default_other_months'   => max(1, (int)setting('warranty_default_other_months', '12')),
        ];
    }

    /**
     * Resolve default warranty months for a given hardware category name.
     */
    public static function resolveMonthsForCategory(string $categoryName): int
    {
        $rules = self::getWarrantyRules();
        $cat   = strtolower(trim($categoryName));

        if ($cat === '') {
            return $rules['default_other_months'];
        }

        if (str_contains($cat, 'laptop') || str_contains($cat, 'macbook') || str_contains($cat, 'notebook')) {
            return $rules['laptop_months'];
        }

        if (str_contains($cat, 'monitor') || str_contains($cat, 'display') || str_contains($cat, 'screen')) {
            return $rules['monitor_months'];
        }

        if (str_contains($cat, 'headphone') || str_contains($cat, 'headset') || str_contains($cat, 'earphone')) {
            return $rules['headphone_months'];
        }

        if (str_contains($cat, 'keyboard') || str_contains($cat, 'mouse') || str_contains($cat, 'mice')) {
            return $rules['keyboard_mouse_months'];
        }

        return $rules['default_other_months'];
    }

    /**
     * Determine whether a category is a Laptop (eligible for Charging Adapter 1-year sub-warranty).
     */
    public static function isLaptopCategory(string $categoryName): bool
    {
        $cat = strtolower(trim($categoryName));
        return str_contains($cat, 'laptop') || str_contains($cat, 'macbook') || str_contains($cat, 'notebook');
    }

    /**
     * Calculate expiry date from a start date and duration in months (inclusive term: start + N months - 1 day).
     */
    public static function calculateExpiryDate(string $startDate, int $months): string
    {
        $dt = new DateTimeImmutable($startDate);
        return $dt->modify("+{$months} months")->modify('-1 day')->format('Y-m-d');
    }

    /**
     * Fetch all PO-linked active assets and auto-generate/sync warranty policies based on category rules.
     *
     * @return array{scanned: int, inserted: int, updated: int, adapters_created: int, skipped: int}
     */
    public static function syncFromPurchaseOrders(PDO $pdo, bool $overwriteExisting = false, ?bool $includeAdapterOverride = null): array
    {
        $rules          = self::getWarrantyRules();
        $includeAdapter = $includeAdapterOverride ?? $rules['include_laptop_adapter'];

        $rows = $pdo->query("
            SELECT a.id, a.asset_tag, a.name, a.manufacturer, a.model, a.serial_number,
                   c.name AS category_name,
                   p.id AS po_id, p.po_number, p.purchase_date AS po_purchase_date,
                   v.name AS vendor_name
            FROM assets a
            JOIN purchases p ON p.id = a.purchase_id
            LEFT JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN vendors v ON v.id = p.vendor_id
            WHERE a.status NOT IN ('retired')
            ORDER BY p.id ASC, a.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $findExist = $pdo->prepare('
            SELECT id FROM warranties
            WHERE asset_id = ? AND COALESCE(policy_number, "") = ?
            LIMIT 1
        ');

        $insStmt = $pdo->prepare('
            INSERT INTO warranties (asset_id, provider, policy_number, start_date, expiry_date, notes)
            VALUES (?, ?, ?, ?, ?, ?)
        ');

        $updStmt = $pdo->prepare('
            UPDATE warranties
            SET provider = ?, start_date = ?, expiry_date = ?, notes = ?
            WHERE id = ?
        ');

        $scanned         = count($rows);
        $inserted        = 0;
        $updated         = 0;
        $adaptersCreated = 0;
        $skipped         = 0;

        foreach ($rows as $r) {
            $assetId  = (int)$r['id'];
            $catName  = (string)($r['category_name'] ?? '');
            $poNumber = trim((string)($r['po_number'] ?? ('PO-' . $r['po_id'])));
            $rawStart = trim((string)($r['po_purchase_date'] ?? ''));

            if ($rawStart === '' || strtotime($rawStart) === false) {
                $skipped++;
                continue;
            }

            $startDate = date('Y-m-d', strtotime($rawStart));
            $months    = self::resolveMonthsForCategory($catName);
            $expiry    = self::calculateExpiryDate($startDate, $months);

            $brand    = AllocationFormService::normalizeBrand((string)($r['manufacturer'] ?? ''));
            $vendor   = trim((string)($r['vendor_name'] ?? ''));
            $provider = $brand !== '' ? ($vendor !== '' ? "{$brand} ({$vendor})" : "{$brand} OEM") : ($vendor !== '' ? $vendor : 'OEM Standard');
            $yearsLbl = ($months % 12 === 0) ? (($months / 12) . ' Year' . ($months > 12 ? 's' : '')) : "{$months} Months";
            $notes    = "Auto-synced from {$poNumber} ({$catName} — {$yearsLbl} standard warranty).";

            // 1. Primary Hardware Warranty
            $findExist->execute([$assetId, $poNumber]);
            $existingId = (int)($findExist->fetchColumn() ?: 0);

            if ($existingId > 0) {
                if ($overwriteExisting) {
                    $updStmt->execute([$provider, $startDate, $expiry, $notes, $existingId]);
                    $updated++;
                } else {
                    $skipped++;
                }
            } else {
                $insStmt->execute([$assetId, $provider, $poNumber, $startDate, $expiry, $notes]);
                $inserted++;
            }

            // 2. Laptop Charging Adapter Warranty (1 Year / configured months)
            if ($includeAdapter && self::isLaptopCategory($catName)) {
                $adapterPolicy = $poNumber . '-ADAPTER';
                $adapterMonths = $rules['laptop_adapter_months'];
                $adapterExpiry = self::calculateExpiryDate($startDate, $adapterMonths);
                $adapterYears  = ($adapterMonths % 12 === 0) ? (($adapterMonths / 12) . ' Year' . ($adapterMonths > 12 ? 's' : '')) : "{$adapterMonths} Months";
                $adapterNotes  = "Charging Adapter warranty auto-synced from {$poNumber} ({$adapterYears} adapter coverage).";

                $findExist->execute([$assetId, $adapterPolicy]);
                $existAdapterId = (int)($findExist->fetchColumn() ?: 0);

                if ($existAdapterId > 0) {
                    if ($overwriteExisting) {
                        $updStmt->execute([$provider, $startDate, $adapterExpiry, $adapterNotes, $existAdapterId]);
                        $updated++;
                    }
                } else {
                    $insStmt->execute([$assetId, $provider, $adapterPolicy, $startDate, $adapterExpiry, $adapterNotes]);
                    $adaptersCreated++;
                }
            }
        }

        return [
            'scanned'          => $scanned,
            'inserted'         => $inserted,
            'updated'          => $updated,
            'adapters_created' => $adaptersCreated,
            'skipped'          => $skipped,
        ];
    }
}
