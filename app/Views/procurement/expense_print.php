<?php

/** @var array<string, mixed> $claim */
/** @var bool $isPdfMode */
$isPdfMode    = $isPdfMode ?? false;
$logoDataUri  = \App\Services\RequisitionExpenseService::getLogoDataUri();
$companyName  = (string)setting('app_name', 'Noor Staffing Group');
$branchLabel  = !empty($claim['branch_code']) ? (strtoupper((string)$claim['branch_code']) . ' OFFICE') : 'GLOBAL OFFICE';
$items        = $claim['items'] ?? [];
$catTotals    = $claim['category_totals'] ?? [];
$minRows      = max(14, count($items));
$localCurr  = strtoupper(trim((string)($req['local_currency'] ?? ($req['branch_currency'] ?? 'BDT')))) ?: 'BDT'; // use $claim in expense_print.php
$isUsdOnly  = ($localCurr === 'USD');
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title><?= e($claim['claim_number']) ?> — Expense Reimbursement Form</title>
    <style>
        @page {
            size: A4 portrait;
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
            max-width: 210mm;
            margin: 0 auto;
            background: #fff;
            <?= $isPdfMode ? '' : 'padding: 12mm; box-shadow: 0 8px 24px rgba(0,0,0,.15);' ?>
        }

        .toolbar {
            max-width: 210mm;
            margin: 0 auto 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }

        .btn {
            padding: 6px 14px;
            font-size: 9pt;
            font-weight: 700;
            border-radius: 4px;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #8b0000;
            display: inline-block;
        }

        .btn-primary {
            background: #8b0000;
            color: #fff;
        }

        .btn-outline {
            background: #fff;
            color: #8b0000;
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

        .top-header {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 3px solid #8b0000;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }

        .form-title {
            color: #8b0000;
            font-size: 15pt;
            font-weight: 800;
            text-align: right;
            letter-spacing: 0.3px;
        }

        .form-sub {
            color: #64748b;
            font-style: italic;
            font-size: 8pt;
            text-align: right;
        }

        .sec-bar {
            background: #e5e7eb;
            border-left: 4px solid #8b0000;
            font-weight: 800;
            font-size: 8.5pt;
            padding: 4px 8px;
            color: #1e293b;
            margin: 8px 0 4px;
            text-transform: uppercase;
        }

        .meta-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .meta-tbl td {
            padding: 3px 6px;
            font-size: 8.5pt;
        }

        .meta-line {
            border-bottom: 1px solid #9ca3af;
            font-weight: 600;
        }

        .rate-box {
            border: 1px solid #6b7280;
            padding: 3px 8px;
            font-weight: 700;
            text-align: right;
            background: #fff;
        }

        .items-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .items-tbl th {
            background: #e5e7eb;
            border-top: 1px solid #9ca3af;
            border-bottom: 1.5px solid #4b5563;
            padding: 5px 5px;
            font-size: 8pt;
            font-weight: 800;
        }

        .items-tbl td {
            border-bottom: 1px solid #e5e7eb;
            padding: 4px 5px;
            font-size: 8pt;
            height: 15px;
        }

        .items-tbl tr:nth-child(even) td {
            background: #f9fafb;
        }

        .num {
            text-align: right;
            white-space: nowrap;
        }

        .summary-wrap {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        .cat-tbl,
        .totals-tbl {
            width: 100%;
            border-collapse: collapse;
        }

        .cat-tbl th,
        .totals-tbl th {
            background: #e5e7eb;
            padding: 4px 6px;
            font-size: 8pt;
            text-align: left;
            border-bottom: 1px solid #6b7280;
        }

        .cat-tbl td,
        .totals-tbl td {
            padding: 4px 6px;
            border-bottom: 1px solid #d1d5db;
            font-size: 8pt;
        }

        .grand-box td {
            background: #f9e6e6;
            border-top: 2px solid #8b0000;
            border-bottom: 2px solid #8b0000;
            color: #8b0000;
            font-weight: 800;
            font-size: 9pt;
            padding: 6px;
            white-space: nowrap;
        }

        .sig-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
        }

        .sig-tbl td {
            width: 33.3%;
            text-align: center;
            padding: 0 12px;
        }

        .sig-line {
            border-top: 1px solid #374151;
            padding-top: 4px;
            font-weight: 700;
            font-size: 8pt;
        }

        .doc-footer {
            margin-top: 12px;
            text-align: center;
            font-size: 7.5pt;
            color: #4b5563;
            border-bottom: 4px solid #8b0000;
            padding-bottom: 6px;
        }
    </style>
</head>

<body>
    <?php if (!$isPdfMode): ?>
        <div class="toolbar">
            <a href="<?= e(url('requisitions-expenses', ['tab' => 'expenses'])) ?>" class="btn btn-back">&larr; Back to Requisitions &amp; Expenses</a>
            <div>
                <a href="<?= e(url('expense-pdf', ['id' => $claim['id']])) ?>" class="btn btn-outline">Download PDF</a>
                <button type="button" onclick="window.print()" class="btn btn-primary">Print Reimbursement Form</button>
            </div>
        </div>
    <?php endif; ?>

    <div class="sheet">
        <table class="top-header">
            <tr>
                <td style="width: 35%; vertical-align: middle;">
                    <?php if ($logoDataUri !== ''): ?>
                        <img src="<?= $logoDataUri ?>" alt="Logo" style="max-height: 54px;">
                    <?php else: ?>
                        <div style="background:#8b0000; color:#fff; padding:8px 14px; display:inline-block; font-weight:800; border-radius:4px;"><?= e(strtoupper($companyName)) ?></div>
                    <?php endif; ?>
                </td>
                <td style="width: 65%; vertical-align: middle;">
                    <div class="form-title">EXPENSE REIMBURSEMENT FORM - <?= e($branchLabel) ?></div>
                    <div class="form-sub">Ref: <?= e($claim['claim_number']) ?> &middot; Please attach all receipts to this form</div>
                </td>
            </tr>
        </table>

        <div class="sec-bar">Employee &amp; Period Details</div>
        <table class="meta-tbl">
            <tr>
                <td style="width: 17%;">Employee Name</td>
                <td style="width: 33%;" class="meta-line"><?= e($claim['employee_name']) ?></td>
                <td style="width: 22%; padding-left: 14px;">Period From</td>
                <td style="width: 28%;" class="meta-line"><?= e($claim['period_from'] ?? '') ?></td>
            </tr>
            <tr>
                <td>Manager Name</td>
                <td class="meta-line"><?= e($claim['manager_name'] ?? '') ?></td>
                <td style="padding-left: 14px;">Period To</td>
                <td class="meta-line"><?= e($claim['period_to'] ?? '') ?></td>
            </tr>
            <tr>
                <td>Department</td>
                <td class="meta-line"><?= e($claim['department_name'] ?? '') ?></td>
                <td style="padding-left: 14px;">Date Submitted</td>
                <td class="meta-line"><?= e($claim['submitted_date']) ?></td>
            </tr>
            <tr>
                <td>Business Purpose</td>
                <td class="meta-line"><?= e($claim['business_purpose'] ?? '') ?></td>
                <td style="padding-left: 14px;">Conversion Rate (BDT to USD):</td>
                <td>
                    <div class="rate-box"><?= number_format((float)$claim['conversion_rate'], 2) ?></div>
                </td>
            </tr>
        </table>

        <div class="sec-bar">Itemized Expenses</div>
        <table class="items-tbl">
            <thead>
                <tr>
                    <th style="width: 11%; text-align: left;">Date</th>
                    <th style="width: 30%; text-align: left;">Description</th>
                    <th style="width: 16%; text-align: left;">Category</th>
                    <th style="width: 6%; text-align: center;">Qty</th>
                    <th style="width: 11%; text-align: right;">Price / Qty</th>
                    <th style="width: 14%; text-align: right;">Total (BDT)</th>
                    <th style="width: 12%; text-align: right;">Total (USD)</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 0; $i < $minRows; $i++): ?>
                    <?php $it = $items[$i] ?? null; ?>
                    <tr>
                        <td><?= $it ? e($it['expense_date']) : '&nbsp;' ?></td>
                        <td><?= $it ? e($it['description']) : '' ?></td>
                        <td><?= $it ? e($it['category']) : '' ?></td>
                        <td style="text-align: center;"><?= $it ? rtrim(rtrim(number_format((float)$it['quantity'], 2), '0'), '.') : '' ?></td>
                        <td class="num"><?= $it ? number_format((float)$it['unit_price'], 2) : '' ?></td>
                        <td class="num"><?= $it ? 'BDT ' . number_format((float)$it['total_bdt'], 2) : '' ?></td>
                        <td class="num"><?= $it ? '$ ' . number_format((float)$it['total_usd'], 2) : '' ?></td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <table class="summary-wrap">
            <tr>
                <td style="width: 52%; vertical-align: top; padding-right: 16px;">
                    <table class="cat-tbl">
                        <thead>
                            <tr>
                                <th>SUMMARY BY CATEGORY (USD)</th>
                                <th style="text-align: right;">USD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($catTotals as $catName => $catUsd): ?>
                                <tr>
                                    <td><?= e($catName) ?></td>
                                    <td class="num" style="font-weight: 700;">$ <?= number_format((float)$catUsd, 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </td>
                <td style="width: 48%; vertical-align: top;">
                    <table class="totals-tbl">
                        <thead>
                            <tr>
                                <th>TOTALS</th>
                                <th style="text-align: right;">BDT</th>
                                <th style="text-align: right;">USD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Subtotal</td>
                                <td class="num" style="font-weight: 700;">BDT <?= number_format((float)$claim['subtotal_bdt'], 2) ?></td>
                                <td class="num" style="font-weight: 700;">$ <?= number_format((float)$claim['subtotal_usd'], 2) ?></td>
                            </tr>
                            <tr>
                                <td>Less: Cash Advance</td>
                                <td class="num">BDT <?= number_format((float)$claim['cash_advance_bdt'], 2) ?></td>
                                <td class="num">$ <?= number_format((float)$claim['cash_advance_usd'], 2) ?></td>
                            </tr>
                            <tr class="grand-box">
                                <td>TOTAL DUE</td>
                                <td class="num">BDT <?= number_format((float)$claim['total_due_bdt'], 2) ?></td>
                                <td class="num">$ <?= number_format((float)$claim['total_due_usd'], 2) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>

        <table class="sig-tbl">
            <tr>
                <td>
                    <div class="sig-line">Employee Signature &amp; Date</div>
                </td>
                <td>
                    <div class="sig-line">Manager Approval &amp; Date</div>
                </td>
                <td>
                    <div class="sig-line">Accounts Verification &amp; Date</div>
                </td>
            </tr>
        </table>

        <div class="doc-footer">
            <em><?= e($companyName) ?> <?= e(ucwords(strtolower($branchLabel))) ?> &nbsp;|&nbsp; Receipts required for all expenses</em>
        </div>
    </div>
</body>

</html>