<?php

/** @var array<string, mixed> $claim */
/** @var bool $isPdfMode */
$isPdfMode    = $isPdfMode ?? false;
$showLogo     = (string)setting('req_exp_show_logo', '1') === '1';
$logoHeight   = max(24, min(120, (int)setting('req_exp_logo_height', '54')));
$accentColor  = (string)setting('req_exp_accent_color', '#8b0000') ?: '#8b0000';
$sectionBg    = (string)setting('req_exp_section_bg', '#e5e7eb') ?: '#e5e7eb';
$totalBg      = (string)setting('req_exp_total_bg', '#f9e6e6') ?: '#f9e6e6';
$titlePrefix  = trim((string)setting('req_exp_exp_title', 'EXPENSE REIMBURSEMENT FORM')) ?: 'EXPENSE REIMBURSEMENT FORM';
$sig1Label    = trim((string)setting('req_exp_sig1_label', 'Requestor / Employee Signature & Date')) ?: 'Requestor / Employee Signature & Date';
$sig2Label    = trim((string)setting('req_exp_sig2_label', 'Manager Approval & Date')) ?: 'Manager Approval & Date';
$sig3Label    = trim((string)setting('req_exp_sig3_label', 'Accounts Verification & Date')) ?: 'Accounts Verification & Date';
$footerPolicy = trim((string)setting('req_exp_footer_note', 'Receipts & quotes required for all requisitions and expense claims'));

$logoDataUri  = $showLogo ? \App\Services\RequisitionExpenseService::getLogoDataUri() : '';
$companyName  = (string)setting('app_name', 'Noor Staffing Group');
$branchLabel  = !empty($claim['branch_code']) ? (strtoupper((string)$claim['branch_code']) . ' OFFICE') : 'GLOBAL OFFICE';
$localCurr    = strtoupper(trim((string)($claim['local_currency'] ?? ($claim['branch_currency'] ?? 'BDT')))) ?: 'BDT';
$targetCurr   = strtoupper(trim((string)($claim['target_currency'] ?? 'USD'))) ?: 'USD';
$isSameCurr   = ($localCurr === $targetCurr);
$items        = $claim['items'] ?? [];
$catTotals    = $claim['category_totals'] ?? [];
$savedFiles   = $claim['attachments'] ?? [];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title><?= e($claim['claim_number']) ?> — <?= e($titlePrefix) ?></title>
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
            border: 1px solid <?= e($accentColor) ?>;
            display: inline-block;
        }

        .btn-primary {
            background: <?= e($accentColor) ?>;
            color: #fff;
        }

        .btn-outline {
            background: #fff;
            color: <?= e($accentColor) ?>;
        }

        .btn-email {
            background: #0f172a;
            color: #fff;
            border-color: #0f172a;
        }

        .btn-back {
            background: #fff;
            color: #1e293b;
            border-color: #94a3b8;
        }

        @media print {

            .toolbar,
            .modal-backdrop {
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
            border-bottom: 3px solid <?= e($accentColor) ?>;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }

        .form-title {
            color: <?= e($accentColor) ?>;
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
            background: <?= e($sectionBg) ?>;
            border-left: 4px solid <?= e($accentColor) ?>;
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
            margin-bottom: 12px;
        }

        .items-tbl th {
            background: <?= e($sectionBg) ?>;
            border-top: 1px solid #9ca3af;
            border-bottom: 1.5px solid #4b5563;
            padding: 5px 5px;
            font-size: 8pt;
            font-weight: 800;
        }

        .items-tbl td {
            border-bottom: 1px solid #e5e7eb;
            padding: 5px 5px;
            font-size: 8pt;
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
            margin-top: 8px;
        }

        .cat-tbl,
        .totals-tbl {
            width: 100%;
            border-collapse: collapse;
        }

        .cat-tbl th,
        .totals-tbl th {
            background: <?= e($sectionBg) ?>;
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
            background: <?= e($totalBg) ?>;
            border-top: 2px solid <?= e($accentColor) ?>;
            border-bottom: 2px solid <?= e($accentColor) ?>;
            color: <?= e($accentColor) ?>;
            font-weight: 800;
            font-size: 9pt;
            padding: 6px;
            white-space: nowrap;
        }

        .sig-tbl {
            width: 100%;
            border-collapse: collapse;
            margin-top: 32px;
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
            margin-top: 14px;
            text-align: center;
            font-size: 7.5pt;
            color: #4b5563;
            border-bottom: 4px solid <?= e($accentColor) ?>;
            padding-bottom: 6px;
        }

        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            padding: 16px;
        }

        .modal-backdrop.open {
            display: flex;
        }

        .modal-card {
            background: #fff;
            width: 100%;
            max-width: 560px;
            border-radius: 8px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, .25);
            overflow: hidden;
            font-size: 9pt;
        }

        .modal-hd {
            background: <?= e($accentColor) ?>;
            color: #fff;
            padding: 10px 16px;
            font-weight: 700;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-bd {
            padding: 14px 16px;
        }

        .modal-ft {
            padding: 10px 16px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }

        .f-grp {
            margin-bottom: 10px;
        }

        .f-lbl {
            display: block;
            font-weight: 700;
            margin-bottom: 3px;
            font-size: 8.5pt;
        }

        .f-inp {
            width: 100%;
            box-sizing: border-box;
            padding: 6px 8px;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            font-size: 8.5pt;
            font-family: inherit;
        }

        .f-row {
            display: flex;
            gap: 8px;
        }

        .f-row>div {
            flex: 1;
        }
    </style>
</head>

<body>
    <?php if (!$isPdfMode): ?>
        <div class="toolbar">
            <a href="<?= e(url('requisitions-expenses', ['tab' => 'expenses'])) ?>" class="btn btn-back">&larr; Back to Requisitions &amp; Expenses</a>
            <div style="display:flex; gap:8px;">
                <button type="button" onclick="document.getElementById('emailExpModal').classList.add('open')" class="btn btn-email">Email Form (CC / BCC)</button>
                <a href="<?= e(url('expense-pdf', ['id' => $claim['id']])) ?>" class="btn btn-outline">Download PDF</a>
                <button type="button" onclick="window.print()" class="btn btn-primary">Print Reimbursement Form</button>
            </div>
        </div>
    <?php endif; ?>

    <div class="sheet">
        <table class="top-header">
            <tr>
                <td style="width: 35%; vertical-align: middle;">
                    <?php if ($showLogo && $logoDataUri !== ''): ?>
                        <img src="<?= $logoDataUri ?>" alt="Logo" style="max-height: <?= $logoHeight ?>px;">
                    <?php elseif ($showLogo): ?>
                        <div style="background:<?= e($accentColor) ?>; color:#fff; padding:8px 14px; display:inline-block; font-weight:800; border-radius:4px;"><?= e(strtoupper($companyName)) ?></div>
                    <?php endif; ?>
                </td>
                <td style="width: 65%; vertical-align: middle;">
                    <div class="form-title"><?= e($titlePrefix) ?> - <?= e($branchLabel) ?></div>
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
                <?php if (!$isSameCurr): ?>
                    <td style="padding-left: 14px;">Conversion Rate (<?= e($localCurr) ?> to <?= e($targetCurr) ?>):</td>
                    <td>
                        <div class="rate-box"><?= number_format((float)$claim['conversion_rate'], 2) ?></div>
                    </td>
                <?php else: ?>
                    <td style="padding-left: 14px;">Currency:</td>
                    <td class="meta-line"><?= e($targetCurr) ?></td>
                <?php endif; ?>
            </tr>
        </table>

        <div class="sec-bar">Itemized Expenses</div>
        <table class="items-tbl">
            <thead>
                <tr>
                    <th style="width: 12%; text-align: left;">Date</th>
                    <th style="width: <?= $isSameCurr ? '42%' : '30%' ?>; text-align: left;">Description</th>
                    <th style="width: 17%; text-align: left;">Category</th>
                    <th style="width: 6%; text-align: center;">Qty</th>
                    <th style="width: 11%; text-align: right;">Price / Qty</th>
                    <?php if (!$isSameCurr): ?>
                        <th style="width: 14%; text-align: right;">Total (<?= e($localCurr) ?>)</th>
                    <?php endif; ?>
                    <th style="width: 12%; text-align: right;">Total (<?= e($targetCurr) ?>)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><?= e($it['expense_date']) ?></td>
                        <td><?= e($it['description']) ?></td>
                        <td><?= e($it['category']) ?></td>
                        <td style="text-align: center;"><?= rtrim(rtrim(number_format((float)$it['quantity'], 2), '0'), '.') ?></td>
                        <td class="num"><?= number_format((float)$it['unit_price'], 2) ?></td>
                        <?php if (!$isSameCurr): ?>
                            <td class="num"><?= e($localCurr) ?> <?= number_format((float)$it['total_bdt'], 2) ?></td>
                        <?php endif; ?>
                        <td class="num"><?= e($targetCurr) ?> <?= number_format((float)$it['total_usd'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <table class="summary-wrap">
            <tr>
                <td style="width: 52%; vertical-align: top; padding-right: 16px;">
                    <table class="cat-tbl">
                        <thead>
                            <tr>
                                <th>SUMMARY BY CATEGORY (<?= e($targetCurr) ?>)</th>
                                <th style="text-align: right;"><?= e($targetCurr) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($catTotals as $catName => $catAmt): ?>
                                <tr>
                                    <td><?= e($catName) ?></td>
                                    <td class="num" style="font-weight: 700;"><?= e($targetCurr) ?> <?= number_format((float)$catAmt, 2) ?></td>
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
                                <?php if (!$isSameCurr): ?>
                                    <th style="text-align: right;"><?= e($localCurr) ?></th>
                                <?php endif; ?>
                                <th style="text-align: right;"><?= e($targetCurr) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Subtotal</td>
                                <?php if (!$isSameCurr): ?>
                                    <td class="num" style="font-weight: 700;"><?= e($localCurr) ?> <?= number_format((float)$claim['subtotal_bdt'], 2) ?></td>
                                <?php endif; ?>
                                <td class="num" style="font-weight: 700;"><?= e($targetCurr) ?> <?= number_format((float)$claim['subtotal_usd'], 2) ?></td>
                            </tr>
                            <tr>
                                <td>Less: Cash Advance</td>
                                <?php if (!$isSameCurr): ?>
                                    <td class="num"><?= e($localCurr) ?> <?= number_format((float)$claim['cash_advance_bdt'], 2) ?></td>
                                <?php endif; ?>
                                <td class="num"><?= e($targetCurr) ?> <?= number_format((float)$claim['cash_advance_usd'], 2) ?></td>
                            </tr>
                            <tr class="grand-box">
                                <td>TOTAL DUE</td>
                                <?php if (!$isSameCurr): ?>
                                    <td class="num"><?= e($localCurr) ?> <?= number_format((float)$claim['total_due_bdt'], 2) ?></td>
                                <?php endif; ?>
                                <td class="num"><?= e($targetCurr) ?> <?= number_format((float)$claim['total_due_usd'], 2) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>

        <table class="sig-tbl">
            <tr>
                <td>
                    <div class="sig-line"><?= e($sig1Label) ?></div>
                </td>
                <td>
                    <div class="sig-line"><?= e($sig2Label) ?></div>
                </td>
                <td>
                    <div class="sig-line"><?= e($sig3Label) ?></div>
                </td>
            </tr>
        </table>

        <div class="doc-footer">
            <?php if ($footerPolicy !== ''): ?>
                <em><?= e($companyName) ?> <?= e(ucwords(strtolower($branchLabel))) ?> &nbsp;|&nbsp; <?= e($footerPolicy) ?></em><br>
            <?php endif; ?>
            <strong><?= e(ucwords(strtolower($titlePrefix))) ?> | <?= e($companyName) ?> <?= e(ucwords(strtolower($branchLabel))) ?></strong>
        </div>
    </div>

    <?php if (!$isPdfMode): ?>
        <div class="modal-backdrop" id="emailExpModal" onclick="if(event.target===this)this.classList.remove('open')">
            <div class="modal-card">
                <div class="modal-hd">
                    <span>Email Expense Reimbursement Form — <?= e($claim['claim_number']) ?></span>
                    <button type="button" onclick="document.getElementById('emailExpModal').classList.remove('open')" style="background:none;border:none;color:#fff;font-size:14pt;cursor:pointer;">&times;</button>
                </div>
                <form method="post" action="<?= url('requisition-expense-send-email') ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_type" value="expense">
                    <input type="hidden" name="id" value="<?= (int)$claim['id'] ?>">
                    <input type="hidden" name="return_to" value="print">
                    <div class="modal-bd">
                        <div class="f-grp">
                            <label class="f-lbl">To (Accounts / Manager Email) *</label>
                            <input type="text" class="f-inp" name="to_email" placeholder="accounts@company.com (comma-separated for multiple)" required>
                        </div>
                        <div class="f-row f-grp">
                            <div>
                                <label class="f-lbl">CC (Optional)</label>
                                <input type="text" class="f-inp" name="cc_emails" placeholder="manager@company.com">
                            </div>
                            <div>
                                <label class="f-lbl">BCC (Optional)</label>
                                <input type="text" class="f-inp" name="bcc_emails" placeholder="audit@company.com">
                            </div>
                        </div>
                        <div class="f-grp">
                            <label class="f-lbl">Subject *</label>
                            <input type="text" class="f-inp" name="email_subject" value="<?= e($claim['claim_number'] . ' — Expense Reimbursement (' . $branchLabel . ')') ?>" required>
                        </div>
                        <div class="f-grp">
                            <label class="f-lbl">Message *</label>
                            <textarea class="f-inp" name="email_body" rows="4" required><?= e("Hello,\n\nPlease find attached Expense Reimbursement Form {$claim['claim_number']} ({$branchLabel}) submitted by {$claim['employee_name']} along with supporting receipts.\n\nBest regards,\n{$claim['employee_name']}") ?></textarea>
                        </div>
                        <div class="f-grp">
                            <label style="display:flex;align-items:center;gap:6px;font-weight:600;margin-bottom:4px;">
                                <input type="checkbox" name="attach_pdf" value="1" checked> Attach A4 Expense Claim PDF (<?= e($claim['claim_number']) ?>.pdf)
                            </label>
                            <?php if (!empty($savedFiles)): ?>
                                <label style="display:flex;align-items:center;gap:6px;font-weight:600;margin-bottom:4px;">
                                    <input type="checkbox" name="attach_saved_files" value="1" checked> Include <?= count($savedFiles) ?> uploaded receipt file(s)
                                </label>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="f-lbl">Additional Attachments (Optional — Extra Receipts / Bills)</label>
                            <input type="file" class="f-inp" name="extra_attachments[]" multiple accept=".pdf,.png,.jpg,.jpeg,.webp,.doc,.docx,.xls,.xlsx,.csv,.zip">
                        </div>
                    </div>
                    <div class="modal-ft">
                        <button type="button" class="btn btn-back" onclick="document.getElementById('emailExpModal').classList.remove('open')">Cancel</button>
                        <button type="submit" class="btn btn-primary">Send Email</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</body>

</html>