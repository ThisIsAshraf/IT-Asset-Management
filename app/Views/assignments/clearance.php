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
                    <form method="post" action="<?= url('clearance-batch-return') ?>" id="clearanceHandoverForm" onsubmit="return validateClearanceConditions();">
                        <?= csrf_field() ?>
                        <input type="hidden" name="employee_id" value="<?= (int)$emp['id'] ?>">

                        <div class="alert alert-light border small py-2 mb-3">
                            <i class="bi bi-info-circle text-primary me-1"></i>
                            Inspect each returned item below. Devices marked <strong>Damaged / Faulty</strong> are automatically routed to <strong>Maintenance</strong> instead of available stock.
                        </div>

                        <div class="table-responsive mb-3">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Asset &amp; Device</th>
                                        <th>Assigned On</th>
                                        <th style="width: 155px;">Return Condition</th>
                                        <th style="min-width: 210px;">Condition / Fault Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($activeAssets as $a): ?>
                                        <?php $asnId = (int)$a['id']; ?>
                                        <tr id="clearance-row-<?= $asnId ?>">
                                            <td>
                                                <div class="font-monospace fw-bold"><?= e($a['asset_tag']) ?></div>
                                                <div class="small fw-semibold"><?= e($a['asset_name']) ?> <span class="text-secondary fw-normal">(<?= e($a['category_name']) ?>)</span></div>
                                                <?php if (!empty($a['serial_number'])): ?>
                                                    <div class="small text-secondary font-monospace">S/N: <?= e($a['serial_number']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-nowrap small"><?= e($a['assigned_at']) ?></td>
                                            <td>
                                                <select class="form-select form-select-sm clearance-cond-select"
                                                    name="item_condition[<?= $asnId ?>]"
                                                    data-row-id="<?= $asnId ?>"
                                                    data-tag="<?= e($a['asset_tag']) ?>"
                                                    onchange="handleClearanceCondChange(this)">
                                                    <option value="good" selected>Good (Stock)</option>
                                                    <option value="fair">Fair (Stock)</option>
                                                    <option value="damaged">Damaged / Faulty</option>
                                                </select>
                                            </td>
                                            <td>
                                                <input type="text"
                                                    class="form-control form-control-sm clearance-item-note"
                                                    id="clearance-note-<?= $asnId ?>"
                                                    name="item_notes[<?= $asnId ?>]"
                                                    placeholder="Optional note (e.g. charger ok)...">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold">Overall Clearance Handover Notes</label>
                            <textarea class="form-control form-control-sm" name="clearance_notes" rows="2" placeholder="e.g. All items verified at IT desk; damaged laptop sent for screen repair." required></textarea>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="keepEmployeeActive" name="keep_employee_active" value="1">
                            <label class="form-check-label small text-secondary" for="keepEmployeeActive">
                                Keep employee status <strong>Active</strong> after device return (check this if reclaiming/swapping gear without offboarding the employee).
                            </label>
                        </div>

                        <button class="btn btn-danger w-100 fw-semibold">Process Complete Equipment Handover</button>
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
                            <?php
                            $cIn = strtolower(trim((string)($h['condition_in'] ?? 'good')));
                            $cBadge = match ($cIn) {
                                'damaged' => 'danger',
                                'fair'    => 'warning',
                                default   => 'success',
                            };
                            ?>
                            <tr>
                                <td class="text-nowrap"><span class="font-monospace"><?= e($h['asset_tag']) ?></span></td>
                                <td><?= e($h['asset_name']) ?></td>
                                <td class="text-nowrap"><?= e($h['returned_at']) ?></td>
                                <td><span class="badge text-bg-<?= $cBadge ?>"><?= ucfirst(e($cIn ?: '—')) ?></span></td>
                                <td class="small text-secondary"><?= e($h['return_notes'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    function handleClearanceCondChange(sel) {
        const rowId = sel.dataset.rowId;
        const row = document.getElementById('clearance-row-' + rowId);
        const noteInput = document.getElementById('clearance-note-' + rowId);
        if (!row || !noteInput) return;

        if (sel.value === 'damaged') {
            row.classList.add('table-danger');
            noteInput.required = true;
            noteInput.placeholder = 'REQUIRED: Describe damage/fault...';
            noteInput.focus();
        } else {
            row.classList.remove('table-danger');
            noteInput.required = false;
            noteInput.placeholder = 'Optional note (e.g. charger ok)...';
        }
    }

    function validateClearanceConditions() {
        const selects = document.querySelectorAll('.clearance-cond-select');
        let damagedList = [];
        for (const sel of selects) {
            if (sel.value === 'damaged') {
                const noteInput = document.getElementById('clearance-note-' + sel.dataset.rowId);
                if (!noteInput || noteInput.value.trim() === '') {
                    alert('Please enter the damage or fault description for asset ' + sel.dataset.tag + '.');
                    if (noteInput) noteInput.focus();
                    return false;
                }
                damagedList.push(sel.dataset.tag);
            }
        }
        const msg = damagedList.length > 0 ?
            'Confirm handover? Damaged/faulty asset(s) [' + damagedList.join(', ') + '] will be routed to Maintenance.' :
            'Confirm batch return of all remaining assets?';
        return confirm(msg);
    }
</script>