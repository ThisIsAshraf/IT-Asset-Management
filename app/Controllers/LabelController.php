<?php

declare(strict_types=1);

namespace App\Controllers;

use App\BarcodeService;
use App\Exports;
use App\Router;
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
 * 4. Six selectable sticker templates (classic, hybrid, square_qr, industrial, minimal_logo, double_border)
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

        $mode   = $_GET['mode'] ?? 'thermal';
        $copies = max(1, min(120, (int)($_GET['copies'] ?? 1)));
        $assets = array_fill(0, $copies, $asset);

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
        require_once ROOT_PATH . '/app/Exports.php';
        $pdo = self::db();

        $allAssets = $pdo->query('
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.status, b.code AS branch_code
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
            ORDER BY a.asset_tag ASC
        ')->fetchAll(PDO::FETCH_ASSOC);

        [$sql, $params] = Exports::buildFilterQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $selectedIds = array_map(static fn(array $r): int => (int)$r['id'], $assets);

        $filterParams = $_GET;
        unset(
            $filterParams['page'],
            $filterParams['mode'],
            $filterParams['style'],
            $filterParams['cols'],
            $filterParams['w'],
            $filterParams['h'],
            $filterParams['gap'],
            $filterParams['m'],
            $filterParams['qr'],
            $filterParams['bc'],
            $filterParams['sn'],
            $filterParams['copies'],
            $filterParams['asset_ids']
        );
        $filterQs = http_build_query($filterParams);
        $mode     = $_GET['mode'] ?? 'a4';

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
        $companyName  = setting('app_name', 'Noor Staffing Group');
        $footerText   = setting('label_footer_text', 'Property of ' . $companyName);

        Router::layout('Custom Product Label Studio', function () use ($defaultStyle, $companyName, $footerText) { ?>
            <div class="row g-4">
                <div class="col-12 col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <h6 class="mb-0 fw-bold">Custom Product &amp; Item Label Generator</h6>
                                <small class="text-secondary">Create and bulk-print QR &amp; barcode labels for any non-asset items, boxes, cables, or peripherals.</small>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="addCustomLabelRow()">
                                <i class="bi bi-plus-lg me-1"></i> Add Another Item
                            </button>
                        </div>
                        <div class="card-body">
                            <form method="get" target="_blank" id="customLabelForm">
                                <input type="hidden" name="page" value="custom-label-print">

                                <div class="row g-3 mb-4 pb-3 border-bottom">
                                    <div class="col-12 col-md-5">
                                        <label class="form-label small fw-bold">Label Style Template</label>
                                        <select class="form-select form-select-sm" name="style">
                                            <?php foreach (self::STYLES as $sKey => $sLabel): ?>
                                                <option value="<?= e($sKey) ?>" <?= $defaultStyle === $sKey ? 'selected' : '' ?>><?= e($sLabel) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-4">
                                        <label class="form-label small fw-bold">Printer Output Mode</label>
                                        <select class="form-select form-select-sm" name="mode">
                                            <option value="a4" selected>A4 Sticker Sheet (Grid)</option>
                                            <option value="thermal">Thermal Roll Printer</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label small fw-bold">Footer / Notice</label>
                                        <input class="form-control form-control-sm" name="footer_text" value="<?= e($footerText) ?>">
                                    </div>
                                </div>

                                <div id="customItemsContainer" class="d-grid gap-3 mb-4">
                                    <div class="p-3 border rounded bg-light custom-item-row">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="badge text-bg-dark">Item #1</span>
                                            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 d-none remove-row-btn" onclick="removeCustomLabelRow(this)">Remove</button>
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-12 col-md-4">
                                                <label class="form-label small mb-1">Primary Code / SKU / Barcode *</label>
                                                <input class="form-control form-control-sm font-monospace" name="items[0][code]" placeholder="e.g. PRD-100265" required>
                                            </div>
                                            <div class="col-12 col-md-5">
                                                <label class="form-label small mb-1">Product / Item Title *</label>
                                                <input class="form-control form-control-sm" name="items[0][title]" placeholder="e.g. USB-C Docking Station" required>
                                            </div>
                                            <div class="col-12 col-md-3">
                                                <label class="form-label small mb-1">Print Copies *</label>
                                                <input type="number" min="1" max="100" class="form-control form-control-sm" name="items[0][qty]" value="1" required>
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <label class="form-label small mb-1">Line 1 (e.g. Branch / Dept)</label>
                                                <input class="form-control form-control-sm" name="items[0][line1]" placeholder="e.g. Dhaka IT Store">
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <label class="form-label small mb-1">Line 2 (e.g. Serial / Batch)</label>
                                                <input class="form-control form-control-sm" name="items[0][line2]" placeholder="e.g. Batch: 2026-Q4">
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <label class="form-label small mb-1">Custom QR Payload (Optional)</label>
                                                <input class="form-control form-control-sm" name="items[0][qr_data]" placeholder="Defaults to Code above">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <span class="small text-secondary">Opens in the interactive Label Print Studio where you can tweak mm dimensions and switch styles live.</span>
                                    <button type="submit" class="btn btn-primary px-4">
                                        <i class="bi bi-printer-fill me-1"></i> Generate &amp; Preview Labels
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Visual Template Reference Guide -->
                <div class="col-12 col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3">
                            <h6 class="mb-0 fw-bold">Included Sticker Styles</h6>
                        </div>
                        <div class="list-group list-group-flush small">
                            <div class="list-group-item">
                                <div class="fw-bold">1. Classic Enterprise Header</div>
                                <div class="text-secondary">Top organization bar with branch pill, asset tag, model, 1D barcode, and QR code.</div>
                            </div>
                            <div class="list-group-item">
                                <div class="fw-bold">2. Dual Hybrid Tag</div>
                                <div class="text-secondary">Bold top title, square QR on left, 3 detail lines on right, and full-width 1D barcode at bottom.</div>
                            </div>
                            <div class="list-group-item">
                                <div class="fw-bold">3. Square QR Property Tag</div>
                                <div class="text-secondary">Large centered QR code with bold <code>PROPERTY OF</code> ownership callout.</div>
                            </div>
                            <div class="list-group-item">
                                <div class="fw-bold">4. Industrial High-Contrast</div>
                                <div class="text-secondary">Solid black header bar with white company name, centered barcode, and <code>Do not remove</code> notice.</div>
                            </div>
                            <div class="list-group-item">
                                <div class="fw-bold">5. Minimal Logo + QR</div>
                                <div class="text-secondary">Clean company logo on the left paired with a scannable QR code &amp; ID on the right.</div>
                            </div>
                            <div class="list-group-item">
                                <div class="fw-bold">6. Double-Border Spec Card</div>
                                <div class="text-secondary">Classic double-lined border with logo, ownership header, and 3 key-value spec lines next to a QR code.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                let customRowIdx = 1;

                function addCustomLabelRow() {
                    const container = document.getElementById('customItemsContainer');
                    const idx = customRowIdx++;
                    const div = document.createElement('div');
                    div.className = 'p-3 border rounded bg-light custom-item-row';
                    div.innerHTML = `
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge text-bg-dark">Item #${idx + 1}</span>
                            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-row-btn" onclick="removeCustomLabelRow(this)">Remove</button>
                        </div>
                        <div class="row g-2">
                            <div class="col-12 col-md-4">
                                <label class="form-label small mb-1">Primary Code / SKU / Barcode *</label>
                                <input class="form-control form-control-sm font-monospace" name="items[${idx}][code]" placeholder="e.g. PRD-100266" required>
                            </div>
                            <div class="col-12 col-md-5">
                                <label class="form-label small mb-1">Product / Item Title *</label>
                                <input class="form-control form-control-sm" name="items[${idx}][title]" placeholder="e.g. Wireless Keyboard" required>
                            </div>
                            <div class="col-12 col-md-3">
                                <label class="form-label small mb-1">Print Copies *</label>
                                <input type="number" min="1" max="100" class="form-control form-control-sm" name="items[${idx}][qty]" value="1" required>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small mb-1">Line 1 (e.g. Branch / Dept)</label>
                                <input class="form-control form-control-sm" name="items[${idx}][line1]" placeholder="e.g. NYC Office">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small mb-1">Line 2 (e.g. Serial / Batch)</label>
                                <input class="form-control form-control-sm" name="items[${idx}][line2]" placeholder="e.g. Date: <?= date('d.m.Y') ?>">
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label small mb-1">Custom QR Payload (Optional)</label>
                                <input class="form-control form-control-sm" name="items[${idx}][qr_data]" placeholder="Defaults to Code above">
                            </div>
                        </div>
                    `;
                    container.appendChild(div);
                    syncRemoveButtons();
                }

                function removeCustomLabelRow(btn) {
                    btn.closest('.custom-item-row').remove();
                    syncRemoveButtons();
                }

                function syncRemoveButtons() {
                    const rows = document.querySelectorAll('.custom-item-row');
                    rows.forEach((row, i) => {
                        const btn = row.querySelector('.remove-row-btn');
                        if (btn) btn.classList.toggle('d-none', rows.length <= 1);
                    });
                }
            </script>
        <?php });
    }

    /**
     * Render printable sheet for Custom Product Labels (?page=custom-label-print).
     */
    public static function customPrint(): void
    {
        self::requireAuth();
        $rawItems = $_GET['items'] ?? [];
        $records  = [];

        if (is_array($rawItems)) {
            foreach ($rawItems as $item) {
                $code  = trim((string)($item['code'] ?? ''));
                $title = trim((string)($item['title'] ?? ''));
                $qty   = max(1, min(100, (int)($item['qty'] ?? 1)));
                if ($code === '' && $title === '') {
                    continue;
                }
                if ($code === '') {
                    $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $title) ?? 'ITEM', 0, 12));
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
            $filterParams['gap'],
            $filterParams['m'],
            $filterParams['qr'],
            $filterParams['bc'],
            $filterParams['sn']
        );

        self::renderStudio($records, [
            'route'        => 'custom-label-print',
            'asset_id'     => 0,
            'mode'         => $_GET['mode'] ?? 'a4',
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
    private static function generateQrPayloadUri(string $payload, int $size = 160): string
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
        } catch (Throwable $e) {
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

        // Preserve your original Classic Enterprise Header as default unless changed in Site Settings or dropdown
        $defaultStyle = setting('default_label_style', 'classic') ?: 'classic';
        $style        = trim((string)($_GET['style'] ?? $defaultStyle));
        if (!array_key_exists($style, self::STYLES)) {
            $style = 'classic';
        }

        // Restore your exact original default mm dimensions & columns
        $isSquareStyle = ($style === 'square_qr');
        $defaultW      = ($mode === 'thermal') ? ($isSquareStyle ? 45 : 50) : ($isSquareStyle ? 55 : 64);
        $defaultH      = ($mode === 'thermal') ? ($isSquareStyle ? 45 : 30) : ($isSquareStyle ? 55 : 34);
        $defaultCols   = ($mode === 'thermal') ? 1 : 3;

        $cols     = max(1, min(8, (int)($_GET['cols'] ?? $defaultCols)));
        $widthMm  = max(20, min(210, (float)($_GET['w'] ?? $defaultW)));
        $heightMm = max(12, min(297, (float)($_GET['h'] ?? $defaultH)));
        $gapMm    = max(0, min(20, (float)($_GET['gap'] ?? ($mode === 'thermal' ? 0 : 2.5))));
        $marginMm = max(0, min(30, (float)($_GET['m'] ?? ($mode === 'thermal' ? 0 : 8))));

        $showQr      = isset($_GET['qr']) ? ($_GET['qr'] === '1') : true;
        $showBarcode = isset($_GET['bc']) ? ($_GET['bc'] === '1') : true;
        $showSerial  = isset($_GET['sn']) ? ($_GET['sn'] === '1') : true;

        $companyName = strtoupper(trim((string)setting('app_name', 'NOOR STAFFING GROUP')));
        $footerText  = trim((string)($_GET['footer_text'] ?? setting('label_footer_text', 'Property of ' . $companyName)));
        $logoDataUri = self::getLogoDataUri();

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
                $qrCache[$qrPayload] = self::generateQrPayloadUri($qrPayload, 180);
            }
            if (!isset($svgCache[$tag])) {
                $svgCache[$tag] = BarcodeService::svg($tag, 1, 28);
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
        $tagFontSize   = ($widthMm <= 55 && $showQr) ? '7.2pt' : (($widthMm <= 65) ? '8.5pt' : '9.5pt');
        $qrSizeMm      = max(9, min(22, $heightMm - 11));
        ?>
        <!doctype html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Label Print Studio &middot; <?= e($companyName) ?></title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
            <style>
                @page {
                    size: <?= $pageSizeCss ?>;
                    margin: <?= $pageMarginCss ?>;
                }

                * {
                    box-sizing: border-box;
                }

                body {
                    background-color: #e2e8f0;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    margin: 0;
                    padding: 20px;
                }

                .studio-panel {
                    max-width: 1040px;
                    margin: 0 auto 24px auto;
                    background: #ffffff;
                    border-radius: 10px;
                    padding: 18px 22px;
                    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
                }

                .preview-wrapper {
                    display: flex;
                    justify-content: center;
                    overflow-x: auto;
                }

                <?php if ($mode === 'a4'): ?>.print-sheet {
                    width: 210mm;
                    min-height: 297mm;
                    background: #ffffff;
                    padding: <?= $marginMm ?>mm;
                    box-shadow: 0 10px 28px rgba(0, 0, 0, 0.14);
                    display: grid;
                    grid-template-columns: repeat(<?= $cols ?>, <?= $widthMm ?>mm);
                    gap: <?= $gapMm ?>mm;
                    justify-content: center;
                    align-content: start;
                }

                <?php else: ?>.print-sheet {
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    gap: 10px;
                }

                <?php endif; ?>.sticker-box {
                    width: <?= $widthMm ?>mm;
                    height: <?= $heightMm ?>mm;
                    background: #ffffff;
                    border: 1px dashed #94a3b8;
                    border-radius: 2px;
                    padding: 1.5mm 2.2mm;
                    display: flex;
                    flex-direction: column;
                    justify-content: space-between;
                    overflow: hidden;
                    color: #0f172a;
                    <?php if ($mode === 'thermal'): ?>box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);
                    <?php endif; ?>
                }

                /* Template 1: Your Original Classic Enterprise Header */
                .st-classic-top {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    border-bottom: 1px solid #cbd5e1;
                    padding-bottom: 1px;
                    font-size: 6pt;
                    font-weight: 800;
                    letter-spacing: 0.2px;
                    line-height: 1.1;
                }

                .st-classic-mid {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 1.5mm;
                    margin: auto 0;
                    overflow: hidden;
                }

                .st-classic-info {
                    flex: 1;
                    min-width: 0;
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                }

                .st-classic-tag {
                    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                    font-size: <?= $tagFontSize ?>;
                    font-weight: 800;
                    color: #000;
                    line-height: 1.15;
                    white-space: nowrap;
                }

                .st-classic-name {
                    font-size: 6.5pt;
                    font-weight: 600;
                    color: #1e293b;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    line-height: 1.15;
                }

                .st-classic-serial {
                    font-family: monospace;
                    font-size: 5.8pt;
                    color: #475569;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    line-height: 1.15;
                }

                .st-classic-bc {
                    margin-top: 1.5px;
                    line-height: 1;
                    overflow: hidden;
                }

                .st-classic-bc svg {
                    max-width: 100%;
                    height: <?= max(10, min(22, ($heightMm * 0.55))) ?>px;
                    width: auto;
                    display: block;
                }

                .st-classic-qr {
                    flex-shrink: 0;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                .st-classic-qr img {
                    width: <?= $qrSizeMm ?>mm;
                    height: <?= $qrSizeMm ?>mm;
                    object-fit: contain;
                    display: block;
                }

                .st-classic-bot {
                    font-size: 5.2pt;
                    color: #64748b;
                    text-align: center;
                    border-top: 1px solid #f1f5f9;
                    padding-top: 1px;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    line-height: 1.1;
                }

                /* Template 2: Dual Hybrid */
                .st-hybrid-title {
                    font-size: <?= ($widthMm <= 55) ? '8.5pt' : '10.5pt' ?>;
                    font-weight: 900;
                    letter-spacing: 0.3px;
                    line-height: 1.05;
                    font-family: "Arial Black", Helvetica, sans-serif;
                }

                .st-hybrid-mid {
                    display: flex;
                    align-items: center;
                    gap: 2mm;
                    margin: auto 0;
                }

                .st-hybrid-qr img {
                    width: <?= max(11, min(18, $heightMm * 0.42)) ?>mm;
                    height: <?= max(11, min(18, $heightMm * 0.42)) ?>mm;
                    object-fit: contain;
                    display: block;
                }

                .st-hybrid-meta {
                    flex: 1;
                    min-width: 0;
                    font-size: 6pt;
                    line-height: 1.25;
                    font-weight: 600;
                }

                .st-hybrid-meta div {
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }

                .st-hybrid-bc {
                    text-align: center;
                    line-height: 1;
                }

                .st-hybrid-bc svg {
                    width: 92%;
                    max-width: 100%;
                    height: <?= max(11, min(18, $heightMm * 0.32)) ?>px;
                    display: block;
                    margin: 0 auto;
                }

                .st-hybrid-bc-num {
                    font-family: monospace;
                    font-size: 5.5pt;
                    font-weight: 700;
                    margin-top: 1px;
                }

                /* Template 3: Square QR Property */
                .st-sq-wrap {
                    height: 100%;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    text-align: center;
                    gap: 1mm;
                }

                .st-sq-qr img {
                    width: <?= max(14, min(32, $heightMm * 0.54)) ?>mm;
                    height: <?= max(14, min(32, $heightMm * 0.54)) ?>mm;
                    object-fit: contain;
                }

                .st-sq-prop {
                    font-size: 6pt;
                    font-weight: 800;
                    letter-spacing: 0.4px;
                    text-transform: uppercase;
                    line-height: 1.1;
                }

                .st-sq-comp {
                    font-size: 8.5pt;
                    font-weight: 900;
                    letter-spacing: 0.2px;
                    text-transform: uppercase;
                    line-height: 1.1;
                    max-width: 100%;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                }

                .st-sq-foot {
                    font-size: 5.5pt;
                    color: #334155;
                    font-weight: 600;
                }

                /* Template 4: Industrial High-Contrast */
                .st-ind-wrap {
                    height: 100%;
                    display: flex;
                    flex-direction: column;
                    justify-content: space-between;
                    text-align: center;
                }

                .st-ind-top {
                    font-size: 6.5pt;
                    font-weight: 600;
                    line-height: 1.1;
                }

                .st-ind-banner {
                    background: #000000 !important;
                    color: #ffffff !important;
                    font-size: 7.5pt;
                    font-weight: 800;
                    padding: 1.5px 4px;
                    letter-spacing: 0.3px;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }

                .st-ind-bc svg {
                    width: 88%;
                    height: <?= max(12, min(24, $heightMm * 0.42)) ?>px;
                    display: block;
                    margin: 1px auto 0 auto;
                }

                .st-ind-num {
                    font-family: monospace;
                    font-size: 6.5pt;
                    font-weight: 800;
                    line-height: 1.1;
                }

                .st-ind-bot {
                    font-size: 7pt;
                    font-weight: 700;
                    line-height: 1.1;
                }

                /* Template 5: Minimal Logo + QR */
                .st-min-wrap {
                    height: 100%;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 2.5mm;
                    padding: 0 1.5mm;
                }

                .st-min-left {
                    flex: 1;
                    min-width: 0;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                .st-min-left img {
                    max-width: 100%;
                    max-height: <?= max(12, $heightMm - 8) ?>mm;
                    object-fit: contain;
                }

                .st-min-brand {
                    font-size: 9pt;
                    font-weight: 900;
                    line-height: 1.15;
                    letter-spacing: -0.2px;
                }

                .st-min-right {
                    flex-shrink: 0;
                    text-align: center;
                }

                .st-min-right img {
                    width: <?= max(13, min(25, $heightMm - 9)) ?>mm;
                    height: <?= max(13, min(25, $heightMm - 9)) ?>mm;
                    object-fit: contain;
                    display: block;
                    margin: 0 auto;
                }

                .st-min-id {
                    font-family: monospace;
                    font-size: 6.5pt;
                    font-weight: 800;
                    margin-top: 1px;
                }

                /* Template 6: Double-Border Spec Card */
                .sticker-box.is-double-border {
                    border: 2px double #0f172a;
                    padding: 1.6mm 2.2mm;
                }

                .st-db-top {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    gap: 2mm;
                    margin-bottom: 1mm;
                }

                .st-db-logo img {
                    max-height: 6.5mm;
                    max-width: 24mm;
                    object-fit: contain;
                }

                .st-db-logo-txt {
                    font-size: 8.5pt;
                    font-weight: 900;
                    letter-spacing: -0.3px;
                }

                .st-db-prop {
                    font-size: 5.2pt;
                    font-weight: 800;
                    text-align: right;
                    line-height: 1.15;
                    text-transform: uppercase;
                }

                .st-db-body {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 2mm;
                    margin: auto 0;
                }

                .st-db-lines {
                    flex: 1;
                    min-width: 0;
                    font-size: 6pt;
                    line-height: 1.35;
                }

                .st-db-lines div {
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }

                .st-db-qr img {
                    width: <?= max(11, min(20, $heightMm * 0.48)) ?>mm;
                    height: <?= max(11, min(20, $heightMm * 0.48)) ?>mm;
                    object-fit: contain;
                    display: block;
                }

                @media print {

                    html,
                    body {
                        background: none !important;
                        padding: 0 !important;
                        margin: 0 !important;
                    }

                    .studio-panel {
                        display: none !important;
                    }

                    .preview-wrapper {
                        display: block !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        overflow: visible !important;
                    }

                    <?php if ($mode === 'thermal'): ?>.print-sheet {
                        display: block !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        gap: 0 !important;
                    }

                    .sticker-box {
                        width: 100vw !important;
                        height: 100vh !important;
                        max-width: <?= $widthMm ?>mm !important;
                        max-height: <?= $heightMm ?>mm !important;
                        border: none !important;
                        box-shadow: none !important;
                        margin: 0 !important;
                        padding: 1.2mm 2mm !important;
                    }

                    .sticker-box.is-double-border {
                        border: 2px double #000 !important;
                    }

                    .sticker-box:not(:last-child) {
                        page-break-after: always;
                        break-after: page;
                    }

                    <?php else: ?>.print-sheet {
                        box-shadow: none !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        width: 100% !important;
                        min-height: auto !important;
                        gap: <?= $gapMm ?>mm !important;
                    }

                    .sticker-box {
                        box-shadow: none !important;
                        border: 1px solid #cbd5e1 !important;
                        page-break-inside: avoid;
                        break-inside: avoid;
                    }

                    .sticker-box.is-double-border {
                        border: 2px double #000 !important;
                    }

                    <?php endif; ?>
                }
            </style>
        </head>

        <body>
            <div class="studio-panel">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                    <div>
                        <h5 class="fw-bold mb-0">
                            <i class="bi bi-upc-scan me-2 text-primary"></i>Asset Label &amp; Sticker Studio
                            <span class="badge bg-secondary ms-1"><?= count($items) ?> Label<?= count($items) === 1 ? '' : 's' ?></span>
                        </h5>
                        <small class="text-secondary">
                            Configure exact millimeter dimensions for Thermal Label Printers or A4 Sticker Sheets.
                            <?php if ($mode === 'thermal'): ?>
                                <span class="text-primary fw-semibold">(Tip: In browser Print dialog, set Margins to "None" for thermal rolls.)</span>
                            <?php endif; ?>
                        </small>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if ($isBatch): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#assetSelectorPanel" aria-expanded="false">
                                <i class="bi bi-check2-square me-1"></i> Select Assets (<?= count($selectedIds) ?>/<?= count($allAssets) ?>)
                            </button>
                            <a href="<?= url('reports') ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-arrow-left me-1"></i> Back to Reports
                            </a>
                        <?php elseif ($isCustom): ?>
                            <a href="<?= url('custom-labels') ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-arrow-left me-1"></i> Edit Custom Items
                            </a>
                        <?php elseif ($assetId > 0): ?>
                            <a href="<?= url('asset', ['id' => $assetId]) ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-arrow-left me-1"></i> Back to Asset
                            </a>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-primary fw-semibold px-3" onclick="window.print()">
                            <i class="bi bi-printer-fill me-1"></i> Print Now
                        </button>
                    </div>
                </div>

                <form method="get" id="labelConfigForm">
                    <input type="hidden" name="page" value="<?= e($ctx['route']) ?>">
                    <?php if ($assetId > 0): ?>
                        <input type="hidden" name="id" value="<?= $assetId ?>">
                    <?php endif; ?>
                    <?php if ($isBatch): ?>
                        <input type="hidden" name="asset_ids" id="inpAssetIds" value="<?= e(implode(',', $selectedIds)) ?>">
                    <?php endif; ?>
                    <?php
                    if ($filterQs !== '' && empty($_GET['asset_ids'])) {
                        parse_str($filterQs, $parsedFilters);
                        foreach ($parsedFilters as $fk => $fv) {
                            if (is_array($fv)) {
                                foreach ($fv as $subIdx => $subArr) {
                                    if (is_array($subArr)) {
                                        foreach ($subArr as $leafK => $leafV) {
                                            echo '<input type="hidden" name="' . e("{$fk}[{$subIdx}][{$leafK}]") . '" value="' . e((string)$leafV) . '">';
                                        }
                                    }
                                }
                            } elseif (is_scalar($fv)) {
                                echo '<input type="hidden" name="' . e((string)$fk) . '" value="' . e((string)$fv) . '">';
                            }
                        }
                    }
                    ?>

                    <?php if ($isBatch && !empty($allAssets)): ?>
                        <div class="collapse mb-3" id="assetSelectorPanel">
                            <div class="border rounded p-3 bg-light">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div class="fw-bold small">Choose Which Assets to Print in Bulk</div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <input type="text" class="form-control form-control-sm" id="studioAssetSearch" placeholder="Filter tag or name..." style="width: 190px;" oninput="filterStudioAssets(this.value)">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllStudioAssets(true)">Select All</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllStudioAssets(false)">Clear All</button>
                                        <button type="button" class="btn btn-sm btn-primary" onclick="applySelectedAssets()">Apply Selection</button>
                                    </div>
                                </div>
                                <div class="row g-2" style="max-height: 220px; overflow-y: auto;">
                                    <?php foreach ($allAssets as $aa): ?>
                                        <?php $checked = in_array((int)$aa['id'], $selectedIds, true); ?>
                                        <div class="col-12 col-md-6 col-lg-4 studio-asset-item" data-search="<?= e(strtolower($aa['asset_tag'] . ' ' . $aa['name'] . ' ' . ($aa['serial_number'] ?? ''))) ?>">
                                            <label class="d-flex align-items-center gap-2 p-2 bg-white border rounded small mb-0" style="cursor: pointer;">
                                                <input type="checkbox" class="form-check-input mt-0 studio-asset-cb" value="<?= (int)$aa['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                                                <span class="text-truncate">
                                                    <strong class="font-monospace"><?= e($aa['asset_tag']) ?></strong> — <?= e($aa['name']) ?>
                                                </span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Row 1: Sticker Style + All Your Original Size / Grid / Copies / Gap / Margin Controls -->
                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-12 col-md-3">
                            <label class="form-label small fw-bold mb-1">Sticker Style</label>
                            <select name="style" class="form-select form-select-sm fw-semibold" onchange="this.form.submit()">
                                <?php foreach (self::STYLES as $sKey => $sLabel): ?>
                                    <option value="<?= e($sKey) ?>" <?= $style === $sKey ? 'selected' : '' ?>><?= e($sLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-3">
                            <label class="form-label small fw-bold mb-1">Printer / Paper Type</label>
                            <select name="mode" class="form-select form-select-sm" onchange="applyPreset(this.value)">
                                <option value="thermal" <?= $mode === 'thermal' ? 'selected' : '' ?>>Thermal Label Printer (Roll)</option>
                                <option value="a4" <?= $mode === 'a4' ? 'selected' : '' ?>>A4 Sticker Sheet (Grid)</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-bold mb-1">Width</label>
                            <input type="number" step="0.5" min="20" max="210" name="w" id="inpW" class="form-control form-control-sm" value="<?= $widthMm ?>" title="Label Width (mm)">
                        </div>

                        <div class="col-6 col-md-1">
                            <label class="form-label small fw-bold mb-1">Height</label>
                            <input type="number" step="0.5" min="12" max="297" name="h" id="inpH" class="form-control form-control-sm" value="<?= $heightMm ?>" title="Label Height (mm)">
                        </div>

                        <div class="col-4 col-md-1">
                            <label class="form-label small fw-bold mb-1">Cols</label>
                            <input type="number" min="1" max="8" name="cols" id="inpCols" class="form-control form-control-sm" value="<?= $cols ?>" <?= $mode === 'thermal' ? 'readonly' : '' ?> title="Columns (A4 Grid)">
                        </div>

                        <?php if (!$isBatch && !$isCustom): ?>
                            <div class="col-4 col-md-1">
                                <label class="form-label small fw-bold mb-1">Copies</label>
                                <input type="number" min="1" max="120" name="copies" class="form-control form-control-sm" value="<?= $copies ?>">
                            </div>
                        <?php endif; ?>

                        <div class="col-4 col-md-2">
                            <label class="form-label small fw-bold mb-1">Gap / Margin (mm)</label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.5" min="0" max="20" name="gap" id="inpGap" class="form-control" value="<?= $gapMm ?>" title="Gap between stickers (mm)">
                                <input type="number" step="0.5" min="0" max="30" name="m" id="inpMargin" class="form-control" value="<?= $marginMm ?>" title="Page margin (mm)">
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Your Original Visibility Switches + All 4 Dimension Presets -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-2 border-top">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="qr" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="swQr" name="qr" value="1" <?= $showQr ? 'checked' : '' ?> onchange="this.form.submit()">
                                <label class="form-check-label small fw-semibold" for="swQr">Show QR Code</label>
                            </div>

                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="bc" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="swBc" name="bc" value="1" <?= $showBarcode ? 'checked' : '' ?> onchange="this.form.submit()">
                                <label class="form-check-label small fw-semibold" for="swBc">Show 1D Barcode</label>
                            </div>

                            <div class="form-check form-switch mb-0">
                                <input type="hidden" name="sn" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="swSn" name="sn" value="1" <?= $showSerial ? 'checked' : '' ?> onchange="this.form.submit()">
                                <label class="form-check-label small fw-semibold" for="swSn">Show Serial #</label>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="small text-secondary">Presets:</span>
                            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="setSize('thermal', 50, 30, 1, 0, 0)">50×30mm Roll</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="setSize('thermal', 60, 40, 1, 0, 0)">60×40mm Roll</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="setSize('a4', 64, 34, 3, 2.5, 8)">A4 (3×8 = 24)</button>
                            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="setSize('a4', 48, 25, 4, 2, 8)">A4 (4×10 = 40)</button>
                            <button type="submit" class="btn btn-sm btn-dark ms-2">
                                <i class="bi bi-arrow-clockwise me-1"></i> Update Preview
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Live Print Preview -->
            <div class="preview-wrapper">
                <?php if (empty($items)): ?>
                    <div class="alert alert-warning">No items selected for label printing.</div>
                <?php else: ?>
                    <div class="print-sheet">
                        <?php foreach ($items as $item): ?>
                            <div class="sticker-box <?= $style === 'double_border' ? 'is-double-border' : '' ?>">

                                <?php if ($style === 'hybrid'): ?>
                                    <div class="st-hybrid-title"><?= e($item['tag']) ?></div>
                                    <div class="st-hybrid-mid">
                                        <?php if ($showQr && $item['qr'] !== ''): ?>
                                            <div class="st-hybrid-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                        <?php endif; ?>
                                        <div class="st-hybrid-meta">
                                            <div><?= e($companyName) ?></div>
                                            <div><?= e($item['line1']) ?></div>
                                            <?php if ($showSerial): ?>
                                                <div><?= e($item['line2']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ($showBarcode && $item['svg'] !== ''): ?>
                                        <div class="st-hybrid-bc">
                                            <?= $item['svg'] ?>
                                            <div class="st-hybrid-bc-num"><?= e($item['tag']) ?></div>
                                        </div>
                                    <?php endif; ?>

                                <?php elseif ($style === 'square_qr'): ?>
                                    <div class="st-sq-wrap">
                                        <?php if ($item['qr'] !== ''): ?>
                                            <div class="st-sq-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                        <?php endif; ?>
                                        <div class="st-sq-prop">PROPERTY OF:</div>
                                        <div class="st-sq-comp"><?= e($companyName) ?></div>
                                        <div class="st-sq-foot">ID: <strong class="font-monospace"><?= e($item['tag']) ?></strong></div>
                                    </div>

                                <?php elseif ($style === 'industrial'): ?>
                                    <div class="st-ind-wrap">
                                        <div class="st-ind-top">Property of</div>
                                        <div class="st-ind-banner"><?= e($companyName) ?></div>
                                        <?php if ($item['svg'] !== ''): ?>
                                            <div class="st-ind-bc"><?= $item['svg'] ?></div>
                                        <?php endif; ?>
                                        <div class="st-ind-num"><?= e($item['tag']) ?></div>
                                        <div class="st-ind-bot">Do not remove</div>
                                    </div>

                                <?php elseif ($style === 'minimal_logo'): ?>
                                    <div class="st-min-wrap">
                                        <div class="st-min-left">
                                            <?php if ($logoDataUri !== ''): ?>
                                                <img src="<?= $logoDataUri ?>" alt="Logo">
                                            <?php else: ?>
                                                <div class="st-min-brand"><?= e($companyName) ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="st-min-right">
                                            <?php if ($item['qr'] !== ''): ?>
                                                <img src="<?= e($item['qr']) ?>" alt="QR">
                                            <?php endif; ?>
                                            <div class="st-min-id"><?= e($item['tag']) ?></div>
                                        </div>
                                    </div>

                                <?php elseif ($style === 'double_border'): ?>
                                    <div class="st-db-top">
                                        <div class="st-db-logo">
                                            <?php if ($logoDataUri !== ''): ?>
                                                <img src="<?= $logoDataUri ?>" alt="Logo">
                                            <?php else: ?>
                                                <span class="st-db-logo-txt"><?= e($companyName) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="st-db-prop">PROPERTY OF<br><?= e($companyName) ?></div>
                                    </div>
                                    <div class="st-db-body">
                                        <div class="st-db-lines">
                                            <div><strong>Item:</strong> <?= e($item['name']) ?></div>
                                            <div><strong>Date:</strong> <?= e($item['date']) ?></div>
                                            <div><strong>Tag / Div:</strong> <?= e($item['tag']) ?><?= $item['branch'] !== '' ? ' (' . e($item['branch']) . ')' : '' ?></div>
                                        </div>
                                        <?php if ($showQr && $item['qr'] !== ''): ?>
                                            <div class="st-db-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                        <?php endif; ?>
                                    </div>

                                <?php else: ?>
                                    <!-- STYLE 1: Your Original Classic Enterprise Header -->
                                    <div class="st-classic-top">
                                        <span class="text-truncate" style="max-width: 75%;"><?= e($companyName) ?></span>
                                        <?php if ($item['branch'] !== ''): ?>
                                            <span class="badge bg-dark text-white" style="font-size: 5pt; padding: 1px 3px;"><?= e($item['branch']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="st-classic-mid">
                                        <div class="st-classic-info">
                                            <div class="st-classic-tag"><?= e($item['tag']) ?></div>
                                            <div class="st-classic-name"><?= e($item['name']) ?></div>
                                            <?php if ($showSerial): ?>
                                                <div class="st-classic-serial"><?= e($item['line2']) ?></div>
                                            <?php endif; ?>
                                            <?php if ($showBarcode && $item['svg'] !== ''): ?>
                                                <div class="st-classic-bc"><?= $item['svg'] ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($showQr && $item['qr'] !== ''): ?>
                                            <div class="st-classic-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="st-classic-bot"><?= e($footerText) ?></div>
                                <?php endif; ?>

                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
            <script>
                function applyPreset(mode) {
                    if (mode === 'thermal') {
                        setSize('thermal', 50, 30, 1, 0, 0);
                    } else {
                        setSize('a4', 64, 34, 3, 2.5, 8);
                    }
                }

                function setSize(mode, w, h, cols, gap, margin) {
                    const form = document.getElementById('labelConfigForm');
                    form.querySelector('select[name="mode"]').value = mode;
                    document.getElementById('inpW').value = w;
                    document.getElementById('inpH').value = h;
                    document.getElementById('inpCols').value = cols;
                    document.getElementById('inpGap').value = gap;
                    document.getElementById('inpMargin').value = margin;
                    form.submit();
                }

                function filterStudioAssets(term) {
                    const q = term.trim().toLowerCase();
                    document.querySelectorAll('.studio-asset-item').forEach(el => {
                        el.style.display = (!q || el.dataset.search.includes(q)) ? '' : 'none';
                    });
                }

                function toggleAllStudioAssets(state) {
                    document.querySelectorAll('.studio-asset-item').forEach(el => {
                        if (el.style.display !== 'none') {
                            const cb = el.querySelector('.studio-asset-cb');
                            if (cb) cb.checked = state;
                        }
                    });
                }

                function applySelectedAssets() {
                    const ids = [];
                    document.querySelectorAll('.studio-asset-cb:checked').forEach(cb => ids.push(cb.value));
                    const inp = document.getElementById('inpAssetIds');
                    if (inp) inp.value = ids.join(',');
                    document.getElementById('labelConfigForm').submit();
                }
            </script>
        </body>

        </html>
<?php
        exit;
    }
}
