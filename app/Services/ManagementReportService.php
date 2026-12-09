<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use DateTimeImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * ManagementReportService
 *
 * Computes Weekly, Bi-Monthly (15-Day), Monthly, Quarterly, and Custom Date Range
 * executive summaries, movement KPIs, branch/category breakdowns, paginated activity logs,
 * and branded multi-sheet Excel (.xlsx) / PDF exports for leadership review.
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
            $start  = $anchor->modify('monday this week');
            $end    = $start->modify('+6 days');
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
            $anchor = $rawTo !== '' ? self::parseDateSafe($rawTo, $today) : $today;
            $start  = $anchor->modify('first day of this month');
            $end    = $anchor->modify('last day of this month');
        }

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
            'weekly'    => 'Weekly Summary (' . $start->format('M d') . ' - ' . $end->format('M d, Y') . ')',
            'bimonthly' => 'Bi-Monthly Summary (' . $start->format('M d') . ' - ' . $end->format('M d, Y') . ')',
            'quarterly' => 'Q' . (int)ceil((int)$start->format('n') / 3) . ' ' . $start->format('Y') . ' Quarterly Summary (' . $start->format('M d') . ' - ' . $end->format('M d, Y') . ')',
            'monthly'   => $start->format('F Y') . ' Monthly Summary',
            default     => 'Management Report (' . $start->format('M d, Y') . ' - ' . $end->format('M d, Y') . ')',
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

        $startDt  = $window['start_dt'];
        $endDt    = $window['end_dt'];
        $dateFrom = $window['date_from'];
        $dateTo   = $window['date_to'];
        $bFilterA = $branchId > 0 ? ' AND a.branch_id = ?' : '';
        $bParam   = $branchId > 0 ? [$branchId] : [];

        // 1. Current Fleet Snapshot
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
        foreach ($newAssets as &$na) {
            $cost    = (float)($na['unit_cost'] ?? 0);
            $baseVal = $cost > 0
                ? self::toBaseCurrency($cost, (string)($na['currency'] ?? $baseCurrency), $baseCurrency, $rates)
                : 0.0;
            $na['base_cost'] = round($baseVal, 2);
            $newSpendBase   += $baseVal;

            $cat = (string)$na['category_name'];
            $catActivity[$cat]['registered'] = ($catActivity[$cat]['registered'] ?? 0) + 1;
            $catActivity[$cat]['assigned']   = $catActivity[$cat]['assigned'] ?? 0;
            $catActivity[$cat]['returned']   = $catActivity[$cat]['returned'] ?? 0;
            $catActivity[$cat]['maint']      = $catActivity[$cat]['maint'] ?? 0;
        }
        unset($na);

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
            $reqSpendHq = (float)$rRow['sum_usd'] ?? 0.0;
        } catch (Throwable) {
        }

        // 9. Branch-by-Branch Executive Summary
        $branchSummary = [];
        $brQuery       = $branchId > 0
            ? 'SELECT id, code, name FROM branches WHERE id = ?'
            : 'SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY name ASC';
        $brStmt = $pdo->prepare($brQuery);
        $brStmt->execute($bParam);
        foreach ($brStmt->fetchAll(PDO::FETCH_ASSOC) as $br) {
            $bid   = (int)$br['id'];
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
            'newAssets'       => $newAssets,
            'assignments'     => $assignments,
            'returns'         => $returns,
            'transfers'       => $transfers,
            'maintRecords'    => $maintRecords,
            'disposals'       => $disposals,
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
     * Backwards-compatible alias — exports a formatted multi-sheet Executive Excel Workbook (.xlsx).
     */
    public static function exportCsv(PDO $pdo, array $query): never
    {
        self::exportExcel($pdo, $query);
    }

    /**
     * Download Periodic Management Report as a formatted 4-Sheet Excel Workbook (.xlsx).
     */
    public static function exportExcel(PDO $pdo, array $query): never
    {
        $report  = self::buildReport($pdo, $query);
        $win     = $report['window'];
        $kpis    = $report['kpis'];
        $snap    = $report['snapshot'];
        $curr    = $report['baseCurrency'];
        $pdfCfg  = Exports::getPdfBrandingConfig();
        $hexMain = ltrim($pdfCfg['accent_color'], '#');
        if (!preg_match('/^[0-9A-Fa-f]{6}$/', $hexMain)) {
            $hexMain = '0D6EFD';
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($pdfCfg['header_title'])
            ->setTitle($win['label'])
            ->setSubject('Executive IT Asset Management Report');

        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $hexMain]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ];
        $subHeaderStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => '0F172A'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ];
        $cellBorder = [
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ];
        $totalRowStyle = [
            'font'    => ['bold' => true, 'color' => ['rgb' => '0F172A']],
            'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ];

        // =====================================================================
        // SHEET 1: EXECUTIVE SUMMARY
        // =====================================================================
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('Executive Summary');
        $s1->setShowGridlines(true);

        $s1->setCellValue('A1', $pdfCfg['header_title']);
        $s1->mergeCells('A1:I1');
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(15)->getColor()->setRGB($hexMain);
        $s1->getRowDimension(1)->setRowHeight(24);

        $s1->setCellValue('A2', $win['label'] . '  |  Period: ' . $win['date_from'] . ' to ' . $win['date_to'] . ' (' . $win['days'] . ' days)  |  Currency: ' . $curr);
        $s1->mergeCells('A2:I2');
        $s1->getStyle('A2')->getFont()->setBold(true)->setSize(10)->getColor()->setRGB('475569');
        $s1->getRowDimension(2)->setRowHeight(18);

        // Section 1: Executive KPI Scorecard
        $s1->setCellValue('A4', '1. EXECUTIVE KPI SCORECARD');
        $s1->getStyle('A4')->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('0F172A');

        $kpiHeaders = ['Key Performance Metric', 'Period Count', 'Financial Value (' . $curr . ')', 'Executive Context / Notes'];
        $s1->fromArray($kpiHeaders, null, 'A5');
        $s1->getStyle('A5:D5')->applyFromArray($headerStyle);
        $s1->getRowDimension(5)->setRowHeight(22);

        $totalFleet  = (int)($snap['total_fleet'] ?? 0);
        $assignedCnt = (int)($snap['assigned_cnt'] ?? 0);
        $availCnt    = (int)($snap['available_cnt'] ?? 0);
        $utilPct     = $totalFleet > 0 ? round(($assignedCnt / $totalFleet) * 100, 1) : 0;

        $kpiRows = [
            ['New Assets Registered', (int)$kpis['new_assets'], (float)$kpis['new_spend_base'], 'Newly onboarded hardware added to inventory'],
            ['Assigned to Staff (Handovers)', (int)$kpis['assignments'], 0.0, 'Devices issued to employees or room locations'],
            ['Returned to Stock (Clearances)', (int)$kpis['returns'], 0.0, 'Devices surrendered and checked back into IT stock'],
            ['Inter-Branch Transfers', (int)$kpis['transfers'], 0.0, 'Physical hardware movements between branches'],
            ['Maintenance & Repair Tickets', (int)$kpis['maint_opened'], (float)$kpis['maint_cost_base'], $kpis['maint_closed'] . ' resolved/closed during period'],
            ['Vendor Work Orders Issued', (int)$kpis['wo_count'], (float)$kpis['wo_spend_base'], $kpis['req_count'] . ' requisitions submitted'],
            ['Decommissioned / Disposed', (int)$kpis['disposals'], 0.0, 'Retired or end-of-life devices removed from active fleet'],
            ['Current Active Fleet Snapshot', $totalFleet, 0.0, "{$assignedCnt} Assigned ({$utilPct}% utilization) | {$availCnt} Available in Stock"],
        ];

        $r = 6;
        foreach ($kpiRows as $kr) {
            $s1->fromArray($kr, null, "A{$r}");
            $s1->getStyle("A{$r}:D{$r}")->applyFromArray($cellBorder);
            $s1->getStyle("A{$r}")->getFont()->setBold(true);
            $s1->getStyle("B{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $s1->getStyle("B{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s1->getStyle("C{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
            $s1->getStyle("C{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            if ($r % 2 === 1) {
                $s1->getStyle("A{$r}:D{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            }
            $s1->getRowDimension($r)->setRowHeight(20);
            $r++;
        }

        // Section 2: Branch-by-Branch Executive Summary
        $r += 1;
        $s1->setCellValue("A{$r}", '2. BRANCH-BY-BRANCH FLEET & PERIOD MOVEMENT');
        $s1->getStyle("A{$r}")->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('0F172A');
        $r++;

        $brHeaders = ['Branch Code', 'Branch Name', 'Total Fleet', 'Available', 'Assigned', 'Maintenance', 'New (Period)', 'Assigned (Period)', 'Returned (Period)'];
        $s1->fromArray($brHeaders, null, "A{$r}");
        $s1->getStyle("A{$r}:I{$r}")->applyFromArray($headerStyle);
        $s1->getRowDimension($r)->setRowHeight(22);
        $brStartRow = $r + 1;
        $r++;

        foreach ($report['branchSummary'] as $bs) {
            $s1->fromArray([
                $bs['code'],
                $bs['name'],
                (int)$bs['total'],
                (int)$bs['available'],
                (int)$bs['assigned'],
                (int)$bs['maint'],
                (int)$bs['period_new'],
                (int)$bs['period_asg'],
                (int)$bs['period_ret'],
            ], null, "A{$r}");
            $s1->getStyle("A{$r}:I{$r}")->applyFromArray($cellBorder);
            $s1->getStyle("A{$r}")->getFont()->setBold(true);
            $s1->getStyle("C{$r}:I{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s1->getStyle("C{$r}:I{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $s1->getRowDimension($r)->setRowHeight(19);
            $r++;
        }
        $brEndRow = max($brStartRow, $r - 1);
        $s1->setCellValue("A{$r}", 'TOTAL');
        $s1->setCellValue("B{$r}", 'All Branches');
        foreach (['C', 'D', 'E', 'F', 'G', 'H', 'I'] as $colL) {
            $s1->setCellValue("{$colL}{$r}", "=SUM({$colL}{$brStartRow}:{$colL}{$brEndRow})");
            $s1->getStyle("{$colL}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s1->getStyle("{$colL}{$r}")->getNumberFormat()->setFormatCode('#,##0');
        }
        $s1->getStyle("A{$r}:I{$r}")->applyFromArray($totalRowStyle);
        $s1->getRowDimension($r)->setRowHeight(20);

        // Section 3: Category Period Activity Breakdown
        $r += 2;
        $s1->setCellValue("A{$r}", '3. CATEGORY PERIOD MOVEMENT BREAKDOWN');
        $s1->getStyle("A{$r}")->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('0F172A');
        $r++;

        $catHeaders = ['Asset Category', 'Newly Registered', 'Assigned to Staff', 'Returned to Stock', 'Maintenance Opened'];
        $s1->fromArray($catHeaders, null, "A{$r}");
        $s1->getStyle("A{$r}:E{$r}")->applyFromArray($subHeaderStyle);
        $s1->getRowDimension($r)->setRowHeight(21);
        $r++;

        if (empty($report['catActivity'])) {
            $s1->setCellValue("A{$r}", 'No category activity recorded during this period.');
            $s1->mergeCells("A{$r}:E{$r}");
            $s1->getStyle("A{$r}:E{$r}")->applyFromArray($cellBorder);
        } else {
            foreach ($report['catActivity'] as $catName => $ca) {
                $s1->fromArray([
                    $catName,
                    (int)$ca['registered'],
                    (int)$ca['assigned'],
                    (int)$ca['returned'],
                    (int)$ca['maint'],
                ], null, "A{$r}");
                $s1->getStyle("A{$r}:E{$r}")->applyFromArray($cellBorder);
                $s1->getStyle("A{$r}")->getFont()->setBold(true);
                $s1->getStyle("B{$r}:E{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $s1->getStyle("B{$r}:E{$r}")->getNumberFormat()->setFormatCode('#,##0');
                $s1->getRowDimension($r)->setRowHeight(19);
                $r++;
            }
        }
        self::autoFitSheetColumns($s1, 9);

        // =====================================================================
        // SHEET 2: NEW ACQUISITIONS
        // =====================================================================
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('New Acquisitions');
        $s2->setShowGridlines(true);

        $s2->setCellValue('A1', 'NEW ASSETS REGISTERED — ' . strtoupper($win['label']));
        $s2->mergeCells('A1:I1');
        $s2->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB($hexMain);
        $s2->getRowDimension(1)->setRowHeight(22);

        $acqHeaders = ['Asset Tag', 'Device Name', 'Category', 'Branch', 'Serial Number', 'Original Cost', 'Currency', 'Base Cost (' . $curr . ')', 'Registered Date'];
        $s2->fromArray($acqHeaders, null, 'A3');
        $s2->getStyle('A3:I3')->applyFromArray($headerStyle);
        $s2->getRowDimension(3)->setRowHeight(22);
        $s2->freezePane('A4');

        $r2 = 4;
        foreach ($report['newAssets'] as $na) {
            $s2->setCellValueExplicit("A{$r2}", (string)$na['asset_tag'], DataType::TYPE_STRING);
            $s2->setCellValueExplicit("B{$r2}", (string)$na['name'], DataType::TYPE_STRING);
            $s2->setCellValueExplicit("C{$r2}", (string)$na['category_name'], DataType::TYPE_STRING);
            $s2->setCellValueExplicit("D{$r2}", (string)$na['branch_code'], DataType::TYPE_STRING);
            $s2->setCellValueExplicit("E{$r2}", (string)($na['serial_number'] ?: '—'), DataType::TYPE_STRING);
            $s2->setCellValue("F{$r2}", (float)($na['unit_cost'] ?? 0));
            $s2->setCellValueExplicit("G{$r2}", (string)($na['currency'] ?: $curr), DataType::TYPE_STRING);
            $s2->setCellValue("H{$r2}", (float)($na['base_cost'] ?? 0));
            $s2->setCellValueExplicit("I{$r2}", substr((string)$na['created_at'], 0, 16), DataType::TYPE_STRING);

            $s2->getStyle("A{$r2}:I{$r2}")->applyFromArray($cellBorder);
            $s2->getStyle("A{$r2}")->getFont()->setBold(true);
            $s2->getStyle("E{$r2}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $s2->getStyle("E{$r2}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $s2->getStyle("F{$r2}")->getNumberFormat()->setFormatCode('#,##0.00');
            $s2->getStyle("H{$r2}")->getNumberFormat()->setFormatCode('#,##0.00');
            $s2->getRowDimension($r2)->setRowHeight(19);
            $r2++;
        }
        if ($r2 > 4) {
            $endAcq = $r2 - 1;
            $s2->setCellValue("A{$r2}", 'TOTAL ACQUISITIONS (' . count($report['newAssets']) . ' items)');
            $s2->mergeCells("A{$r2}:G{$r2}");
            $s2->setCellValue("H{$r2}", "=SUM(H4:H{$endAcq})");
            $s2->getStyle("H{$r2}")->getNumberFormat()->setFormatCode('#,##0.00');
            $s2->getStyle("A{$r2}:I{$r2}")->applyFromArray($totalRowStyle);
            $s2->getRowDimension($r2)->setRowHeight(20);
            $s2->setAutoFilter("A3:I{$endAcq}");
        }
        self::autoFitSheetColumns($s2, 9);

        // =====================================================================
        // SHEET 3: ASSIGNMENTS & RETURNS
        // =====================================================================
        $s3 = $spreadsheet->createSheet();
        $s3->setTitle('Assignments & Returns');
        $s3->setShowGridlines(true);

        $s3->setCellValue('A1', 'STAFF ASSIGNMENTS, RETURNS & TRANSFERS — ' . strtoupper($win['label']));
        $s3->mergeCells('A1:G1');
        $s3->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB($hexMain);
        $s3->getRowDimension(1)->setRowHeight(22);

        $moveHeaders = ['Date & Time', 'Movement Type', 'Asset Tag', 'Device Name', 'Branch / Route', 'Employee / Custodian', 'Condition / Notes'];
        $s3->fromArray($moveHeaders, null, 'A3');
        $s3->getStyle('A3:G3')->applyFromArray($headerStyle);
        $s3->getRowDimension(3)->setRowHeight(22);
        $s3->freezePane('A4');

        $r3 = 4;
        foreach ($report['timelineAll'] as $ev) {
            if (!in_array($ev['event'], ['Assigned to Staff', 'Returned to Stock', 'Branch Transfer'], true)) {
                continue;
            }
            $s3->setCellValueExplicit("A{$r3}", substr((string)$ev['date'], 0, 16), DataType::TYPE_STRING);
            $s3->setCellValueExplicit("B{$r3}", (string)$ev['event'], DataType::TYPE_STRING);
            $s3->setCellValueExplicit("C{$r3}", (string)$ev['asset_tag'], DataType::TYPE_STRING);
            $s3->setCellValueExplicit("D{$r3}", (string)$ev['asset'], DataType::TYPE_STRING);
            $s3->setCellValueExplicit("E{$r3}", (string)$ev['branch'], DataType::TYPE_STRING);
            $s3->setCellValueExplicit("F{$r3}", (string)$ev['actor'], DataType::TYPE_STRING);
            $s3->setCellValueExplicit("G{$r3}", (string)$ev['detail'], DataType::TYPE_STRING);

            $s3->getStyle("A{$r3}:G{$r3}")->applyFromArray($cellBorder);
            $s3->getStyle("C{$r3}")->getFont()->setBold(true);
            $s3->getRowDimension($r3)->setRowHeight(19);
            $r3++;
        }
        if ($r3 > 4) {
            $s3->setAutoFilter('A3:G' . ($r3 - 1));
        }
        self::autoFitSheetColumns($s3, 7);

        // =====================================================================
        // SHEET 4: FULL ACTIVITY LOG
        // =====================================================================
        $s4 = $spreadsheet->createSheet();
        $s4->setTitle('Full Activity Log');
        $s4->setShowGridlines(true);

        $s4->setCellValue('A1', 'COMPLETE CHRONOLOGICAL PERIOD ACTIVITY LOG — ' . strtoupper($win['label']));
        $s4->mergeCells('A1:G1');
        $s4->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB($hexMain);
        $s4->getRowDimension(1)->setRowHeight(22);

        $logHeaders = ['Date & Time', 'Activity Type', 'Asset Tag', 'Device Name', 'Branch / Route', 'Custodian / Category / Vendor', 'Financial / Notes'];
        $s4->fromArray($logHeaders, null, 'A3');
        $s4->getStyle('A3:G3')->applyFromArray($headerStyle);
        $s4->getRowDimension(3)->setRowHeight(22);
        $s4->freezePane('A4');

        $r4 = 4;
        foreach ($report['timelineAll'] as $row) {
            $s4->setCellValueExplicit("A{$r4}", substr((string)$row['date'], 0, 16), DataType::TYPE_STRING);
            $s4->setCellValueExplicit("B{$r4}", (string)$row['event'], DataType::TYPE_STRING);
            $s4->setCellValueExplicit("C{$r4}", (string)$row['asset_tag'], DataType::TYPE_STRING);
            $s4->setCellValueExplicit("D{$r4}", (string)$row['asset'], DataType::TYPE_STRING);
            $s4->setCellValueExplicit("E{$r4}", (string)$row['branch'], DataType::TYPE_STRING);
            $s4->setCellValueExplicit("F{$r4}", (string)$row['actor'], DataType::TYPE_STRING);
            $s4->setCellValueExplicit("G{$r4}", (string)$row['detail'], DataType::TYPE_STRING);

            $s4->getStyle("A{$r4}:G{$r4}")->applyFromArray($cellBorder);
            $s4->getStyle("C{$r4}")->getFont()->setBold(true);
            if ($r4 % 2 === 1) {
                $s4->getStyle("A{$r4}:G{$r4}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            }
            $s4->getRowDimension($r4)->setRowHeight(19);
            $r4++;
        }
        if ($r4 > 4) {
            $s4->setAutoFilter('A3:G' . ($r4 - 1));
        }
        self::autoFitSheetColumns($s4, 7);

        $spreadsheet->setActiveSheetIndex(0);

        $safeSlug = preg_replace('/[^A-Za-z0-9_\-]+/', '_', strtolower($win['preset'] . '_' . $win['date_from'] . '_to_' . $win['date_to']));
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="nsg_management_' . $safeSlug . '.xlsx"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    private static function autoFitSheetColumns(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, int $colCount): void
    {
        for ($i = 1; $i <= $colCount; $i++) {
            $colLetter = Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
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
