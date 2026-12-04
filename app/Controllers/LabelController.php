<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\BarcodeService;
use App\Services\Exports;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use PDO;
use Throwable;

/**
 * LabelController
 *
 * Unified Label & Sticker Studio supporting:
 * 1. Single Device Label Mode (?page=label&id=X)
 * 2. Filtered & Selective Batch Sheet Mode (?page=label-sheet)
 * 3. Custom Product / General Label Studio (?page=custom-labels & ?page=custom-label-print)
 * 4. Eight selectable sticker templates (classic, hybrid, square_qr, industrial, minimal_logo, double_border, micro_qr_id, micro_qr_only)
 */
final class LabelController extends BaseController
{
    public const STYLES = [
        'classic'       => '1. Classic Enterprise Header',
        'hybrid'        => '2. Dual Hybrid (Top Title + QR + Bottom Barcode)',
        'square_qr'     => '3. Square QR Property Tag',
        'industrial'    => '4. Industrial High-Contrast Banner',
        'minimal_logo'  => '5. Minimal Logo + QR',
        'double_border' => '6. Double-Border Spec Card',
        'micro_qr_id'   => '7. Micro Accessory (QR + Asset ID)',
        'micro_qr_only' => '8. Micro QR Only (Ultra-Compact)',
    ];

    /**
     * Entry point for ?page=label&id=X (Single asset label studio).
     */
    public static function single(): void
    {
        self::requireAuth();
        $id = (int)($_GET['id'] ?? 0);

        $stmt = self::db()->prepare('
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.created_at,
                   b.code AS branch_code, b.name AS branch_name, c.name AS category_name
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
            LEFT JOIN asset_categories c ON c.id = a.category_id
            WHERE a.id = ?
            LIMIT 1
        ');
        $stmt->execute([$id]);
        $asset = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$asset) {
            http_response_code(404);
            exit('Asset not found');
        }

        $defaultMode = setting('default_label_mode', 'thermal') === 'a4' ? 'a4' : 'thermal';
        $mode        = $_GET['mode'] ?? $defaultMode;
        $copies      = max(1, min(120, (int)($_GET['copies'] ?? 1)));
        $assets      = array_fill(0, $copies, $asset);

        self::renderStudio($assets, [
            'route'        => 'label',
            'asset_id'     => $id,
            'mode'         => $mode,
            'copies'       => $copies,
            'is_batch'     => false,
            'is_custom'    => false,
            'filter_qs'    => '',
            'all_assets'   => [],
            'selected_ids' => [$id],
        ]);
    }

    /**
     * Entry point for ?page=label-sheet (Filtered or selected multi-asset A4 / roll sticker sheet).
     */
    public static function sheet(): void
    {
        self::requireAuth();
        $pdo = self::db();

        $allAssets = $pdo->query('
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.status, b.code AS branch_code
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
            ORDER BY a.asset_tag ASC
        ')->fetchAll(PDO::FETCH_ASSOC);

        // Normalize explicit IDs from either ?ids=1,2,3 (Reports modal) or ?asset_ids=1,2,3 (Studio selector)
        $rawIds = $_GET['asset_ids'] ?? ($_GET['ids'] ?? '');
        if (is_array($rawIds)) {
            $explicitIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn(int $v): bool => $v > 0)));
        } else {
            $explicitIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)$rawIds)), static fn(int $v): bool => $v > 0)));
        }

        if (!empty($explicitIds)) {
            $placeholders = implode(',', array_fill(0, count($explicitIds), '?'));
            $stmt = $pdo->prepare("
                SELECT a.id, a.asset_tag, a.name, a.serial_number, a.created_at,
                       b.code AS branch_code, b.name AS branch_name, c.name AS category_name
                FROM assets a
                LEFT JOIN branches b ON b.id = a.branch_id
                LEFT JOIN asset_categories c ON c.id = a.category_id
                WHERE a.id IN ({$placeholders})
                ORDER BY FIELD(a.id, {$placeholders})
            ");
            $stmt->execute(array_merge($explicitIds, $explicitIds));
            $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            [$sql, $params] = Exports::buildFilterQuery();
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $selectedIds = array_map(static fn(array $r): int => (int)$r['id'], $assets);

        $filterParams = $_GET;
        unset(
            $filterParams['page'],
            $filterParams['mode'],
            $filterParams['style'],
            $filterParams['cols'],
            $filterParams['w'],
            $filterParams['h'],
            $filterParams['pl'],
            $filterParams['pt'],
            $filterParams['gap'],
            $filterParams['m'],
            $filterParams['qr'],
            $filterParams['bc'],
            $filterParams['sn'],
            $filterParams['tid'],
            $filterParams['inf'],
            $filterParams['copies'],
            $filterParams['asset_ids'],
            $filterParams['ids']
        );
        $filterQs    = http_build_query($filterParams);
        $defaultMode = setting('default_label_mode', 'thermal') === 'a4' ? 'a4' : 'thermal';
        $mode        = $_GET['mode'] ?? $defaultMode;

        self::renderStudio($assets, [
            'route'        => 'label-sheet',
            'asset_id'     => 0,
            'mode'         => $mode,
            'copies'       => 1,
            'is_batch'     => true,
            'is_custom'    => false,
            'filter_qs'    => $filterQs,
            'all_assets'   => $allAssets,
            'selected_ids' => $selectedIds,
        ]);
    }

    /**
     * Dedicated Custom Product & General Label Builder page (?page=custom-labels).
     */
    public static function customBuilder(): void
    {
        self::requireAuth();
        $defaultStyle = setting('default_label_style', 'hybrid') ?: 'hybrid';
        $defaultMode  = setting('default_label_mode', 'thermal') === 'a4' ? 'a4' : 'thermal';
        $companyName  = setting('app_name', 'Noor Staffing Group');
        $footerText   = setting('label_footer_text', 'Property of ' . $companyName);

        self::view('labels/custom_builder', [
            'defaultStyle' => $defaultStyle,
            'defaultMode'  => $defaultMode,
            'companyName'  => $companyName,
            'footerText'   => $footerText,
            'styles'       => self::STYLES,
        ], 'Custom Product Label Studio');
    }

    /**
     * Render printable sheet for Custom Product Labels (?page=custom-label-print).
     */
    public static function customPrint(): void
    {
        self::requireAuth();
        $rawItems  = $_GET['items'] ?? [];
        $records   = [];
        $orgPrefix = SettingsController::getIdPrefix();

        if (is_array($rawItems)) {
            foreach ($rawItems as $item) {
                $code  = trim((string)($item['code'] ?? ''));
                $title = trim((string)($item['title'] ?? ''));
                $qty   = max(1, min(100, (int)($item['qty'] ?? 1)));
                if ($code === '' && $title === '') {
                    continue;
                }
                if ($code === '') {
                    $cleaned = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $title) ?? 'ITEM', 0, 10));
                    $code    = $orgPrefix . '-' . ($cleaned !== '' ? $cleaned : 'ITEM');
                }

                $row = [
                    'id'            => 0,
                    'asset_tag'     => $code,
                    'name'          => $title !== '' ? $title : $code,
                    'serial_number' => trim((string)($item['line2'] ?? '')),
                    'branch_code'   => trim((string)($item['line1'] ?? '')),
                    'category_name' => trim((string)($item['line1'] ?? 'Product')),
                    'created_at'    => date('Y-m-d'),
                    'custom_qr'     => trim((string)($item['qr_data'] ?? '')) ?: $code,
                    'custom_line1'  => trim((string)($item['line1'] ?? '')),
                    'custom_line2'  => trim((string)($item['line2'] ?? '')),
                ];

                for ($c = 0; $c < $qty; $c++) {
                    $records[] = $row;
                }
            }
        }

        $filterParams = $_GET;
        unset(
            $filterParams['page'],
            $filterParams['mode'],
            $filterParams['style'],
            $filterParams['cols'],
            $filterParams['w'],
            $filterParams['h'],
            $filterParams['pl'],
            $filterParams['pt'],
            $filterParams['gap'],
            $filterParams['m'],
            $filterParams['qr'],
            $filterParams['bc'],
            $filterParams['sn'],
            $filterParams['tid'],
            $filterParams['inf']
        );
        $defaultMode = setting('default_label_mode', 'thermal') === 'a4' ? 'a4' : 'thermal';

        self::renderStudio($records, [
            'route'        => 'custom-label-print',
            'asset_id'     => 0,
            'mode'         => $_GET['mode'] ?? $defaultMode,
            'copies'       => 1,
            'is_batch'     => false,
            'is_custom'    => true,
            'filter_qs'    => http_build_query($filterParams),
            'all_assets'   => [],
            'selected_ids' => [],
        ]);
    }

    /**
     * Generate a Base64 PNG QR code for any string payload.
     */
    private static function generateQrPayloadUri(string $payload, int $size = 240): string
    {
        if (trim($payload) === '') {
            return '';
        }

        try {
            $result = Builder::create()
                ->writer(new PngWriter())
                ->data($payload)
                ->size($size)
                ->margin(1)
                ->build();

            return 'data:image/png;base64,' . base64_encode($result->getString());
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Resolve uploaded company logo into a Data URI for crisp sticker printing.
     */
    private static function getLogoDataUri(): string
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
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            default       => 'image/png',
        };
        $raw = @file_get_contents($diskPath);
        return $raw !== false ? ('data:' . $mime . ';base64,' . base64_encode($raw)) : '';
    }

    /**
     * Render the interactive Label Configuration Toolbar + Live Print Preview Canvas.
     */
    private static function renderStudio(array $assets, array $ctx): void
    {
        $mode        = ($ctx['mode'] === 'thermal') ? 'thermal' : 'a4';
        $isBatch     = (bool)$ctx['is_batch'];
        $isCustom    = (bool)($ctx['is_custom'] ?? false);
        $assetId     = (int)$ctx['asset_id'];
        $copies      = (int)$ctx['copies'];
        $filterQs    = (string)$ctx['filter_qs'];
        $allAssets   = $ctx['all_assets'] ?? [];
        $selectedIds = $ctx['selected_ids'] ?? [];

        $defaultStyle = setting('default_label_style', 'hybrid') ?: 'hybrid';
        $style        = trim((string)($_GET['style'] ?? $defaultStyle));
        if (!array_key_exists($style, self::STYLES)) {
            $style = 'hybrid';
        }

        $adminThermW   = max(15, min(210, (float)setting('default_thermal_width_mm', '60')));
        $adminThermH   = max(10, min(297, (float)setting('default_thermal_height_mm', '40')));
        $isSquareStyle = ($style === 'square_qr');
        $isMicroStyle  = in_array($style, ['micro_qr_id', 'micro_qr_only'], true);

        if ($mode === 'thermal') {
            if ($style === 'micro_qr_only') {
                $defaultW = 25;
                $defaultH = 25;
            } elseif ($style === 'micro_qr_id') {
                $defaultW = 30;
                $defaultH = 20;
            } elseif ($isSquareStyle) {
                $defaultW = 45;
                $defaultH = 45;
            } else {
                $defaultW = $adminThermW;
                $defaultH = $adminThermH;
            }
            $defaultCols = 1;
        } else {
            if ($isMicroStyle) {
                $defaultW    = 38;
                $defaultH    = 21;
                $defaultCols = 5;
            } elseif ($isSquareStyle) {
                $defaultW    = 55;
                $defaultH    = 55;
                $defaultCols = 3;
            } else {
                $defaultW    = 64;
                $defaultH    = 34;
                $defaultCols = 3;
            }
        }

        $cols     = ($mode === 'thermal') ? 1 : max(1, min(10, (int)($_GET['cols'] ?? $defaultCols)));
        $widthMm  = max(15, min(210, (float)($_GET['w'] ?? $defaultW)));
        $heightMm = max(10, min(297, (float)($_GET['h'] ?? $defaultH)));
        $gapMm    = max(0, min(20, (float)($_GET['gap'] ?? ($mode === 'thermal' ? 0 : ($isMicroStyle ? 1.5 : 2.5)))));
        $marginMm = max(0, min(30, (float)($_GET['m'] ?? ($mode === 'thermal' ? 0 : 6))));

        $isMicroDimensions = ($heightMm <= 26 || $widthMm <= 42);
        $showTagId   = isset($_GET['tid']) ? ($_GET['tid'] === '1') : ($style !== 'micro_qr_only');
        $showQr      = isset($_GET['qr']) ? ($_GET['qr'] === '1') : true;
        $showBarcode = isset($_GET['bc']) ? ($_GET['bc'] === '1') : (!$isMicroStyle && !$isMicroDimensions);
        $showSerial  = isset($_GET['sn']) ? ($_GET['sn'] === '1') : (!$isMicroStyle && !$isMicroDimensions);
        $showInfo    = isset($_GET['inf']) ? ($_GET['inf'] === '1') : (!$isMicroStyle && !$isMicroDimensions);

        $companyName = strtoupper(trim((string)setting('app_name', 'NOOR STAFFING GROUP')));
        $footerText  = trim((string)($_GET['footer_text'] ?? setting('label_footer_text', 'Property of ' . $companyName)));
        $logoDataUri = self::getLogoDataUri();

        // Proportional scaling factor for large thermal labels (e.g. 75x100mm) vs compact 50x30mm / micro stickers
        $scaleFactor = max(0.75, min(2.4, min($widthMm / 55.0, $heightMm / 35.0)));
        $qrPxSize    = ($scaleFactor >= 1.4) ? 280 : 200;
        $bcBarHeight = (int)round(max(24, min(58, 28 * $scaleFactor)));
        $bcBarWidth  = ($widthMm >= 70) ? 2 : 1;

        $qrCache  = [];
        $svgCache = [];
        $items    = [];

        foreach ($assets as $a) {
            $aid       = (int)($a['id'] ?? 0);
            $tag       = (string)($a['asset_tag'] ?? '');
            $qrPayload = !empty($a['custom_qr'])
                ? (string)$a['custom_qr']
                : ($aid > 0 ? (APP_URL . '/?page=asset&id=' . $aid) : $tag);

            if (!isset($qrCache[$qrPayload])) {
                $qrCache[$qrPayload] = self::generateQrPayloadUri($qrPayload, $qrPxSize);
            }
            if (!isset($svgCache[$tag])) {
                $svgCache[$tag] = BarcodeService::svg($tag, $bcBarWidth, $bcBarHeight);
            }

            $items[] = [
                'id'       => $aid,
                'tag'      => $tag,
                'name'     => (string)($a['name'] ?? ''),
                'serial'   => (string)($a['serial_number'] ?? 'N/A'),
                'branch'   => (string)($a['branch_code'] ?? ''),
                'category' => (string)($a['category_name'] ?? 'IT Asset'),
                'date'     => !empty($a['created_at']) ? date('d.m.Y', strtotime((string)$a['created_at'])) : date('d.m.Y'),
                'line1'    => (string)($a['custom_line1'] ?? ($a['name'] ?? '')),
                'line2'    => (string)($a['custom_line2'] ?? ('S/N: ' . ($a['serial_number'] ?? 'N/A'))),
                'qr'       => $qrCache[$qrPayload] ?? '',
                'svg'      => $svgCache[$tag] ?? '',
            ];
        }

        $pageSizeCss   = ($mode === 'thermal') ? "{$widthMm}mm {$heightMm}mm" : "A4 portrait";
        $pageMarginCss = ($mode === 'thermal') ? "0mm" : "{$marginMm}mm";
        $tagFontSize   = ($widthMm <= 55 && $showQr)
            ? '7.2pt'
            : (($widthMm <= 68) ? '8.5pt' : round(9.5 * min(1.65, $scaleFactor), 1) . 'pt');
        $qrSizeMm      = round(max(8, min(40, min($widthMm * 0.42, $heightMm * 0.38))), 1);
        $styles        = self::STYLES;

        require ROOT_PATH . '/app/Views/labels/studio.php';
        exit;
    }
}
