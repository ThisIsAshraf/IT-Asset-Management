<?php

/** @var string $baseCurrency */
/** @var array<string, float> $currencyRates */
$baseCurrency  = $baseCurrency ?? 'USD';
$currencyRates = $currencyRates ?? ['USD' => 1.00];
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="currency">
            <input type="hidden" name="return_tab" value="currency">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Base Currency &amp; Exchange Rates</h6>
                        <small class="text-secondary">Select your primary accounting Base Currency and define rates relative to <strong>1 <span class="base-curr-label"><?= e($baseCurrency) ?></span></strong>.</small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <label class="small fw-semibold text-nowrap mb-0" for="baseCurrencySelect">Base:</label>
                        <select class="form-select form-select-sm font-monospace fw-bold" name="base_currency" id="baseCurrencySelect" onchange="handleBaseCurrencyChange(this.value)" style="width: 92px;">
                            <?php foreach (array_keys($currencyRates) as $iso): ?>
                                <option value="<?= e($iso) ?>" <?= $iso === $baseCurrency ? 'selected' : '' ?>><?= e($iso) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="addCurrencyRow()">
                            <i class="bi bi-plus-lg me-1"></i> Add
                        </button>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                            <i class="bi bi-check2 me-1"></i> Save Rates
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 30%;">Code (ISO)</th>
                                    <th style="width: 55%;">Rate (1 <span class="base-curr-label"><?= e($baseCurrency) ?></span> = ?)</th>
                                    <th style="width: 15%;" class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody id="currencyTableBody">
                                <?php foreach ($currencyRates as $isoCode => $rateVal): ?>
                                    <?php $isBase = ($isoCode === $baseCurrency); ?>
                                    <tr data-iso="<?= e($isoCode) ?>">
                                        <td>
                                            <input type="text"
                                                class="form-control form-control-sm font-monospace text-uppercase currency-code-input <?= $isBase ? 'fw-bold bg-light' : '' ?>"
                                                name="currency_codes[]"
                                                value="<?= e($isoCode) ?>"
                                                maxlength="5"
                                                placeholder="e.g. BDT"
                                                oninput="syncBaseCurrencyOptions()"
                                                <?= $isBase ? 'readonly' : 'required' ?>>
                                        </td>
                                        <td>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">1 <span class="base-curr-label mx-1"><?= e($baseCurrency) ?></span> =</span>
                                                <input type="number"
                                                    step="0.0001"
                                                    min="0.0001"
                                                    class="form-control currency-rate-input <?= $isBase ? 'bg-light' : '' ?>"
                                                    name="currency_rates[]"
                                                    value="<?= $isBase ? '1.00' : e((string)$rateVal) ?>"
                                                    <?= $isBase ? 'readonly' : 'required' ?>>
                                                <?php if ($isBase): ?>
                                                    <span class="input-group-text base-tag">Base</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="text-end action-cell">
                                            <?php if ($isBase): ?>
                                                <span class="badge text-bg-primary">Base</span>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    function addCurrencyRow() {
        const base = document.getElementById('baseCurrencySelect').value || 'USD';
        const tbody = document.getElementById('currencyTableBody');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <input type="text" class="form-control form-control-sm font-monospace text-uppercase currency-code-input" name="currency_codes[]" maxlength="5" placeholder="e.g. EUR, AED" oninput="syncBaseCurrencyOptions()" required>
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <span class="input-group-text">1 <span class="base-curr-label mx-1">${base}</span> =</span>
                    <input type="number" step="0.0001" min="0.0001" class="form-control currency-rate-input" name="currency_rates[]" placeholder="0.00" required>
                </div>
            </td>
            <td class="text-end action-cell">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
    }

    function removeCurrencyRow(btn) {
        btn.closest('tr').remove();
        syncBaseCurrencyOptions();
    }

    function syncBaseCurrencyOptions() {
        const select = document.getElementById('baseCurrencySelect');
        const currentBase = select.value;
        const codes = [];

        document.querySelectorAll('.currency-code-input').forEach(inp => {
            const val = inp.value.trim().toUpperCase().replace(/[^A-Z]/g, '');
            if (val && !codes.includes(val)) {
                codes.push(val);
            }
        });

        select.innerHTML = '';
        codes.forEach(code => {
            const opt = document.createElement('option');
            opt.value = code;
            opt.textContent = code;
            if (code === currentBase) opt.selected = true;
            select.appendChild(opt);
        });
    }

    function handleBaseCurrencyChange(newBase) {
        document.querySelectorAll('.base-curr-label').forEach(el => {
            el.textContent = newBase;
        });

        document.querySelectorAll('#currencyTableBody tr').forEach(tr => {
            const codeInput = tr.querySelector('.currency-code-input');
            const rateInput = tr.querySelector('.currency-rate-input');
            const actionCell = tr.querySelector('.action-cell');
            const existingTag = tr.querySelector('.base-tag');
            const code = codeInput.value.trim().toUpperCase();

            if (code === newBase) {
                codeInput.readOnly = true;
                codeInput.classList.add('fw-bold', 'bg-light');
                rateInput.value = '1.00';
                rateInput.readOnly = true;
                rateInput.classList.add('bg-light');
                if (!existingTag) {
                    const span = document.createElement('span');
                    span.className = 'input-group-text base-tag';
                    span.textContent = 'Base';
                    rateInput.parentElement.appendChild(span);
                }
                actionCell.innerHTML = '<span class="badge text-bg-primary">Base</span>';
            } else {
                codeInput.readOnly = false;
                codeInput.classList.remove('fw-bold', 'bg-light');
                rateInput.readOnly = false;
                rateInput.classList.remove('bg-light');
                if (existingTag) existingTag.remove();
                actionCell.innerHTML = `
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                        <i class="bi bi-trash"></i>
                    </button>
                `;
            }
        });
    }
</script>