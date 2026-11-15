<?php

use App\Auth;

/** @var array<string, mixed> $emp */
/** @var array<int, array<string, mixed>> $returns */
/** @var bool $hasLogoFile */
/** @var string $appLogo */
/** @var int $logoHeight */
/** @var string $companyHeader */
/** @var string $certTitle */
/** @var string $accentColor */
/** @var string $tableHeaderBg */
/** @var string $statement */
/** @var string $leftSigLabel */
/** @var string $rightSigLabel */
/** @var string $footerNote */
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($certTitle) ?> — <?= e($emp['name']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f8fafc;
            color: #111;
            font-family: Helvetica, Arial, sans-serif;
            padding: 20px;
        }

        .cert-shell {
            max-width: 880px;
            margin: 0 auto;
        }

        .border-box {
            background: #fff;
            border: 2px solid <?= e($accentColor) ?>;
            padding: 28px;
        }

        .cert-title-main {
            color: <?= e($accentColor) ?>;
        }

        .cert-table thead th {
            background-color: <?= e($tableHeaderBg) ?> !important;
            color: #111;
        }

        @media (max-width: 576px) {
            body {
                padding: 10px;
            }

            .border-box {
                padding: 16px;
            }
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: #fff;
                padding: 0;
            }

            .cert-shell {
                max-width: 100%;
            }

            .border-box {
                padding: 24px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>
    <div class="cert-shell">
        <div class="no-print mb-3 d-flex flex-wrap gap-2 justify-content-between align-items-center">
            <div class="d-flex gap-2">
                <button class="btn btn-primary" onclick="window.print()">Print Certificate</button>
                <?php if (($_SESSION['user']['role'] ?? '') === 'Super Admin'): ?>
                    <a class="btn btn-outline-secondary" href="<?= url('settings', ['tab' => 'templates']) ?>">Customize Template</a>
                <?php endif; ?>
            </div>
            <button class="btn btn-outline-secondary" onclick="window.close()">Close</button>
        </div>

        <div class="border-box">
            <div class="text-center mb-4 pb-3 border-bottom" style="border-color: <?= e($accentColor) ?> !important;">
                <?php if ($hasLogoFile): ?>
                    <div class="mb-2">
                        <img src="<?= e(ltrim($appLogo, '/')) ?>" alt="Company Logo" style="max-height: <?= $logoHeight ?>px; max-width: 240px; object-fit: contain;">
                    </div>
                <?php endif; ?>
                <h2 class="fw-bold mb-1 cert-title-main"><?= e($companyHeader) ?></h2>
                <h5 class="text-secondary text-uppercase mb-0" style="letter-spacing: 0.05em; font-size: 1rem;"><?= e($certTitle) ?></h5>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6">
                    <div><strong>Employee Name:</strong> <?= e($emp['name']) ?></div>
                    <div><strong>Employee Code:</strong> <span class="font-monospace"><?= e($emp['employee_code']) ?></span></div>
                    <div><strong>Designation:</strong> <?= e($emp['job_title'] ?? 'Staff') ?></div>
                </div>
                <div class="col-12 col-sm-6 text-sm-end">
                    <div><strong>Branch:</strong> <?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</div>
                    <div><strong>Department:</strong> <?= e($emp['department_name'] ?? '—') ?></div>
                    <div><strong>Clearance Date:</strong> <?= e(format_dt(date('Y-m-d'), false)) ?></div>
                </div>
            </div>

            <p style="line-height: 1.6;"><?= nl2br(e($statement)) ?></p>

            <div class="table-responsive mb-4">
                <table class="table table-bordered cert-table mb-0">
                    <thead>
                        <tr>
                            <th>Asset ID</th>
                            <th>Description</th>
                            <th>Serial Number</th>
                            <th>Return Date</th>
                            <th>Condition</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($returns)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary">No recorded company devices were assigned to this employee.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($returns as $r): ?>
                            <tr>
                                <td class="font-monospace fw-bold text-nowrap"><?= e($r['asset_tag']) ?></td>
                                <td><?= e($r['asset_name']) ?> (<?= e($r['category_name']) ?>)</td>
                                <td class="font-monospace"><?= e($r['serial_number'] ?? '—') ?></td>
                                <td class="text-nowrap"><?= !empty($r['returned_at']) ? e(format_dt($r['returned_at'])) : 'Handed over' ?></td>
                                <td><?= ucfirst(e($r['condition_in'] ?? 'Good')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="row g-4 mt-4 pt-4">
                <div class="col-12 col-sm-6 text-center">
                    <div style="border-bottom: 1px solid #000; width: 80%; margin: 28px auto 8px auto;"></div>
                    <strong><?= e($leftSigLabel) ?></strong>
                    <div class="small text-secondary"><?= e(Auth::user()['name'] ?? '') ?></div>
                </div>
                <div class="col-12 col-sm-6 text-center">
                    <div style="border-bottom: 1px solid #000; width: 80%; margin: 28px auto 8px auto;"></div>
                    <strong><?= e($rightSigLabel) ?></strong>
                    <div class="small text-secondary"><?= e($emp['name']) ?></div>
                </div>
            </div>

            <?php if ($footerNote !== ''): ?>
                <div class="mt-4 pt-3 border-top text-center small text-secondary">
                    <?= e($footerNote) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>

</html>