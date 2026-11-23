<?php

/** @var array<string, mixed> $ctx */
/** @var string $mode */
/** @var bool $isBatch */
/** @var bool $isCustom */
/** @var int $assetId */
/** @var int $copies */
/** @var string $filterQs */
/** @var array<int, array<string, mixed>> $allAssets */
/** @var array<int, int> $selectedIds */
/** @var string $style */
/** @var array<string, string> $styles */
/** @var int $cols */
/** @var float $widthMm */
/** @var float $heightMm */
/** @var float $gapMm */
/** @var float $marginMm */
/** @var bool $showQr */
/** @var bool $showBarcode */
/** @var bool $showSerial */
/** @var string $companyName */
/** @var string $footerText */
/** @var string $logoDataUri */
/** @var array<int, array<string, mixed>> $items */
/** @var string $pageSizeCss */
/** @var string $pageMarginCss */
/** @var string $tagFontSize */
/** @var float|int $qrSizeMm */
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

        /* Template 1: Classic Enterprise Header */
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
            $hasExplicitIds = !empty($_GET['asset_ids']) || !empty($_GET['ids']);
            if ($filterQs !== '' && !$hasExplicitIds) {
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

            <!-- Row 1: Sticker Style + Size / Grid / Copies / Gap / Margin Controls -->
            <div class="row g-2 align-items-end mb-3">
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-bold mb-1">Sticker Style</label>
                    <select name="style" class="form-select form-select-sm fw-semibold" onchange="this.form.submit()">
                        <?php foreach ($styles as $sKey => $sLabel): ?>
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

            <!-- Row 2: Visibility Switches + Dimension Presets -->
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
                            <!-- STYLE 1: Classic Enterprise Header -->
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