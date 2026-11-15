<?php

/**
 * @var array $emp
 * @var bool $isCleared
 * @var array $activeAssets
 * @var array $historyAssets
 */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= url('clearance') ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> All Employees Clearance
    </a>
    <?php if (($_SESSION['user']['role'] ?? '') === 'Super Admin'): ?>
        <a href="<?= url('settings') ?>#clearanceTemplateSection" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-sliders me-1"></i> Customize Certificate
        </a>
    <?php endif; ?>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <h4 class="card-title fw-bold mb-0"><?= e($emp['name']) ?></h4>
                    <span class="badge text-bg-<?= $isCleared ? 'success' : 'danger' ?> flex-shrink-0">
                        <?= $isCleared ? 'CLEARED' : 'ASSETS OUTSTANDING' ?>
                    </span>
                </div>
                <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                <ul class="list-group list-group-flush small">
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span>Employee Code</span>
                        <strong class="font-monospace"><?= e($emp['employee_code']) ?></strong>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span>Branch</span>
                        <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between px-0">
                        <span>Department</span>
                        <span><?= e($emp['department_name'] ?? '—') ?></span>
                    </li>
                </ul>

                <hr>
                <?php if ($isCleared): ?>
                    <a class="btn btn-outline-success w-100" href="<?= url('clearance-print', ['id' => $emp['id']]) ?>" target="_blank">
                        <i class="bi bi-printer me-1"></i> Print Official Clearance Certificate
                    </a>
                <?php else: ?>
                    <button class="btn btn-secondary w-100" disabled>Clear All Devices First</button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-8">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Outstanding Devices In Custody (<?= count($activeAssets) ?>)</span>
                <?php if (!$isCleared): ?>
                    <span class="badge text-bg-danger">Return Required</span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (empty($activeAssets)): ?>
                    <div class="alert alert-success mb-0">
                        <strong>No outstanding assets!</strong> This employee has returned all company IT equipment and is cleared from an IT perspective.
                    </div>
                <?php else: ?>
                    <div class="table-responsive mb-3">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Asset ID</th>
                                    <th>Device</th>
                                    <th>Category</th>
                                    <th>Serial Number</th>
                                    <th>Assigned On</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activeAssets as $a): ?>
                                    <tr>
                                        <td class="text-nowrap"><span class="font-monospace fw-bold"><?= e($a['asset_tag']) ?></span></td>
                                        <td><?= e($a['asset_name']) ?></td>
                                        <td><?= e($a['category_name']) ?></td>
                                        <td class="font-monospace small"><?= e($a['serial_number'] ?? 'N/A') ?></td>
                                        <td class="text-nowrap"><?= e($a['assigned_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <form method="post" action="<?= url('clearance-batch-return') ?>" onsubmit="return confirm('Confirm batch return of all remaining assets? This will mark the employee as offboarded.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="employee_id" value="<?= $emp['id'] ?>">
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Clearance Handover Notes</label>
                            <textarea class="form-control form-control-sm" name="clearance_notes" rows="2" placeholder="e.g. Returned in good condition with charger and bag." required></textarea>
                        </div>
                        <button class="btn btn-danger w-100">Process Complete Equipment Handover</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Handover &amp; Return History</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Asset Tag</th>
                            <th>Device</th>
                            <th>Returned Date</th>
                            <th>Condition</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historyAssets)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-3">No historical returns.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($historyAssets as $h): ?>
                            <tr>
                                <td class="text-nowrap"><span class="font-monospace"><?= e($h['asset_tag']) ?></span></td>
                                <td><?= e($h['asset_name']) ?></td>
                                <td class="text-nowrap"><?= e($h['returned_at']) ?></td>
                                <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                                <td class="small text-secondary"><?= e($h['return_notes'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>