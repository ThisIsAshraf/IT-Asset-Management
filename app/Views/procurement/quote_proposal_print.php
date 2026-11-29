<?php

/** @var array<string, mixed> $prop */
/** @var bool $isPdfMode */
$isPdfMode   = $isPdfMode ?? false;
$showLogo    = (string)setting('quote_prop_show_logo', '1') === '1';
$logoHeight  = max(24, min(120, (int)setting('quote_prop_logo_height', '52')));
$accentColor = (string)setting('quote_prop_accent_color', '#1e293b') ?: '#1e293b';
$groupBg     = (string)setting('quote_prop_group_bg', '#f8d7da') ?: '#f8d7da';
$docTitle    = trim((string)setting('quote_prop_title', 'VENDOR QUOTE COMPARISON & APPROVAL SHEET')) ?: 'VENDOR QUOTE COMPARISON & APPROVAL SHEET';
$sigLeft     = trim((string)setting('quote_prop_sig_left', 'Prepared By (IT Procurement)')) ?: 'Prepared By (IT Procurement)';
$sigRight    = trim((string)setting('quote_prop_sig_right', 'Approved By (Management / Director)')) ?: 'Approved By (Management / Director)';
$footerNote  = trim((string)setting('quote_prop_footer_note', 'Approved items authorize Work Order issuance and Accounts Requisition processing.'));

$logoDataUri = $showLogo ? \App\Services\RequisitionExpenseService::getLogoDataUri() : '';
$companyName = (string)setting('app_name', 'Noor Staffing Group');
$pLocalCurr  = strtoupper((string)($prop['local_currency'] ?? 'BDT'));
$pTargetCurr = strtoupper((string)($prop['target_currency'] ?? 'USD'));
$pSameCurr   = ($pLocalCurr === $pTargetCurr);
$grouped     = $prop['grouped_items'] ?? [];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title><?= e($prop['proposal_number']) ?> — <?= e($docTitle) ?></title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm 12mm;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            color: #111827;
            font-size: 8.5pt;
            margin: 0;
            padding: <?= $isPdfMode ? '0' : '16px' ?>;
            background: <?= $isPdfMode ? '#fff' : '#e2e8f0' ?>;
        }

        .sheet {
            width: 100%;
            max-width: 297mm;
            margin: 0 auto;
            background: #fff;
            <?= $isPdfMode ? '' : 'padding: 10mm; box-shadow: 0 8px 24px rgba(0,0,0,.15);' ?>
        }

        .toolbar {
            max-width: 297mm;
            margin: 0 auto 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .btn {
            padding: 6px 14px;
            font-size: 9pt;
            font-weight: 700;
            border-radius: 4px;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid <?= e($accentColor) ?>;
            display: inline-block;
        }

        .btn-primary {
            background: <?= e($accentColor) ?>;
            color: #fff;
        }

        .btn-back {
            background: #fff;
            color: #1e293b;
            border-color: #94a3b8;
        }

        @media print {
            .toolbar {
                display: none !important;
            }

            body {
                background: #fff;
                padding: 0;
            }

            .sheet {
                box-shadow: none;
                padding: 0;
            }
        }

        .hdr {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 3px solid <?= e($accentColor) ?>;
            margin-bottom: 10px;
        }

        .grp-bar {
            background: <?= e($groupBg) ?>;
            border: 1px solid #4b5563;
            border-bottom: none;
            font-weight: 800;
            padding: 5px 8px;
            font-size: 9pt;
            margin-top: 10px;
        }

        .cmp-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .cmp-tbl th,
        .cmp-tbl td {
            border: 1px solid #4b5563;
            padding: 5px 6px;
            font-size: 8pt;
            vertical-align: middle;
        }

        .cmp-tbl th {
            background: #f1f5f9;
            font-weight: 800;
        }

        .appr-row td {
            background: #dcfce7 !important;
            font-weight: 700;
        }

        .num {
            text-align: right;
            white-space: nowrap;
        }

        .sig-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
        }

        .sig-tbl td {
            width: 50%;
            text-align: center;
            padding: 0 30px;
        }

        .sig-line {
            border-top: 1px solid #111827;
            padding-top: 4px;
            font-weight: 700;
            font-size: 8.5pt;
        }

        .footer {
            margin-top: 14px;
            text-align: center;
            font-size: 7.5pt;
            color: #4b5563;
            border-top: 1px solid #cbd5e1;
            padding-top: 6px;
        }
    </style>
</head>

<body>
    <?php if (!$isPdfMode): ?>
        <div class="toolbar">
            <a href="<?= e(url('quote-proposals', ['id' => $prop['id']])) ?>" class="btn btn-back">&larr; Back to Quote Comparisons</a>
            <div style="display:flex; gap:8px;">
                <a href="<?= e(url('quote-proposal-pdf', ['id' => $prop['id']])) ?>" class="btn btn-back">Download PDF</a>
                <button type="button" onclick="window.print()" class="btn btn-primary">Print Comparison Sheet</button>
            </div>
        </div>
    <?php endif; ?>

    <div class="sheet">
        <table class="hdr">
            <tr>
                <td style="width: 30%; padding-bottom: 8px;">
                    <?php if ($showLogo && $logoDataUri !== ''): ?>
                        <img src="<?= $logoDataUri ?>" alt="Logo" style="max-height: <?= $logoHeight ?>px;">
                    <?php else: ?>
                        <strong style="font-size: 13pt; color: <?= e($accentColor) ?>;"><?= e(strtoupper($companyName)) ?></strong>
                    <?php endif; ?>
                </td>
                <td style="width: 70%; text-align: right; padding-bottom: 8px;">
                    <div style="font-size: 13pt; font-weight: 800; color: <?= e($accentColor) ?>;"><?= e($docTitle) ?></div>
                    <div style="font-size: 8.5pt; color: #475569;">
                        <strong><?= e($prop['title']) ?></strong> &middot; Ref: <strong><?= e($prop['proposal_number']) ?></strong>
                        &middot; Branch: <strong><?= e($prop['branch_code'] ?: 'HQ') ?></strong>
                    </div>
                </td>
            </tr>
        </table>

        <?php foreach ($grouped as $groupName => $rows): ?>
            <div class="grp-bar"><?= e($groupName) ?></div>
            <table class="cmp-tbl">
                <thead>
                    <tr>
                        <th style="width: 7%; text-align: center;">Status</th>
                        <th style="width: 17%; text-align: left;">Vendor</th>
                        <th style="width: 32%; text-align: left;">Model / Description</th>
                        <th style="width: 18%; text-align: left;">Key Specs</th>
                        <th style="width: 6%; text-align: center;">Qty</th>
                        <th style="width: 10%; text-align: right;">Total (<?= e($pLocalCurr) ?>)</th>
                        <?php if (!$pSameCurr): ?>
                            <th style="width: 10%; text-align: right;">Total (<?= e($pTargetCurr) ?>)</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <?php $isAppr = (int)$r['is_approved'] === 1; ?>
                        <tr class="<?= $isAppr ? 'appr-row' : '' ?>">
                            <td style="text-align: center;"><?= $isAppr ? 'APPROVED' : ((int)$r['is_recommended'] === 1 ? 'Rec.' : '—') ?></td>
                            <td><?= e($r['vendor_name']) ?></td>
                            <td><?= e($r['model_name']) ?></td>
                            <td><?= e($r['specs_summary'] ?? '—') ?></td>
                            <td style="text-align: center;"><?= rtrim(rtrim(number_format((float)$r['quantity'], 2), '0'), '.') ?></td>
                            <td class="num"><?= number_format((float)$r['total_local'], 2) ?></td>
                            <?php if (!$pSameCurr): ?>
                                <td class="num"><?= number_format((float)$r['total_hq'], 2) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>

        <div style="margin-top: 10px; text-align: right; font-size: 9.5pt; font-weight: 800;">
            Approved Selection Total: <?= e($pLocalCurr) ?> <?= number_format((float)$prop['approved_total_local'], 2) ?>
            <?php if (!$pSameCurr): ?>
                (<?= e($pTargetCurr) ?> <?= number_format((float)$prop['approved_total_hq'], 2) ?>)
            <?php endif; ?>
        </div>

        <table class="sig-tbl">
            <tr>
                <td>
                    <div style="height: 22px; font-style: italic; color: #334155;"><?= e($prop['requested_by']) ?></div>
                    <div class="sig-line"><?= e($sigLeft) ?></div>
                </td>
                <td>
                    <div style="height: 22px; font-style: italic; color: #15803d; font-weight: 700;">
                        <?= !empty($prop['approved_by_name']) ? e($prop['approved_by_name'] . ' (' . date('Y-m-d', strtotime((string)$prop['approved_at'])) . ')') : '' ?>
                    </div>
                    <div class="sig-line"><?= e($sigRight) ?></div>
                </td>
            </tr>
        </table>

        <?php if ($footerNote !== ''): ?>
            <div class="footer"><?= e($footerNote) ?></div>
        <?php endif; ?>
    </div>
</body>

</html>