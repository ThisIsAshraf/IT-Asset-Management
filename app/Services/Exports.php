<?php

namespace App\Services;

use App\Controllers\SettingsController;
use App\Database;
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

final class Exports
{
    public const REPORT_TYPES = [
        'register'     => 'Complete Asset Register',
        'custody'      => 'Assigned Hardware & Employee Custody',
        'available'    => 'Available Stock Pool (Unassigned)',
        'valuation'    => 'Financial Valuation & Depreciation Schedule',
        'maintenance'  => 'Maintenance, Repair & Missing Watchlist',
        'decommission' => 'Decommissioned & Retired Assets',
    ];

    /**
     * Master catalog of selectable report columns (key => metadata).
     */
    public const AVAILABLE_COLUMNS = [
        'asset_tag'        => ['label' => 'Asset Tag',           'default' => true,  'valuation' => true],
        'name'             => ['label' => 'Device Name',         'default' => true,  'valuation' => true],
        'category'         => ['label' => 'Category',            'default' => true,  'valuation' => true],
        'branch_code'      => ['label' => 'Branch',              'default' => true,  'valuation' => true],
        'work_mode'        => ['label' => 'Work Mode',           'default' => true,  'valuation' => false],
        'manufacturer'     => ['label' => 'Make / Model',        'default' => false, 'valuation' => false],
        'serial_number'    => ['label' => 'Serial Number',       'default' => true,  'valuation' => false],
        'condition_status' => ['label' => 'Condition',           'default' => false, 'valuation' => false],
        'assigned_to'      => ['label' => 'Assigned To',         'default' => true,  'valuation' => false],
        'employee_dept'    => ['label' => 'Department',          'default' => true,  'valuation' => false],
        'manager_name'     => ['label' => 'Reporting Manager',   'default' => true,  'valuation' => false],
        'assigned_at'      => ['label' => 'Assigned Date',       'default' => false, 'valuation' => false],
        'vendor_name'      => ['label' => 'Vendor / Supplier',   'default' => false, 'valuation' => false],
        'po_number'        => ['label' => 'PO Number',           'default' => false, 'valuation' => false],
        'warranty_expiry'  => ['label' => 'Warranty Expiry',     'default' => false, 'valuation' => false],
        'unit_cost'        => ['label' => 'Unit / Initial Cost', 'default' => true,  'valuation' => true],
        'accum_deprec'     => ['label' => 'Accum. Deprec.',      'default' => false, 'valuation' => true],
        'book_value'       => ['label' => 'Current Book Value',  'default' => false, 'valuation' => true],
        'status'           => ['label' => 'Status',              'default' => true,  'valuation' => true],
        'created_at'       => ['label' => 'Registered Date',     'default' => false, 'valuation' => false],
    ];

    /**
     * Normalize requested report_type parameter.
     */
    public static function getReportType(): string
    {
        $type = trim((string)($_GET['report_type'] ?? 'register'));
        return array_key_exists($type, self::REPORT_TYPES) ? $type : 'register';
    }

    /**
     * Resolve the ordered list of active column keys from $_GET['cols'] or report defaults.
     *
     * @return string[]
     */
    public static function getSelectedColumns(): array
    {
        $requested = $_GET['cols'] ?? null;
        if (is_string($requested) && $requested !== '') {
            $requested = explode(',', $requested);
        }

        if (is_array($requested)) {
            $valid = [];
            foreach ($requested as $colKey) {
                $k = trim((string)$colKey);
                if (isset(self::AVAILABLE_COLUMNS[$k]) && !in_array($k, $valid, true)) {
                    $valid[] = $k;
                }
            }
            if (!empty($valid)) {
                return $valid;
            }
        }

        $reportType = self::getReportType();
        $flag       = ($reportType === 'valuation') ? 'valuation' : 'default';
        $defaults   = [];

        foreach (self::AVAILABLE_COLUMNS as $key => $meta) {
            if (!empty($meta[$flag])) {
                $defaults[] = $key;
            }
        }

        return $defaults;
    }

    /**
     * Extract plain-text cell value for a row & column key (used by PDF & fallback).
     */
    public static function formatCellPlain(array $r, string $colKey, ?array $dep = null): string
    {
        $curr = $r['currency'] ?? 'USD';

        return match ($colKey) {
            'asset_tag'        => (string)($r['asset_tag'] ?? ''),
            'name'             => (string)($r['name'] ?? ''),
            'category'         => (string)($r['category'] ?? ''),
            'branch_code'      => (string)($r['branch_code'] ?? ''),
            'work_mode'        => !empty($r['assigned_to'])
                ? match (strtolower(trim((string)($r['work_mode'] ?? 'onsite')))) {
                    'wfh'    => 'Work From Home (WFH)',
                    'hybrid' => 'Hybrid',
                    default  => 'Onsite / Office',
                }
                : '—',
            'manufacturer'     => trim(($r['manufacturer'] ?? '') . ' ' . ($r['model'] ?? '')) ?: '—',
            'serial_number'    => (string)($r['serial_number'] ?? '—'),
            'condition_status' => match (strtolower(trim((string)($r['condition_status'] ?? '')))) {
                'fair'  => 'Refurbished / Fair',
                ''      => '—',
                default => ucfirst((string)$r['condition_status']),
            },
            'assigned_to'      => !empty($r['assigned_to'])
                ? $r['assigned_to'] . (!empty($r['employee_code']) ? ' (' . $r['employee_code'] . ')' : '')
                : 'In Stock',
            'employee_dept'    => (string)($r['employee_dept'] ?? '—'),
            'manager_name'     => !empty($r['manager_name'])
                ? $r['manager_name'] . (!empty($r['manager_code']) ? ' (' . $r['manager_code'] . ')' : '')
                : '—',
            'assigned_at'      => (string)($r['assigned_at'] ?? '—'),
            'vendor_name'      => (string)($r['vendor_name'] ?? '—'),
            'po_number'        => (string)($r['po_number'] ?? 'Direct'),
            'warranty_expiry'  => !empty($r['latest_warranty_expiry']) ? (string)$r['latest_warranty_expiry'] : 'Uninsured',
            'unit_cost'        => ($r['unit_cost'] !== null && (float)$r['unit_cost'] > 0)
                ? $curr . ' ' . number_format((float)$r['unit_cost'], 2)
                : '—',
            'accum_deprec'     => $dep
                ? ($curr . ' ' . number_format((float)$dep['accumulated'], 2) . ' (' . $dep['depreciated_pct'] . '%)')
                : '—',
            'book_value'       => $dep
                ? ($curr . ' ' . number_format((float)$dep['current_value'], 2))
                : '—',
            'status'           => strtoupper((string)($r['status'] ?? '')),
            'created_at'       => (string)($r['created_at'] ?? ''),
            default            => '',
        };
    }

    /**
     * Builds standard filter query and parameters from GET input (supports department_id, vendor_id,
     * manufacturer, condition_status, warranty_status, po_number, purchase date range, manager_id, employee_id, work_mode & asset_ids).
     */
    public static function buildFilterQuery(): array
    {
        $where      = ['1=1'];
        $params     = [];
        $reportType = self::getReportType();

        if ($reportType === 'custody') {
            $where[] = "a.status = 'assigned'";
        } elseif ($reportType === 'available') {
            $where[] = "a.status = 'available'";
        } elseif ($reportType === 'maintenance') {
            $where[] = "a.status IN ('maintenance', 'missing')";
        } elseif ($reportType === 'decommission') {
            $where[] = "a.status = 'retired'";
        }

        $rawIds = trim((string)($_GET['asset_ids'] ?? ''));
        if ($rawIds !== '') {
            $ids = array_values(array_unique(array_filter(
                array_map('intval', explode(',', $rawIds)),
                static fn(int $v): bool => $v > 0
            )));
            if (!empty($ids)) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $where[]      = "a.id IN ({$placeholders})";
                $params       = array_merge($params, $ids);
            }
        }

        $branchId = (int)($_GET['branch_id'] ?? 0);
        if ($branchId > 0) {
            $where[]  = 'a.branch_id = ?';
            $params[] = $branchId;
        }

        $categoryId = (int)($_GET['category_id'] ?? 0);
        if ($categoryId > 0) {
            $where[]  = 'a.category_id = ?';
            $params[] = $categoryId;
        }

        $departmentId = (int)($_GET['department_id'] ?? 0);
        if ($departmentId > 0) {
            $where[]  = 'e.department_id = ?';
            $params[] = $departmentId;
        }

        $managerId = (int)($_GET['manager_id'] ?? 0);
        if ($managerId > 0) {
            $where[]  = '(e.id = ? OR e.manager_id = ?)';
            $params[] = $managerId;
            $params[] = $managerId;
        }

        $employeeId = (int)($_GET['employee_id'] ?? 0);
        if ($employeeId > 0) {
            $where[]  = 'e.id = ?';
            $params[] = $employeeId;
        }

        $workMode = strtolower(trim((string)($_GET['work_mode'] ?? '')));
        if (in_array($workMode, ['onsite', 'wfh', 'hybrid'], true)) {
            $where[]  = 'e.work_mode = ?';
            $params[] = $workMode;
        }

        $status = trim((string)($_GET['status'] ?? ''));
        if ($status !== '' && in_array($status, ['available', 'assigned', 'maintenance', 'retired', 'missing'], true)) {
            $where[]  = 'a.status = ?';
            $params[] = $status;
        }

        // Granular filters
        $vendorId = (int)($_GET['vendor_id'] ?? 0);
        if ($vendorId > 0) {
            $where[]  = 'p.vendor_id = ?';
            $params[] = $vendorId;
        }

        $manufacturer = trim((string)($_GET['manufacturer'] ?? ''));
        if ($manufacturer !== '') {
            $where[]  = 'LOWER(TRIM(COALESCE(a.manufacturer, ""))) = LOWER(?)';
            $params[] = $manufacturer;
        }

        $condition = strtolower(trim((string)($_GET['condition_status'] ?? '')));
        if (in_array($condition, ['new', 'good', 'fair', 'damaged'], true)) {
            $where[]  = 'LOWER(COALESCE(a.condition_status, "")) = ?';
            $params[] = $condition;
        }

        $poNumber = trim((string)($_GET['po_number'] ?? ''));
        if ($poNumber !== '') {
            $where[]  = 'p.po_number LIKE ?';
            $params[] = "%{$poNumber}%";
        }

        $purchasedFrom = trim((string)($_GET['purchased_from'] ?? ''));
        if ($purchasedFrom !== '' && strtotime($purchasedFrom) !== false) {
            $where[]  = 'COALESCE(p.purchase_date, DATE(a.created_at)) >= ?';
            $params[] = date('Y-m-d', strtotime($purchasedFrom));
        }

        $purchasedTo = trim((string)($_GET['purchased_to'] ?? ''));
        if ($purchasedTo !== '' && strtotime($purchasedTo) !== false) {
            $where[]  = 'COALESCE(p.purchase_date, DATE(a.created_at)) <= ?';
            $params[] = date('Y-m-d', strtotime($purchasedTo));
        }

        $warrantyStatus = strtolower(trim((string)($_GET['warranty_status'] ?? '')));
        if ($warrantyStatus === 'active') {
            $where[] = 'EXISTS (SELECT 1 FROM warranties w WHERE w.asset_id = a.id AND w.expiry_date >= CURDATE())';
        } elseif ($warrantyStatus === 'expiring') {
            $where[] = 'EXISTS (SELECT 1 FROM warranties w WHERE w.asset_id = a.id AND DATEDIFF(w.expiry_date, CURDATE()) BETWEEN 0 AND 30)';
        } elseif ($warrantyStatus === 'expired') {
            $where[] = 'EXISTS (SELECT 1 FROM warranties w WHERE w.asset_id = a.id) AND NOT EXISTS (SELECT 1 FROM warranties w2 WHERE w2.asset_id = a.id AND w2.expiry_date >= CURDATE())';
        } elseif ($warrantyStatus === 'uninsured') {
            $where[] = 'NOT EXISTS (SELECT 1 FROM warranties w WHERE w.asset_id = a.id)';
        }

        $search = trim((string)($_GET['q'] ?? ''));
        if ($search !== '') {
            $where[] = '(a.asset_tag LIKE ? OR a.previous_asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR a.manufacturer LIKE ? OR a.model LIKE ? OR e.name LIKE ? OR mgr.name LIKE ? OR d.name LIKE ? OR p.po_number LIKE ?)';
            $term    = "%{$search}%";
            $params  = array_merge($params, [$term, $term, $term, $term, $term, $term, $term, $term, $term, $term]);
        }

        $sql = "SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, c.code AS category_code, c.name AS category,
                       b.code AS branch_code, b.name AS branch_name,
                       a.manufacturer, a.model, a.serial_number, a.unit_cost, a.currency, a.useful_life_months,
                       a.status, a.condition_status, e.name AS assigned_to, e.employee_code, e.work_mode,
                       mgr.name AS manager_name, mgr.employee_code AS manager_code,
                       d.id AS department_id, d.name AS employee_dept, aa.assigned_at,
                       p.po_number, p.purchase_date, v.name AS vendor_name,
                       (SELECT MAX(w.expiry_date) FROM warranties w WHERE w.asset_id = a.id) AS latest_warranty_expiry,
                       a.created_at
                FROM assets a
                JOIN asset_categories c ON c.id = a.category_id
                JOIN branches b ON b.id = a.branch_id
                LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
                LEFT JOIN employees e ON e.id = aa.employee_id
                LEFT JOIN employees mgr ON mgr.id = e.manager_id
                LEFT JOIN departments d ON d.id = e.department_id
                LEFT JOIN purchases p ON p.id = a.purchase_id
                LEFT JOIN vendors v ON v.id = p.vendor_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY c.code ASC, c.name ASC, a.name ASC, a.asset_tag ASC";

        return [$sql, $params];
    }

    /**
     * Resolve uploaded company logo into a Dompdf-safe Base64 Data URI.
     */
    public static function getLogoDataUri(): string
    {
        $appLogo = trim((string)setting('app_logo', ''));
        if ($appLogo === '') {
            return '';
        }

        $diskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
        if (!file_exists($diskPath) || !is_file($diskPath)) {
            return '';
        }

        $ext  = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            default       => 'image/png',
        };

        $raw = @file_get_contents($diskPath);
        return $raw !== false ? ('data:' . $mime . ';base64,' . base64_encode($raw)) : '';
    }

    /**
     * Resolve global PDF report header/title/subtitle/color settings from system_settings.
     *
     * @return array{header_title: string, subtitle_prefix: string, accent_color: string, table_header_bg: string, show_logo: bool, logo_height: int, logo_uri: string, footer_note: string}
     */
    public static function getPdfBrandingConfig(): array
    {
        $customHeader = trim((string)setting('report_header_title', ''));
        $headerTitle  = $customHeader !== ''
            ? $customHeader
            : strtoupper(trim((string)setting('app_name', 'NOOR STAFFING GROUP')));

        $accentRaw = trim((string)setting('report_accent_color', '#0d6efd'));
        $accent    = preg_match('/^#[0-9A-Fa-f]{6}$/', $accentRaw) ? $accentRaw : '#0d6efd';

        $thBgRaw = trim((string)setting('report_table_header_bg', '#f1f3f5'));
        $thBg    = preg_match('/^#[0-9A-Fa-f]{6}$/', $thBgRaw) ? $thBgRaw : '#f1f3f5';

        $showLogo   = setting('report_show_logo', '1') === '1';
        $logoHeight = max(24, min(110, (int)setting('report_logo_height', '46')));

        return [
            'header_title'    => $headerTitle,
            'subtitle_prefix' => trim((string)setting('report_subtitle_prefix', '')),
            'accent_color'    => $accent,
            'table_header_bg' => $thBg,
            'show_logo'       => $showLogo,
            'logo_height'     => $logoHeight,
            'logo_uri'        => $showLogo ? self::getLogoDataUri() : '',
            'footer_note'     => trim((string)setting('report_footer_note', '')),
        ];
    }

    /**
     * Render standardized HTML header banner shared across all PDF report exports.
     */
    public static function renderPdfHeaderHtml(string $defaultReportTitle, string $metaLine): string
    {
        $cfg = self::getPdfBrandingConfig();

        $subtitleText = $defaultReportTitle;
        if ($cfg['subtitle_prefix'] !== '') {
            $subtitleText = $cfg['subtitle_prefix'] . ' — ' . $defaultReportTitle;
        }

        ob_start();
?>
        <table class="header-table" style="width: 100%; border-collapse: collapse; border-bottom: 2px solid <?= htmlspecialchars($cfg['accent_color']) ?>; margin-bottom: 12px;">
            <tr>
                <td style="border: none; padding: 0 0 8px 0; vertical-align: middle;">
                    <div class="title" style="font-size: 15px; font-weight: bold; color: #111;"><?= htmlspecialchars($cfg['header_title']) ?></div>
                    <div class="subtitle" style="font-size: 10px; font-weight: bold; color: <?= htmlspecialchars($cfg['accent_color']) ?>; margin-top: 2px;"><?= htmlspecialchars($subtitleText) ?></div>
                    <div class="meta" style="font-size: 8px; color: #666; margin-top: 3px;"><?= htmlspecialchars($metaLine) ?></div>
                </td>
                <?php if ($cfg['show_logo'] && $cfg['logo_uri'] !== ''): ?>
                    <td style="border: none; padding: 0 0 8px 0; vertical-align: middle; text-align: right; width: 190px;">
                        <img src="<?= $cfg['logo_uri'] ?>" alt="Logo" style="max-height: <?= $cfg['logo_height'] ?>px; max-width: 180px;">
                    </td>
                <?php endif; ?>
            </tr>
        </table>
    <?php
        return (string)ob_get_clean();
    }

    /**
     * Render optional footer note at the bottom of exported PDF reports.
     */
    public static function renderPdfFooterHtml(): string
    {
        $cfg = self::getPdfBrandingConfig();
        if ($cfg['footer_note'] === '') {
            return '';
        }

        return '<div style="margin-top: 10px; padding-top: 6px; border-top: 1px solid #dee2e6; font-size: 7.5px; color: #666; text-align: center;">'
            . htmlspecialchars($cfg['footer_note'])
            . '</div>';
    }

    /**
     * Export filtered Asset Register + Executive Breakdown (Branch, Department & Category) as a 2-Sheet Excel Workbook (.xlsx).
     */
    public static function csv(): never
    {
        $reportType   = self::getReportType();
        $customSub    = trim((string)setting('report_sub_' . $reportType, ''));
        $reportTitle  = $customSub !== '' ? $customSub : strtoupper(self::REPORT_TYPES[$reportType]);
        $selectedCols = self::getSelectedColumns();
        $pdfCfg       = self::getPdfBrandingConfig();
        $baseCurrency = SettingsController::getBaseCurrency();
        $rates        = SettingsController::getCurrencyRates();

        $hexMain = ltrim($pdfCfg['accent_color'], '#');
        if (!preg_match('/^[0-9A-Fa-f]{6}$/', $hexMain)) {
            $hexMain = '0D6EFD';
        }

        [$sql, $params] = self::buildFilterQuery();
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($pdfCfg['header_title'])
            ->setTitle($reportTitle)
            ->setSubject('Asset Register & Executive Breakdown');

        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $hexMain]],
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
        // SHEET 1: ASSET REGISTER
        // =====================================================================
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('Asset Register');
        $s1->setShowGridlines(true);

        $colCount    = max(1, count($selectedCols));
        $lastColLett = Coordinate::stringFromColumnIndex($colCount);

        $s1->setCellValue('A1', $pdfCfg['header_title'] . ' — ' . $reportTitle);
        $s1->mergeCells("A1:{$lastColLett}1");
        $s1->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB($hexMain);
        $s1->getRowDimension(1)->setRowHeight(24);

        $s1->setCellValue('A2', 'Generated: ' . format_dt(gmdate('Y-m-d H:i:s')) . ' (' . tz_label() . ')  |  Total Matching Assets: ' . count($rows) . '  |  Base Reporting Currency: ' . $baseCurrency);
        $s1->mergeCells("A2:{$lastColLett}2");
        $s1->getStyle('A2')->getFont()->setBold(true)->setSize(9.5)->getColor()->setRGB('475569');
        $s1->getRowDimension(2)->setRowHeight(18);

        $headers = [];
        foreach ($selectedCols as $colKey) {
            $label     = self::AVAILABLE_COLUMNS[$colKey]['label'];
            $headers[] = in_array($colKey, ['unit_cost', 'accum_deprec', 'book_value'], true)
                ? "{$label} ({$baseCurrency})"
                : $label;
        }
        $s1->fromArray($headers, null, 'A4');
        $s1->getStyle("A4:{$lastColLett}4")->applyFromArray($headerStyle);
        $s1->getRowDimension(4)->setRowHeight(22);
        $s1->freezePane('A5');

        $statusCounts   = ['available' => 0, 'assigned' => 0, 'maintenance' => 0, 'retired' => 0, 'missing' => 0];
        $totInitialBase = 0.0;
        $totBookBase    = 0.0;
        $totAccumBase   = 0.0;
        $branchAgg      = [];
        $deptAgg        = [];
        $catAgg         = [];
        $numericCols    = ['unit_cost', 'accum_deprec', 'book_value'];

        $rIdx = 5;
        foreach ($rows as $r) {
            $st = strtolower(trim((string)($r['status'] ?? 'available')));
            if (isset($statusCounts[$st])) {
                $statusCounts[$st]++;
            }

            $rawCost    = (float)($r['unit_cost'] ?? 0);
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

            $rateDiv     = ($curr === $baseCurrency) ? 1.0 : ((isset($rates[$curr]) && $rates[$curr] > 0) ? (float)$rates[$curr] : 1.0);
            $initialBase = round($rawCost / $rateDiv, 2);
            $bookBase    = round((float)$dep['current_value'] / $rateDiv, 2);
            $accumBase   = round((float)$dep['accumulated'] / $rateDiv, 2);

            $totInitialBase += $initialBase;
            $totBookBase    += $bookBase;
            $totAccumBase   += $accumBase;

            $bKey = trim((string)($r['branch_code'] ?? 'UNASSIGNED'));
            $bNam = trim((string)($r['branch_name'] ?? $bKey));
            if (!isset($branchAgg[$bKey])) {
                $branchAgg[$bKey] = ['code' => $bKey, 'name' => $bNam, 'total' => 0, 'avail' => 0, 'assign' => 0, 'maint' => 0, 'cost' => 0.0, 'book' => 0.0];
            }
            $branchAgg[$bKey]['total']++;
            if ($st === 'available') $branchAgg[$bKey]['avail']++;
            if ($st === 'assigned') $branchAgg[$bKey]['assign']++;
            if ($st === 'maintenance' || $st === 'missing') $branchAgg[$bKey]['maint']++;
            $branchAgg[$bKey]['cost'] += $initialBase;
            $branchAgg[$bKey]['book'] += $bookBase;

            $dKey = trim((string)($r['employee_dept'] ?? ''));
            if ($dKey === '') {
                $dKey = !empty($r['assigned_to']) ? 'Unassigned Department' : 'In Stock (Unallocated)';
            }
            if (!isset($deptAgg[$dKey])) {
                $deptAgg[$dKey] = ['name' => $dKey, 'total' => 0, 'wfh' => 0, 'onsite' => 0, 'cost' => 0.0, 'book' => 0.0];
            }
            $deptAgg[$dKey]['total']++;
            if (!empty($r['assigned_to'])) {
                if (strtolower(trim((string)($r['work_mode'] ?? 'onsite'))) === 'wfh') {
                    $deptAgg[$dKey]['wfh']++;
                } else {
                    $deptAgg[$dKey]['onsite']++;
                }
            }
            $deptAgg[$dKey]['cost'] += $initialBase;
            $deptAgg[$dKey]['book'] += $bookBase;

            $cKey = trim((string)($r['category'] ?? 'Uncategorized'));
            if (!isset($catAgg[$cKey])) {
                $catAgg[$cKey] = ['name' => $cKey, 'total' => 0, 'avail' => 0, 'assign' => 0, 'maint' => 0, 'cost' => 0.0, 'book' => 0.0];
            }
            $catAgg[$cKey]['total']++;
            if ($st === 'available') $catAgg[$cKey]['avail']++;
            if ($st === 'assigned') $catAgg[$cKey]['assign']++;
            if ($st === 'maintenance' || $st === 'missing') $catAgg[$cKey]['maint']++;
            $catAgg[$cKey]['cost'] += $initialBase;
            $catAgg[$cKey]['book'] += $bookBase;

            foreach ($selectedCols as $cIdx => $colKey) {
                $cLett = Coordinate::stringFromColumnIndex($cIdx + 1);
                $coord = "{$cLett}{$rIdx}";

                if ($colKey === 'unit_cost') {
                    $s1->setCellValue($coord, $initialBase);
                } elseif ($colKey === 'accum_deprec') {
                    $s1->setCellValue($coord, $accumBase);
                } elseif ($colKey === 'book_value') {
                    $s1->setCellValue($coord, $bookBase);
                } else {
                    // Explicit string storage prevents Excel scientific notation on 15-digit IMEIs / numeric serials
                    $textVal = self::formatCellPlain($r, $colKey, $dep);
                    $s1->setCellValueExplicit($coord, $textVal, DataType::TYPE_STRING);
                    $s1->getStyle($coord)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                    $s1->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                }
            }

            $s1->getStyle("A{$rIdx}:{$lastColLett}{$rIdx}")->applyFromArray($cellBorder);
            if ($rIdx % 2 === 0) {
                $s1->getStyle("A{$rIdx}:{$lastColLett}{$rIdx}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            }

            foreach ($selectedCols as $cIdx => $colKey) {
                $cLett = Coordinate::stringFromColumnIndex($cIdx + 1);
                if ($colKey === 'asset_tag') {
                    $s1->getStyle("{$cLett}{$rIdx}")->getFont()->setBold(true);
                } elseif (in_array($colKey, $numericCols, true)) {
                    $s1->getStyle("{$cLett}{$rIdx}")->getNumberFormat()->setFormatCode('#,##0.00');
                    $s1->getStyle("{$cLett}{$rIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } elseif ($colKey === 'status') {
                    $statusFill = match ($st) {
                        'available'   => 'DCFCE7',
                        'assigned'    => 'DBEAFE',
                        'maintenance' => 'FEF3C7',
                        default       => 'F1F5F9',
                    };
                    $s1->getStyle("{$cLett}{$rIdx}")->getFont()->setBold(true);
                    $s1->getStyle("{$cLett}{$rIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $s1->getStyle("{$cLett}{$rIdx}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($statusFill);
                }
            }

            $s1->getRowDimension($rIdx)->setRowHeight(19);
            $rIdx++;
        }

        if ($rIdx > 5) {
            $endDataRow = $rIdx - 1;
            $s1->setAutoFilter("A4:{$lastColLett}{$endDataRow}");

            $s1->setCellValue("A{$rIdx}", 'TOTAL (' . count($rows) . ' Assets)');
            foreach ($selectedCols as $cIdx => $colKey) {
                if (in_array($colKey, $numericCols, true)) {
                    $cLett = Coordinate::stringFromColumnIndex($cIdx + 1);
                    $s1->setCellValue("{$cLett}{$rIdx}", "=SUM({$cLett}5:{$cLett}{$endDataRow})");
                    $s1->getStyle("{$cLett}{$rIdx}")->getNumberFormat()->setFormatCode('#,##0.00');
                    $s1->getStyle("{$cLett}{$rIdx}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }
            $s1->getStyle("A{$rIdx}:{$lastColLett}{$rIdx}")->applyFromArray($totalRowStyle);
            $s1->getRowDimension($rIdx)->setRowHeight(21);
        }

        for ($i = 1; $i <= $colCount; $i++) {
            $s1->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        // =====================================================================
        // SHEET 2: EXECUTIVE BREAKDOWN
        // =====================================================================
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('Executive Breakdown');
        $s2->setShowGridlines(true);

        $s2->setCellValue('A1', $pdfCfg['header_title'] . ' — EXECUTIVE SUMMARY');
        $s2->mergeCells('A1:G1');
        $s2->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB($hexMain);
        $s2->getRowDimension(1)->setRowHeight(24);

        $s2->setCellValue('A2', $reportTitle . '  |  Reporting Currency: ' . $baseCurrency);
        $s2->mergeCells('A2:G2');
        $s2->getStyle('A2')->getFont()->setBold(true)->setSize(10)->getColor()->setRGB('475569');

        $s2->setCellValue('A4', '1. FLEET STATUS & VALUATION SCORECARD');
        $s2->getStyle('A4')->getFont()->setBold(true)->setSize(11);

        $s2->fromArray(['Metric', 'Value', 'Share / Financial Notes'], null, 'A5');
        $s2->getStyle('A5:C5')->applyFromArray($headerStyle);
        $s2->getRowDimension(5)->setRowHeight(21);

        $totCount  = max(1, count($rows));
        $scoreRows = [
            ['Total Matching Fleet', count($rows), '100% of filtered report scope'],
            ['Available in Stock', $statusCounts['available'], round(($statusCounts['available'] / $totCount) * 100, 1) . '% ready for deployment'],
            ['Assigned to Staff', $statusCounts['assigned'], round(($statusCounts['assigned'] / $totCount) * 100, 1) . '% active utilization'],
            ['In Maintenance / Repair', $statusCounts['maintenance'], round(($statusCounts['maintenance'] / $totCount) * 100, 1) . '% under service'],
            ['Retired / Missing', $statusCounts['retired'] + $statusCounts['missing'], 'Inactive / written-off units'],
            ['Total Initial Acquisition Cost (' . $baseCurrency . ')', round($totInitialBase, 2), 'Converted to base reporting currency'],
            ['Total Accumulated Depreciation (' . $baseCurrency . ')', round($totAccumBase, 2), 'Straight-line lifecycle depreciation'],
            ['Total Current Net Book Value (' . $baseCurrency . ')', round($totBookBase, 2), 'Current carrying asset value'],
        ];

        $sr = 6;
        foreach ($scoreRows as $idx => $sc) {
            $s2->fromArray($sc, null, "A{$sr}");
            $s2->getStyle("A{$sr}:C{$sr}")->applyFromArray($cellBorder);
            $s2->getStyle("A{$sr}")->getFont()->setBold(true);
            $s2->getStyle("B{$sr}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            if ($idx >= 5) {
                $s2->getStyle("B{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
                $s2->getStyle("B{$sr}")->getFont()->setBold(true);
            } else {
                $s2->getStyle("B{$sr}")->getNumberFormat()->setFormatCode('#,##0');
            }
            $s2->getRowDimension($sr)->setRowHeight(19);
            $sr++;
        }

        // Branch Breakdown Table
        $sr += 1;
        $s2->setCellValue("A{$sr}", '2. BREAKDOWN BY BRANCH / LOCATION');
        $s2->getStyle("A{$sr}")->getFont()->setBold(true)->setSize(11);
        $sr++;

        $s2->fromArray(['Branch Code', 'Branch Name', 'Total Assets', 'Available', 'Assigned', 'Initial Cost (' . $baseCurrency . ')', 'Net Book Value (' . $baseCurrency . ')'], null, "A{$sr}");
        $s2->getStyle("A{$sr}:G{$sr}")->applyFromArray($headerStyle);
        $s2->getRowDimension($sr)->setRowHeight(21);
        $bStart = $sr + 1;
        $sr++;

        foreach ($branchAgg as $ba) {
            $s2->fromArray([$ba['code'], $ba['name'], $ba['total'], $ba['avail'], $ba['assign'], round($ba['cost'], 2), round($ba['book'], 2)], null, "A{$sr}");
            $s2->getStyle("A{$sr}:G{$sr}")->applyFromArray($cellBorder);
            $s2->getStyle("A{$sr}")->getFont()->setBold(true);
            $s2->getStyle("C{$sr}:E{$sr}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s2->getStyle("C{$sr}:E{$sr}")->getNumberFormat()->setFormatCode('#,##0');
            $s2->getStyle("F{$sr}:G{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
            $s2->getRowDimension($sr)->setRowHeight(19);
            $sr++;
        }
        $bEnd = max($bStart, $sr - 1);
        $s2->setCellValue("A{$sr}", 'TOTAL');
        $s2->setCellValue("B{$sr}", 'All Branches');
        foreach (['C', 'D', 'E'] as $cl) {
            $s2->setCellValue("{$cl}{$sr}", "=SUM({$cl}{$bStart}:{$cl}{$bEnd})");
            $s2->getStyle("{$cl}{$sr}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s2->getStyle("{$cl}{$sr}")->getNumberFormat()->setFormatCode('#,##0');
        }
        foreach (['F', 'G'] as $cl) {
            $s2->setCellValue("{$cl}{$sr}", "=SUM({$cl}{$bStart}:{$cl}{$bEnd})");
            $s2->getStyle("{$cl}{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $s2->getStyle("A{$sr}:G{$sr}")->applyFromArray($totalRowStyle);
        $s2->getRowDimension($sr)->setRowHeight(20);

        // Department Breakdown Table
        $sr += 2;
        $s2->setCellValue("A{$sr}", '3. BREAKDOWN BY DEPARTMENT');
        $s2->getStyle("A{$sr}")->getFont()->setBold(true)->setSize(11);
        $sr++;

        $s2->fromArray(['Department', 'Total Assets', 'Onsite / Hybrid', 'WFH', 'Initial Cost (' . $baseCurrency . ')', 'Net Book Value (' . $baseCurrency . ')'], null, "A{$sr}");
        $s2->getStyle("A{$sr}:F{$sr}")->applyFromArray($headerStyle);
        $s2->getRowDimension($sr)->setRowHeight(21);
        $dStart = $sr + 1;
        $sr++;

        foreach ($deptAgg as $da) {
            $s2->fromArray([$da['name'], $da['total'], $da['onsite'], $da['wfh'], round($da['cost'], 2), round($da['book'], 2)], null, "A{$sr}");
            $s2->getStyle("A{$sr}:F{$sr}")->applyFromArray($cellBorder);
            $s2->getStyle("A{$sr}")->getFont()->setBold(true);
            $s2->getStyle("B{$sr}:D{$sr}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s2->getStyle("B{$sr}:D{$sr}")->getNumberFormat()->setFormatCode('#,##0');
            $s2->getStyle("E{$sr}:F{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
            $s2->getRowDimension($sr)->setRowHeight(19);
            $sr++;
        }
        $dEnd = max($dStart, $sr - 1);
        $s2->setCellValue("A{$sr}", 'TOTAL');
        foreach (['B', 'C', 'D'] as $cl) {
            $s2->setCellValue("{$cl}{$sr}", "=SUM({$cl}{$dStart}:{$cl}{$dEnd})");
            $s2->getStyle("{$cl}{$sr}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s2->getStyle("{$cl}{$sr}")->getNumberFormat()->setFormatCode('#,##0');
        }
        foreach (['E', 'F'] as $cl) {
            $s2->setCellValue("{$cl}{$sr}", "=SUM({$cl}{$dStart}:{$cl}{$dEnd})");
            $s2->getStyle("{$cl}{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $s2->getStyle("A{$sr}:F{$sr}")->applyFromArray($totalRowStyle);
        $s2->getRowDimension($sr)->setRowHeight(20);

        // Category Breakdown Table
        $sr += 2;
        $s2->setCellValue("A{$sr}", '4. BREAKDOWN BY HARDWARE CATEGORY');
        $s2->getStyle("A{$sr}")->getFont()->setBold(true)->setSize(11);
        $sr++;

        $s2->fromArray(['Category', 'Total Assets', 'Available', 'Assigned', 'Maintenance', 'Initial Cost (' . $baseCurrency . ')', 'Net Book Value (' . $baseCurrency . ')'], null, "A{$sr}");
        $s2->getStyle("A{$sr}:G{$sr}")->applyFromArray($headerStyle);
        $s2->getRowDimension($sr)->setRowHeight(21);
        $cStart = $sr + 1;
        $sr++;

        foreach ($catAgg as $ca) {
            $s2->fromArray([$ca['name'], $ca['total'], $ca['avail'], $ca['assign'], $ca['maint'], round($ca['cost'], 2), round($ca['book'], 2)], null, "A{$sr}");
            $s2->getStyle("A{$sr}:G{$sr}")->applyFromArray($cellBorder);
            $s2->getStyle("A{$sr}")->getFont()->setBold(true);
            $s2->getStyle("B{$sr}:E{$sr}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s2->getStyle("B{$sr}:E{$sr}")->getNumberFormat()->setFormatCode('#,##0');
            $s2->getStyle("F{$sr}:G{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
            $s2->getRowDimension($sr)->setRowHeight(19);
            $sr++;
        }
        $cEnd = max($cStart, $sr - 1);
        $s2->setCellValue("A{$sr}", 'TOTAL');
        foreach (['B', 'C', 'D', 'E'] as $cl) {
            $s2->setCellValue("{$cl}{$sr}", "=SUM({$cl}{$cStart}:{$cl}{$cEnd})");
            $s2->getStyle("{$cl}{$sr}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $s2->getStyle("{$cl}{$sr}")->getNumberFormat()->setFormatCode('#,##0');
        }
        foreach (['F', 'G'] as $cl) {
            $s2->setCellValue("{$cl}{$sr}", "=SUM({$cl}{$cStart}:{$cl}{$cEnd})");
            $s2->getStyle("{$cl}{$sr}")->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $s2->getStyle("A{$sr}:G{$sr}")->applyFromArray($totalRowStyle);
        $s2->getRowDimension($sr)->setRowHeight(20);

        for ($i = 1; $i <= 7; $i++) {
            $s2->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="nsg_' . $reportType . '_report_' . date('Ymd_His') . '.xlsx"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    public static function pdf(): never
    {
        $reportType   = self::getReportType();
        $customSub    = trim((string)setting('report_sub_' . $reportType, ''));
        $reportTitle  = $customSub !== '' ? $customSub : strtoupper(self::REPORT_TYPES[$reportType]);
        $selectedCols = self::getSelectedColumns();
        $pdfCfg       = self::getPdfBrandingConfig();
        $needsDep     = in_array('accum_deprec', $selectedCols, true) || in_array('book_value', $selectedCols, true);

        [$sql, $params] = self::buildFilterQuery();
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $opt = new Options();
        $opt->set('isRemoteEnabled', true);
        $opt->set('defaultFont', 'Helvetica');
        $dompdf = new Dompdf($opt);

        $fontSize = count($selectedCols) > 10 ? '7.5px' : '8.5px';
        $metaLine = 'Exported on ' . format_dt(gmdate('Y-m-d H:i:s')) . ' (' . tz_label() . ') | Total Records: ' . count($rows) . ' | Columns: ' . count($selectedCols);

        ob_start();
    ?>
        <!doctype html>
        <html>

        <head>
            <meta charset="utf-8">
            <style>
                body {
                    font-family: Helvetica, Arial, sans-serif;
                    font-size: <?= $fontSize ?>;
                    color: #222;
                    margin: 14px;
                }

                table.data-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 5px;
                }

                table.data-table th {
                    background-color: <?= htmlspecialchars($pdfCfg['table_header_bg']) ?>;
                    color: #333;
                    text-align: left;
                    padding: 5px 4px;
                    border: 1px solid #dee2e6;
                }

                table.data-table td {
                    padding: 4.5px 4px;
                    border: 1px solid #dee2e6;
                    vertical-align: middle;
                }

                table.data-table tr:nth-child(even) {
                    background-color: #fafbfc;
                }

                .tag {
                    font-family: "Courier New", Courier, monospace;
                    font-weight: bold;
                    white-space: nowrap;
                }

                .badge {
                    padding: 2px 4px;
                    font-size: 7px;
                    border-radius: 3px;
                    font-weight: bold;
                }

                .badge-avail {
                    background-color: #d1e7dd;
                    color: #0f5132;
                }

                .badge-assign {
                    background-color: #cfe2ff;
                    color: #084298;
                }

                .badge-maint {
                    background-color: #fff3cd;
                    color: #664d03;
                }

                .badge-other {
                    background-color: #e2e3e5;
                    color: #41464b;
                }
            </style>
        </head>

        <body>
            <?= self::renderPdfHeaderHtml($reportTitle, $metaLine) ?>

            <table class="data-table">
                <thead>
                    <tr>
                        <?php foreach ($selectedCols as $colKey): ?>
                            <th><?= htmlspecialchars(self::AVAILABLE_COLUMNS[$colKey]['label']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="<?= count($selectedCols) ?>" style="text-align: center; padding: 15px; color: #777;">
                                No records match the requested filter criteria.
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $dep = null;
                        if ($needsDep) {
                            $cost       = (float)($r['unit_cost'] ?? 0);
                            $startDate  = $r['purchase_date'] ?: $r['created_at'];
                            $customLife = !empty($r['useful_life_months']) ? (int)$r['useful_life_months'] : null;
                            $dep        = DepreciationService::calculate(
                                $cost,
                                $startDate,
                                (int)$r['category_code'],
                                (string)($r['condition_status'] ?? 'good'),
                                $customLife
                            );
                        }
                        ?>
                        <tr>
                            <?php foreach ($selectedCols as $colKey): ?>
                                <?php if ($colKey === 'asset_tag'): ?>
                                    <td class="tag"><?= htmlspecialchars($r['asset_tag']) ?></td>
                                <?php elseif ($colKey === 'status'): ?>
                                    <td>
                                        <?php
                                        $stClass = match ($r['status']) {
                                            'available'   => 'badge-avail',
                                            'assigned'    => 'badge-assign',
                                            'maintenance' => 'badge-maint',
                                            default       => 'badge-other',
                                        };
                                        ?>
                                        <span class="badge <?= $stClass ?>"><?= strtoupper(htmlspecialchars($r['status'])) ?></span>
                                    </td>
                                <?php elseif ($colKey === 'book_value'): ?>
                                    <td style="font-weight: bold; color: #0f5132;"><?= htmlspecialchars(self::formatCellPlain($r, $colKey, $dep)) ?></td>
                                <?php elseif ($colKey === 'accum_deprec'): ?>
                                    <td style="color: #b02a37;"><?= htmlspecialchars(self::formatCellPlain($r, $colKey, $dep)) ?></td>
                                <?php else: ?>
                                    <td><?= htmlspecialchars(self::formatCellPlain($r, $colKey, $dep)) ?></td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?= self::renderPdfFooterHtml() ?>
        </body>

        </html>
<?php
        $html = ob_get_clean();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->stream('nsg_' . $reportType . '_report_' . date('Ymd_His') . '.pdf', ['Attachment' => 1]);
        exit;
    }
}
