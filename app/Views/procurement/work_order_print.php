<?php

/** @var array<string, mixed> $wo */
/** @var string $companyName */
$items      = $wo['items'] ?? [];
$isPriced   = (($wo['wo_mode'] ?? 'priced') === 'priced');
$currency   = strtoupper(trim((string)($wo['currency'] ?? 'BDT'))) ?: 'BDT';

$showLogo   = (string)setting('wo_show_logo', '1') === '1';
$logoHeight = max(24, min(140, (int)setting('wo_logo_height', '68')));
$logoAlign  = (string)setting('wo_logo_align', 'center');
$accentCol  = trim((string)setting('wo_accent_color', '#111827')) ?: '#111827';
$thBg       = trim((string)setting('wo_table_header_bg', '#ffffff')) ?: '#ffffff';
$footerNote = trim((string)setting('wo_footer_note', ''));

// Embed company logo as base64 Data URI for crisp browser print & PDF output
$logoDataUri = '';
if ($showLogo) {
    $appLogo = trim((string)setting('app_logo', ''));
    if ($appLogo !== '') {
        $diskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
        if (file_exists($diskPath) && is_file($diskPath)) {
            $ext  = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png'         => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp'        => 'image/webp',
                'svg'         => 'image/svg+xml',
                default       => 'image/png',
            };
            $raw = @file_get_contents($diskPath);
            if ($raw !== false) {
                $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode($raw);
            }
        }
    }
}

$formattedDate = date('F j, Y', strtotime((string)$wo['wo_date']) ?: time());
$termsLines    = array_values(array_filter(
    array_map('trim', explode("\n", (string)($wo['terms_text'] ?? ''))),
    static fn(string $l): bool => $l !== ''
));

$formatMoney = static function (float $val) use ($currency): string {
    if (in_array($currency, ['BDT', 'INR'], true)) {
        $intPart = (int)round($val);
        $str     = (string)$intPart;
        if (strlen($str) > 3) {
            $last3 = substr($str, -3);
            $rest  = substr($str, 0, -3);
            $rest  = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
            return $rest . ',' . $last3 . '/-';
        }
        return $str . '/-';
    }
    return number_format($val, 2);
};
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($wo['wo_number']) ?> &middot; <?= e($wo['vendor_company']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 16mm;
        }

        body {
            background: #e2e8f0;
            padding: 20px;
            font-family: Calibri, "Segoe UI", Arial, sans-serif;
            color: #0f172a;
            font-size: 11pt;
            line-height: 1.42;
        }

        .action-toolbar {
            max-width: 210mm;
            margin: 0 auto 14px auto;
            background: #ffffff;
            border-radius: 8px;
            padding: 10px 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .a4-sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            background: #ffffff;
            padding: 14mm 16mm;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.14);
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .wo-table {
            width: 100%;
            border-collapse: collapse;
            margin: 14px 0 12px 0;
        }

        .wo-table th,
        .wo-table td {
            border: 1px solid #334155;
            padding: 7px 10px;
            vertical-align: middle;
        }

        .wo-table th {
            background-color: <?= e($thBg) ?> !important;
            font-weight: 700;
            text-align: center;
            color: #0f172a;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .terms-list {
            padding-left: 20px;
            margin-top: 6px;
            margin-bottom: 18px;
        }

        .terms-list li {
            margin-bottom: 3px;
        }

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .no-print {
                display: none !important;
            }

            .a4-sheet {
                width: 100% !important;
                min-height: auto !important;
                padding: 0 !important;
                box-shadow: none !important;
                margin: 0 !important;
            }
        }
    </style>
</head>

<body>
    <!-- Top Screen Action Bar -->
    <div class="action-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('work-orders')) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> All Work Orders
            </a>
            <a href="<?= e(url('work-orders', ['edit' => $wo['id']])) ?>" class="btn btn-sm btn-outline-dark">
                <i class="bi bi-pencil me-1"></i> Edit Work Order
            </a>
            <a href="<?= e(url('settings', ['tab' => 'templates', 'form' => 'workorder'])) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-sliders me-1"></i> Template Settings
            </a>
        </div>
        <button type="button" class="btn btn-sm btn-primary fw-semibold px-3" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i> Print / Save as PDF
        </button>
    </div>

    <!-- Official A4 Work Order Sheet -->
    <div class="a4-sheet">
        <!-- Company Logo Banner -->
        <?php if ($logoDataUri !== ''): ?>
            <div style="text-align: <?= e($logoAlign) ?>; margin-bottom: 14px;">
                <img src="<?= $logoDataUri ?>" alt="<?= e($companyName) ?>" style="height: <?= $logoHeight ?>px; width: auto; object-fit: contain;">
            </div>
        <?php endif; ?>

        <!-- Recipient Block (Left) & Work Order Metadata (Right) -->
        <table style="width: 100%; border-collapse: collapse; margin-bottom: 16px;">
            <tr>
                <td style="width: 56%; vertical-align: top; padding-right: 12px;">
                    <div class="fw-bold">To:</div>
                    <?php if (!empty($wo['recipient_name'])): ?>
                        <div class="fw-bold"><?= e($wo['recipient_name']) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($wo['recipient_title'])): ?>
                        <div><?= e($wo['recipient_title']) ?></div>
                    <?php endif; ?>
                    <div class="fw-bold"><?= e($wo['vendor_company']) ?></div>
                    <?php if (!empty($wo['vendor_address'])): ?>
                        <div><?= nl2br(e($wo['vendor_address'])) ?></div>
                    <?php endif; ?>
                </td>
                <td style="width: 44%; vertical-align: top; text-align: right;">
                    <div style="margin-bottom: 4px;">
                        <strong>Work Order No:</strong> <?= e($wo['wo_number']) ?>
                    </div>
                    <div style="margin-bottom: 4px;">
                        <strong>Date:</strong> <?= e($formattedDate) ?>
                    </div>
                    <?php if (!empty($wo['reference_proposal'])): ?>
                        <div style="margin-bottom: 4px;">
                            <strong>Reference Proposal:</strong> <?= e($wo['reference_proposal']) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($wo['proposal_date'])): ?>
                        <div>
                            <strong>Proposal Date:</strong> <?= e($wo['proposal_date']) ?>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
        </table>

        <!-- Subject & Salutation -->
        <div class="fw-bold" style="color: <?= e($accentCol) ?>; margin-bottom: 10px;">
            Subject: <?= e($wo['subject']) ?>
        </div>

        <?php if (!empty($wo['salutation'])): ?>
            <div style="margin-bottom: 8px;"><?= e($wo['salutation']) ?></div>
        <?php endif; ?>

        <?php if (!empty($wo['intro_text'])): ?>
            <p style="margin-bottom: 10px; text-align: justify;">
                <?= nl2br(e($wo['intro_text'])) ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($wo['secondary_note'])): ?>
            <p style="margin-bottom: 10px; text-align: justify;">
                <?= nl2br(e($wo['secondary_note'])) ?>
            </p>
        <?php endif; ?>

        <!-- Line Items Schedule Table -->
        <table class="wo-table">
            <thead>
                <tr>
                    <th style="width: 8%;">S/N</th>
                    <th style="width: <?= $isPriced ? '46%' : '72%' ?>;"><?= e($wo['item_col_label'] ?: 'Descriptions Of Items') ?></th>
                    <th style="width: <?= $isPriced ? '14%' : '20%' ?>;">Quantity</th>
                    <?php if ($isPriced): ?>
                        <th style="width: 15%;">Unit Price</th>
                        <th style="width: 17%;">Amount in <?= e($currency) ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $it): ?>
                    <?php
                    $qNum = (float)($it['quantity'] ?? 1);
                    $qStr = rtrim(rtrim(number_format($qNum, 2, '.', ''), '0'), '.');
                    ?>
                    <tr>
                        <td class="text-center"><?= $idx + 1 ?></td>
                        <td style="text-align: <?= $isPriced ? 'center' : 'left' ?>;">
                            <?= nl2br(e($it['description'])) ?>
                        </td>
                        <td class="text-center text-nowrap">
                            <?= e($qStr . ' ' . ($it['unit_label'] ?? 'Unit')) ?>
                        </td>
                        <?php if ($isPriced): ?>
                            <td class="text-center text-nowrap">
                                <?= $it['unit_price'] !== null ? e((string)(int)round((float)$it['unit_price']) == (float)$it['unit_price'] ? (string)(int)round((float)$it['unit_price']) : number_format((float)$it['unit_price'], 2)) : '—' ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?= $it['line_total'] !== null ? e($formatMoney((float)$it['line_total'])) : '—' ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($isPriced): ?>
                <tfoot>
                    <tr>
                        <td colspan="4" class="text-end fw-bold">Total Amount <?= e($currency) ?>:</td>
                        <td class="text-end fw-bold text-nowrap"><?= e($formatMoney((float)$wo['total_amount'])) ?></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>

        <!-- Amount In Words (Priced Mode Only) -->
        <?php if ($isPriced && !empty($wo['amount_in_words'])): ?>
            <div class="fw-bold fst-italic" style="margin: 10px 0 14px 0;">
                In Words: <?= e($wo['amount_in_words']) ?>
            </div>
        <?php endif; ?>

        <!-- Terms & Conditions -->
        <?php if (!empty($termsLines)): ?>
            <div class="fw-bold text-decoration-underline" style="margin-top: 10px;">Terms &amp; Conditions:</div>
            <ol class="terms-list">
                <?php foreach ($termsLines as $line): ?>
                    <?php
                    $cleanLine = preg_replace('/^\d+[\.\)]\s*/', '', $line) ?? $line;
                    $colonPos  = strpos($cleanLine, ':');
                    ?>
                    <li>
                        <?php if ($colonPos !== false && $colonPos > 0 && $colonPos < 45): ?>
                            <strong><?= e(substr($cleanLine, 0, $colonPos + 1)) ?></strong><?= e(substr($cleanLine, $colonPos + 1)) ?>
                        <?php else: ?>
                            <?= e($cleanLine) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <!-- Authorized Signatory Footer -->
        <div style="margin-top: 22px;">
            <div style="margin-bottom: 14px;">Sincerely</div>
            <?php if (!empty($wo['signatory_name'])): ?>
                <div><?= e($wo['signatory_name']) ?></div>
            <?php endif; ?>
            <?php if (!empty($wo['signatory_title'])): ?>
                <div><?= e($wo['signatory_title']) ?></div>
            <?php endif; ?>
            <?php if (!empty($wo['signatory_phone'])): ?>
                <div><?= e($wo['signatory_phone']) ?></div>
            <?php endif; ?>
            <?php if (!empty($wo['signatory_email'])): ?>
                <div><?= e($wo['signatory_email']) ?></div>
            <?php endif; ?>
        </div>

        <?php if ($footerNote !== ''): ?>
            <div class="border-top mt-4 pt-2 text-center small text-secondary">
                <?= e($footerNote) ?>
            </div>
        <?php endif; ?>
    </div>
</body>

</html>