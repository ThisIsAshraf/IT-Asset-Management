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

$defaultGreeting = !empty($wo['recipient_name']) ? ('Dear ' . $wo['recipient_name'] . ',') : 'Dear Sir/Madam,';
$defaultMailBody = $defaultGreeting . "\n\n"
    . ($isPriced
        ? "Please find attached our official Work Order ({$wo['wo_number']}) issued to {$wo['vendor_company']}. Kindly acknowledge receipt and proceed with delivery as per the terms outlined in the attached document."
        : "Please find attached our official Work Order ({$wo['wo_number']}) detailing the requested IT hardware items. Kindly confirm your best final corporate quotation prior to delivery.")
    . "\n\nBest regards,\n"
    . (($wo['signatory_name'] ?? '') !== '' ? $wo['signatory_name'] : $companyName) . "\n"
    . $companyName;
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

        .wo-table thead {
            display: table-header-group;
        }

        .wo-table tfoot {
            display: table-row-group;
        }

        .wo-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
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

        .terms-heading {
            margin-top: 10px;
            page-break-after: avoid;
            break-after: avoid;
        }

        .terms-list {
            padding-left: 20px;
            margin-top: 6px;
            margin-bottom: 18px;
        }

        .terms-list li {
            margin-bottom: 3px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .sig-block {
            margin-top: 22px;
            page-break-inside: avoid;
            break-inside: avoid;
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
                <i class="bi bi-pencil me-1"></i> Edit
            </a>
            <a href="<?= e(url('settings', ['tab' => 'templates', 'form' => 'workorder'])) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-sliders me-1"></i> Template
            </a>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" data-bs-toggle="modal" data-bs-target="#printSendWoEmailModal">
                <i class="bi bi-envelope-paper me-1"></i> Email to Vendor (CC/BCC)
            </button>
            <a href="<?= e(url('work-order-pdf', ['id' => $wo['id']])) ?>" class="btn btn-sm btn-outline-dark fw-semibold">
                <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF
            </a>
            <button type="button" class="btn btn-sm btn-primary fw-semibold px-3" onclick="window.print()">
                <i class="bi bi-printer-fill me-1"></i> Print
            </button>
        </div>
    </div>

    <?php if ($msg = flash('success')): ?>
        <div class="alert alert-success no-print" style="max-width: 210mm; margin: 0 auto 12px auto;"><?= e($msg) ?></div>
    <?php endif; ?>
    <?php if ($msg = flash('danger')): ?>
        <div class="alert alert-danger no-print" style="max-width: 210mm; margin: 0 auto 12px auto;"><?= e($msg) ?></div>
    <?php endif; ?>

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
                                <?= $it['line_total'] !== null ? e(\App\Services\WorkOrderService::formatMoney((float)$it['line_total'], $currency)) : '—' ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($isPriced): ?>
                <tfoot>
                    <tr>
                        <td colspan="4" class="text-end fw-bold">Total Amount <?= e($currency) ?>:</td>
                        <td class="text-end fw-bold text-nowrap"><?= e(\App\Services\WorkOrderService::formatMoney((float)$wo['total_amount'], $currency)) ?></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>

        <!-- Amount In Words (Priced Mode Only) -->
        <?php if ($isPriced && !empty($wo['amount_in_words'])): ?>
            <div class="fw-bold fst-italic" style="margin: 10px 0 14px 0; page-break-inside: avoid; break-inside: avoid;">
                In Words: <?= e($wo['amount_in_words']) ?>
            </div>
        <?php endif; ?>

        <!-- Terms & Conditions -->
        <?php if (!empty($termsLines)): ?>
            <div class="fw-bold text-decoration-underline terms-heading">Terms &amp; Conditions:</div>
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
        <div class="sig-block">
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
            <div class="border-top mt-4 pt-2 text-center small text-secondary" style="page-break-inside: avoid; break-inside: avoid;">
                <?= e($footerNote) ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Modal: Send Work Order Email Directly from Print View -->
    <div class="modal fade no-print" id="printSendWoEmailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-envelope-paper text-primary me-2"></i>Email Work Order to Vendor
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post" action="<?= url('work-order-send-email') ?>" enctype="multipart/form-data">
                    <div class="modal-body">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$wo['id'] ?>">
                        <input type="hidden" name="return_to" value="print">

                        <div class="row g-2 mb-2">
                            <div class="col-12">
                                <label class="form-label fw-semibold small mb-1">To (Vendor Email Address) *</label>
                                <input type="text" class="form-control form-control-sm" name="to_email"
                                    value="<?= e($wo['vendor_email'] ?? '') ?>" placeholder="vendor@example.com" required>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small mb-1">CC (Optional)</label>
                                <input type="text" class="form-control form-control-sm" name="cc_emails"
                                    placeholder="manager@company.com, finance@company.com">
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label fw-semibold small mb-1">BCC (Optional)</label>
                                <input type="text" class="form-control form-control-sm" name="bcc_emails"
                                    placeholder="audit@company.com">
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-semibold small mb-1">Email Subject *</label>
                            <input type="text" class="form-control form-control-sm fw-semibold" name="email_subject"
                                value="<?= e($wo['wo_number'] . ' — ' . $wo['subject']) ?>" required>
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-semibold small mb-1">Email Message *</label>
                            <textarea class="form-control form-control-sm" name="email_body" rows="5" required><?= e($defaultMailBody) ?></textarea>
                        </div>

                        <div class="border rounded p-2.5 bg-light">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="attach_pdf" value="1" id="chkPrintAttachWoPdf" checked>
                                <label class="form-check-label small fw-semibold" for="chkPrintAttachWoPdf">
                                    Attach official A4 Work Order PDF (<span class="font-monospace"><?= e((preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$wo['wo_number']) ?: 'Work_Order') . '.pdf') ?></span>)
                                </label>
                            </div>

                            <div>
                                <label class="form-label fw-semibold small mb-1">
                                    <i class="bi bi-paperclip me-1"></i>Additional Attachments (Optional — Quotes, Specs, BOQ, etc.)
                                </label>
                                <input type="file" class="form-control form-control-sm" name="extra_attachments[]"
                                    multiple
                                    accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip"
                                    onchange="renderPrintSelectedFiles(this)">
                                <div class="form-text small">Hold <kbd>Ctrl</kbd> / <kbd>Cmd</kbd> to select multiple files (max 10 MB each).</div>
                                <div id="printSelectedFilesList" class="d-flex flex-wrap gap-1 mt-1"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary fw-semibold px-3">
                            <i class="bi bi-send-fill me-1"></i> Send Email Now
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function renderPrintSelectedFiles(input) {
            const list = document.getElementById('printSelectedFilesList');
            if (!list) return;
            list.innerHTML = '';
            if (!input.files || input.files.length === 0) return;
            Array.from(input.files).forEach(f => {
                const kb = Math.max(1, Math.round(f.size / 1024));
                const badge = document.createElement('span');
                badge.className = 'badge text-bg-secondary fw-normal';
                badge.textContent = f.name + ' (' + kb + ' KB)';
                list.appendChild(badge);
            });
        }
    </script>
</body>

</html>