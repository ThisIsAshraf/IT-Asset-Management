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
/** @var bool $showTagId */
/** @var bool $showQr */
/** @var bool $showBarcode */
/** @var bool $showSerial */
/** @var bool $showInfo */
/** @var string $companyName */
/** @var string $footerText */
/** @var string $logoDataUri */
/** @var array<int, array<string, mixed>> $items */
/** @var string $pageSizeCss */
/** @var string $pageMarginCss */
/** @var string $tagFontSize */
/** @var float|int $qrSizeMm */
/** @var float $scaleFactor */

$scaleFactor   = $scaleFactor ?? 1.0;
$adminThermW   = max(15, min(210, (float)setting('default_thermal_width_mm', '60')));
$adminThermH   = max(10, min(297, (float)setting('default_thermal_height_mm', '40')));
$adminPadTop   = max(0, min(25, (float)setting('default_thermal_pad_top_mm', '2.5')));
$adminPadLeft  = max(0, min(25, (float)setting('default_thermal_pad_left_mm', '3.0')));
$isLargeRoll   = ($mode === 'thermal' && $heightMm >= 60);
$isMicroRoll   = ($heightMm <= 26 || $widthMm <= 42);
$isCompactRoll = (!$isMicroRoll && $heightMm <= 34);

// Minimalist mode activates automatically whenever extra details, barcode, and serial are all turned off
$isMinimalMode = in_array($style, ['micro_qr_id', 'micro_qr_only'], true)
    || (!$showInfo && !$showBarcode && !$showSerial);

$hasSideText   = ($showInfo || $showSerial);

$defaultThermTop  = $isLargeRoll ? max(5.5, $adminPadTop) : ($isMicroRoll ? 1.2 : ($isCompactRoll ? 1.8 : $adminPadTop));
$defaultThermLeft = ($mode === 'thermal' && $widthMm >= 65) ? max(6.5, $adminPadLeft) : ($isMicroRoll ? 1.5 : ($isCompactRoll ? 2.2 : $adminPadLeft));

$padTop        = max(0, min(25, (float)($_GET['pt'] ?? ($mode === 'thermal' ? $defaultThermTop : ($isMicroRoll ? 1.2 : round(2.2 * min(1.8, $scaleFactor), 1))))));
$padBottom     = $isLargeRoll ? 5.5 : ($isMicroRoll ? 1.2 : ($isCompactRoll ? 1.6 : ($mode === 'thermal' ? $adminPadTop : round(2.2 * min(1.8, $scaleFactor), 1))));
$padLeft       = max(0, min(25, (float)($_GET['pl'] ?? ($mode === 'thermal' ? $defaultThermLeft : ($isMicroRoll ? 1.5 : round(2.6 * min(1.8, $scaleFactor), 1))))));
$padRight      = ($mode === 'thermal' && $widthMm >= 65) ? 5.5 : ($isMicroRoll ? 1.5 : ($isCompactRoll ? 2.2 : ($mode === 'thermal' ? $adminPadLeft : round(2.6 * min(1.8, $scaleFactor), 1))));

$innerW        = max(10.0, $widthMm - ($padLeft + $padRight));
$innerH        = max(8.0, $heightMm - ($padTop + $padBottom));

$hybridTitle   = $isLargeRoll
    ? 13.5
    : ($isMicroRoll ? 6.8 : ($isCompactRoll ? 7.8 : round((($widthMm <= 55) ? 8.5 : 10.5) * min(1.55, $scaleFactor), 1)));

// When side text is hidden, let the QR expand cleanly into the freed horizontal space
$hybridQrMm    = $isLargeRoll
    ? round(min($widthMm * 0.36, 26.0), 1)
    : (!$hasSideText
        ? round(max(8.5, min($innerW * 0.85, $innerH * ($showBarcode ? 0.48 : 0.72))), 1)
        : ($isMicroRoll ? 8.5 : ($isCompactRoll ? 9.5 : round(max(11, min(26, min($widthMm * 0.34, $heightMm * 0.28))), 1))));

$hybridMeta    = $isLargeRoll
    ? 8.5
    : ($isCompactRoll ? 5.4 : round(6.2 * min(1.4, $scaleFactor), 1));
$hybridBcH     = $isLargeRoll
    ? 46
    : ($isMicroRoll ? 12 : ($isCompactRoll ? 15 : (int)round(max(14, min(38, $heightMm * 0.18 * 3.78)))));
$hybridBcNum   = $isLargeRoll
    ? 8.0
    : ($isCompactRoll ? 5.2 : round(6.0 * min(1.4, $scaleFactor), 1));

// Micro / Minimalist sizing (automatically maximizes QR and/or Asset ID within available inner height/width)
$microTextMm   = ($showTagId && $showQr) ? 4.2 : 0.0;
$microQrMm     = round(max(8.0, min($innerW * 0.92, ($innerH - $microTextMm) * 0.95)), 1);
$microFontPt   = (!$showQr && $showTagId)
    ? round(max(7.5, min(14.0, $innerW * 0.24)), 1)
    : (($widthMm <= 26) ? 5.2 : (($widthMm <= 34) ? 6.0 : 7.5));

$isPreset30x20  = ($mode === 'thermal' && abs($widthMm - 30) < 0.1 && abs($heightMm - 20) < 0.1);
$isPreset25x25  = ($mode === 'thermal' && abs($widthMm - 25) < 0.1 && abs($heightMm - 25) < 0.1);
$isPreset40x20  = ($mode === 'thermal' && abs($widthMm - 40) < 0.1 && abs($heightMm - 20) < 0.1);
$isPreset60x40  = ($mode === 'thermal' && abs($widthMm - 60) < 0.1 && abs($heightMm - 40) < 0.1);
$isPreset50x30  = ($mode === 'thermal' && abs($widthMm - 50) < 0.1 && abs($heightMm - 30) < 0.1);
$isPreset75x100 = ($mode === 'thermal' && abs($widthMm - 75) < 0.1 && abs($heightMm - 100) < 0.1);
$isPresetA424   = ($mode === 'a4' && $cols === 3 && abs($widthMm - 64) < 0.1);
$isPresetA440   = ($mode === 'a4' && $cols === 4 && abs($widthMm - 48) < 0.1);
$isPresetA465   = ($mode === 'a4' && $cols === 5 && abs($widthMm - 38) < 0.1);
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
            margin: 0mm !important;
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
            max-width: 1120px;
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
            gap: 12px;
        }

        <?php endif; ?>.sticker-box {
            width: <?= $widthMm ?>mm;
            height: <?= $heightMm ?>mm;
            background: #ffffff;
            border: 1px dashed #94a3b8;
            border-radius: 2px;
            padding: <?= $padTop ?>mm <?= $padRight ?>mm <?= $padBottom ?>mm <?= $padLeft ?>mm;
            display: flex;
            flex-direction: column;
            justify-content: <?= ($isMinimalMode || !$hasSideText) ? 'center' : 'space-between' ?>;
            align-items: <?= ($isMinimalMode || !$hasSideText) ? 'center' : 'stretch' ?>;
            gap: <?= ($isMinimalMode || !$hasSideText) ? '1mm' : '0' ?>;
            overflow: hidden;
            color: #0f172a;
            <?php if ($mode === 'thermal'): ?>box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);
            <?php endif; ?>
        }

        /* Template 1: Classic Enterprise Header */
        .st-classic-top {
            width: 100%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: <?= round(1.5 * $scaleFactor, 1) ?>px;
            font-size: <?= round(6.2 * min(1.4, $scaleFactor), 1) ?>pt;
            font-weight: 800;
            letter-spacing: 0.2px;
            line-height: 1.15;
            flex-shrink: 0;
        }

        .st-classic-mid {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: <?= (!$hasSideText && !$showBarcode && !$showTagId) ? 'center' : 'space-between' ?>;
            gap: <?= round(2 * min(1.4, $scaleFactor), 1) ?>mm;
            margin: auto 0;
            overflow: hidden;
        }

        .st-classic-info {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: <?= !$showQr ? 'center' : 'flex-start' ?>;
            text-align: <?= !$showQr ? 'center' : 'left' ?>;
            gap: <?= $isCompactRoll ? '1px' : round(1.5 * $scaleFactor, 1) . 'px' ?>;
        }

        .st-classic-tag {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: <?= $tagFontSize ?>;
            font-weight: 800;
            color: #000;
            line-height: 1.1;
            white-space: nowrap;
        }

        .st-classic-name {
            font-size: <?= round(6.5 * min(1.4, $scaleFactor), 1) ?>pt;
            font-weight: 600;
            color: #1e293b;
            white-space: <?= $isLargeRoll ? 'normal' : 'nowrap' ?>;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.2;
            max-width: 100%;
        }

        .st-classic-serial {
            font-family: monospace;
            font-size: <?= round(6.0 * min(1.4, $scaleFactor), 1) ?>pt;
            color: #475569;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.15;
            max-width: 100%;
        }

        .st-classic-bc {
            margin-top: <?= $isCompactRoll ? '1px' : round(2 * $scaleFactor, 1) . 'px' ?>;
            line-height: 1;
            overflow: hidden;
            width: 100%;
        }

        .st-classic-bc svg {
            max-width: 90%;
            height: <?= $isCompactRoll ? 13 : max(12, min(38, (int)round($heightMm * 0.32))) ?>px;
            width: auto;
            display: block;
            margin: <?= !$showQr ? '0 auto' : '0' ?>;
        }

        .st-classic-qr {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: <?= (!$hasSideText && !$showBarcode && !$showTagId) ? '0 auto' : '0' ?>;
        }

        .st-classic-qr img {
            width: <?= $isCompactRoll ? 11 : round(min(28, (float)$qrSizeMm), 1) ?>mm;
            height: <?= $isCompactRoll ? 11 : round(min(28, (float)$qrSizeMm), 1) ?>mm;
            object-fit: contain;
            display: block;
        }

        .st-classic-bot {
            width: 100%;
            font-size: <?= round(5.5 * min(1.4, $scaleFactor), 1) ?>pt;
            color: #64748b;
            text-align: center;
            border-top: 1px solid #f1f5f9;
            padding-top: <?= round(1.5 * $scaleFactor, 1) ?>px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.15;
            flex-shrink: 0;
        }

        /* Template 2: Dual Hybrid (Top Title + QR + Bottom Barcode) */
        <?php if ($isLargeRoll): ?>.st-hybrid-card {
            width: 100%;
            height: 100%;
            border: 1.5px solid #0f172a;
            border-radius: 3px;
            padding: 3.5mm 3.5mm 3mm 3.5mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .st-hybrid-head {
            border-bottom: 1.5px solid #0f172a;
            padding-bottom: 2.5mm;
            text-align: center;
        }

        .st-hybrid-org {
            font-size: 7.5pt;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #334155;
            margin-bottom: 1mm;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .st-hybrid-title {
            font-size: <?= $hybridTitle ?>pt;
            font-weight: 900;
            letter-spacing: 0.4px;
            line-height: 1.1;
            font-family: "Arial Black", Helvetica, sans-serif;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .st-hybrid-mid {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: <?= !$hasSideText ? 'center' : 'flex-start' ?>;
            gap: 3.5mm;
            margin: auto 0;
            padding: 2mm 0;
        }

        .st-hybrid-qr {
            flex-shrink: 0;
            padding: 1.5mm;
            border: 1px solid #cbd5e1;
            border-radius: 2px;
            margin: <?= !$hasSideText ? '0 auto' : '0' ?>;
        }

        .st-hybrid-qr img {
            width: <?= $hybridQrMm ?>mm;
            height: <?= $hybridQrMm ?>mm;
            object-fit: contain;
            display: block;
        }

        .st-hybrid-meta {
            flex: 1;
            min-width: 0;
            font-size: <?= $hybridMeta ?>pt;
            line-height: 1.35;
        }

        .st-hybrid-meta-row {
            margin-bottom: 1.8mm;
        }

        .st-hybrid-meta-row:last-child {
            margin-bottom: 0;
        }

        .st-hybrid-meta-lbl {
            display: block;
            font-size: 6.2pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b;
        }

        .st-hybrid-meta-val {
            display: block;
            font-weight: 700;
            color: #0f172a;
            white-space: normal;
            word-break: break-word;
        }

        .st-hybrid-bc {
            width: 100%;
            text-align: center;
            line-height: 1;
            border-top: 1.5px solid #0f172a;
            padding-top: 2.5mm;
        }

        .st-hybrid-bc svg {
            width: 90%;
            max-width: 90%;
            height: <?= $hybridBcH ?>px;
            display: block;
            margin: 0 auto;
        }

        .st-hybrid-bc-num {
            font-family: monospace;
            font-size: <?= $hybridBcNum ?>pt;
            font-weight: 800;
            letter-spacing: 0.8px;
            margin-top: 3px;
        }

        .st-hybrid-foot {
            font-size: 6.5pt;
            font-weight: 700;
            text-align: center;
            color: #475569;
            margin-top: 1.5mm;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        <?php else: ?>.st-hybrid-title {
            width: 100%;
            text-align: <?= !$hasSideText ? 'center' : 'left' ?>;
            font-size: <?= $hybridTitle ?>pt;
            font-weight: 900;
            letter-spacing: 0.3px;
            line-height: 1.05;
            font-family: "Arial Black", Helvetica, sans-serif;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            flex-shrink: 0;
        }

        .st-hybrid-mid {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: <?= !$hasSideText ? 'center' : 'flex-start' ?>;
            gap: <?= $isCompactRoll ? '1.8mm' : '2.5mm' ?>;
            min-height: 0;
        }

        .st-hybrid-qr {
            flex-shrink: 0;
            margin: <?= !$hasSideText ? '0 auto' : '0' ?>;
        }

        .st-hybrid-qr img {
            width: <?= $hybridQrMm ?>mm;
            height: <?= $hybridQrMm ?>mm;
            object-fit: contain;
            display: block;
        }

        .st-hybrid-meta {
            flex: 1;
            min-width: 0;
            font-size: <?= $hybridMeta ?>pt;
            line-height: <?= $isCompactRoll ? '1.22' : '1.35' ?>;
            font-weight: 600;
        }

        .st-hybrid-meta div {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .st-hybrid-bc {
            width: 100%;
            text-align: center;
            line-height: 1;
            flex-shrink: 0;
        }

        .st-hybrid-bc svg {
            width: 85%;
            max-width: 85%;
            height: <?= $hybridBcH ?>px;
            display: block;
            margin: 0 auto;
        }

        .st-hybrid-bc-num {
            font-family: monospace;
            font-size: <?= $hybridBcNum ?>pt;
            font-weight: 700;
            line-height: 1.05;
            margin-top: 1px;
        }

        <?php endif; ?>

        /* Template 3: Square QR Property */
        .st-sq-wrap {
            height: 100%;
            width: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            gap: <?= round(1.5 * min(1.5, $scaleFactor), 1) ?>mm;
        }

        .st-sq-qr img {
            width: <?= round(max(12, min(36, min($widthMm * 0.48, $heightMm * 0.38))), 1) ?>mm;
            height: <?= round(max(12, min(36, min($widthMm * 0.48, $heightMm * 0.38))), 1) ?>mm;
            object-fit: contain;
        }

        .st-sq-prop {
            font-size: <?= round(6.5 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 800;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            line-height: 1.15;
        }

        .st-sq-comp {
            font-size: <?= round(8.5 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 900;
            letter-spacing: 0.2px;
            text-transform: uppercase;
            line-height: 1.15;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: <?= $isLargeRoll ? 'normal' : 'nowrap' ?>;
        }

        .st-sq-foot {
            font-size: <?= round(6.2 * min(1.45, $scaleFactor), 1) ?>pt;
            color: #334155;
            font-weight: 600;
        }

        /* Template 4: Industrial High-Contrast */
        .st-ind-wrap {
            height: 100%;
            width: 100%;
            display: flex;
            flex-direction: column;
            justify-content: <?= $isLargeRoll ? 'space-evenly' : 'space-between' ?>;
            text-align: center;
        }

        .st-ind-top {
            font-size: <?= round(6.8 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 600;
            line-height: 1.15;
        }

        .st-ind-banner {
            background: #000000 !important;
            color: #ffffff !important;
            font-size: <?= round(7.8 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 800;
            padding: <?= round(2 * $scaleFactor, 1) ?>px 6px;
            letter-spacing: 0.3px;
            white-space: <?= $isLargeRoll ? 'normal' : 'nowrap' ?>;
            overflow: hidden;
            text-overflow: ellipsis;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .st-ind-bc svg {
            width: 82%;
            max-width: 82%;
            height: <?= max(14, min(44, (int)round($heightMm * 0.28))) ?>px;
            display: block;
            margin: 2px auto 0 auto;
        }

        .st-ind-num {
            font-family: monospace;
            font-size: <?= round(7.0 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 800;
            line-height: 1.15;
        }

        .st-ind-bot {
            font-size: <?= round(7.2 * min(1.4, $scaleFactor), 1) ?>pt;
            font-weight: 700;
            line-height: 1.15;
        }

        /* Template 5: Minimal Logo + QR */
        .st-min-wrap {
            height: 100%;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: <?= !$showInfo ? 'center' : 'space-between' ?>;
            gap: 3mm;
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
            max-height: <?= round(max(10, min(36, $heightMm * 0.38)), 1) ?>mm;
            object-fit: contain;
        }

        .st-min-brand {
            font-size: <?= round(9.5 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 900;
            line-height: 1.15;
            letter-spacing: -0.2px;
        }

        .st-min-right {
            flex-shrink: 0;
            text-align: center;
            margin: <?= !$showInfo ? '0 auto' : '0' ?>;
        }

        .st-min-right img {
            width: <?= round(max(11, min(28, min($widthMm * 0.38, $heightMm * 0.38))), 1) ?>mm;
            height: <?= round(max(11, min(28, min($widthMm * 0.38, $heightMm * 0.38))), 1) ?>mm;
            object-fit: contain;
            display: block;
            margin: 0 auto;
        }

        .st-min-id {
            font-family: monospace;
            font-size: <?= round(7.0 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 800;
            margin-top: 2px;
        }

        /* Template 6: Double-Border Spec Card */
        .sticker-box.is-double-border {
            border: 2px double #0f172a;
            padding: <?= $padTop ?>mm <?= $padRight ?>mm <?= $padBottom ?>mm <?= $padLeft ?>mm;
        }

        .st-db-top {
            width: 100%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 2mm;
            margin-bottom: 1.5mm;
        }

        .st-db-logo img {
            max-height: <?= round(6.5 * min(1.5, $scaleFactor), 1) ?>mm;
            max-width: <?= round(22 * min(1.4, $scaleFactor), 1) ?>mm;
            object-fit: contain;
        }

        .st-db-logo-txt {
            font-size: <?= round(8.5 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 900;
            letter-spacing: -0.3px;
        }

        .st-db-prop {
            font-size: <?= round(5.5 * min(1.45, $scaleFactor), 1) ?>pt;
            font-weight: 800;
            text-align: right;
            line-height: 1.2;
            text-transform: uppercase;
        }

        .st-db-body {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: <?= !$hasSideText ? 'center' : 'space-between' ?>;
            gap: 2mm;
            margin: auto 0;
        }

        .st-db-lines {
            flex: 1;
            min-width: 0;
            font-size: <?= round(6.2 * min(1.45, $scaleFactor), 1) ?>pt;
            line-height: 1.45;
        }

        .st-db-lines div {
            white-space: <?= $isLargeRoll ? 'normal' : 'nowrap' ?>;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .st-db-qr {
            flex-shrink: 0;
            margin: <?= !$hasSideText ? '0 auto' : '0' ?>;
        }

        .st-db-qr img {
            width: <?= round(max(10, min(26, min($widthMm * 0.34, $heightMm * 0.34))), 1) ?>mm;
            height: <?= round(max(10, min(26, min($widthMm * 0.34, $heightMm * 0.34))), 1) ?>mm;
            object-fit: contain;
            display: block;
        }

        /* Template 7 & 8 / Minimalist Auto-Center (QR + Asset ID, QR Only, or Asset ID Only) */
        .st-micro-wrap {
            height: 100%;
            width: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            gap: 0.8mm;
            margin: auto;
        }

        .st-micro-qr img {
            width: <?= $microQrMm ?>mm;
            height: <?= $microQrMm ?>mm;
            object-fit: contain;
            display: block;
            margin: 0 auto;
        }

        .st-micro-id {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: <?= $microFontPt ?>pt;
            font-weight: 900;
            color: #000000;
            letter-spacing: 0.25px;
            line-height: 1.05;
            max-width: 100%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        @media print {

            html,
            body {
                background: none !important;
                padding: 0 !important;
                margin: 0 !important;
                width: <?= $mode === 'thermal' ? "{$widthMm}mm" : '210mm' ?> !important;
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
                width: <?= $widthMm ?>mm !important;
            }

            .sticker-box {
                width: <?= $widthMm ?>mm !important;
                height: <?= $isLargeRoll ? ($heightMm - 5) : $heightMm ?>mm !important;
                border: none !important;
                box-shadow: none !important;
                margin: 0 !important;
                padding: <?= $padTop ?>mm <?= $padRight ?>mm <?= $padBottom ?>mm <?= $padLeft ?>mm !important;
                page-break-inside: avoid;
                break-inside: avoid;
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
                        <span class="text-primary fw-semibold">(Ensure Windows Printer Preferences for <strong>USER</strong> is set to <strong><?= $widthMm ?>×<?= $heightMm ?>mm</strong> with Gap enabled.)</span>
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
                    <select name="style" class="form-select form-select-sm fw-semibold" onchange="onStyleChange(this.value)">
                        <?php foreach ($styles as $sKey => $sLabel): ?>
                            <option value="<?= e($sKey) ?>" <?= $style === $sKey ? 'selected' : '' ?>><?= e($sLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-2">
                    <label class="form-label small fw-bold mb-1">Printer / Paper Type</label>
                    <select name="mode" class="form-select form-select-sm" onchange="applyPreset(this.value)">
                        <option value="thermal" <?= $mode === 'thermal' ? 'selected' : '' ?>>Thermal Roll</option>
                        <option value="a4" <?= $mode === 'a4' ? 'selected' : '' ?>>A4 Grid Sheet</option>
                    </select>
                </div>

                <div class="col-4 col-md-1">
                    <label class="form-label small fw-bold mb-1">Width</label>
                    <input type="number" step="0.5" min="15" max="210" name="w" id="inpW" class="form-control form-control-sm" value="<?= $widthMm ?>" title="Label Width (mm)">
                </div>

                <div class="col-4 col-md-1">
                    <label class="form-label small fw-bold mb-1">Height</label>
                    <input type="number" step="0.5" min="10" max="297" name="h" id="inpH" class="form-control form-control-sm" value="<?= $heightMm ?>" title="Label Height (mm)">
                </div>

                <?php if ($mode === 'thermal'): ?>
                    <div class="col-4 col-md-2">
                        <label class="form-label small fw-bold mb-1">Left / Top Pad (mm)</label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.5" min="0" max="25" name="pl" id="inpPadLeft" class="form-control" value="<?= $padLeft ?>" title="Left Inner Safe Offset (mm)">
                            <input type="number" step="0.5" min="0" max="25" name="pt" id="inpPadTop" class="form-control" value="<?= $padTop ?>" title="Top Inner Safe Offset (mm)">
                        </div>
                    </div>
                <?php else: ?>
                    <div class="col-4 col-md-1">
                        <label class="form-label small fw-bold mb-1">Cols</label>
                        <input type="number" min="1" max="10" name="cols" id="inpCols" class="form-control form-control-sm" value="<?= $cols ?>" title="Columns (A4 Grid)">
                    </div>
                    <div class="col-4 col-md-2">
                        <label class="form-label small fw-bold mb-1">Gap / Margin (mm)</label>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.5" min="0" max="20" name="gap" id="inpGap" class="form-control" value="<?= $gapMm ?>" title="Gap between stickers (mm)">
                            <input type="number" step="0.5" min="0" max="30" name="m" id="inpMargin" class="form-control" value="<?= $marginMm ?>" title="Page margin (mm)">
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!$isBatch && !$isCustom): ?>
                    <div class="col-4 col-md-1">
                        <label class="form-label small fw-bold mb-1">Copies</label>
                        <input type="number" min="1" max="120" name="copies" class="form-control form-control-sm" value="<?= $copies ?>">
                    </div>
                <?php endif; ?>
            </div>

            <!-- Row 2: Visibility Switches + Dimension Presets -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-2 border-top">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="tid" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="swTid" name="tid" value="1" <?= $showTagId ? 'checked' : '' ?> onchange="this.form.submit()">
                        <label class="form-check-label small fw-semibold" for="swTid">Show Asset ID</label>
                    </div>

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

                    <div class="form-check form-switch mb-0">
                        <input type="hidden" name="inf" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="swInf" name="inf" value="1" <?= $showInfo ? 'checked' : '' ?> onchange="this.form.submit()">
                        <label class="form-check-label small fw-semibold" for="swInf">Show Details</label>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-1">
                    <span class="small text-secondary me-1">Presets:</span>
                    <button type="button" class="btn btn-xs <?= $isPreset30x20 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('thermal', 30, 20, 1, 0, 0)" title="Small Accessory Tag (Mouse / Headphone)">30×20mm</button>
                    <button type="button" class="btn btn-xs <?= $isPreset25x25 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('thermal', 25, 25, 1, 0, 0)" title="Square Micro QR Sticker">25×25mm</button>
                    <button type="button" class="btn btn-xs <?= $isPreset40x20 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('thermal', 40, 20, 1, 0, 0)" title="Cable / Adapter Tag">40×20mm</button>
                    <button type="button" class="btn btn-xs <?= $isPreset60x40 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('thermal', 60, 40, 1, 0, 0)">60×40mm</button>
                    <button type="button" class="btn btn-xs <?= $isPreset50x30 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('thermal', 50, 30, 1, 0, 0)">50×30mm</button>
                    <button type="button" class="btn btn-xs <?= $isPreset75x100 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('thermal', 75, 100, 1, 0, 0)">75×100mm</button>
                    <button type="button" class="btn btn-xs <?= $isPresetA465 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('a4', 38, 21, 5, 1.5, 6)">A4 (5×13 = 65)</button>
                    <button type="button" class="btn btn-xs <?= $isPresetA424 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('a4', 64, 34, 3, 2.5, 8)">A4 (3×8 = 24)</button>
                    <button type="button" class="btn btn-xs <?= $isPresetA440 ? 'btn-outline-primary fw-semibold' : 'btn-outline-secondary' ?> py-0 px-2 small" onclick="setSize('a4', 48, 25, 4, 2, 8)">A4 (4×10 = 40)</button>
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
            <div class="alert alert-warning">No items selected for label printing.</div>
        <?php else: ?>
            <div class="print-sheet">
                <?php foreach ($items as $item): ?>
                    <div class="sticker-box <?= $style === 'double_border' ? 'is-double-border' : '' ?>">

                        <?php if ($isMinimalMode): ?>
                            <!-- Universal Minimalist Layout (QR + Asset ID, QR Only, or Asset ID Only — zero extra text or whitespace) -->
                            <div class="st-micro-wrap">
                                <?php if ($showQr && $item['qr'] !== ''): ?>
                                    <div class="st-micro-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                <?php endif; ?>
                                <?php if ($showTagId && $style !== 'micro_qr_only'): ?>
                                    <div class="st-micro-id"><?= e($item['tag']) ?></div>
                                <?php endif; ?>
                            </div>

                        <?php elseif ($style === 'hybrid'): ?>
                            <?php if ($isLargeRoll): ?>
                                <div class="st-hybrid-card">
                                    <?php if ($showInfo || $showTagId): ?>
                                        <div class="st-hybrid-head">
                                            <?php if ($showInfo): ?>
                                                <div class="st-hybrid-org"><?= e($companyName) ?></div>
                                            <?php endif; ?>
                                            <?php if ($showTagId): ?>
                                                <div class="st-hybrid-title"><?= e($item['tag']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($showQr || $hasSideText): ?>
                                        <div class="st-hybrid-mid">
                                            <?php if ($showQr && $item['qr'] !== ''): ?>
                                                <div class="st-hybrid-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                            <?php endif; ?>
                                            <?php if ($hasSideText): ?>
                                                <div class="st-hybrid-meta">
                                                    <?php if ($showInfo): ?>
                                                        <div class="st-hybrid-meta-row">
                                                            <span class="st-hybrid-meta-lbl">Device / Asset</span>
                                                            <span class="st-hybrid-meta-val"><?= e($item['line1']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($showSerial): ?>
                                                        <div class="st-hybrid-meta-row">
                                                            <span class="st-hybrid-meta-lbl">Serial Number</span>
                                                            <span class="st-hybrid-meta-val font-monospace"><?= e($item['serial']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($showInfo && $item['branch'] !== ''): ?>
                                                        <div class="st-hybrid-meta-row">
                                                            <span class="st-hybrid-meta-lbl">Branch / Location</span>
                                                            <span class="st-hybrid-meta-val"><?= e($item['branch']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($showBarcode && $item['svg'] !== ''): ?>
                                        <div class="st-hybrid-bc">
                                            <?= $item['svg'] ?>
                                            <?php if ($showTagId): ?>
                                                <div class="st-hybrid-bc-num"><?= e($item['tag']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($showInfo): ?>
                                        <div class="st-hybrid-foot"><?= e($footerText) ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <?php if ($showTagId): ?>
                                    <div class="st-hybrid-title"><?= e($item['tag']) ?></div>
                                <?php endif; ?>
                                <?php if ($showQr || $hasSideText): ?>
                                    <div class="st-hybrid-mid">
                                        <?php if ($showQr && $item['qr'] !== ''): ?>
                                            <div class="st-hybrid-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                        <?php endif; ?>
                                        <?php if ($hasSideText): ?>
                                            <div class="st-hybrid-meta">
                                                <?php if ($showInfo): ?>
                                                    <div><?= e($companyName) ?></div>
                                                    <div><?= e($item['line1']) ?></div>
                                                <?php endif; ?>
                                                <?php if ($showSerial): ?>
                                                    <div><?= e($item['line2']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($showBarcode && $item['svg'] !== ''): ?>
                                    <div class="st-hybrid-bc">
                                        <?= $item['svg'] ?>
                                        <?php if ($showTagId): ?>
                                            <div class="st-hybrid-bc-num"><?= e($item['tag']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>

                        <?php elseif ($style === 'square_qr'): ?>
                            <div class="st-sq-wrap">
                                <?php if ($showQr && $item['qr'] !== ''): ?>
                                    <div class="st-sq-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                <?php endif; ?>
                                <?php if ($showInfo): ?>
                                    <div class="st-sq-prop">PROPERTY OF:</div>
                                    <div class="st-sq-comp"><?= e($companyName) ?></div>
                                <?php endif; ?>
                                <?php if ($showTagId): ?>
                                    <div class="st-sq-foot"><?= $showInfo ? 'ID: ' : '' ?><strong class="font-monospace"><?= e($item['tag']) ?></strong></div>
                                <?php endif; ?>
                            </div>

                        <?php elseif ($style === 'industrial'): ?>
                            <div class="st-ind-wrap">
                                <?php if ($showInfo): ?>
                                    <div class="st-ind-top">Property of</div>
                                    <div class="st-ind-banner"><?= e($companyName) ?></div>
                                <?php endif; ?>
                                <?php if ($showBarcode && $item['svg'] !== ''): ?>
                                    <div class="st-ind-bc"><?= $item['svg'] ?></div>
                                <?php endif; ?>
                                <?php if ($showTagId): ?>
                                    <div class="st-ind-num"><?= e($item['tag']) ?></div>
                                <?php endif; ?>
                                <?php if ($showInfo): ?>
                                    <div class="st-ind-bot">Do not remove</div>
                                <?php endif; ?>
                            </div>

                        <?php elseif ($style === 'minimal_logo'): ?>
                            <div class="st-min-wrap">
                                <?php if ($showInfo): ?>
                                    <div class="st-min-left">
                                        <?php if ($logoDataUri !== ''): ?>
                                            <img src="<?= $logoDataUri ?>" alt="Logo">
                                        <?php else: ?>
                                            <div class="st-min-brand"><?= e($companyName) ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="st-min-right">
                                    <?php if ($showQr && $item['qr'] !== ''): ?>
                                        <img src="<?= e($item['qr']) ?>" alt="QR">
                                    <?php endif; ?>
                                    <?php if ($showTagId): ?>
                                        <div class="st-min-id"><?= e($item['tag']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>

                        <?php elseif ($style === 'double_border'): ?>
                            <?php if ($showInfo): ?>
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
                            <?php endif; ?>
                            <div class="st-db-body">
                                <?php if ($showInfo || $showTagId): ?>
                                    <div class="st-db-lines">
                                        <?php if ($showInfo): ?>
                                            <div><strong>Item:</strong> <?= e($item['name']) ?></div>
                                            <div><strong>Date:</strong> <?= e($item['date']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($showTagId): ?>
                                            <div><strong>Tag<?= $showInfo ? ' / Div' : '' ?>:</strong> <?= e($item['tag']) ?><?= ($showInfo && $item['branch'] !== '') ? ' (' . e($item['branch']) . ')' : '' ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($showQr && $item['qr'] !== ''): ?>
                                    <div class="st-db-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                <?php endif; ?>
                            </div>

                        <?php else: ?>
                            <!-- STYLE 1: Classic Enterprise Header -->
                            <?php if ($showInfo): ?>
                                <div class="st-classic-top">
                                    <span class="text-truncate" style="max-width: 75%;"><?= e($companyName) ?></span>
                                    <?php if ($item['branch'] !== ''): ?>
                                        <span class="badge bg-dark text-white" style="font-size: 5pt; padding: 1px 3px;"><?= e($item['branch']) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <div class="st-classic-mid">
                                <?php if ($showTagId || $hasSideText || $showBarcode): ?>
                                    <div class="st-classic-info">
                                        <?php if ($showTagId): ?>
                                            <div class="st-classic-tag"><?= e($item['tag']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($showInfo): ?>
                                            <div class="st-classic-name"><?= e($item['name']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($showSerial): ?>
                                            <div class="st-classic-serial"><?= e($item['line2']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($showBarcode && $item['svg'] !== ''): ?>
                                            <div class="st-classic-bc"><?= $item['svg'] ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($showQr && $item['qr'] !== ''): ?>
                                    <div class="st-classic-qr"><img src="<?= e($item['qr']) ?>" alt="QR"></div>
                                <?php endif; ?>
                            </div>
                            <?php if ($showInfo): ?>
                                <div class="st-classic-bot"><?= e($footerText) ?></div>
                            <?php endif; ?>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const ADMIN_THERM_W = <?= json_encode($adminThermW) ?>;
        const ADMIN_THERM_H = <?= json_encode($adminThermH) ?>;
        const ADMIN_PAD_LEFT = <?= json_encode($adminPadLeft) ?>;
        const ADMIN_PAD_TOP = <?= json_encode($adminPadTop) ?>;

        function onStyleChange(styleVal) {
            const form = document.getElementById('labelConfigForm');
            const mode = form.querySelector('select[name="mode"]').value;
            const swTid = document.getElementById('swTid');
            const swQr = document.getElementById('swQr');
            const swBc = document.getElementById('swBc');
            const swSn = document.getElementById('swSn');
            const swInf = document.getElementById('swInf');

            if (styleVal === 'micro_qr_only') {
                if (swTid) swTid.checked = false;
                if (swQr) swQr.checked = true;
                if (swBc) swBc.checked = false;
                if (swSn) swSn.checked = false;
                if (swInf) swInf.checked = false;
                if (mode === 'thermal') {
                    setSize('thermal', 25, 25, 1, 0, 0);
                    return;
                } else {
                    setSize('a4', 38, 21, 5, 1.5, 6);
                    return;
                }
            } else if (styleVal === 'micro_qr_id') {
                if (swTid) swTid.checked = true;
                if (swQr) swQr.checked = true;
                if (swBc) swBc.checked = false;
                if (swSn) swSn.checked = false;
                if (swInf) swInf.checked = false;
                if (mode === 'thermal') {
                    setSize('thermal', 30, 20, 1, 0, 0);
                    return;
                } else {
                    setSize('a4', 38, 21, 5, 1.5, 6);
                    return;
                }
            }

            form.submit();
        }

        function applyPreset(mode) {
            if (mode === 'thermal') {
                setSize('thermal', ADMIN_THERM_W, ADMIN_THERM_H, 1, 0, 0);
            } else {
                setSize('a4', 64, 34, 3, 2.5, 8);
            }
        }

        function setSize(mode, w, h, cols, gap, margin) {
            const form = document.getElementById('labelConfigForm');
            form.querySelector('select[name="mode"]').value = mode;
            document.getElementById('inpW').value = w;
            document.getElementById('inpH').value = h;
            const inpCols = document.getElementById('inpCols');
            if (inpCols) inpCols.value = cols;
            const inpGap = document.getElementById('inpGap');
            if (inpGap) inpGap.value = gap;
            const inpMargin = document.getElementById('inpMargin');
            if (inpMargin) inpMargin.value = margin;

            const isMicro = (mode === 'thermal' && (h <= 26 || w <= 42)) || (mode === 'a4' && w <= 42);
            const swBc = document.getElementById('swBc');
            const swSn = document.getElementById('swSn');
            const swInf = document.getElementById('swInf');
            if (isMicro) {
                if (swBc) swBc.checked = false;
                if (swSn) swSn.checked = false;
                if (swInf) swInf.checked = false;
            }

            const inpPadLeft = document.getElementById('inpPadLeft');
            if (inpPadLeft) {
                if (mode === 'thermal' && Math.abs(w - ADMIN_THERM_W) < 0.1 && Math.abs(h - ADMIN_THERM_H) < 0.1) {
                    inpPadLeft.value = ADMIN_PAD_LEFT;
                } else if (mode === 'thermal' && (h <= 26 || w <= 42)) {
                    inpPadLeft.value = 1.5;
                } else if (mode === 'thermal' && h <= 34) {
                    inpPadLeft.value = 2.2;
                } else {
                    inpPadLeft.value = (mode === 'thermal' && w >= 65) ? 6.5 : 2.5;
                }
            }

            const inpPadTop = document.getElementById('inpPadTop');
            if (inpPadTop) {
                if (mode === 'thermal' && Math.abs(w - ADMIN_THERM_W) < 0.1 && Math.abs(h - ADMIN_THERM_H) < 0.1) {
                    inpPadTop.value = ADMIN_PAD_TOP;
                } else if (mode === 'thermal' && (h <= 26 || w <= 42)) {
                    inpPadTop.value = 1.2;
                } else if (mode === 'thermal' && h <= 34) {
                    inpPadTop.value = 1.8;
                } else {
                    inpPadTop.value = (mode === 'thermal' && h >= 60) ? 5.5 : 2.2;
                }
            }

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