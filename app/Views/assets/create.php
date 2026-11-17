<?php

/**
 * @var array $branches
 * @var array $cats
 * @var array $purchases
 */
$baseCurrency  = \App\Controllers\SettingsController::getBaseCurrency();
$currencyRates = \App\Controllers\SettingsController::getCurrencyRates();
$preselectedCatId = (int)($_GET['category_id'] ?? 0);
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
                            <option value="<?= $c['id'] ?>" <?= $preselectedCatId === (int)$c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?> (Code: <?= $c['code'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Manufacturer</label>
                    <input class="form-control" name="manufacturer" placeholder="e.g. Dell, HP, Apple">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Model</label>
                    <input class="form-control" name="model" placeholder="e.g. Latitude 5450">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Serial Number</label>
                    <input class="form-control font-monospace" name="serial_number" placeholder="e.g. 5CD2345XYZ">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Previous Asset Tag <span class="text-secondary small">(Optional)</span></label>
                    <input class="form-control font-monospace" name="previous_asset_tag" placeholder="e.g. OLD-IT-0421">
                </div>

                <div class="col-md-4">
                    <label class="form-label">Unit Cost</label>
                    <input class="form-control" type="number" step="0.01" name="unit_cost" id="unitCostInput" placeholder="0.00" oninput="updateLiveConversion()">
                    <div class="form-text text-primary fw-semibold d-none" id="liveConversionPreview"></div>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Currency</label>
                    <select class="form-select font-monospace" name="currency" id="currencySelect" onchange="updateLiveConversion()">
                        <?php foreach (array_keys($currencyRates) as $currCode): ?>
                            <option value="<?= e($currCode) ?>" <?= $currCode === $baseCurrency ? 'selected' : '' ?>>
                                <?= e($currCode) ?><?= $currCode === $baseCurrency ? ' (Base)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Initial Condition</label>
                    <select class="form-select" name="condition_status">
                        <option value="new">New (100% Lifespan)</option>
                        <option value="good" selected>Good (100% Lifespan)</option>
                        <option value="fair">Refurbished / Fair (67% Lifespan)</option>
                        <option value="damaged">Damaged (50% Lifespan)</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Lifespan Override <span class="text-secondary small">(Months)</span></label>
                    <input class="form-control" type="number" min="1" max="360" name="useful_life_months" placeholder="Auto (e.g. 18 or 24)">
                    <div class="form-text">Leave blank to use condition/category policy.</div>
                </div>

                <div class="col-12 d-none" id="convertToBaseWrapper">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="convert_to_base" id="convertToBaseCheck" value="1">
                        <label class="form-check-label small" for="convertToBaseCheck">
                            Automatically convert and store cost in Base Currency (<strong><?= e($baseCurrency) ?></strong>) upon registration
                        </label>
                    </div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Linked Purchase Order (Optional)</label>
                    <select class="form-select" name="purchase_id">
                        <option value="">None / Standalone Procurement</option>
                        <?php foreach ($purchases as $p): ?>
                            <option value="<?= $p['id'] ?>">
                                <?= e($p['po_number'] ?? 'PO #' . $p['id']) ?> (<?= e($p['vendor_name'] ?? 'Vendor') ?> — <?= e($p['purchase_date']) ?>)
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
                    <button class="btn btn-primary">Register Asset &amp; Generate Unique Tag</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    const BASE_CURRENCY = <?= json_encode($baseCurrency) ?>;
    const CURRENCY_RATES = <?= json_encode($currencyRates) ?>;

    function updateLiveConversion() {
        const costVal = parseFloat(document.getElementById('unitCostInput').value);
        const selectedCurr = document.getElementById('currencySelect').value;
        const preview = document.getElementById('liveConversionPreview');
        const convertWrap = document.getElementById('convertToBaseWrapper');

        if (selectedCurr !== BASE_CURRENCY) {
            convertWrap.classList.remove('d-none');
        } else {
            convertWrap.classList.add('d-none');
            document.getElementById('convertToBaseCheck').checked = false;
        }

        if (isNaN(costVal) || costVal <= 0) {
            preview.classList.add('d-none');
            preview.textContent = '';
            return;
        }

        if (selectedCurr !== BASE_CURRENCY && CURRENCY_RATES[selectedCurr]) {
            const converted = costVal / parseFloat(CURRENCY_RATES[selectedCurr]);
            preview.textContent = `≈ ${converted.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${BASE_CURRENCY} (Rate: 1 ${BASE_CURRENCY} = ${CURRENCY_RATES[selectedCurr]} ${selectedCurr})`;
            preview.classList.remove('d-none');
        } else if (selectedCurr === BASE_CURRENCY) {
            const parts = [];
            Object.entries(CURRENCY_RATES).forEach(([code, rate]) => {
                if (code !== BASE_CURRENCY && parseFloat(rate) > 0) {
                    const val = costVal * parseFloat(rate);
                    parts.push(`${val.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${code}`);
                }
            });
            if (parts.length > 0) {
                preview.textContent = `≈ ${parts.join(' / ')}`;
                preview.classList.remove('d-none');
            } else {
                preview.classList.add('d-none');
            }
        } else {
            preview.classList.add('d-none');
        }
    }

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

    document.addEventListener('DOMContentLoaded', function() {
        const catSel = document.getElementById('assetCategorySelector');
        if (catSel && catSel.value) {
            fetchCategorySpecs(catSel.value);
        }
    });
</script>