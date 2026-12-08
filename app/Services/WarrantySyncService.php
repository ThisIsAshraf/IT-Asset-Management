<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

final class WarrantySyncService
{
    public const TABS = [
        'all'         => ['label' => 'All Hardware',        'icon' => 'bi-grid'],
        'laptops'     => ['label' => 'Laptops & Computers', 'icon' => 'bi-laptop'],
        'adapters'    => ['label' => 'Charging Adapters',   'icon' => 'bi-plug'],
        'monitors'    => ['label' => 'Monitors & Displays', 'icon' => 'bi-display'],
        'peripherals' => ['label' => 'Peripherals',         'icon' => 'bi-headset'],
    ];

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
     * Build SQL WHERE condition for a given warranty category tab.
     */
    private static function buildTabWhereSql(string $tab): string
    {
        $adapterExpr = "(COALESCE(w.policy_number, '') LIKE '%-ADAPTER' OR LOWER(COALESCE(w.notes, '')) LIKE '%charging adapter%' OR LOWER(COALESCE(c.name, '')) LIKE '%charger%' OR LOWER(COALESCE(c.name, '')) LIKE '%adapter%')";
        $laptopExpr  = "(LOWER(COALESCE(c.name, '')) LIKE '%laptop%' OR LOWER(COALESCE(c.name, '')) LIKE '%macbook%' OR LOWER(COALESCE(c.name, '')) LIKE '%notebook%' OR LOWER(COALESCE(c.name, '')) LIKE '%desktop%' OR LOWER(COALESCE(c.name, '')) LIKE '%workstation%')";
        $monitorExpr = "(LOWER(COALESCE(c.name, '')) LIKE '%monitor%' OR LOWER(COALESCE(c.name, '')) LIKE '%display%' OR LOWER(COALESCE(c.name, '')) LIKE '%screen%')";

        return match ($tab) {
            'adapters'    => $adapterExpr,
            'laptops'     => "NOT {$adapterExpr} AND {$laptopExpr}",
            'monitors'    => "NOT {$adapterExpr} AND {$monitorExpr}",
            'peripherals' => "NOT {$adapterExpr} AND NOT {$laptopExpr} AND NOT {$monitorExpr}",
            default       => '1=1',
        };
    }

    /**
     * Fetch categorized, filtered, and paginated warranty policies plus tab counts and KPI metrics.
     *
     * @return array<string, mixed>
     */
    public static function getCategorizedWarrantiesData(
        PDO $pdo,
        string $activeTab = 'all',
        string $search = '',
        string $branchFilter = '',
        string $statusFilter = '',
        int $page = 1,
        int $perPage = 20
    ): array {
        if (!array_key_exists($activeTab, self::TABS)) {
            $activeTab = 'all';
        }

        $assets = $pdo->query("
            SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, a.manufacturer, a.model, a.serial_number, a.status,
                   c.name AS category_name,
                   b.code AS branch_code,
                   p.po_number, p.purchase_date AS po_purchase_date,
                   v.name AS vendor_name
            FROM assets a
            LEFT JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN branches b ON b.id = a.branch_id
            LEFT JOIN purchases p ON p.id = a.purchase_id
            LEFT JOIN vendors v ON v.id = p.vendor_id
            WHERE a.status NOT IN ('retired')
            ORDER BY a.asset_tag ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        // Global KPI counts
        $kpiRow = $pdo->query('
            SELECT
                COUNT(*) AS total_policies,
                SUM(CASE WHEN DATEDIFF(expiry_date, CURDATE()) >= 0 THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN DATEDIFF(expiry_date, CURDATE()) BETWEEN 0 AND 30 THEN 1 ELSE 0 END) AS expiring_count,
                SUM(CASE WHEN DATEDIFF(expiry_date, CURDATE()) < 0 THEN 1 ELSE 0 END) AS expired_count
            FROM warranties
        ')->fetch(PDO::FETCH_ASSOC) ?: [];

        // Per-tab badge counts
        $tabCounts = [];
        foreach (array_keys(self::TABS) as $tabKey) {
            $whereTab = self::buildTabWhereSql($tabKey);
            $cntSql   = "
                SELECT COUNT(*)
                FROM warranties w
                JOIN assets a ON a.id = w.asset_id
                LEFT JOIN asset_categories c ON c.id = a.category_id
                WHERE {$whereTab}
            ";
            $tabCounts[$tabKey] = (int)$pdo->query($cntSql)->fetchColumn();
        }

        // Build filtered WHERE clause for the active tab
        $clauses = [self::buildTabWhereSql($activeTab)];
        $params  = [];

        $search = trim($search);
        if ($search !== '') {
            $clauses[]         = '(a.asset_tag LIKE :q OR a.previous_asset_tag LIKE :q OR a.name LIKE :q OR a.serial_number LIKE :q OR c.name LIKE :q OR w.provider LIKE :q OR w.policy_number LIKE :q OR w.notes LIKE :q)';
            $params[':q']      = '%' . $search . '%';
        }

        $branchFilter = trim($branchFilter);
        if ($branchFilter !== '') {
            $clauses[]         = 'LOWER(b.code) = :branch';
            $params[':branch'] = strtolower($branchFilter);
        }

        $statusFilter = trim($statusFilter);
        if ($statusFilter === 'active') {
            $clauses[] = 'DATEDIFF(w.expiry_date, CURDATE()) > 30';
        } elseif ($statusFilter === 'expiring') {
            $clauses[] = 'DATEDIFF(w.expiry_date, CURDATE()) BETWEEN 0 AND 30';
        } elseif ($statusFilter === 'expired') {
            $clauses[] = 'DATEDIFF(w.expiry_date, CURDATE()) < 0';
        }

        $whereSql = implode(' AND ', $clauses);

        $countStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            LEFT JOIN asset_categories c ON c.id = a.category_id
            JOIN branches b ON b.id = a.branch_id
            WHERE {$whereSql}
        ");
        foreach ($params as $k => $v) {
            $countStmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $filteredTotal = (int)$countStmt->fetchColumn();

        $perPage     = max(10, min(100, $perPage));
        $totalPages  = max(1, (int)ceil($filteredTotal / $perPage));
        $currentPage = max(1, min($totalPages, $page));
        $offset      = ($currentPage - 1) * $perPage;

        $wStmt = $pdo->prepare("
            SELECT w.*, a.asset_tag, a.previous_asset_tag, a.name AS asset_name, a.serial_number,
                   c.name AS category_name,
                   b.code AS branch_code, b.name AS branch_name,
                   DATEDIFF(w.expiry_date, CURDATE()) AS days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            LEFT JOIN asset_categories c ON c.id = a.category_id
            JOIN branches b ON b.id = a.branch_id
            WHERE {$whereSql}
            ORDER BY w.expiry_date ASC, w.id DESC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $wStmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $wStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $wStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $wStmt->execute();
        $warranties = $wStmt->fetchAll(PDO::FETCH_ASSOC);

        $branches = $pdo->query('SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);

        $uninsuredCount = (int)$pdo->query("
            SELECT COUNT(*)
            FROM assets a
            WHERE a.status NOT IN ('retired', 'missing')
              AND NOT EXISTS (
                  SELECT 1 FROM warranties w WHERE w.asset_id = a.id AND w.expiry_date >= CURDATE()
              )
        ")->fetchColumn();

        $poEligibleCount = (int)$pdo->query("
            SELECT COUNT(*)
            FROM assets a
            JOIN purchases p ON p.id = a.purchase_id
            WHERE a.status NOT IN ('retired')
              AND NOT EXISTS (
                  SELECT 1 FROM warranties w WHERE w.asset_id = a.id AND COALESCE(w.policy_number, '') = p.po_number
              )
        ")->fetchColumn();

        return [
            'warranties'      => $warranties,
            'assets'          => $assets,
            'branches'        => $branches,
            'uninsuredCount'  => $uninsuredCount,
            'poEligibleCount' => $poEligibleCount,
            'totalPolicies'   => (int)($kpiRow['total_policies'] ?? 0),
            'activeCount'     => (int)($kpiRow['active_count'] ?? 0),
            'expiringCount'   => (int)($kpiRow['expiring_count'] ?? 0),
            'expiredCount'    => (int)($kpiRow['expired_count'] ?? 0),
            'activeTab'       => $activeTab,
            'tabCounts'       => $tabCounts,
            'search'          => $search,
            'branchFilter'    => $branchFilter,
            'statusFilter'    => $statusFilter,
            'filteredTotal'   => $filteredTotal,
            'currentPage'     => $currentPage,
            'totalPages'      => $totalPages,
            'perPage'         => $perPage,
        ];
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
