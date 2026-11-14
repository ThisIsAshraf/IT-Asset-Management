<?php

declare(strict_types=1);

namespace App\Controllers;

use App\BarcodeService;
use App\Exports;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use PDO;
use Throwable;

/**
 * LabelController
 * 
 * Unified Label & Sticker Studio supporting:
 * 1. Single Device Label Mode (?page=label&id=X) — print 1 or N copies of a specific asset.
 * 2. Filtered & Selective Batch Sheet Mode (?page=label-sheet) — print selected assets or filtered results.
 * 3. Dual Output Modes (Thermal Label Roll & A4 Sticker Sheet) + QR / 1D Barcode / Serial toggles.
 */
final class LabelController extends BaseController
{
    /**
     * Entry point for ?page=label&id=X (Single asset label studio).
     */
    public static function single(): void
    {
        self::requireAuth();
        $id = (int)($_GET['id'] ?? 0);

        $stmt = self::db()->prepare('
            SELECT a.id, a.asset_tag, a.name, a.serial_number, b.code AS branch_code
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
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

        // Fetch full asset catalog for the interactive bulk-selection checklist
        $allAssets = $pdo->query('
            SELECT a.id, a.asset_tag, a.name, a.serial_number, a.status, b.code AS branch_code
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
            ORDER BY a.asset_tag ASC
        ')->fetchAll(PDO::FETCH_ASSOC);

        // Fetch active matching assets (respects asset_ids, report_type, branch_id, category_id, status, q)
        [$sql, $params] = Exports::buildFilterQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $selectedIds = array_map(static fn(array $r): int => (int)$r['id'], $assets);

        // Preserve any active filter query parameters when reloading preview settings
        $filterParams = $_GET;
        unset(
            $filterParams['page'],
            $filterParams['mode'],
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

        $mode = $_GET['mode'] ?? 'a4';

        self::renderStudio($assets, [
            'route'        => 'label-sheet',
            'asset_id'     => 0,
            'mode'         => $mode,
            'copies'       => 1,
            'is_batch'     => true,
            'filter_qs'    => $filterQs,
            'all_assets'   => $allAssets,
            'selected_ids' => $selectedIds,
        ]);
    }

    /**
     * Generate a Base64 PNG QR code using local Endroid\QrCode library.
     */
    private static function generateQrDataUri(int $assetId, int $size = 150): string
    {
        if ($assetId <= 0) {
            return '';
        }

        try {
            $payload = APP_URL . '/?page=asset&id=' . $assetId;
            $result  = Builder::create()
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
     * Render the interactive Label Configuration Toolbar + Live Print Preview Canvas.
     */
    private static function renderStudio(array $assets, array $ctx): void
    {
        $mode        = ($ctx['mode'] === 'thermal') ? 'thermal' : 'a4';
        $isBatch     = (bool)$ctx['is_batch'];
        $assetId     = (int)$ctx['asset_id'];
        $copies      = (int)$ctx['copies'];
        $filterQs    = (string)$ctx['filter_qs'];
        $allAssets   = $ctx['all_assets'] ?? [];
        $selectedIds = $ctx['selected_ids'] ?? [];

        // Configurable dimensions & toggles
        $defaultW    = ($mode === 'thermal') ? 50 : 64;
        $defaultH    = ($mode === 'thermal') ? 30 : 34;
        $defaultCols = ($mode === 'thermal') ? 1 : 3;

        $cols     = max(1, min(8, (int)($_GET['cols'] ?? $defaultCols)));
        $widthMm  = max(20, min(210, (float)($_GET['w'] ?? $defaultW)));
        $heightMm = max(12, min(297, (float)($_GET['h'] ?? $defaultH)));
        $gapMm    = max(0, min(20, (float)($_GET['gap'] ?? ($mode === 'thermal' ? 0 : 2.5))));
        $marginMm = max(0, min(30, (float)($_GET['m'] ?? ($mode === 'thermal' ? 0 : 8))));

        // Visibility toggles
        $showQr      = isset($_GET['qr']) ? ($_GET['qr'] === '1') : true;
        $showBarcode = isset($_GET['bc']) ? ($_GET['bc'] === '1') : true;
        $showSerial  = isset($_GET['sn']) ? ($_GET['sn'] === '1') : true;

        $companyName = strtoupper(setting('app_name', 'NOOR STAFFING GROUP'));

        // Pre-build unique QR codes and SVGs once per unique asset
        $qrCache  = [];
        $svgCache = [];
        $items    = [];

        foreach ($assets as $a) {
            $aid = (int)($a['id'] ?? 0);
            $tag = (string)($a['asset_tag'] ?? '');

            if ($showQr && !isset($qrCache[$aid])) {
                $qrCache[$aid] = self::generateQrDataUri($aid, 150);
            }
            if ($showBarcode && !isset($svgCache[$tag])) {
                $svgCache[$tag] = BarcodeService::svg($tag, 1, 28);
            }

            $items[] = [
                'id'     => $aid,
                'tag'    => $tag,
                'name'   => (string)($a['name'] ?? ''),
                'serial' => (string)($a['serial_number'] ?? 'N/A'),
                'branch' => (string)($a['branch_code'] ?? ''),
                'qr'     => $qrCache[$aid] ?? '',
                'svg'    => $svgCache[$tag] ?? '',
            ];
        }

        $pageSizeCss   = ($mode === 'thermal') ? "{$widthMm}mm {$heightMm}mm" : "A4 portrait";
        $pageMarginCss = ($mode === 'thermal') ? "0mm" : "{$marginMm}mm";

        $tagFontSize = ($widthMm <= 55 && $showQr) ? '7.2pt' : (($widthMm <= 65) ? '8.5pt' : '9.5pt');
        $qrSizeMm    = max(9, min(22, $heightMm - 11));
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
                    padding: 16px;
                }

                .studio-panel {
                    max-width: 980px;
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
                    <?php if ($mode === 'thermal'): ?>box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);
                    <?php endif; ?>
                }

                .sticker-top {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    border-bottom: 1px solid #cbd5e1;
                    padding-bottom: 1px;
                    font-size: 6pt;
                    font-weight: 800;
                    letter-spacing: 0.2px;
                    color: #0f172a;
                    line-height: 1.1;
                }

                .sticker-middle {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 1.5mm;
                    margin: auto 0;
                    overflow: hidden;
                }

                .sticker-info {
                    flex: 1;
                    min-width: 0;
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                }

                .sticker-tag {
                    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                    font-size: <?= $tagFontSize ?>;
                    font-weight: 800;
                    color: #000000;
                    line-height: 1.15;
                    white-space: nowrap;
                }

                .sticker-name {
                    font-size: 6.5pt;
                    font-weight: 600;
                    color: #1e293b;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    line-height: 1.15;
                }

                .sticker-serial {
                    font-family: monospace;
                    font-size: 5.8pt;
                    color: #475569;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    line-height: 1.15;
                }

                .sticker-barcode {
                    margin-top: 1.5px;
                    line-height: 1;
                    overflow: hidden;
                }

                .sticker-barcode svg {
                    max-width: 100%;
                    height: <?= max(10, min(22, ($heightMm * 0.55))) ?>px;
                    width: auto;
                    display: block;
                }

                .sticker-qr {
                    flex-shrink: 0;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                .sticker-qr img {
                    width: <?= $qrSizeMm ?>mm;
                    height: <?= $qrSizeMm ?>mm;
                    object-fit: contain;
                    display: block;
                }

                .sticker-bottom {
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

                    <?php endif; ?>
                }
            </style>
        </head>

        <body>
            <!-- Interactive Configuration Bar -->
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
                                <span class="text-primary fw-semibold">(Tip: Set Margins to "None" in browser print settings.)</span>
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
                            if (is_scalar($fv)) {
                                echo '<input type="hidden" name="' . e((string)$fk) . '" value="' . e((string)$fv) . '">';
                            }
                        }
                    }
                    ?>

                    <?php if ($isBatch && !empty($allAssets)): ?>
                        <!-- Collapsible Bulk Asset Selector -->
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

                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-12 col-md-3">
                            <label class="form-label small fw-bold mb-1">Printer / Paper Type</label>
                            <select name="mode" class="form-select form-select-sm" onchange="applyPreset(this.value)">
                                <option value="thermal" <?= $mode === 'thermal' ? 'selected' : '' ?>>Thermal Label Printer (Roll)</option>
                                <option value="a4" <?= $mode === 'a4' ? 'selected' : '' ?>>A4 Sticker Sheet (Grid)</option>
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-bold mb-1">Label Width (mm)</label>
                            <input type="number" step="0.5" min="20" max="210" name="w" id="inpW" class="form-control form-control-sm" value="<?= $widthMm ?>">
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-bold mb-1">Label Height (mm)</label>
                            <input type="number" step="0.5" min="12" max="297" name="h" id="inpH" class="form-control form-control-sm" value="<?= $heightMm ?>">
                        </div>

                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-bold mb-1">Columns (A4 Grid)</label>
                            <input type="number" min="1" max="8" name="cols" id="inpCols" class="form-control form-control-sm" value="<?= $cols ?>" <?= $mode === 'thermal' ? 'readonly' : '' ?>>
                        </div>

                        <?php if (!$isBatch): ?>
                            <div class="col-6 col-md-1">
                                <label class="form-label small fw-bold mb-1">Copies</label>
                                <input type="number" min="1" max="120" name="copies" class="form-control form-control-sm" value="<?= $copies ?>">
                            </div>
                        <?php endif; ?>

                        <div class="col-6 col-md-2">
                            <label class="form-label small fw-bold mb-1">Gap / Margin (mm)</label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.5" min="0" max="20" name="gap" id="inpGap" class="form-control" value="<?= $gapMm ?>" title="Gap between stickers (mm)">
                                <input type="number" step="0.5" min="0" max="30" name="m" id="inpMargin" class="form-control" value="<?= $marginMm ?>" title="Page margin (mm)">
                            </div>
                        </div>
                    </div>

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
                            <button type="submit" class="btn btn-sm btn-dark ms-1">
                                <i class="bi bi-arrow-clockwise me-1"></i> Update Preview
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Live Print Preview -->
            <div class="preview-wrapper">
                <?php if (empty($items)): ?>
                    <div class="alert alert-warning">No assets selected for label printing. Click <strong>Select Assets</strong> above to choose items.</div>
                <?php else: ?>
                    <div class="print-sheet">
                        <?php foreach ($items as $item): ?>
                            <div class="sticker-box">
                                <div class="sticker-top">
                                    <span class="text-truncate" style="max-width: 75%;"><?= e($companyName) ?></span>
                                    <?php if ($item['branch'] !== ''): ?>
                                        <span class="badge bg-dark text-white" style="font-size: 5pt; padding: 1px 3px;"><?= e($item['branch']) ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="sticker-middle">
                                    <div class="sticker-info">
                                        <div class="sticker-tag"><?= e($item['tag']) ?></div>
                                        <div class="sticker-name" title="<?= e($item['name']) ?>"><?= e($item['name']) ?></div>
                                        <?php if ($showSerial): ?>
                                            <div class="sticker-serial">S/N: <?= e($item['serial']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($showBarcode && $item['svg'] !== ''): ?>
                                            <div class="sticker-barcode"><?= $item['svg'] ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($showQr && $item['qr'] !== ''): ?>
                                        <div class="sticker-qr">
                                            <img src="<?= e($item['qr']) ?>" alt="QR">
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="sticker-bottom">Property of <?= e($companyName) ?></div>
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
