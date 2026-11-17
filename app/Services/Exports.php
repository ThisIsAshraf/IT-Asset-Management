<?php

namespace App\Services;

use App\Database;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;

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
        'manager_name'     => ['label' => 'Reporting Manager',   'default' => true,  'valuation' => false],
        'employee_dept'    => ['label' => 'Department',          'default' => false, 'valuation' => false],
        'assigned_at'      => ['label' => 'Assigned Date',       'default' => false, 'valuation' => false],
        'po_number'        => ['label' => 'PO Number',           'default' => false, 'valuation' => false],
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
     * Extract plain-text cell value for a row & column key (used by CSV & PDF).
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
            'manager_name'     => !empty($r['manager_name'])
                ? $r['manager_name'] . (!empty($r['manager_code']) ? ' (' . $r['manager_code'] . ')' : '')
                : '—',
            'employee_dept'    => (string)($r['employee_dept'] ?? '—'),
            'assigned_at'      => (string)($r['assigned_at'] ?? '—'),
            'po_number'        => (string)($r['po_number'] ?? 'Direct'),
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
     * Builds standard filter query and parameters from GET input (supports report_type, manager_id, employee_id, work_mode & asset_ids).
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

        $search = trim((string)($_GET['q'] ?? ''));
        if ($search !== '') {
            $where[] = '(a.asset_tag LIKE ? OR a.previous_asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR a.manufacturer LIKE ? OR a.model LIKE ? OR e.name LIKE ? OR mgr.name LIKE ?)';
            $term    = "%{$search}%";
            $params  = array_merge($params, [$term, $term, $term, $term, $term, $term, $term, $term]);
        }

        $sql = "SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, c.code AS category_code, c.name AS category,
                       b.code AS branch_code, b.name AS branch_name,
                       a.manufacturer, a.model, a.serial_number, a.unit_cost, a.currency, a.useful_life_months,
                       a.status, a.condition_status, e.name AS assigned_to, e.employee_code, e.work_mode,
                       mgr.name AS manager_name, mgr.employee_code AS manager_code,
                       d.name AS employee_dept, aa.assigned_at, p.po_number, p.purchase_date, a.created_at
                FROM assets a
                JOIN asset_categories c ON c.id = a.category_id
                JOIN branches b ON b.id = a.branch_id
                LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
                LEFT JOIN employees e ON e.id = aa.employee_id
                LEFT JOIN employees mgr ON mgr.id = e.manager_id
                LEFT JOIN departments d ON d.id = e.department_id
                LEFT JOIN purchases p ON p.id = a.purchase_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY a.id DESC";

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

    public static function csv(): never
    {
        $reportType   = self::getReportType();
        $selectedCols = self::getSelectedColumns();
        [$sql, $params] = self::buildFilterQuery();
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nsg_' . $reportType . '_report_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        $headers = [];
        foreach ($selectedCols as $colKey) {
            $headers[] = self::AVAILABLE_COLUMNS[$colKey]['label'];
        }
        fputcsv($out, $headers);

        $needsDep = in_array('accum_deprec', $selectedCols, true) || in_array('book_value', $selectedCols, true);

        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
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

            $line = [];
            foreach ($selectedCols as $colKey) {
                $line[] = self::formatCellPlain($r, $colKey, $dep);
            }
            fputcsv($out, $line);
        }

        fclose($out);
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