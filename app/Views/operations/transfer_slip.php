<?php

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;

/** @var array<string, mixed> $transfer */
/** @var string $companyName */
$t = $transfer;

$showLogo     = (string)setting('gatepass_show_logo', '1') === '1';
$showQr       = (string)setting('gatepass_show_qr', '1') === '1';
$logoHeight   = max(24, min(140, (int)setting('gatepass_logo_height', '52')));
$orgHeader    = trim((string)setting('gatepass_company_header', 'NOOR STAFFING GROUP')) ?: strtoupper($companyName);
$docTitle     = trim((string)setting('gatepass_title', 'IT ASSET MOVEMENT & GATE PASS SLIP'));
$refPrefix    = trim((string)setting('gatepass_ref_prefix', 'TRF')) ?: 'TRF';
$accentColor  = trim((string)setting('gatepass_accent_color', '#1e293b')) ?: '#1e293b';
$thBg         = trim((string)setting('gatepass_table_header_bg', '#f1f5f9')) ?: '#f1f5f9';
$statement    = trim((string)setting('gatepass_statement', \App\Controllers\SettingsController::DEFAULT_GATEPASS_STATEMENT));
$sig1Label    = trim((string)setting('gatepass_sig1_label', 'Authorized By (IT)'));
$sig2Label    = trim((string)setting('gatepass_sig2_label', 'Dispatched / Security'));
$sig3Label    = trim((string)setting('gatepass_sig3_label', 'Received By & Date'));
$footerNote   = trim((string)setting('gatepass_footer_note', ''));

// Embed company logo as base64 Data URI so browser print/PDF always renders cleanly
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

// Generate verification QR code pointing to the asset record
$qrDataUri = '';
if ($showQr && !empty($t['asset_id'])) {
    try {
        $qrPayload = APP_URL . '/?page=asset&id=' . (int)$t['asset_id'];
        $qrResult  = Builder::create()
            ->writer(new PngWriter())
            ->data($qrPayload)
            ->size(130)
            ->margin(1)
            ->build();
        $qrDataUri = 'data:image/png;base64,' . base64_encode($qrResult->getString());
    } catch (\Throwable) {
        $qrDataUri = '';
    }
}

$isInterBranch = (($t['from_code'] ?? '') !== ($t['to_code'] ?? ''));
$slipRef       = $refPrefix . '-' . str_pad((string)$t['id'], 6, '0', STR_PAD_LEFT);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($slipRef) ?> &middot; <?= e($orgHeader) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm;
        }

        body {
            background: #e2e8f0;
            padding: 24px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #0f172a;
        }

        .toolbar-bar {
            max-width: 820px;
            margin: 0 auto 16px auto;
            background: #ffffff;
            border-radius: 8px;
            padding: 12px 18px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .slip-sheet {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-top: 6px solid <?= e($accentColor) ?>;
            border-radius: 6px;
            padding: 34px 38px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .slip-th {
            background-color: <?= e($thBg) ?> !important;
            color: #1e293b !important;
            font-weight: 700;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .section-heading {
            color: <?= e($accentColor) ?>;
            font-size: 0.78rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 1.5px solid <?= e($accentColor) ?>;
            padding-bottom: 4px;
            margin-bottom: 10px;
        }

        .sig-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 12px;
            height: 118px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background: #f8fafc;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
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

            .slip-sheet {
                box-shadow: none !important;
                border-left: none !important;
                border-right: none !important;
                border-bottom: none !important;
                border-radius: 0 !important;
                padding: 10px 0 0 0 !important;
                max-width: 100% !important;
            }
        }
    </style>
</head>

<body>
    <!-- Top Screen Action Bar -->
    <div class="toolbar-bar d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
        <div class="d-flex align-items-center gap-2">
            <a href="<?= e(url('transfers')) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back to Transfers
            </a>
            <a href="<?= e(url('settings', ['tab' => 'templates'])) ?>" class="btn btn-sm btn-outline-dark">
                <i class="bi bi-sliders me-1"></i> Customize Gate Pass Template
            </a>
        </div>
        <button type="button" class="btn btn-sm btn-primary fw-semibold px-3" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i> Print Gate Pass Slip
        </button>
    </div>

    <!-- Printable Gate Pass Document -->
    <div class="slip-sheet">
        <!-- Header with Logo, Org Title, Ref & Verification QR -->
        <div class="d-flex justify-content-between align-items-start gap-3 pb-3 mb-3 border-bottom">
            <div class="d-flex align-items-center gap-3">
                <?php if ($logoDataUri !== ''): ?>
                    <img src="<?= $logoDataUri ?>" alt="<?= e($orgHeader) ?>" style="height: <?= $logoHeight ?>px; width: auto; object-fit: contain;">
                <?php endif; ?>
                <div>
                    <div class="fw-bold fs-5" style="color: <?= e($accentColor) ?>; letter-spacing: 0.02em;">
                        <?= e($orgHeader) ?>
                    </div>
                    <div class="fw-extrabold text-dark" style="font-size: 0.95rem; letter-spacing: 0.03em;">
                        <?= e($docTitle) ?>
                    </div>
                    <div class="mt-1">
                        <span class="badge <?= $isInterBranch ? 'text-bg-primary' : 'text-bg-dark' ?>">
                            <?= $isInterBranch ? 'INTER-BRANCH RELOCATION' : 'CUSTODY / INTERNAL TRANSFER' ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3 text-end">
                <div>
                    <div class="small text-secondary text-uppercase fw-semibold">Pass Reference</div>
                    <div class="font-monospace fw-bold fs-5" style="color: <?= e($accentColor) ?>;"><?= e($slipRef) ?></div>
                    <div class="small text-secondary mt-1">Issued: <strong><?= e(format_dt($t['transfer_date'])) ?></strong></div>
                </div>
                <?php if ($qrDataUri !== ''): ?>
                    <div class="border rounded p-1 bg-white">
                        <img src="<?= $qrDataUri ?>" alt="Verify Asset QR" style="width: 68px; height: 68px; display: block;">
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Authorization Statement -->
        <?php if ($statement !== ''): ?>
            <p class="small text-secondary mb-4" style="line-height: 1.5;">
                <?= e($statement) ?>
            </p>
        <?php endif; ?>

        <!-- Section 1: Hardware Details -->
        <div class="section-heading">1. Equipment &amp; Asset Identification</div>
        <table class="table table-bordered table-sm align-middle mb-4">
            <tbody>
                <tr>
                    <td class="slip-th" style="width: 24%;">Asset Tag</td>
                    <td class="font-monospace fw-bold fs-6" style="width: 26%;"><?= e($t['asset_tag']) ?></td>
                    <td class="slip-th" style="width: 24%;">Hardware Category</td>
                    <td style="width: 26%;"><?= e($t['category_name'] ?? 'IT Equipment') ?></td>
                </tr>
                <tr>
                    <td class="slip-th">Device / Model Name</td>
                    <td class="fw-semibold"><?= e($t['asset_name']) ?></td>
                    <td class="slip-th">Serial Number</td>
                    <td class="font-monospace"><?= e($t['serial_number'] ?: 'N/A') ?></td>
                </tr>
                <tr>
                    <td class="slip-th">Manufacturer / Spec</td>
                    <td><?= e(trim(($t['manufacturer'] ?? '') . ' ' . ($t['model'] ?? '')) ?: '—') ?></td>
                    <td class="slip-th">Legacy Asset Tag</td>
                    <td class="font-monospace"><?= e($t['previous_asset_tag'] ?: '—') ?></td>
                </tr>
            </tbody>
        </table>

        <!-- Section 2: Routing & Chain of Custody -->
        <div class="section-heading">2. Origin, Destination &amp; Chain of Custody</div>
        <table class="table table-bordered table-sm align-middle mb-4">
            <thead>
                <tr>
                    <th class="slip-th" style="width: 50%;">Released From (Origin)</th>
                    <th class="slip-th" style="width: 50%;">Transferred To (Destination)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="p-2.5">
                        <div class="small text-secondary">Branch / Office Location</div>
                        <div class="fw-bold fs-6"><?= e($t['from_branch_name']) ?> <span class="badge text-bg-light border font-monospace"><?= e($t['from_code']) ?></span></div>
                        <div class="small text-secondary mt-2">Released Custodian</div>
                        <div class="fw-semibold">
                            <?= e($t['from_emp'] ?? 'IT Stock Pool (Unassigned)') ?>
                            <?php if (!empty($t['from_emp_code'])): ?>
                                <span class="font-monospace text-secondary">(<?= e($t['from_emp_code']) ?>)</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="p-2.5">
                        <div class="small text-secondary">Branch / Office Location</div>
                        <div class="fw-bold fs-6"><?= e($t['to_branch_name']) ?> <span class="badge text-bg-dark font-monospace"><?= e($t['to_code']) ?></span></div>
                        <div class="small text-secondary mt-2">Receiving Custodian</div>
                        <div class="fw-semibold">
                            <?= e($t['to_emp'] ?? 'IT Stock Pool (Unassigned)') ?>
                            <?php if (!empty($t['to_emp_code'])): ?>
                                <span class="font-monospace text-secondary">(<?= e($t['to_emp_code']) ?>)</span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="2" class="p-2.5">
                        <div class="small text-secondary">Transfer Purpose / Authorization Notes</div>
                        <div class="fw-semibold mt-0.5"><?= e($t['reason'] ?: 'Standard operational hardware transfer') ?></div>
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- Section 3: Sign-off & Security Clearance -->
        <div class="section-heading">3. Authorization &amp; Gate Verification Signatures</div>
        <div class="row g-3 mb-4">
            <div class="col-4">
                <div class="sig-box">
                    <div class="small text-secondary">Issued By: <strong class="text-dark"><?= e($t['user_name']) ?></strong></div>
                    <div class="border-top border-secondary pt-1.5 text-center small fw-semibold">
                        <?= e($sig1Label) ?>
                    </div>
                </div>
            </div>
            <div class="col-4">
                <div class="sig-box">
                    <div class="small text-secondary">Gate / Carrier Check:</div>
                    <div class="border-top border-secondary pt-1.5 text-center small fw-semibold">
                        <?= e($sig2Label) ?>
                    </div>
                </div>
            </div>
            <div class="col-4">
                <div class="sig-box">
                    <div class="small text-secondary">Recipient: <strong class="text-dark"><?= e($t['to_emp'] ?? 'IT Store') ?></strong></div>
                    <div class="border-top border-secondary pt-1.5 text-center small fw-semibold">
                        <?= e($sig3Label) ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer Notice -->
        <div class="border-top pt-2 d-flex justify-content-between align-items-center small text-secondary">
            <span><?= e($footerNote) ?></span>
            <span class="font-monospace"><?= e($slipRef) ?></span>
        </div>
    </div>
</body>

</html>