<?php

/**
 * @var array $branches
 * @var array $cats
 * @var array $purchases
 */
?>
<div class="card shadow-sm">
    <div class="card-body">
        <form method="post" action="<?= url('asset-create') ?>">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Asset Name</label>
                    <input class="form-control" name="name" placeholder="e.g. Dell Latitude 5450" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Office / Branch</label>
                    <select class="form-select" name="branch_id" required>
                        <option value="">Select Branch...</option>
                        <?php foreach ($branches as $b): ?>
                            <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Category</label>
                    <select class="form-select" name="category_id" id="assetCategorySelector" onchange="fetchCategorySpecs(this.value)" required>
                        <option value="">Select Category...</option>
                        <?php foreach ($cats as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= e($c['name']) ?> (Code: <?= $c['code'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Manufacturer</label>
                    <input class="form-control" name="manufacturer" placeholder="e.g. Dell, HP, Apple">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Model</label>
                    <input class="form-control" name="model" placeholder="e.g. Latitude 5450">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Serial Number</label>
                    <input class="form-control font-monospace" name="serial_number" placeholder="e.g. 5CD2345XYZ">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Unit Cost</label>
                    <input class="form-control" type="number" step="0.01" name="unit_cost" placeholder="0.00">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Currency</label>
                    <?php $currencyRates = \App\Controllers\SettingsController::getCurrencyRates(); ?>
                    <select class="form-select" name="currency">
                        <?php foreach (array_keys($currencyRates) as $currCode): ?>
                            <option value="<?= e($currCode) ?>" <?= $currCode === 'USD' ? 'selected' : '' ?>>
                                <?= e($currCode) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Initial Condition</label>
                    <select class="form-select" name="condition_status">
                        <option value="new">New</option>
                        <option value="good" selected>Good</option>
                        <option value="fair">Fair</option>
                        <option value="damaged">Damaged</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Linked Purchase Order (Optional)</label>
                    <select class="form-select" name="purchase_id">
                        <option value="">None / Standalone Procurement</option>
                        <?php foreach ($purchases as $p): ?>
                            <option value="<?= $p['id'] ?>">
                                <?= e($p['po_number'] ?? 'PO #' . $p['id']) ?> (<?= e($p['vendor_name'] ?? 'Vendor') ?> - <?= e($p['purchase_date']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 d-none" id="dynamicSpecsContainer">
                    <div class="card bg-light border-secondary-subtle">
                        <div class="card-header bg-white fw-bold">Category-Specific Specifications</div>
                        <div class="card-body">
                            <div class="row g-3" id="dynamicSpecsFields"></div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea class="form-control" name="notes" rows="2"></textarea>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary">Register Asset & Generate Unique Tag</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    function fetchCategorySpecs(categoryId) {
        const container = document.getElementById('dynamicSpecsContainer');
        const fields = document.getElementById('dynamicSpecsFields');
        fields.innerHTML = '';
        if (!categoryId) {
            container.classList.add('d-none');
            return;
        }

        fetch('?page=api-category-specs&category_id=' + categoryId)
            .then(res => res.json())
            .then(data => {
                if (!data.specs || data.specs.length === 0) {
                    container.classList.add('d-none');
                    return;
                }
                container.classList.remove('d-none');
                data.specs.forEach(s => {
                    const col = document.createElement('div');
                    col.className = 'col-md-4';
                    let inputHtml = '';
                    if (s.field_type === 'select' && s.options && s.options.length > 0) {
                        inputHtml = `<select class="form-select" name="specs[${s.id}]">
                        <option value="">Select ${s.field_label}...</option>
                        ${s.options.map(opt => `<option value="${opt}">${opt}</option>`).join('')}
                    </select>`;
                    } else if (s.field_type === 'number') {
                        inputHtml = `<input type="number" step="any" class="form-control" name="specs[${s.id}]" placeholder="${s.field_label}">`;
                    } else {
                        inputHtml = `<input type="text" class="form-control" name="specs[${s.id}]" placeholder="${s.field_label}">`;
                    }
                    col.innerHTML = `<label class="form-label small fw-semibold">${s.field_label}</label>${inputHtml}`;
                    fields.appendChild(col);
                });
            })
            .catch(() => container.classList.add('d-none'));
    }
</script>