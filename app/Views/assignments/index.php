<?php

/** @var array<int, array<string, mixed>> $assets */
/** @var array<int, array<string, mixed>> $categories */
/** @var array<int, array<string, mixed>> $employees */
/** @var array<int, array<string, mixed>> $rows */
$assets     = $assets ?? [];
$categories = $categories ?? [];
$employees  = $employees ?? [];
$rows       = $rows ?? [];

// Group available assets by category for categorized browsing
$assetsByCategory = [];
foreach ($assets as $a) {
    $cat = (string)($a['category_name'] ?? 'Uncategorized');
    $assetsByCategory[$cat][] = $a;
}

// Group active assignments by category for quick overview counts
$activeByCategory = [];
foreach ($rows as $r) {
    $cat = (string)($r['category_name'] ?? 'Uncategorized');
    $activeByCategory[$cat] = ($activeByCategory[$cat] ?? 0) + 1;
}
?>

<!-- Multi-Asset Assignment Workstation -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <span class="fw-bold"><i class="bi bi-laptop text-primary me-1"></i> Assign Devices to Employee</span>
            <span class="small text-secondary ms-2">Select an employee and check one or multiple available assets across categories</span>
        </div>
        <span class="badge bg-light text-dark border py-1 px-2">
            <?= count($assets) ?> Available in Stock
        </span>
    </div>

    <div class="card-body">
        <form method="post" action="<?= url('assign') ?>" id="multiAssignForm">
            <?= csrf_field() ?>
            <input type="hidden" name="employee_id" id="selectedEmployeeId" required>

            <div class="row g-3">
                <!-- Left Column: Step 1 — Searchable Employee Picker + Handover Metadata -->
                <div class="col-12 col-lg-4">
                    <div class="p-3 rounded border bg-light h-100 d-flex flex-column justify-content-between">
                        <div>
                            <label class="form-label fw-bold small text-uppercase text-secondary mb-2">
                                1. Select Recipient Employee <span class="text-danger">*</span>
                            </label>

                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input type="text" class="form-control" id="empSearchInput" placeholder="Search name, ID, dept, branch...">
                                <button type="button" class="btn btn-outline-secondary d-none" id="clearEmpSearchBtn" title="Clear search">
                                    <i class="bi bi-x"></i>
                                </button>
                            </div>

                            <!-- Scrollable Searchable Employee List -->
                            <div class="list-group mb-3 border rounded bg-white" id="employeePickerList" style="max-height: 230px; overflow-y: auto;">
                                <?php if (empty($employees)): ?>
                                    <div class="p-3 text-center small text-secondary">No active employees found.</div>
                                <?php else: ?>
                                    <?php foreach ($employees as $e): ?>
                                        <?php
                                        $searchHaystack = strtolower(trim(
                                            ($e['name'] ?? '') . ' ' .
                                                ($e['employee_code'] ?? '') . ' ' .
                                                ($e['department_name'] ?? '') . ' ' .
                                                ($e['branch_code'] ?? '') . ' ' .
                                                ($e['job_title'] ?? '')
                                        ));
                                        ?>
                                        <button type="button"
                                            class="list-group-item list-group-item-action py-2 px-3 emp-picker-item"
                                            data-emp-id="<?= (int)$e['id'] ?>"
                                            data-emp-name="<?= e($e['name']) ?>"
                                            data-emp-code="<?= e($e['employee_code']) ?>"
                                            data-emp-meta="<?= e(($e['branch_code'] ?: '—') . ' · ' . ($e['department_name'] ?: 'General')) ?>"
                                            data-search="<?= e($searchHaystack) ?>">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span class="fw-semibold small"><?= e($e['name']) ?></span>
                                                <span class="badge text-bg-light border font-monospace" style="font-size: 0.68rem;">
                                                    <?= e($e['employee_code']) ?>
                                                </span>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center mt-1">
                                                <span class="text-secondary" style="font-size: 0.75rem;">
                                                    <?= e($e['branch_code'] ?: '—') ?> · <?= e($e['department_name'] ?: 'General') ?>
                                                </span>
                                                <?php if ((int)$e['active_assets'] > 0): ?>
                                                    <span class="badge text-bg-primary" style="font-size: 0.65rem;">
                                                        <?= (int)$e['active_assets'] ?> held
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </button>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                            <!-- Selected Employee Confirmation Banner -->
                            <div id="selectedEmployeeBadge" class="alert alert-primary py-2 px-3 small d-none mb-3">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="fw-bold" id="selEmpTitle"></div>
                                        <div class="text-primary-emphasis" id="selEmpSub" style="font-size: 0.75rem;"></div>
                                    </div>
                                    <button type="button" class="btn-close btn-sm" id="deselectEmpBtn" title="Change employee"></button>
                                </div>
                            </div>

                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small text-secondary mb-1">Issue Date</label>
                                    <input type="date" class="form-control form-control-sm" name="assigned_at" value="<?= date('Y-m-d') ?>" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-secondary mb-1">Condition Out</label>
                                    <select class="form-select form-select-sm" name="condition_out">
                                        <option value="good" selected>Good</option>
                                        <option value="new">Brand New</option>
                                        <option value="fair">Fair</option>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small text-secondary mb-1">Handover Notes (Optional)</label>
                                <input type="text" class="form-control form-control-sm" name="notes" placeholder="e.g. Onboarding kit, charger included...">
                            </div>
                        </div>

                        <div class="pt-2 border-top mt-2">
                            <button type="submit" class="btn btn-primary w-100 fw-semibold" id="assignSubmitBtn" disabled>
                                <i class="bi bi-check2-circle me-1"></i> Assign Selected (<span id="selectedCountLabel">0</span>)
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Step 2 — Categorized & Searchable Multi-Asset Picker -->
                <div class="col-12 col-lg-8">
                    <div class="p-3 rounded border h-100 d-flex flex-column">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <label class="form-label fw-bold small text-uppercase text-secondary mb-0">
                                2. Select Available Assets (Multiple Allowed) <span class="text-danger">*</span>
                            </label>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge text-bg-primary" id="selectedCartBadge">0 Selected</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 d-none" id="clearSelectedAssetsBtn">
                                    Clear Selection
                                </button>
                            </div>
                        </div>

                        <!-- Asset Search + Category Filter Bar -->
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-md-7">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                    <input type="text" class="form-control" id="assetSearchInput" placeholder="Search new tag, old tag, model, brand, serial, branch...">
                                    <button type="button" class="btn btn-outline-secondary d-none" id="clearAssetSearchBtn">
                                        <i class="bi bi-x"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-12 col-md-5">
                                <select class="form-select form-select-sm" id="assetCategoryFilter">
                                    <option value="">All Categories (<?= count($assets) ?>)</option>
                                    <?php foreach ($assetsByCategory as $catName => $catItems): ?>
                                        <option value="<?= e($catName) ?>"><?= e($catName) ?> (<?= count($catItems) ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Category Quick Pills -->
                        <?php if (!empty($assetsByCategory)): ?>
                            <div class="d-flex flex-wrap gap-1 mb-2" id="categoryPillBar">
                                <button type="button" class="btn btn-sm btn-dark py-0 px-2 cat-pill active" data-cat="">
                                    All (<?= count($assets) ?>)
                                </button>
                                <?php foreach ($assetsByCategory as $catName => $catItems): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 cat-pill" data-cat="<?= e($catName) ?>">
                                        <?= e($catName) ?> <span class="opacity-75">(<?= count($catItems) ?>)</span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Selected Assets Summary Chips -->
                        <div id="selectedChipsContainer" class="d-flex flex-wrap gap-1 mb-2 p-2 rounded bg-light border d-none"></div>

                        <!-- Categorized Asset Checklist -->
                        <div class="border rounded flex-grow-1" style="max-height: 340px; overflow-y: auto;" id="categorizedAssetPool">
                            <?php if (empty($assetsByCategory)): ?>
                                <div class="p-5 text-center text-secondary">
                                    <i class="bi bi-box-seam fs-3 d-block mb-2"></i>
                                    No available assets in stock right now.
                                </div>
                            <?php else: ?>
                                <?php foreach ($assetsByCategory as $catName => $catItems): ?>
                                    <div class="asset-category-group" data-category="<?= e($catName) ?>">
                                        <div class="bg-light px-3 py-1.5 border-bottom d-flex justify-content-between align-items-center sticky-top">
                                            <span class="fw-bold small text-dark">
                                                <i class="bi bi-tag-fill text-primary me-1"></i> <?= e($catName) ?>
                                            </span>
                                            <span class="badge text-bg-light border text-secondary cat-visible-count"><?= count($catItems) ?></span>
                                        </div>
                                        <div class="list-group list-group-flush">
                                            <?php foreach ($catItems as $a): ?>
                                                <?php
                                                $makeModel = trim(($a['manufacturer'] ?? '') . ' ' . ($a['model'] ?? ''));
                                                $prevTag   = trim((string)($a['previous_asset_tag'] ?? ''));
                                                $assetSearchStr = strtolower(trim(
                                                    ($a['asset_tag'] ?? '') . ' ' .
                                                        $prevTag . ' ' .
                                                        ($a['name'] ?? '') . ' ' .
                                                        $makeModel . ' ' .
                                                        ($a['serial_number'] ?? '') . ' ' .
                                                        ($a['branch_code'] ?? '') . ' ' .
                                                        $catName
                                                ));
                                                ?>
                                                <label class="list-group-item list-group-item-action py-2 px-3 d-flex align-items-center gap-3 asset-pick-row mb-0"
                                                    style="cursor: pointer;"
                                                    data-category="<?= e($catName) ?>"
                                                    data-search="<?= e($assetSearchStr) ?>">
                                                    <input class="form-check-input mt-0 asset-checkbox"
                                                        type="checkbox"
                                                        name="asset_ids[]"
                                                        value="<?= (int)$a['id'] ?>"
                                                        data-tag="<?= e($a['asset_tag']) ?>"
                                                        data-old-tag="<?= e($prevTag) ?>"
                                                        data-name="<?= e($a['name']) ?>"
                                                        data-cat="<?= e($catName) ?>">
                                                    <div class="flex-grow-1 min-w-0">
                                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                                            <span class="font-monospace fw-bold text-primary small"><?= e($a['asset_tag']) ?></span>
                                                            <?php if ($prevTag !== ''): ?>
                                                                <span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle font-monospace" style="font-size: 0.68rem;">
                                                                    Old: <?= e($prevTag) ?>
                                                                </span>
                                                            <?php endif; ?>
                                                            <span class="fw-medium small text-dark"><?= e($a['name']) ?></span>
                                                            <span class="badge text-bg-light border font-monospace ms-auto" style="font-size: 0.68rem;">
                                                                <?= e($a['branch_code']) ?>
                                                            </span>
                                                        </div>
                                                        <?php if ($makeModel !== '' || !empty($a['serial_number'])): ?>
                                                            <div class="text-secondary" style="font-size: 0.75rem;">
                                                                <?= e($makeModel) ?>
                                                                <?php if (!empty($a['serial_number'])): ?>
                                                                    <?= $makeModel !== '' ? ' · ' : '' ?><span class="font-monospace">SN: <?= e($a['serial_number']) ?></span>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Active Device Assignments (Filterable & Categorized) -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-bold">Active Device Assignments</span>
            <span class="badge text-bg-light border text-dark"><?= count($rows) ?> Active</span>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <select class="form-select form-select-sm" id="activeCatFilter" style="width: auto; min-width: 165px;">
                <option value="">All Categories</option>
                <?php foreach ($activeByCategory as $catName => $cnt): ?>
                    <option value="<?= e($catName) ?>"><?= e($catName) ?> (<?= $cnt ?>)</option>
                <?php endforeach; ?>
            </select>
            <input type="text" class="form-control form-control-sm" id="activeSearchInput" style="width: 230px;" placeholder="Filter active custody...">
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="activeAssignmentsTable">
            <thead class="table-light">
                <tr>
                    <th>Employee</th>
                    <th>Asset ID</th>
                    <th>Device &amp; Category</th>
                    <th>Assigned Date</th>
                    <th>Condition</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-5">No active device assignments found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                        $prevTag   = trim((string)($r['previous_asset_tag'] ?? ''));
                        $rowSearch = strtolower(trim(
                            ($r['employee'] ?? '') . ' ' .
                                ($r['employee_code'] ?? '') . ' ' .
                                ($r['asset_tag'] ?? '') . ' ' .
                                $prevTag . ' ' .
                                ($r['asset_name'] ?? '') . ' ' .
                                ($r['category_name'] ?? '') . ' ' .
                                ($r['serial_number'] ?? '')
                        ));
                        ?>
                        <tr class="active-custody-row"
                            data-category="<?= e($r['category_name'] ?? '') ?>"
                            data-search="<?= e($rowSearch) ?>">
                            <td>
                                <a href="<?= url('employee', ['id' => $r['employee_id']]) ?>" class="fw-semibold text-decoration-none">
                                    <?= e($r['employee']) ?>
                                </a>
                                <div class="small text-secondary font-monospace">
                                    <?= e($r['employee_code'] ?? '') ?>
                                    <?php if (!empty($r['department_name'])): ?>
                                        · <span class="font-sans-serif"><?= e($r['department_name']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-nowrap">
                                <a href="<?= url('asset', ['id' => $r['asset_id']]) ?>" class="fw-bold font-monospace text-decoration-none">
                                    <?= e($r['asset_tag']) ?>
                                </a>
                                <?php if ($prevTag !== ''): ?>
                                    <div class="mt-0.5">
                                        <span class="badge text-bg-warning-subtle text-warning-emphasis border border-warning-subtle font-monospace" style="font-size: 0.68rem;">
                                            Old: <?= e($prevTag) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-medium"><?= e($r['asset_name']) ?></div>
                                <div class="small">
                                    <span class="badge text-bg-light border text-dark fw-normal"><?= e($r['category_name'] ?? 'Asset') ?></span>
                                    <?php if (!empty($r['serial_number'])): ?>
                                        <span class="text-secondary font-monospace ms-1">SN: <?= e($r['serial_number']) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-nowrap"><?= e($r['assigned_at']) ?></td>
                            <td><span class="badge text-bg-light border"><?= e($r['condition_out']) ?></span></td>
                            <td class="text-end">
                                <form method="post" action="<?= url('return-asset') ?>" class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="assignment_id" value="<?= $r['id'] ?>">
                                    <input type="hidden" name="asset_id" value="<?= $r['asset_id'] ?>">
                                    <select name="condition_in" class="form-select form-select-sm" style="width: auto;">
                                        <option value="good">Good</option>
                                        <option value="fair">Fair</option>
                                        <option value="damaged">Damaged</option>
                                    </select>
                                    <button class="btn btn-sm btn-outline-danger">Return</button>
                                    <a href="<?= url('allocation-forms', ['employee_id' => $r['employee_id']]) ?>" class="btn btn-sm btn-outline-primary">
                                        Handover Form
                                    </a>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    (function() {
        // 1. Employee Search & Selection
        const empSearchInput = document.getElementById('empSearchInput');
        const clearEmpBtn = document.getElementById('clearEmpSearchBtn');
        const empItems = document.querySelectorAll('.emp-picker-item');
        const hiddenEmpId = document.getElementById('selectedEmployeeId');
        const selEmpBadge = document.getElementById('selectedEmployeeBadge');
        const selEmpTitle = document.getElementById('selEmpTitle');
        const selEmpSub = document.getElementById('selEmpSub');
        const deselectEmpBtn = document.getElementById('deselectEmpBtn');
        const submitBtn = document.getElementById('assignSubmitBtn');

        function filterEmployees() {
            const term = (empSearchInput.value || '').trim().toLowerCase();
            clearEmpBtn.classList.toggle('d-none', term === '');
            empItems.forEach(item => {
                const hay = item.dataset.search || '';
                item.classList.toggle('d-none', term !== '' && !hay.includes(term));
            });
        }

        empSearchInput.addEventListener('input', filterEmployees);
        clearEmpBtn.addEventListener('click', () => {
            empSearchInput.value = '';
            filterEmployees();
            empSearchInput.focus();
        });

        empItems.forEach(item => {
            item.addEventListener('click', () => {
                empItems.forEach(el => el.classList.remove('active'));
                item.classList.add('active');
                hiddenEmpId.value = item.dataset.empId || '';
                selEmpTitle.textContent = item.dataset.empName + ' (' + item.dataset.empCode + ')';
                selEmpSub.textContent = item.dataset.empMeta || '';
                selEmpBadge.classList.remove('d-none');
                updateSubmitState();
            });
        });

        deselectEmpBtn.addEventListener('click', () => {
            hiddenEmpId.value = '';
            empItems.forEach(el => el.classList.remove('active'));
            selEmpBadge.classList.add('d-none');
            updateSubmitState();
        });

        // 2. Categorized Multi-Asset Search & Selection
        const assetSearchInput = document.getElementById('assetSearchInput');
        const clearAssetBtn = document.getElementById('clearAssetSearchBtn');
        const catSelect = document.getElementById('assetCategoryFilter');
        const catPills = document.querySelectorAll('.cat-pill');
        const categoryGroups = document.querySelectorAll('.asset-category-group');
        const checkboxes = document.querySelectorAll('.asset-checkbox');
        const selectedCartBadge = document.getElementById('selectedCartBadge');
        const selectedCountLabel = document.getElementById('selectedCountLabel');
        const clearSelAssetsBtn = document.getElementById('clearSelectedAssetsBtn');
        const chipsContainer = document.getElementById('selectedChipsContainer');

        let activeCategory = '';

        function filterAssets() {
            const term = (assetSearchInput.value || '').trim().toLowerCase();
            clearAssetBtn.classList.toggle('d-none', term === '');

            categoryGroups.forEach(group => {
                const groupCat = group.dataset.category || '';
                if (activeCategory !== '' && groupCat !== activeCategory) {
                    group.classList.add('d-none');
                    return;
                }

                let visibleInGroup = 0;
                group.querySelectorAll('.asset-pick-row').forEach(row => {
                    const hay = row.dataset.search || '';
                    const match = (term === '' || hay.includes(term));
                    row.classList.toggle('d-none', !match);
                    if (match) visibleInGroup++;
                });

                const badge = group.querySelector('.cat-visible-count');
                if (badge) badge.textContent = String(visibleInGroup);
                group.classList.toggle('d-none', visibleInGroup === 0);
            });
        }

        function setCategoryFilter(cat) {
            activeCategory = cat;
            catSelect.value = cat;
            catPills.forEach(pill => {
                const isMatch = (pill.dataset.cat || '') === cat;
                pill.classList.toggle('btn-dark', isMatch);
                pill.classList.toggle('active', isMatch);
                pill.classList.toggle('btn-outline-secondary', !isMatch);
            });
            filterAssets();
        }

        assetSearchInput.addEventListener('input', filterAssets);
        clearAssetBtn.addEventListener('click', () => {
            assetSearchInput.value = '';
            filterAssets();
            assetSearchInput.focus();
        });
        catSelect.addEventListener('change', () => setCategoryFilter(catSelect.value));
        catPills.forEach(pill => {
            pill.addEventListener('click', () => setCategoryFilter(pill.dataset.cat || ''));
        });

        function updateSelectedCart() {
            const checked = Array.from(checkboxes).filter(cb => cb.checked);
            const count = checked.length;

            selectedCartBadge.textContent = count + ' Selected';
            selectedCountLabel.textContent = String(count);
            clearSelAssetsBtn.classList.toggle('d-none', count === 0);

            chipsContainer.innerHTML = '';
            if (count === 0) {
                chipsContainer.classList.add('d-none');
            } else {
                chipsContainer.classList.remove('d-none');
                checked.forEach(cb => {
                    const chip = document.createElement('span');
                    chip.className = 'badge text-bg-primary d-inline-flex align-items-center gap-1 py-1 px-2';
                    const oldTagSuffix = cb.dataset.oldTag ? ` [Old: ${cb.dataset.oldTag}]` : '';
                    chip.innerHTML = `<span class="font-monospace">${cb.dataset.tag}${oldTagSuffix}</span> <span>(${cb.dataset.cat})</span>`;
                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'btn-close btn-close-white ms-1';
                    removeBtn.style.fontSize = '0.55rem';
                    removeBtn.addEventListener('click', () => {
                        cb.checked = false;
                        cb.closest('.asset-pick-row')?.classList.remove('bg-primary-subtle');
                        updateSelectedCart();
                    });
                    chip.appendChild(removeBtn);
                    chipsContainer.appendChild(chip);
                });
            }

            checkboxes.forEach(cb => {
                cb.closest('.asset-pick-row')?.classList.toggle('bg-primary-subtle', cb.checked);
            });

            updateSubmitState();
        }

        function updateSubmitState() {
            const hasEmp = (hiddenEmpId.value || '') !== '';
            const hasAssets = Array.from(checkboxes).some(cb => cb.checked);
            submitBtn.disabled = !(hasEmp && hasAssets);
        }

        checkboxes.forEach(cb => cb.addEventListener('change', updateSelectedCart));

        clearSelAssetsBtn.addEventListener('click', () => {
            checkboxes.forEach(cb => {
                cb.checked = false;
            });
            updateSelectedCart();
        });

        // 3. Active Custody Table Live Filter
        const activeCatFilter = document.getElementById('activeCatFilter');
        const activeSearchInput = document.getElementById('activeSearchInput');
        const activeRows = document.querySelectorAll('.active-custody-row');

        function filterActiveCustody() {
            const cat = activeCatFilter ? activeCatFilter.value : '';
            const term = activeSearchInput ? activeSearchInput.value.trim().toLowerCase() : '';

            activeRows.forEach(row => {
                const rowCat = row.dataset.category || '';
                const rowHay = row.dataset.search || '';
                const matchCat = (cat === '' || rowCat === cat);
                const matchTerm = (term === '' || rowHay.includes(term));
                row.classList.toggle('d-none', !(matchCat && matchTerm));
            });
        }

        if (activeCatFilter) activeCatFilter.addEventListener('change', filterActiveCustody);
        if (activeSearchInput) activeSearchInput.addEventListener('input', filterActiveCustody);
    })();
</script>