<?php

declare(strict_types=1);

namespace App\Models;

use App\Controllers\SettingsController;
use App\Services\DepreciationService;
use App\Services\Exports;
use App\Services\ManagementReportService;
use App\Services\NotificationService;
use PDO;
use Throwable;

final class DashboardReportModel
{
    /**
     * Gather all Executive Dashboard KPIs, valuations, chart series, and recent assets.
     *
     * @return array<string, mixed>
     */
    public static function getDashboardData(PDO $pdo): array
    {
        $counts  = [];
        $queries = [
            'all'         => 'SELECT COUNT(*) FROM assets',
            'available'   => "SELECT COUNT(*) FROM assets WHERE status='available'",
            'assigned'    => "SELECT COUNT(*) FROM assets WHERE status='assigned'",
            'maintenance' => "SELECT COUNT(*) FROM assets WHERE status='maintenance'",
            'retired'     => "SELECT COUNT(*) FROM assets WHERE status='retired'",
            'missing'     => "SELECT COUNT(*) FROM assets WHERE status='missing'",
        ];

        foreach ($queries as $k => $q) {
            $counts[$k] = (int)$pdo->query($q)->fetchColumn();
        }

        $damagedCount = (int)$pdo->query(
            "SELECT COUNT(*) FROM assets WHERE condition_status = 'damaged' AND status NOT IN ('retired', 'missing')"
        )->fetchColumn();

        // Financial valuation (active fleet only: excludes retired & missing assets)
        $baseCurrency = SettingsController::getBaseCurrency();
        $rates        = SettingsController::getCurrencyRates();
        $costRows     = $pdo->query("
            SELECT a.unit_cost, a.currency, a.condition_status, a.useful_life_months,
                   a.created_at, c.code AS category_code, p.purchase_date
            FROM assets a
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN purchases p ON p.id = a.purchase_id
            WHERE a.status NOT IN ('retired', 'missing')
              AND a.unit_cost IS NOT NULL
              AND a.unit_cost > 0
        ")->fetchAll(PDO::FETCH_ASSOC);

        $totalInitialCost = 0.0;
        $totalFleetValue  = 0.0;

        foreach ($costRows as $cr) {
            $rawCost    = (float)$cr['unit_cost'];
            $curr       = strtoupper(trim((string)($cr['currency'] ?: $baseCurrency)));
            $startDate  = $cr['purchase_date'] ?: $cr['created_at'];
            $customLife = !empty($cr['useful_life_months']) ? (int)$cr['useful_life_months'] : null;

            $dep = DepreciationService::calculate(
                $rawCost,
                $startDate,
                (int)$cr['category_code'],
                (string)($cr['condition_status'] ?? 'good'),
                $customLife
            );
            $rawBookVal = (float)$dep['current_value'];

            if ($curr === $baseCurrency) {
                $totalInitialCost += $rawCost;
                $totalFleetValue  += $rawBookVal;
            } elseif (isset($rates[$curr]) && $rates[$curr] > 0) {
                $totalInitialCost += ($rawCost / $rates[$curr]);
                $totalFleetValue  += ($rawBookVal / $rates[$curr]);
            } else {
                $totalInitialCost += $rawCost;
                $totalFleetValue  += $rawBookVal;
            }
        }

        $activeFleet    = max(1, $counts['all'] - $counts['retired']);
        $utilizationPct = $counts['all'] > 0 ? (int)round(($counts['assigned'] / $activeFleet) * 100) : 0;
        $availablePct   = $counts['all'] > 0 ? (int)round(($counts['available'] / $activeFleet) * 100) : 0;
        $maintenancePct = $counts['all'] > 0 ? (int)round((($counts['maintenance'] + $counts['missing']) / $activeFleet) * 100) : 0;

        // Monthly acquisitions over the last 12 months
        $monthLabels = [];
        $monthCounts = [];
        for ($i = 11; $i >= 0; $i--) {
            $ym               = date('Y-m', strtotime("-{$i} months"));
            $monthLabels[]    = date('M', strtotime($ym . '-01'));
            $monthCounts[$ym] = 0;
        }
        $mStmt = $pdo->query("
            SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt
            FROM assets
            WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
            GROUP BY ym
        ");
        foreach ($mStmt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
            if (isset($monthCounts[$mr['ym']])) {
                $monthCounts[$mr['ym']] = (int)$mr['cnt'];
            }
        }

        // Category & Branch breakdown for chart switcher + Category Inventory Matrix
        $catBranchMixMap = [];
        $catBranchStmt   = $pdo->query("
            SELECT a.category_id, b.code AS branch_code, COUNT(*) AS b_cnt
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            GROUP BY a.category_id, b.id, b.code
            ORDER BY b_cnt DESC, b.code ASC
        ");
        while ($cb = $catBranchStmt->fetch(PDO::FETCH_ASSOC)) {
            $cid                     = (int)$cb['category_id'];
            $catBranchMixMap[$cid][] = $cb['branch_code'] . ':' . (int)$cb['b_cnt'];
        }

        $catRows = $pdo->query("
            SELECT c.id,
                   c.code,
                   c.name,
                   COUNT(a.id) AS cnt,
                   COALESCE(SUM(CASE WHEN a.status = 'available' THEN 1 ELSE 0 END), 0) AS available_cnt,
                   COALESCE(SUM(CASE WHEN a.status = 'assigned' THEN 1 ELSE 0 END), 0) AS assigned_cnt,
                   COALESCE(SUM(CASE WHEN a.status = 'maintenance' THEN 1 ELSE 0 END), 0) AS maintenance_cnt,
                   COALESCE(SUM(CASE WHEN a.condition_status = 'damaged' AND a.status NOT IN ('retired', 'missing') THEN 1 ELSE 0 END), 0) AS damaged_cnt,
                   COALESCE(SUM(CASE WHEN a.status = 'maintenance' OR (a.condition_status = 'damaged' AND a.status NOT IN ('retired', 'missing')) THEN 1 ELSE 0 END), 0) AS repair_or_damaged_cnt,
                   COALESCE(SUM(CASE WHEN a.status IN ('retired', 'missing') THEN 1 ELSE 0 END), 0) AS retired_missing_cnt
            FROM asset_categories c
            LEFT JOIN assets a ON a.category_id = c.id
            WHERE c.is_active = 1 OR a.id IS NOT NULL
            GROUP BY c.id, c.code, c.name
            ORDER BY cnt DESC, c.code ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($catRows as &$catRow) {
            $cid                  = (int)$catRow['id'];
            $catRow['branch_mix'] = !empty($catBranchMixMap[$cid]) ? implode('|', $catBranchMixMap[$cid]) : '';
        }
        unset($catRow);

        $branchRows = $pdo->query('
            SELECT b.code, b.name, COUNT(a.id) AS cnt
            FROM branches b
            LEFT JOIN assets a ON a.branch_id = b.id
            GROUP BY b.id, b.code, b.name
            ORDER BY cnt DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $recentAssets = $pdo->query("
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.manufacturer, a.model,
                   a.status, a.condition_status, a.unit_cost, a.currency, a.created_at,
                   b.code AS branch_code, b.name AS branch_name,
                   c.name AS category_name, e.name AS employee_name, e.employee_code
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            LEFT JOIN employees e ON e.id = aa.employee_id
            ORDER BY a.id DESC
            LIMIT 8
        ")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'counts'           => $counts,
            'damagedCount'     => $damagedCount,
            'totalInitialCost' => $totalInitialCost,
            'totalFleetValue'  => $totalFleetValue,
            'baseCurrency'     => $baseCurrency,
            'utilizationPct'   => $utilizationPct,
            'availablePct'     => $availablePct,
            'maintenancePct'   => $maintenancePct,
            'monthLabels'      => $monthLabels,
            'monthCounts'      => $monthCounts,
            'catRows'          => $catRows,
            'branchRows'       => $branchRows,
            'recentAssets'     => $recentAssets,
            'alerts'           => NotificationService::getActiveAlerts(),
        ];
    }

    /**
     * Gather filtered Asset Reports, Analytics breakdowns, Department & Manager summaries, Periodic Management Report, and pagination slices.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getReportsData(PDO $pdo, array $query): array
    {
        $branches    = $pdo->query('SELECT id, name, code FROM branches WHERE is_active=1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        $categories  = $pdo->query('SELECT id, name, code FROM asset_categories WHERE is_active=1 ORDER BY code')->fetchAll(PDO::FETCH_ASSOC);
        $departments = $pdo->query("
            SELECT d.id, d.name,
                   (SELECT COUNT(*) FROM employees e WHERE e.department_id = d.id AND e.status = 'active') AS staff_count,
                   (SELECT COUNT(*) FROM asset_assignments aa
                    JOIN employees e2 ON e2.id = aa.employee_id
                    WHERE aa.returned_at IS NULL AND e2.department_id = d.id
                   ) AS assigned_assets_count
            FROM departments d
            ORDER BY d.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $vendors = $pdo->query('SELECT id, name FROM vendors WHERE is_active = 1 ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

        $manufacturers = $pdo->query("
            SELECT DISTINCT TRIM(manufacturer) AS name
            FROM assets
            WHERE manufacturer IS NOT NULL AND TRIM(manufacturer) <> ''
            ORDER BY name ASC
        ")->fetchAll(PDO::FETCH_COLUMN);

        $managers = $pdo->query("
            SELECT m.id, m.name, m.employee_code, m.job_title,
                   (SELECT COUNT(*) FROM employees sub WHERE sub.manager_id = m.id) AS direct_reports_count,
                   (SELECT COUNT(*) FROM asset_assignments aa
                    JOIN employees sub2 ON sub2.id = aa.employee_id
                    WHERE aa.returned_at IS NULL AND (sub2.id = m.id OR sub2.manager_id = m.id)
                   ) AS team_assets_count
            FROM employees m
            WHERE m.is_manager = 1
               OR EXISTS (SELECT 1 FROM employees sub3 WHERE sub3.manager_id = m.id)
            ORDER BY m.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $employees = $pdo->query("
            SELECT e.id, e.name, e.employee_code, d.name AS department_name,
                   (SELECT COUNT(*) FROM asset_assignments aa WHERE aa.employee_id = e.id AND aa.returned_at IS NULL) AS active_assets_count
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            WHERE e.status = 'active'
            ORDER BY e.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $baseCurrency = SettingsController::getBaseCurrency();
        $rates        = SettingsController::getCurrencyRates();

        $reportType   = Exports::getReportType();
        $reportTypes  = Exports::REPORT_TYPES;
        $allColumns   = Exports::AVAILABLE_COLUMNS;
        $selectedCols = Exports::getSelectedColumns();
        $needsDep     = in_array('accum_deprec', $selectedCols, true) || in_array('book_value', $selectedCols, true);

        [$sql, $params] = Exports::buildFilterQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Compute per-department valuation & device breakdown across active assigned fleet
        $deptValRows = $pdo->query("
            SELECT d.id AS dept_id, d.name AS dept_name,
                   a.unit_cost, a.currency, a.condition_status, a.useful_life_months,
                   a.created_at, c.code AS category_code, p.purchase_date,
                   e.work_mode
            FROM assets a
            JOIN asset_categories c ON c.id = a.category_id
            JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
            JOIN employees e ON e.id = aa.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN purchases p ON p.id = a.purchase_id
            WHERE a.status = 'assigned'
        ")->fetchAll(PDO::FETCH_ASSOC);

        $deptValMap = [];
        foreach ($deptValRows as $dvr) {
            $did = (int)($dvr['dept_id'] ?? 0);
            if (!isset($deptValMap[$did])) {
                $deptValMap[$did] = [
                    'dept_id'      => $did,
                    'dept_name'    => (string)($dvr['dept_name'] ?? 'Unassigned Department'),
                    'assets_count' => 0,
                    'wfh_count'    => 0,
                    'onsite_count' => 0,
                    'initial_cost' => 0.0,
                    'book_value'   => 0.0,
                ];
            }
            $deptValMap[$did]['assets_count']++;
            if (strtolower(trim((string)($dvr['work_mode'] ?? 'onsite'))) === 'wfh') {
                $deptValMap[$did]['wfh_count']++;
            } else {
                $deptValMap[$did]['onsite_count']++;
            }

            $rawCost = (float)($dvr['unit_cost'] ?? 0);
            if ($rawCost > 0) {
                $curr       = strtoupper(trim((string)($dvr['currency'] ?: $baseCurrency)));
                $startDate  = $dvr['purchase_date'] ?: $dvr['created_at'];
                $customLife = !empty($dvr['useful_life_months']) ? (int)$dvr['useful_life_months'] : null;
                $dep        = DepreciationService::calculate(
                    $rawCost,
                    $startDate,
                    (int)$dvr['category_code'],
                    (string)($dvr['condition_status'] ?? 'good'),
                    $customLife
                );
                $rateDiv = ($curr === $baseCurrency) ? 1.0 : ((isset($rates[$curr]) && $rates[$curr] > 0) ? (float)$rates[$curr] : 1.0);
                $deptValMap[$did]['initial_cost'] += ($rawCost / $rateDiv);
                $deptValMap[$did]['book_value']   += ((float)$dep['current_value'] / $rateDiv);
            }
        }

        $departmentSummaries = [];
        foreach ($departments as $dept) {
            $did  = (int)$dept['id'];
            $stat = $deptValMap[$did] ?? [
                'dept_id'      => $did,
                'dept_name'    => (string)$dept['name'],
                'assets_count' => (int)$dept['assigned_assets_count'],
                'wfh_count'    => 0,
                'onsite_count' => 0,
                'initial_cost' => 0.0,
                'book_value'   => 0.0,
            ];
            $stat['staff_count']    = (int)$dept['staff_count'];
            $departmentSummaries[]  = $stat;
        }
        if (isset($deptValMap[0])) {
            $deptValMap[0]['staff_count'] = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE department_id IS NULL AND status = 'active'")->fetchColumn();
            $departmentSummaries[]        = $deptValMap[0];
        }

        $totalCost      = 0.0;
        $totalBookValue = 0.0;
        $availCount     = 0;
        $assignCount    = 0;
        $maintCount     = 0;
        $otherCount     = 0;
        $byCategory     = [];
        $byBranch       = [];
        $byWorkMode     = [];
        $byManufacturer = [];

        $statusParam        = (string)($query['status'] ?? '');
        $includeInactiveVal = ($reportType === 'decommission') || in_array($statusParam, ['retired', 'missing'], true);

        foreach ($allRows as $r) {
            $st = (string)($r['status'] ?? '');

            if (!empty($r['unit_cost']) && (float)$r['unit_cost'] > 0) {
                $isActiveRow = !in_array($st, ['retired', 'missing'], true);
                if ($includeInactiveVal || $isActiveRow) {
                    $rawCost    = (float)$r['unit_cost'];
                    $curr       = strtoupper(trim((string)($r['currency'] ?: $baseCurrency)));
                    $startDate  = $r['purchase_date'] ?: $r['created_at'];
                    $customLife = !empty($r['useful_life_months']) ? (int)$r['useful_life_months'] : null;

                    $dep = DepreciationService::calculate(
                        $rawCost,
                        $startDate,
                        (int)$r['category_code'],
                        (string)($r['condition_status'] ?? 'good'),
                        $customLife
                    );
                    $rawBookVal = (float)$dep['current_value'];

                    if ($curr === $baseCurrency) {
                        $totalCost      += $rawCost;
                        $totalBookValue += $rawBookVal;
                    } elseif (isset($rates[$curr]) && $rates[$curr] > 0) {
                        $totalCost      += ($rawCost / $rates[$curr]);
                        $totalBookValue += ($rawBookVal / $rates[$curr]);
                    } else {
                        $totalCost      += $rawCost;
                        $totalBookValue += $rawBookVal;
                    }
                }
            }

            if ($st === 'available') {
                $availCount++;
            } elseif ($st === 'assigned') {
                $assignCount++;
            } elseif ($st === 'maintenance') {
                $maintCount++;
            } else {
                $otherCount++;
            }

            $catLabel              = trim((string)($r['category_name'] ?? $r['category'] ?? 'Uncategorized')) ?: 'Uncategorized';
            $byCategory[$catLabel] = ($byCategory[$catLabel] ?? 0) + 1;

            $brLabel             = trim((string)($r['branch_name'] ?? $r['branch_code'] ?? 'Unassigned')) ?: 'Unassigned';
            $byBranch[$brLabel]  = ($byBranch[$brLabel] ?? 0) + 1;

            if (!empty($r['assigned_to'])) {
                $wmLabel = match (strtolower(trim((string)($r['work_mode'] ?? 'onsite')))) {
                    'wfh'    => 'Work From Home (WFH)',
                    'hybrid' => 'Hybrid',
                    default  => 'Onsite / Office',
                };
            } else {
                $wmLabel = 'Unassigned (In Stock)';
            }
            $byWorkMode[$wmLabel] = ($byWorkMode[$wmLabel] ?? 0) + 1;

            $mfgLabel                  = trim((string)($r['manufacturer'] ?? '')) ?: 'Unspecified';
            $byManufacturer[$mfgLabel] = ($byManufacturer[$mfgLabel] ?? 0) + 1;
        }

        arsort($byCategory);
        arsort($byBranch);
        arsort($byWorkMode);
        arsort($byManufacturer);

        $allowedPerPage = ['15', '25', '50', '100', '250', 'all'];
        $perPageRaw     = strtolower(trim((string)($query['per_page'] ?? '25')));
        if (!in_array($perPageRaw, $allowedPerPage, true)) {
            $perPageRaw = '25';
        }

        $totalRows   = count($allRows);
        $perPage     = ($perPageRaw === 'all') ? max(1, $totalRows) : (int)$perPageRaw;
        $totalPages  = ($perPageRaw === 'all') ? 1 : max(1, (int)ceil($totalRows / $perPage));
        $currentPage = max(1, (int)($query['p'] ?? 1));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset = ($currentPage - 1) * $perPage;
        $rows   = ($perPageRaw === 'all') ? $allRows : array_slice($allRows, $offset, $perPage);

        $activeTab = trim((string)($query['tab'] ?? 'register'));
        if (!in_array($activeTab, ['register', 'management', 'analytics', 'departments', 'managers'], true)) {
            $activeTab = 'register';
        }

        $baseQueryParams = array_filter([
            'report_type'      => $reportType,
            'branch_id'        => (string)($query['branch_id'] ?? ''),
            'department_id'    => (string)($query['department_id'] ?? ''),
            'work_mode'        => (string)($query['work_mode'] ?? ''),
            'category_id'      => (string)($query['category_id'] ?? ''),
            'manager_id'       => (string)($query['manager_id'] ?? ''),
            'employee_id'      => (string)($query['employee_id'] ?? ''),
            'vendor_id'        => (string)($query['vendor_id'] ?? ''),
            'manufacturer'     => (string)($query['manufacturer'] ?? ''),
            'condition_status' => (string)($query['condition_status'] ?? ''),
            'warranty_status'  => (string)($query['warranty_status'] ?? ''),
            'po_number'        => (string)($query['po_number'] ?? ''),
            'purchased_from'   => (string)($query['purchased_from'] ?? ''),
            'purchased_to'     => (string)($query['purchased_to'] ?? ''),
            'status'           => $statusParam,
            'q'                => (string)($query['q'] ?? ''),
            'cols'             => implode(',', $selectedCols),
        ], static fn(string $v): bool => $v !== '');

        $filterQuery      = http_build_query($baseQueryParams);
        $paginationParams = array_merge($baseQueryParams, ['per_page' => $perPageRaw, 'tab' => 'register']);
        $mgmtReport       = ManagementReportService::buildReport($pdo, $query);

        return [
            'rows'                => $rows,
            'totalRows'           => $totalRows,
            'totalPages'          => $totalPages,
            'currentPage'         => $currentPage,
            'perPage'             => $perPage,
            'perPageRaw'          => $perPageRaw,
            'offset'              => $offset,
            'paginationParams'    => $paginationParams,
            'activeTab'           => $activeTab,
            'mgmtReport'          => $mgmtReport,
            'branches'            => $branches,
            'categories'          => $categories,
            'departments'         => $departments,
            'departmentSummaries' => $departmentSummaries,
            'vendors'             => $vendors,
            'manufacturers'       => $manufacturers,
            'managers'            => $managers,
            'employees'           => $employees,
            'baseCurrency'        => $baseCurrency,
            'totalCost'           => $totalCost,
            'totalBookValue'      => $totalBookValue,
            'availCount'          => $availCount,
            'assignCount'         => $assignCount,
            'maintCount'          => $maintCount,
            'otherCount'          => $otherCount,
            'byCategory'          => $byCategory,
            'byBranch'            => $byBranch,
            'byWorkMode'          => $byWorkMode,
            'byManufacturer'      => array_slice($byManufacturer, 0, 8, true),
            'filterQuery'         => $filterQuery,
            'reportType'          => $reportType,
            'reportTypes'         => $reportTypes,
            'allColumns'          => $allColumns,
            'selectedCols'        => $selectedCols,
            'needsDep'            => $needsDep,
            'labelSheetBaseUrl'   => url('label-sheet'),
        ];
    }

    /**
     * Resolve audit_logs schema columns and build shared filter SQL.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function buildAuditQuery(PDO $pdo, array $query): array
    {
        $cols    = $pdo->query('SHOW COLUMNS FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
        $typeCol = in_array('entity', $cols, true) ? 'entity'
            : (in_array('entity_type', $cols, true) ? 'entity_type'
                : (in_array('target_type', $cols, true) ? 'target_type' : null));
        $idCol   = in_array('entity_id', $cols, true) ? 'entity_id'
            : (in_array('target_id', $cols, true) ? 'target_id' : null);
        $metaCol = in_array('metadata', $cols, true) ? 'metadata'
            : (in_array('details', $cols, true) ? 'details' : null);

        $where  = ['1=1'];
        $params = [];

        $action = trim((string)($query['action_filter'] ?? ''));
        if ($action !== '' && in_array('action', $cols, true)) {
            $where[]  = 'al.action = ?';
            $params[] = $action;
        }

        $entity = trim((string)($query['entity_filter'] ?? ''));
        if ($entity !== '' && $typeCol) {
            $where[]  = "al.`{$typeCol}` = ?";
            $params[] = $entity;
        }

        $search = trim((string)($query['q'] ?? ''));
        if ($search !== '') {
            $searchParts = ['u.name LIKE ?', 'u.email LIKE ?', 'al.ip_address LIKE ?', 'al.action LIKE ?'];
            $params      = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"]);

            if ($typeCol) {
                $searchParts[] = "al.`{$typeCol}` LIKE ?";
                $params[]      = "%{$search}%";
            }
            if ($metaCol) {
                $searchParts[] = "al.`{$metaCol}` LIKE ?";
                $params[]      = "%{$search}%";
            }
            $where[] = '(' . implode(' OR ', $searchParts) . ')';
        }

        return [
            'where'   => implode(' AND ', $where),
            'params'  => $params,
            'cols'    => $cols,
            'typeCol' => $typeCol,
            'idCol'   => $idCol,
            'metaCol' => $metaCol,
        ];
    }

    /**
     * Resolve human-readable labels & URLs for entities referenced in audit logs.
     *
     * @return array<string, array<int, array<string, string>>>
     */
    public static function buildEntityLookupMap(PDO $pdo): array
    {
        $map = [
            'asset'      => [],
            'employee'   => [],
            'branch'     => [],
            'department' => [],
            'user'       => [],
            'category'   => [],
            'vendor'     => [],
        ];

        try {
            foreach ($pdo->query('SELECT id, asset_tag, name FROM assets')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['asset'][(int)$r['id']] = [
                    'label' => $r['asset_tag'] . ' — ' . $r['name'],
                    'url'   => url('asset', ['id' => $r['id']]),
                ];
            }
            foreach ($pdo->query('SELECT id, employee_code, name FROM employees')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['employee'][(int)$r['id']] = [
                    'label' => $r['name'] . ' (' . $r['employee_code'] . ')',
                    'url'   => url('employee', ['id' => $r['id']]),
                ];
            }
            foreach ($pdo->query('SELECT id, code, name FROM branches')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['branch'][(int)$r['id']] = [
                    'label' => $r['name'] . ' (' . $r['code'] . ')',
                    'url'   => url('branches'),
                ];
            }
            foreach ($pdo->query('SELECT id, name FROM departments')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['department'][(int)$r['id']] = [
                    'label' => $r['name'],
                    'url'   => url('departments'),
                ];
            }
            foreach ($pdo->query('SELECT id, name, email FROM users')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['user'][(int)$r['id']] = [
                    'label' => $r['name'] . ' <' . $r['email'] . '>',
                    'url'   => url('users'),
                ];
            }
            foreach ($pdo->query('SELECT id, name FROM asset_categories')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['category'][(int)$r['id']] = [
                    'label' => $r['name'],
                    'url'   => url('categories'),
                ];
            }
            foreach ($pdo->query('SELECT id, name FROM vendors')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map['vendor'][(int)$r['id']] = [
                    'label' => $r['name'],
                    'url'   => url('vendors'),
                ];
            }
        } catch (Throwable $e) {
            // Gracefully ignore if any lookup table is missing
        }

        return $map;
    }

    /**
     * Fetch all filtered audit rows for CSV export.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getAuditLogsForExport(PDO $pdo, array $query): array
    {
        $qInfo     = self::buildAuditQuery($pdo, $query);
        $entityMap = self::buildEntityLookupMap($pdo);

        $sql = 'SELECT al.*, u.name AS user_name, u.email AS user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE ' . $qInfo['where'] . '
                ORDER BY al.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($qInfo['params']);

        return [
            'rows'      => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'qInfo'     => $qInfo,
            'entityMap' => $entityMap,
        ];
    }

    /**
     * Purge audit logs according to scope ('older_90', 'older_30', or 'all').
     *
     * @return array{scope_label: string, deleted: int}
     */
    public static function purgeAuditLogs(PDO $pdo, string $scope): array
    {
        if ($scope === 'older_90') {
            $stmt = $pdo->prepare('DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)');
            $stmt->execute();
            return ['scope_label' => 'older_than_90_days', 'deleted' => $stmt->rowCount()];
        }

        if ($scope === 'older_30') {
            $stmt = $pdo->prepare('DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)');
            $stmt->execute();
            return ['scope_label' => 'older_than_30_days', 'deleted' => $stmt->rowCount()];
        }

        $count = (int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
        $pdo->exec('DELETE FROM audit_logs');
        return ['scope_label' => 'all_entries', 'deleted' => $count];
    }

    /**
     * Fetch paginated Audit Logs and filter metadata for the System Audit Trail view.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getPaginatedAuditLogs(PDO $pdo, array $query, int $perPage = 25): array
    {
        $qInfo     = self::buildAuditQuery($pdo, $query);
        $entityMap = self::buildEntityLookupMap($pdo);
        $cols      = $qInfo['cols'];
        $typeCol   = $qInfo['typeCol'];

        $currentPage = max(1, (int)($query['p'] ?? 1));

        $countSql = 'SELECT COUNT(*)
                     FROM audit_logs al
                     LEFT JOIN users u ON u.id = al.user_id
                     WHERE ' . $qInfo['where'];
        $cStmt = $pdo->prepare($countSql);
        $cStmt->execute($qInfo['params']);
        $totalRows  = (int)$cStmt->fetchColumn();
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset = ($currentPage - 1) * $perPage;

        $sql = 'SELECT al.*, u.name AS user_name, u.email AS user_email
                FROM audit_logs al
                LEFT JOIN users u ON u.id = al.user_id
                WHERE ' . $qInfo['where'] . "
                ORDER BY al.id DESC
                LIMIT {$perPage} OFFSET {$offset}";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($qInfo['params']);
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $actions = in_array('action', $cols, true)
            ? $pdo->query('SELECT DISTINCT action FROM audit_logs WHERE action IS NOT NULL AND action <> "" ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN)
            : [];

        $entities = $typeCol
            ? $pdo->query("SELECT DISTINCT `{$typeCol}` FROM audit_logs WHERE `{$typeCol}` IS NOT NULL AND `{$typeCol}` <> '' ORDER BY `{$typeCol}` ASC")->fetchAll(PDO::FETCH_COLUMN)
            : [];

        $baseFilterParams = [
            'q'             => $query['q'] ?? '',
            'action_filter' => $query['action_filter'] ?? '',
            'entity_filter' => $query['entity_filter'] ?? '',
        ];

        return [
            'logs'             => $logs,
            'actions'          => $actions,
            'entities'         => $entities,
            'typeCol'          => $typeCol,
            'idCol'            => $qInfo['idCol'],
            'metaCol'          => $qInfo['metaCol'],
            'entityMap'        => $entityMap,
            'totalRows'        => $totalRows,
            'totalPages'       => $totalPages,
            'currentPage'      => $currentPage,
            'perPage'          => $perPage,
            'offset'           => $offset,
            'baseFilterParams' => $baseFilterParams,
            'exportUrl'        => url('export-audit-csv', $baseFilterParams),
        ];
    }
}
