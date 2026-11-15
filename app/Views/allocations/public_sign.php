<?php

/** @var array<string, mixed> $record */
/** @var array<string, mixed> $payload */
/** @var string $declaration */
/** @var string $appName */
$record      = $record ?? [];
$payload     = $payload ?? [];
$declaration = $declaration ?? '';
$appName     = $appName ?? 'Noor Staffing Group';
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign IT Equipment Allocation Form — <?= e($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">
    <div class="container py-5" style="max-width: 780px;">
        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold"><?= e($appName) ?> — IT Equipment Handover</h5>
                <span class="badge <?= $record['status'] === 'signed' ? 'bg-success' : 'bg-warning text-dark' ?>">
                    <?= strtoupper(e($record['status'])) ?>
                </span>
            </div>
            <div class="card-body p-4">
                <?php if ($msg = flash('success')): ?>
                    <div class="alert alert-success"><?= e($msg) ?></div>
                <?php endif; ?>
                <?php if ($msg = flash('danger')): ?>
                    <div class="alert alert-danger"><?= e($msg) ?></div>
                <?php endif; ?>

                <div class="row g-3 mb-4 border-bottom pb-3">
                    <div class="col-sm-6">
                        <div class="text-secondary small">Assigned Employee</div>
                        <div class="fw-bold fs-5"><?= e($payload['employee_name'] ?? '') ?></div>
                        <div class="small text-secondary"><?= e($payload['employee_id_label'] ?? '') ?></div>
                    </div>
                    <div class="col-sm-6 text-sm-end">
                        <div class="text-secondary small">Date of Issue</div>
                        <div class="fw-semibold"><?= e($payload['issue_date'] ?? '') ?></div>
                        <div class="small text-secondary">Issued by: <?= e($payload['assigned_by_name'] ?? 'IT Admin') ?></div>
                    </div>
                </div>

                <h6 class="fw-bold mb-2">Assigned Equipment</h6>
                <div class="table-responsive mb-4">
                    <table class="table table-bordered table-sm">
                        <thead class="table-light">
                            <tr>
                                <th>Equipment ID</th>
                                <th>Category</th>
                                <th>Brand &amp; Model</th>
                                <th>Serial Number</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (($payload['items'] ?? []) as $it): ?>
                                <tr>
                                    <td class="font-monospace fw-bold"><?= e($it['equipment_id'] ?? '') ?></td>
                                    <td><?= e($it['category'] ?? '') ?></td>
                                    <td><?= e($it['brand_model'] ?? '') ?></td>
                                    <td class="font-monospace"><?= e($it['serial_number'] ?? '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-bold mb-2">Declaration &amp; Asset Guideline Terms</h6>
                <div class="p-3 border rounded bg-light small mb-4" style="line-height: 1.6;">
                    <?= nl2br(e($declaration)) ?>
                </div>

                <?php if ($record['status'] === 'signed'): ?>
                    <div class="alert alert-success mb-3">
                        <strong>Document Signed!</strong><br>
                        Electronically signed by <strong><?= e($record['signed_by_name']) ?></strong> on <?= e($record['signed_at']) ?> UTC.<br>
                        <span class="small font-monospace">Verification Hash: <?= e($record['signature_hash']) ?></span>
                    </div>
                    <a href="<?= url('sign-allocation-pdf', ['token' => $record['token']]) ?>" class="btn btn-primary">
                        Download Signed PDF Copy
                    </a>
                <?php else: ?>
                    <form method="post" action="<?= url('sign-allocation-submit') ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="token" value="<?= e($record['token']) ?>">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Type Your Full Legal Name as Electronic Signature</label>
                            <input class="form-control form-control-lg" name="signed_by_name" value="<?= e($payload['employee_name'] ?? '') ?>" required>
                        </div>
                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" id="agreeTerms" required>
                            <label class="form-check-label small" for="agreeTerms">
                                I confirm that I have received the hardware listed above and agree to the Declaration &amp; Company Asset Guidelines.
                            </label>
                        </div>
                        <button type="submit" class="btn btn-success btn-lg w-100">
                            Sign &amp; Accept IT Equipment Allocation Form
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>

</html>