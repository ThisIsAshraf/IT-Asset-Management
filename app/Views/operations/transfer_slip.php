<?php

/** @var array<string, mixed> $transfer */
/** @var string $companyName */
$t = $transfer;
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>Transfer Gate Pass #<?= (int)$t['id'] ?> &middot; <?= e($companyName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f1f5f9;
            padding: 24px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        .slip-sheet {
            max-width: 780px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 32px;
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }

            .slip-sheet {
                border: none;
                padding: 0;
                max-width: 100%;
            }
        }
    </style>
</head>

<body>
    <div class="slip-sheet">
        <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
            <div>
                <h4 class="fw-bold mb-1"><?= e($companyName) ?></h4>
                <div class="text-secondary small text-uppercase fw-semibold">IT Asset Movement &amp; Gate Pass Slip</div>
            </div>
            <div class="text-end">
                <div class="font-monospace fw-bold fs-5">TRF-<?= str_pad((string)$t['id'], 6, '0', STR_PAD_LEFT) ?></div>
                <div class="small text-secondary">Date: <?= e(format_dt($t['transfer_date'])) ?></div>
                <button type="button" class="btn btn-sm btn-primary mt-2 no-print" onclick="window.print()">Print Gate Pass</button>
            </div>
        </div>

        <h6 class="fw-bold text-uppercase small text-secondary mb-2">Hardware Details</h6>
        <table class="table table-bordered table-sm mb-4">
            <tr>
                <th class="bg-light" style="width: 28%;">Asset Tag</th>
                <td class="font-monospace fw-bold"><?= e($t['asset_tag']) ?></td>
                <th class="bg-light" style="width: 22%;">Category</th>
                <td><?= e($t['category_name'] ?? 'IT Equipment') ?></td>
            </tr>
            <tr>
                <th class="bg-light">Device Name</th>
                <td><?= e($t['asset_name']) ?></td>
                <th class="bg-light">Serial Number</th>
                <td class="font-monospace"><?= e($t['serial_number'] ?? 'N/A') ?></td>
            </tr>
            <tr>
                <th class="bg-light">Make / Model</th>
                <td colspan="3"><?= e(trim(($t['manufacturer'] ?? '') . ' ' . ($t['model'] ?? '')) ?: '—') ?></td>
            </tr>
        </table>

        <h6 class="fw-bold text-uppercase small text-secondary mb-2">Chain of Custody &amp; Routing</h6>
        <table class="table table-bordered table-sm mb-4">
            <thead class="table-light">
                <tr>
                    <th style="width: 50%;">Origin (Released From)</th>
                    <th style="width: 50%;">Destination (Transferred To)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <div class="fw-bold"><?= e($t['from_branch_name']) ?> (<?= e($t['from_code']) ?>)</div>
                        <div class="small text-secondary mt-1">
                            Custodian: <strong><?= e($t['from_emp'] ?? 'In Stock') ?></strong>
                            <?= !empty($t['from_emp_code']) ? '(' . e($t['from_emp_code']) . ')' : '' ?>
                        </div>
                    </td>
                    <td>
                        <div class="fw-bold"><?= e($t['to_branch_name']) ?> (<?= e($t['to_code']) ?>)</div>
                        <div class="small text-secondary mt-1">
                            Custodian: <strong><?= e($t['to_emp'] ?? 'In Stock') ?></strong>
                            <?= !empty($t['to_emp_code']) ? '(' . e($t['to_emp_code']) . ')' : '' ?>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td colspan="2">
                        <span class="small text-secondary">Authorization / Reason:</span>
                        <div class="fw-medium mt-1"><?= e($t['reason'] ?? 'Standard operational transfer') ?></div>
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="row g-4 mt-4 pt-3">
            <div class="col-4 text-center">
                <div class="border-top pt-2 small">
                    <strong><?= e($t['user_name']) ?></strong><br>
                    <span class="text-secondary">Authorized By (IT)</span>
                </div>
            </div>
            <div class="col-4 text-center">
                <div class="border-top pt-2 small">
                    <strong>&nbsp;</strong><br>
                    <span class="text-secondary">Dispatched / Security Sign</span>
                </div>
            </div>
            <div class="col-4 text-center">
                <div class="border-top pt-2 small">
                    <strong><?= e($t['to_emp'] ?? 'Receiving IT Store') ?></strong><br>
                    <span class="text-secondary">Received By &amp; Date</span>
                </div>
            </div>
        </div>
    </div>
</body>

</html>