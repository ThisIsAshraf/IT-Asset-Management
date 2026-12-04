<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use App\Database;
use DateTimeImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use Throwable;

/**
 * ManagementReportService
 *
 * Computes Weekly, Bi-Monthly (15-Day), Monthly, Quarterly, and Custom Date Range
 * executive summaries, movement KPIs, branch/category breakdowns, paginated activity logs,
 * and branded PDF / CSV exports for leadership review.
 */
final class ManagementReportService
{
    public const PERIOD_PRESETS = [
        'weekly'     => 'Weekly Report (7 Days)',
        'bimonthly'  => 'Bi-Monthly Report (15 Days)',
        'monthly'    => 'Monthly Report (Calendar Month)',
        'quarterly'  => 'Quarterly Report (3 Months)',
        'custom'     => 'Custom Date Range',
    ];

    /**
     * Normalize requested period preset and compute start/end dates + prev/next navigation windows.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function resolvePeriodWindow(array $query): array
    {
        $defaultPreset = trim((string)setting('default_management_period', 'monthly'));
        if (!array_key_exists($defaultPreset, self::PERIOD_PRESETS)) {
            $defaultPreset = 'monthly';
        }

        $preset = trim((string)($query['period'] ?? $defaultPreset));
        if (!array_key_exists($preset, self::PERIOD_PRESETS)) {
            $preset = $defaultPreset;
        }

        $today   = new DateTimeImmutable('today');
        $rawFrom = trim((string)($query['date_from'] ?? ''));
        $rawTo   = trim((string)($query['date_to'] ?? ''));

        if ($preset === 'custom' && $rawFrom !== '' && $rawTo !== '') {
            $start = self::parseDateSafe($rawFrom, $today->modify('first day of this month'));
            $end   = self::parseDateSafe($rawTo, $today);
            if ($end < $start) {
                [$start, $end] = [$end, $start];
            }
        } elseif ($preset === 'weekly') {
            $anchor = $rawTo !== '' ? self::parseDateSafe($rawTo, $today) : $today;
            // ISO Monday -> Sunday week
            $start = $anchor->modify('monday this week');
            $end   = $start->modify('+6 days');
        } elseif ($preset === 'bimonthly') {
            $anchor = $rawTo !== '' ? self::parseDateSafe($rawTo, $today) : $today;
            $day    = (int)$anchor->format('j');
            if ($day <= 15) {
                $start = $anchor->modify('first day of this month');
                $end   = $start->modify('+14 days');
            } else {
                $start = $anchor->modify('first day of this month')->modify('+15 days');
                $end   = $anchor->modify('last day of this month');
            }
        } elseif ($preset === 'quarterly') {
            $anchor  = $rawTo !== '' ? self::parseDateSafe($rawTo, $today) : $today;
            $month   = (int)$anchor->format('n');
            $qStartM = (int)(floor(($month - 1) / 3) * 3) + 1;
            $start   = new DateTimeImmutable($anchor->format('Y') . '-' . str_pad((string)$qStartM, 2, '0', STR_PAD_LEFT) . '-01');
            $end     = $start->modify('+2 months')->modify('last day of this month');
        } else {
            // Monthly (default)
            $anchor = $rawTo !== '' ? self::parseDateSafe($rawTo, $today) : $today;
            $start  = $anchor->modify('first day of this month');
            $end    = $anchor->modify('last day of this month');
        }

        // Compute previous and next window dates for 1-click stepping
        if ($preset === 'weekly') {
            $prevFrom = $start->modify('-7 days')->format('Y-m-d');
            $prevTo   = $end->modify('-7 days')->format('Y-m-d');
            $nextFrom = $start->modify('+7 days')->format('Y-m-d');
            $nextTo   = $end->modify('+7 days')->format('Y-m-d');
        } elseif ($preset === 'bimonthly') {
            $isFirstHalf = ((int)$start->format('j') === 1);
            if ($isFirstHalf) {
                $prevMonth = $start->modify('-1 month');
                $prevFrom  = $prevMonth->format('Y-m-16');
                $prevTo    = $prevMonth->modify('last day of this month')->format('Y-m-d');
                $nextFrom  = $start->format('Y-m-16');
                $nextTo    = $start->modify('last day of this month')->format('Y-m-d');
            } else {
                $prevFrom  = $start->format('Y-m-01');
                $prevTo    = $start->format('Y-m-15');
                $nextMonth = $start->modify('first day of next month');
                $nextFrom  = $nextMonth->format('Y-m-01');
                $nextTo    = $nextMonth->format('Y-m-15');
            }
        } elseif ($preset === 'quarterly') {
            $prevStart = $start->modify('-3 months');
            $prevFrom  = $prevStart->format('Y-m-d');
            $prevTo    = $prevStart->modify('+2 months')->modify('last day of this month')->format('Y-m-d');
            $nextStart = $start->modify('+3 months');
            $nextFrom  = $nextStart->format('Y-m-d');
            $nextTo    = $nextStart->modify('+2 months')->modify('last day of this month')->format('Y-m-d');
        } elseif ($preset === 'monthly') {
            $prevStart = $start->modify('first day of last month');
            $prevFrom  = $prevStart->format('Y-m-d');
            $prevTo    = $prevStart->modify('last day of this month')->format('Y-m-d');
            $nextStart = $start->modify('first day of next month');
            $nextFrom  = $nextStart->format('Y-m-d');
            $nextTo    = $nextStart->modify('last day of this month')->format('Y-m-d');
        } else {
            $spanDays  = max(1, (int)$start->diff($end)->days + 1);
            $prevFrom  = $start->modify("-{$spanDays} days")->format('Y-m-d');
            $prevTo    = $start->modify('-1 day')->format('Y-m-d');
            $nextFrom  = $end->modify('+1 day')->format('Y-m-d');
            $nextTo    = $end->modify("+{$spanDays} days")->format('Y-m-d');
        }

        $label = match ($preset) {
            'weekly'    => 'Weekly Summary (' . $start->format('M d') . ' – ' . $end->format('M d, Y') . ')',
            'bimonthly' => 'Bi-Monthly Summary (' . $start->format('M d') . ' – ' . $end->format('M d, Y') . ')',
            'quarterly' => 'Q' . (int)ceil((int)$start->format('n') / 3) . ' ' . $start->format('Y') . ' Quarterly Summary (' . $start->format('M d') . ' – ' . $end->format('M d, Y') . ')',
            'monthly'   => $start->format('F Y') . ' Monthly Summary',
            default     => 'Management Report (' . $start->format('M d, Y') . ' – ' . $end->format('M d, Y') . ')',
        };

        return [
            'preset'    => $preset,
            'label'     => $label,
            'date_from' => $start->format('Y-m-d'),
            'date_to'   => $end->format('Y-m-d'),
            'start_dt'  => $start->format('Y-m-d 00:00:00'),
            'end_dt'    => $end->format('Y-m-d 23:59:59'),
            'days'      => (int)$start->diff($end)->days + 1,
            'prev_from' => $prevFrom,
            'prev_to'   => $prevTo,
            'next_from' => $nextFrom,
            'next_to'   => $nextTo,
        ];
    }

    private static function parseDateSafe(string $raw, DateTimeImmutable $fallback): DateTimeImmutable
    {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $raw);
        return $dt instanceof DateTimeImmutable ? $dt : $fallback;
    }

    /**
     * Convert any amount into the configured base reporting currency.
     *
     * @param array<string, float> $rates
     */
    private static function toBaseCurrency(float $amount, string $currency, string $baseCurrency, array $rates): float
    {
        $curr = strtoupper(trim($currency)) ?: $baseCurrency;
        if ($curr === $baseCurrency) {
            return $amount;
        }
        if (isset($rates[$curr]) && $rates[$curr] > 0) {
            return $amount / $rates[$curr];
        }
        return $amount;
    }

    /**
     * Build complete executive summary dataset for the selected reporting window.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function buildReport(PDO $pdo, array $query): array
    {
        $window       = self::resolvePeriodWindow($query);
        $branchId     = (int)($query['branch_id'] ?? 0);
        $baseCurrency = SettingsController::getBaseCurrency();
        $rates        = SettingsController::getCurrencyRates();

        $startDt   = $window['start_dt'];
        $endDt     = $window['end_dt'];
        $dateFrom  = $window['date_from'];
        $dateTo    = $window['date_to'];
        $bFilterA  = $branchId > 0 ? ' AND a.branch_id = ?' : '';
        $bParam    = $branchId > 0 ? [$branchId] : [];

        // 1. Current Fleet Snapshot (as of now, filtered by branch if chosen)
        $snapStmt = $pdo->prepare("
            SELECT
                COUNT(*) AS total_fleet,
                COALESCE(SUM(CASE WHEN a.status = 'available' THEN 1 ELSE 0 END), 0) AS available_cnt,
                COALESCE(SUM(CASE WHEN a.status = 'assigned' THEN 1 ELSE 0 END), 0) AS assigned_cnt,
                COALESCE(SUM(CASE WHEN a.status = 'maintenance' THEN 1 ELSE 0 END), 0) AS maintenance_cnt,
                COALESCE(SUM(CASE WHEN a.status = 'retired' THEN 1 ELSE 0 END), 0) AS retired_cnt,
                COALESCE(SUM(CASE WHEN a.status = 'missing' THEN 1 ELSE 0 END), 0) AS missing_cnt
            FROM assets a
            WHERE 1=1 {$bFilterA}
        ");
        $snapStmt->execute($bParam);
        $snapshot = $snapStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // 2. New Assets Registered in Period
        $newStmt = $pdo->prepare("
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.unit_cost, a.currency, a.status, a.created_at,
                   b.code AS branch_code, b.name AS branch_name, c.name AS category_name
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            WHERE a.created_at BETWEEN ? AND ? {$bFilterA}
            ORDER BY a.created_at DESC, a.id DESC
        ");
        $newStmt->execute(array_merge([$startDt, $endDt], $bParam));
        $newAssets = $newStmt->fetchAll(PDO::FETCH_ASSOC);

        $newSpendBase = 0.0;
        $catActivity  = [];
        foreach ($newAssets as $na) {
            $cost = (float)($na['unit_cost'] ?? 0);
            if ($cost > 0) {
                $newSpendBase += self::toBaseCurrency($cost, (string)($na['currency'] ?? $baseCurrency), $baseCurrency, $rates);
            }
            $cat = (string)$na['category_name'];
            $catActivity[$cat]['registered'] = ($catActivity[$cat]['registered'] ?? 0) + 1;
            $catActivity[$cat]['assigned']   = $catActivity[$cat]['assigned'] ?? 0;
            $catActivity[$cat]['returned']   = $catActivity[$cat]['returned'] ?? 0;
            $catActivity[$cat]['maint']      = $catActivity[$cat]['maint'] ?? 0;
        }

        // 3. Hardware Assignments / Handovers Issued in Period
        $asgStmt = $pdo->prepare("
            SELECT aa.id, aa.assigned_at, aa.condition_out,
                   a.id AS asset_id, a.asset_tag, a.name AS asset_name,
                   b.code AS branch_code, b.name AS branch_name, c.name AS category_name,
                   e.name AS employee_name, e.employee_code
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            JOIN employees e ON e.id = aa.employee_id
            WHERE aa.assigned_at BETWEEN ? AND ? {$bFilterA}
            ORDER BY aa.assigned_at DESC, aa.id DESC
        ");
        $asgStmt->execute(array_merge([$startDt, $endDt], $bParam));
        $assignments = $asgStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($assignments as $asg) {
            $cat = (string)$asg['category_name'];
            $catActivity[$cat]['registered'] = $catActivity[$cat]['registered'] ?? 0;
            $catActivity[$cat]['assigned']   = ($catActivity[$cat]['assigned'] ?? 0) + 1;
            $catActivity[$cat]['returned']   = $catActivity[$cat]['returned'] ?? 0;
            $catActivity[$cat]['maint']      = $catActivity[$cat]['maint'] ?? 0;
        }

        // 4. Devices Returned / Cleared in Period
        $retStmt = $pdo->prepare("
            SELECT aa.id, aa.returned_at, aa.condition_in,
                   a.id AS asset_id, a.asset_tag, a.name AS asset_name,
                   b.code AS branch_code, b.name AS branch_name, c.name AS category_name,
                   e.name AS employee_name, e.employee_code
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            JOIN employees e ON e.id = aa.employee_id
            WHERE aa.returned_at IS NOT NULL AND aa.returned_at BETWEEN ? AND ? {$bFilterA}
            ORDER BY aa.returned_at DESC, aa.id DESC
        ");
        $retStmt->execute(array_merge([$startDt, $endDt], $bParam));
        $returns = $retStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($returns as $ret) {
            $cat = (string)$ret['category_name'];
            $catActivity[$cat]['registered'] = $catActivity[$cat]['registered'] ?? 0;
            $catActivity[$cat]['assigned']   = $catActivity[$cat]['assigned'] ?? 0;
            $catActivity[$cat]['returned']   = ($catActivity[$cat]['returned'] ?? 0) + 1;
            $catActivity[$cat]['maint']      = $catActivity[$cat]['maint'] ?? 0;
        }

        // 5. Branch Transfers in Period
        $bFilterTr = $branchId > 0 ? ' AND (t.from_branch_id = ? OR t.to_branch_id = ?)' : '';
        $trParams  = $branchId > 0 ? [$startDt, $endDt, $branchId, $branchId] : [$startDt, $endDt];
        $trStmt    = $pdo->prepare("
            SELECT t.id, t.transfer_date, t.reason,
                   a.id AS asset_id, a.asset_tag, a.name AS asset_name,
                   fb.code AS from_branch, tb.code AS to_branch
            FROM asset_transfers t
            JOIN assets a ON a.id = t.asset_id
            LEFT JOIN branches fb ON fb.id = t.from_branch_id
            LEFT JOIN branches tb ON tb.id = t.to_branch_id
            WHERE t.transfer_date BETWEEN ? AND ? {$bFilterTr}
            ORDER BY t.transfer_date DESC, t.id DESC
        ");
        $trStmt->execute($trParams);
        $transfers = $trStmt->fetchAll(PDO::FETCH_ASSOC);

        // 6. Maintenance & Repairs Opened in Period
        $mStmt = $pdo->prepare("
            SELECT m.id, m.issue, m.status, m.cost, m.currency, m.opened_at, m.closed_at,
                   a.id AS asset_id, a.asset_tag, a.name AS asset_name,
                   b.code AS branch_code, c.name AS category_name, v.name AS vendor_name
            FROM maintenance_records m
            JOIN assets a ON a.id = m.asset_id
            JOIN branches b ON b.id = a.branch_id
            JOIN asset_categories c ON c.id = a.category_id
            LEFT JOIN vendors v ON v.id = m.vendor_id
            WHERE m.opened_at BETWEEN ? AND ? {$bFilterA}
            ORDER BY m.opened_at DESC, m.id DESC
        ");
        $mStmt->execute(array_merge([$startDt, $endDt], $bParam));
        $maintRecords = $mStmt->fetchAll(PDO::FETCH_ASSOC);

        $maintCostBase = 0.0;
        $maintClosed   = 0;
        foreach ($maintRecords as $mr) {
            $mc = (float)($mr['cost'] ?? 0);
            if ($mc > 0) {
                $maintCostBase += self::toBaseCurrency($mc, (string)($mr['currency'] ?? $baseCurrency), $baseCurrency, $rates);
            }
            if (!empty($mr['closed_at']) || in_array(strtolower((string)$mr['status']), ['completed', 'closed', 'resolved'], true)) {
                $maintClosed++;
            }
            $cat = (string)$mr['category_name'];
            $catActivity[$cat]['registered'] = $catActivity[$cat]['registered'] ?? 0;
            $catActivity[$cat]['assigned']   = $catActivity[$cat]['assigned'] ?? 0;
            $catActivity[$cat]['returned']   = $catActivity[$cat]['returned'] ?? 0;
            $catActivity[$cat]['maint']      = ($catActivity[$cat]['maint'] ?? 0) + 1;
        }

        // 7. Disposals / Retirements in Period
        $dStmt = $pdo->prepare("
            SELECT d.id, d.disposal_date, d.disposal_method, d.salvage_value, d.currency, d.reason,
                   a.id AS asset_id, a.asset_tag, a.name AS asset_name, a.unit_cost,
                   b.code AS branch_code
            FROM asset_disposals d
            JOIN assets a ON a.id = d.asset_id
            JOIN branches b ON b.id = a.branch_id
            WHERE d.disposal_date BETWEEN ? AND ? {$bFilterA}
            ORDER BY d.disposal_date DESC, d.id DESC
        ");
        $dStmt->execute(array_merge([$dateFrom, $dateTo], $bParam));
        $disposals = $dStmt->fetchAll(PDO::FETCH_ASSOC);

        // 8. Procurement Activity in Period (Work Orders & Approved Requisitions)
        $woCount     = 0;
        $woSpendBase = 0.0;
        $reqCount    = 0;
        $reqSpendHq  = 0.0;
        try {
            $bFilterW = $branchId > 0 ? ' AND branch_id = ?' : '';
            $wStmt    = $pdo->prepare("SELECT total_amount, currency FROM work_orders WHERE wo_date BETWEEN ? AND ? AND status <> 'cancelled' {$bFilterW}");
            $wStmt->execute(array_merge([$dateFrom, $dateTo], $bParam));
            foreach ($wStmt->fetchAll(PDO::FETCH_ASSOC) as $wr) {
                $woCount++;
                $woSpendBase += self::toBaseCurrency((float)$wr['total_amount'], (string)($wr['currency'] ?? $baseCurrency), $baseCurrency, $rates);
            }

            $rStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_usd), 0) AS sum_usd FROM requisitions WHERE submitted_date BETWEEN ? AND ? AND status <> 'rejected' {$bFilterW}");
            $rStmt->execute(array_merge([$dateFrom, $dateTo], $bParam));
            $rRow       = $rStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $reqCount   = (int)($rRow['cnt'] ?? 0);
            $reqSpendHq = (float)($rRow['sum_usd'] ?? 0.0);
        } catch (Throwable) {
            // Optional procurement tables
        }

        // 9. Branch-by-Branch Executive Summary
        $branchSummary = [];
        $brQuery       = $branchId > 0
            ? 'SELECT id, code, name FROM branches WHERE id = ?'
            : 'SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY name ASC';
        $brStmt = $pdo->prepare($brQuery);
        $brStmt->execute($bParam);
        foreach ($brStmt->fetchAll(PDO::FETCH_ASSOC) as $br) {
            $bid = (int)$br['id'];
            $bSnap = $pdo->prepare("
                SELECT COUNT(*) AS total,
                       COALESCE(SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END), 0) AS avail,
                       COALESCE(SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END), 0) AS assign,
                       COALESCE(SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END), 0) AS maint
                FROM assets WHERE branch_id = ?
            ");
            $bSnap->execute([$bid]);
            $bs = $bSnap->fetch(PDO::FETCH_ASSOC) ?: [];

            $bNew = $pdo->prepare('SELECT COUNT(*) FROM assets WHERE branch_id = ? AND created_at BETWEEN ? AND ?');
            $bNew->execute([$bid, $startDt, $endDt]);

            $bAsg = $pdo->prepare('SELECT COUNT(*) FROM asset_assignments aa JOIN assets a ON a.id = aa.asset_id WHERE a.branch_id = ? AND aa.assigned_at BETWEEN ? AND ?');
            $bAsg->execute([$bid, $startDt, $endDt]);

            $bRet = $pdo->prepare('SELECT COUNT(*) FROM asset_assignments aa JOIN assets a ON a.id = aa.asset_id WHERE a.branch_id = ? AND aa.returned_at IS NOT NULL AND aa.returned_at BETWEEN ? AND ?');
            $bRet->execute([$bid, $startDt, $endDt]);

            $branchSummary[] = [
                'code'       => (string)$br['code'],
                'name'       => (string)$br['name'],
                'total'      => (int)($bs['total'] ?? 0),
                'available'  => (int)($bs['avail'] ?? 0),
                'assigned'   => (int)($bs['assign'] ?? 0),
                'maint'      => (int)($bs['maint'] ?? 0),
                'period_new' => (int)$bNew->fetchColumn(),
                'period_asg' => (int)$bAsg->fetchColumn(),
                'period_ret' => (int)$bRet->fetchColumn(),
            ];
        }

        // 10. Unified Chronological Activity Feed (Paginated)
        $timeline = [];
        foreach ($newAssets as $na) {
            $timeline[] = [
                'date'      => (string)$na['created_at'],
                'event'     => 'New Asset Registered',
                'badge'     => 'success',
                'asset_id'  => (int)$na['id'],
                'asset_tag' => (string)$na['asset_tag'],
                'asset'     => (string)$na['name'],
                'branch'    => (string)$na['branch_code'],
                'actor'     => (string)$na['category_name'],
                'detail'    => ((float)$na['unit_cost'] > 0)
                    ? ($na['currency'] . ' ' . number_format((float)$na['unit_cost'], 2))
                    : 'Registered to inventory',
            ];
        }
        foreach ($assignments as $asg) {
            $timeline[] = [
                'date'      => (string)$asg['assigned_at'],
                'event'     => 'Assigned to Staff',
                'badge'     => 'primary',
                'asset_id'  => (int)$asg['asset_id'],
                'asset_tag' => (string)$asg['asset_tag'],
                'asset'     => (string)$asg['asset_name'],
                'branch'    => (string)$asg['branch_code'],
                'actor'     => $asg['employee_name'] . ' (' . $asg['employee_code'] . ')',
                'detail'    => 'Condition out: ' . ucfirst((string)($asg['condition_out'] ?: 'good')),
            ];
        }
        foreach ($returns as $ret) {
            $timeline[] = [
                'date'      => (string)$ret['returned_at'],
                'event'     => 'Returned to Stock',
                'badge'     => 'info',
                'asset_id'  => (int)$ret['asset_id'],
                'asset_tag' => (string)$ret['asset_tag'],
                'asset'     => (string)$ret['asset_name'],
                'branch'    => (string)$ret['branch_code'],
                'actor'     => $ret['employee_name'] . ' (' . $ret['employee_code'] . ')',
                'detail'    => 'Condition in: ' . ucfirst((string)($ret['condition_in'] ?: 'good')),
            ];
        }
        foreach ($transfers as $tr) {
            $timeline[] = [
                'date'      => (string)$tr['transfer_date'],
                'event'     => 'Branch Transfer',
                'badge'     => 'secondary',
                'asset_id'  => (int)$tr['asset_id'],
                'asset_tag' => (string)$tr['asset_tag'],
                'asset'     => (string)$tr['asset_name'],
                'branch'    => ($tr['from_branch'] ?: '—') . ' → ' . ($tr['to_branch'] ?: '—'),
                'actor'     => 'Inter-Branch Move',
                'detail'    => (string)($tr['reason'] ?: 'Branch relocation'),
            ];
        }
        foreach ($maintRecords as $mr) {
            $timeline[] = [
                'date'      => (string)$mr['opened_at'],
                'event'     => 'Maintenance / Repair',
                'badge'     => 'warning',
                'asset_id'  => (int)$mr['asset_id'],
                'asset_tag' => (string)$mr['asset_tag'],
                'asset'     => (string)$mr['asset_name'],
                'branch'    => (string)$mr['branch_code'],
                'actor'     => (string)($mr['vendor_name'] ?: 'Internal IT'),
                'detail'    => $mr['issue'] . ' [' . strtoupper((string)$mr['status']) . ']',
            ];
        }
        foreach ($disposals as $dp) {
            $timeline[] = [
                'date'      => (string)$dp['disposal_date'] . ' 00:00:00',
                'event'     => 'Decommissioned',
                'badge'     => 'danger',
                'asset_id'  => (int)$dp['asset_id'],
                'asset_tag' => (string)$dp['asset_tag'],
                'asset'     => (string)$dp['asset_name'],
                'branch'    => (string)$dp['branch_code'],
                'actor'     => ucfirst((string)($dp['disposal_method'] ?: 'retired')),
                'detail'    => (string)($dp['reason'] ?: 'End of lifecycle'),
            ];
        }

        usort($timeline, static fn(array $a, array $b): int => strcmp($b['date'], $a['date']));

        $totalTimeline = count($timeline);
        $perPage       = 15;
        $totalPages    = max(1, (int)ceil($totalTimeline / $perPage));
        $currentPage   = max(1, (int)($query['mp'] ?? 1));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset        = ($currentPage - 1) * $perPage;
        $pagedTimeline = array_slice($timeline, $offset, $perPage);

        return [
            'window'          => $window,
            'presets'         => self::PERIOD_PRESETS,
            'baseCurrency'    => $baseCurrency,
            'branchId'        => $branchId,
            'snapshot'        => $snapshot,
            'kpis'            => [
                'new_assets'      => count($newAssets),
                'new_spend_base'  => round($newSpendBase, 2),
                'assignments'     => count($assignments),
                'returns'         => count($returns),
                'transfers'       => count($transfers),
                'maint_opened'    => count($maintRecords),
                'maint_closed'    => $maintClosed,
                'maint_cost_base' => round($maintCostBase, 2),
                'disposals'       => count($disposals),
                'wo_count'        => $woCount,
                'wo_spend_base'   => round($woSpendBase, 2),
                'req_count'       => $reqCount,
                'req_spend_hq'    => round($reqSpendHq, 2),
            ],
            'catActivity'     => $catActivity,
            'branchSummary'   => $branchSummary,
            'timelineAll'     => $timeline,
            'timeline'        => $pagedTimeline,
            'totalTimeline'   => $totalTimeline,
            'totalPages'      => $totalPages,
            'currentPage'     => $currentPage,
            'perPage'         => $perPage,
            'offset'          => $offset,
        ];
    }

    /**
     * Download Periodic Management Report as CSV (?page=export-management-csv).
     */
    public static function exportCsv(PDO $pdo, array $query): never
    {
        $report = self::buildReport($pdo, $query);
        $win    = $report['window'];
        $kpis   = $report['kpis'];
        $curr   = $report['baseCurrency'];

        $safeSlug = preg_replace('/[^A-Za-z0-9_\-]+/', '_', strtolower($win['preset'] . '_' . $win['date_from'] . '_to_' . $win['date_to']));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nsg_management_' . $safeSlug . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, ['MANAGEMENT PERIODIC REPORT', $win['label']]);
        fputcsv($out, ['Period Start', $win['date_from'], 'Period End', $win['date_to'], 'Reporting Currency', $curr]);
        fputcsv($out, []);
        fputcsv($out, ['EXECUTIVE KPI SUMMARY']);
        fputcsv($out, ['New Assets Registered', $kpis['new_assets'], 'New Asset Acquisition Value (' . $curr . ')', number_format((float)$kpis['new_spend_base'], 2)]);
        fputcsv($out, ['Hardware Assignments Issued', $kpis['assignments'], 'Devices Returned to Stock', $kpis['returns']]);
        fputcsv($out, ['Inter-Branch Transfers', $kpis['transfers'], 'Devices Decommissioned / Disposed', $kpis['disposals']]);
        fputcsv($out, ['Maintenance Tickets Opened', $kpis['maint_opened'], 'Maintenance Cost (' . $curr . ')', number_format((float)$kpis['maint_cost_base'], 2)]);
        fputcsv($out, ['Vendor Work Orders Issued', $kpis['wo_count'], 'Work Order Spend (' . $curr . ')', number_format((float)$kpis['wo_spend_base'], 2)]);
        fputcsv($out, []);

        fputcsv($out, ['BRANCH SUMMARY']);
        fputcsv($out, ['Branch Code', 'Branch Name', 'Total Fleet', 'Available', 'Assigned', 'Maintenance', 'Registered in Period', 'Assigned in Period', 'Returned in Period']);
        foreach ($report['branchSummary'] as $bs) {
            fputcsv($out, [$bs['code'], $bs['name'], $bs['total'], $bs['available'], $bs['assigned'], $bs['maint'], $bs['period_new'], $bs['period_asg'], $bs['period_ret']]);
        }
        fputcsv($out, []);

        fputcsv($out, ['PERIOD ACTIVITY LOG']);
        fputcsv($out, ['Date & Time', 'Activity Type', 'Asset Tag', 'Device Name', 'Branch / Route', 'Custodian / Category / Vendor', 'Details']);
        foreach ($report['timelineAll'] as $row) {
            fputcsv($out, [$row['date'], $row['event'], $row['asset_tag'], $row['asset'], $row['branch'], $row['actor'], $row['detail']]);
        }

        fclose($out);
        exit;
    }

    /**
     * Download Periodic Management Executive Summary as Branded A4 PDF (?page=export-management-pdf).
     */
    public static function exportPdf(PDO $pdo, array $query): never
    {
        $report = self::buildReport($pdo, $query);
        $win    = $report['window'];
        $kpis   = $report['kpis'];
        $snap   = $report['snapshot'];
        $curr   = $report['baseCurrency'];
        $pdfCfg = Exports::getPdfBrandingConfig();

        $customSub   = trim((string)setting('report_sub_management', ''));
        $reportTitle = ($customSub !== '' ? $customSub : 'EXECUTIVE IT ASSET MANAGEMENT REPORT') . ' — ' . strtoupper($win['label']);
        $metaLine    = 'Period: ' . $win['date_from'] . ' to ' . $win['date_to'] . ' (' . $win['days'] . ' days) | Generated: ' . format_dt(gmdate('Y-m-d H:i:s')) . ' (' . tz_label() . ')';

        $opt = new Options();
        $opt->set('isRemoteEnabled', true);
        $opt->set('defaultFont', 'Helvetica');
        $dompdf = new Dompdf($opt);

        ob_start();
?>
        <!doctype html>
        <html>

        <head>
            <meta charset="utf-8">
            <style>
                body {
                    font-family: Helvetica, Arial, sans-serif;
                    font-size: 8.5px;
                    color: #1e293b;
                    margin: 14px;
                }

                h3 {
                    font-size: 10px;
                    text-transform: uppercase;
                    letter-spacing: 0.4px;
                    color: #0f172a;
                    border-bottom: 1px solid #cbd5e1;
                    padding-bottom: 3px;
                    margin: 12px 0 6px 0;
                }

                table.kpi-grid {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 8px;
                }

                table.kpi-grid td {
                    width: 25%;
                    border: 1px solid #cbd5e1;
                    padding: 6px 8px;
                    vertical-align: top;
                    background: #f8fafc;
                }

                .kpi-lbl {
                    font-size: 7.5px;
                    text-transform: uppercase;
                    color: #64748b;
                    font-weight: bold;
                }

                .kpi-val {
                    font-size: 13px;
                    font-weight: bold;
                    color: #0f172a;
                    margin-top: 2px;
                }

                .kpi-sub {
                    font-size: 7.5px;
                    color: #475569;
                    margin-top: 1px;
                }

                table.data-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 8px;
                }

                table.data-table th {
                    background-color: <?= htmlspecialchars($pdfCfg['table_header_bg']) ?>;
                    color: #1e293b;
                    text-align: left;
                    padding: 5px;
                    border: 1px solid #cbd5e1;
                    font-size: 8px;
                }

                table.data-table td {
                    padding: 4px 5px;
                    border: 1px solid #dee2e6;
                    vertical-align: middle;
                    font-size: 8px;
                }

                table.data-table tr:nth-child(even) {
                    background-color: #fafbfc;
                }

                .num {
                    text-align: right;
                }

                .ctr {
                    text-align: center;
                }

                .mono {
                    font-family: "Courier New", Courier, monospace;
                    font-weight: bold;
                }
            </style>
        </head>

        <body>
            <?= Exports::renderPdfHeaderHtml($reportTitle, $metaLine) ?>

            <h3>1. Period Executive KPI Summary (<?= htmlspecialchars($win['date_from']) ?> &rarr; <?= htmlspecialchars($win['date_to']) ?>)</h3>
            <table class="kpi-grid">
                <tr>
                    <td>
                        <div class="kpi-lbl">New Assets Registered</div>
                        <div class="kpi-val"><?= number_format((int)$kpis['new_assets']) ?></div>
                        <div class="kpi-sub">Value: <?= htmlspecialchars($curr) ?> <?= number_format((float)$kpis['new_spend_base'], 2) ?></div>
                    </td>
                    <td>
                        <div class="kpi-lbl">Staff Assignments / Returns</div>
                        <div class="kpi-val"><?= number_format((int)$kpis['assignments']) ?> Out / <?= number_format((int)$kpis['returns']) ?> In</div>
                        <div class="kpi-sub">Transfers: <?= number_format((int)$kpis['transfers']) ?> | Disposed: <?= number_format((int)$kpis['disposals']) ?></div>
                    </td>
                    <td>
                        <div class="kpi-lbl">Maintenance &amp; Repairs</div>
                        <div class="kpi-val"><?= number_format((int)$kpis['maint_opened']) ?> Tickets</div>
                        <div class="kpi-sub">Resolved: <?= number_format((int)$kpis['maint_closed']) ?> | Cost: <?= htmlspecialchars($curr) ?> <?= number_format((float)$kpis['maint_cost_base'], 2) ?></div>
                    </td>
                    <td>
                        <div class="kpi-lbl">Procurement &amp; Current Fleet</div>
                        <div class="kpi-val"><?= number_format((int)$kpis['wo_count']) ?> WOs / <?= number_format((int)$kpis['req_count']) ?> Reqs</div>
                        <div class="kpi-sub">Active Fleet: <?= number_format((int)($snap['total_fleet'] ?? 0)) ?> (<?= number_format((int)($snap['assigned_cnt'] ?? 0)) ?> Assigned)</div>
                    </td>
                </tr>
            </table>

            <h3>2. Branch-by-Branch Fleet &amp; Period Movement</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Branch</th>
                        <th class="ctr">Total Fleet</th>
                        <th class="ctr">Available</th>
                        <th class="ctr">Assigned</th>
                        <th class="ctr">Maintenance</th>
                        <th class="ctr">New (Period)</th>
                        <th class="ctr">Assigned (Period)</th>
                        <th class="ctr">Returned (Period)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report['branchSummary'] as $bs): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($bs['code']) ?></strong> — <?= htmlspecialchars($bs['name']) ?></td>
                            <td class="ctr"><?= $bs['total'] ?></td>
                            <td class="ctr"><?= $bs['available'] ?></td>
                            <td class="ctr"><?= $bs['assigned'] ?></td>
                            <td class="ctr"><?= $bs['maint'] ?></td>
                            <td class="ctr"><strong>+<?= $bs['period_new'] ?></strong></td>
                            <td class="ctr"><?= $bs['period_asg'] ?></td>
                            <td class="ctr"><?= $bs['period_ret'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h3>3. Category Period Movement Breakdown</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Asset Category</th>
                        <th class="ctr">Newly Registered</th>
                        <th class="ctr">Assigned to Staff</th>
                        <th class="ctr">Returned to Stock</th>
                        <th class="ctr">Maintenance Opened</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['catActivity'])): ?>
                        <tr>
                            <td colspan="5" class="ctr" style="color:#64748b;">No category activity recorded during this period.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($report['catActivity'] as $catName => $ca): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($catName) ?></strong></td>
                                <td class="ctr"><?= (int)$ca['registered'] ?></td>
                                <td class="ctr"><?= (int)$ca['assigned'] ?></td>
                                <td class="ctr"><?= (int)$ca['returned'] ?></td>
                                <td class="ctr"><?= (int)$ca['maint'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <h3>4. Chronological Period Activity Log (<?= count($report['timelineAll']) ?> Events)</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date / Time</th>
                        <th>Activity</th>
                        <th>Asset Tag</th>
                        <th>Device</th>
                        <th>Branch</th>
                        <th>Custodian / Vendor</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['timelineAll'])): ?>
                        <tr>
                            <td colspan="7" class="ctr" style="color:#64748b; padding: 10px;">No inventory movements recorded in this period.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach (array_slice($report['timelineAll'], 0, 150) as $ev): ?>
                            <tr>
                                <td><?= htmlspecialchars(substr((string)$ev['date'], 0, 16)) ?></td>
                                <td><strong><?= htmlspecialchars($ev['event']) ?></strong></td>
                                <td class="mono"><?= htmlspecialchars($ev['asset_tag']) ?></td>
                                <td><?= htmlspecialchars($ev['asset']) ?></td>
                                <td><?= htmlspecialchars($ev['branch']) ?></td>
                                <td><?= htmlspecialchars($ev['actor']) ?></td>
                                <td><?= htmlspecialchars($ev['detail']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?= Exports::renderPdfFooterHtml() ?>
        </body>

        </html>
<?php
        $html = ob_get_clean();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $safeSlug = preg_replace('/[^A-Za-z0-9_\-]+/', '_', strtolower($win['preset'] . '_' . $win['date_from'] . '_to_' . $win['date_to']));
        $dompdf->stream('nsg_management_' . $safeSlug . '.pdf', ['Attachment' => 1]);
        exit;
    }
}
