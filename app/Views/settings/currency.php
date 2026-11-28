<?php

/** @var string $baseCurrency */
/** @var array<string, float> $currencyRates */
$baseCurrency    = $baseCurrency ?? 'USD';
$currencyRates   = $currencyRates ?? ['USD' => 1.00];
$reqReportCurr   = strtoupper(trim((string)setting('req_reporting_currency', '')));
$activeReportIso = $reqReportCurr !== '' ? $reqReportCurr : $baseCurrency;
?>
<div class="row g-4">
    <div class="col-12 col-xl-8">
        <form method="post" action="<?= url('settings-save') ?>" id="currencySettingsForm">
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
                        <div class="form-check form-switch mb-0 me-1" title="Show converted equivalents in all configured currencies across assets, depreciation, and reports">
                            <input class="form-check-input" type="checkbox" role="switch" id="showMultiCurrencySwitch"
                                name="show_multi_currency" value="1"
                                <?= \App\Controllers\SettingsController::isMultiCurrencyEnabled() ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="showMultiCurrencySwitch">Multi-Currency Display</label>
                        </div>
                        <div class="input-group input-group-sm" style="width: auto;">
                            <label class="input-group-text fw-semibold" for="baseCurrencySelect">Base</label>
                            <select class="form-select form-select-sm font-monospace fw-bold" name="base_currency" id="baseCurrencySelect" onchange="handleBaseCurrencyChange(this.value)" style="min-width: 84px;">
                                <?php foreach (array_keys($currencyRates) as $iso): ?>
                                    <option value="<?= e($iso) ?>" <?= $iso === $baseCurrency ? 'selected' : '' ?>><?= e($iso) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="addCurrencyRow()">
                            <i class="bi bi-plus-lg me-1"></i> Add Currency
                        </button>
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                            <i class="bi bi-check2 me-1"></i> Save Rates
                        </button>
                    </div>
                </div>

                <!-- HQ Reporting Currency Setting for Requisitions & Expense Claims -->
                <div class="bg-light border-bottom px-3 py-2.5 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small">
                        <div class="fw-bold text-dark"><i class="bi bi-building-check text-primary me-1"></i>Requisition &amp; Expense Reporting Currency (HQ Consolidation)</div>
                        <div class="text-secondary" style="font-size: 0.78rem;">
                            Branches using <strong class="font-monospace text-dark"><?= e($activeReportIso) ?></strong> will skip foreign conversion; other branches will convert <code>Local &rarr; <?= e($activeReportIso) ?></code>.
                        </div>
                    </div>
                    <div style="min-width: 230px;">
                        <select class="form-select form-select-sm font-monospace fw-semibold" name="req_reporting_currency" id="reqReportingCurrencySelect">
                            <option value="" <?= $reqReportCurr === '' ? 'selected' : '' ?>>Follow Base Currency (<?= e($baseCurrency) ?>)</option>
                            <?php foreach (array_keys($currencyRates) as $iso): ?>
                                <option value="<?= e($iso) ?>" <?= $reqReportCurr === $iso ? 'selected' : '' ?>><?= e($iso) ?> (HQ Reporting)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Dynamic Notice Banner when Base Currency is Switched -->
                <div id="baseSwitchBanner" class="alert alert-info rounded-0 border-start-0 border-end-0 mb-0 py-2 px-3 small d-none">
                    <i class="bi bi-arrow-repeat me-1"></i>
                    Base currency switched to <strong id="bannerNewBase"><?= e($baseCurrency) ?></strong>. All exchange rates below have been automatically recalculated relative to <strong>1 <span id="bannerNewBaseUnit"><?= e($baseCurrency) ?></span></strong>. Click <strong>Save Rates</strong> to apply this change system-wide.
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 28%;">Code (ISO)</th>
                                    <th style="width: 57%;">Rate (1 <span class="base-curr-label"><?= e($baseCurrency) ?></span> = ?)</th>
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
                                                oninput="syncBaseCurrencyOptions(); renderCurrencyPreview();"
                                                <?= $isBase ? 'readonly' : 'required' ?>>
                                        </td>
                                        <td>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">1 <span class="base-curr-label mx-1"><?= e($baseCurrency) ?></span> =</span>
                                                <input type="number"
                                                    step="any"
                                                    min="0.000001"
                                                    class="form-control currency-rate-input <?= $isBase ? 'bg-light fw-semibold' : '' ?>"
                                                    name="currency_rates[]"
                                                    value="<?= $isBase ? '1.00' : e((string)$rateVal) ?>"
                                                    oninput="renderCurrencyPreview()"
                                                    <?= $isBase ? 'readonly' : 'required' ?>>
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

    <!-- Right Column: User Guidance & Live Conversion Preview -->
    <div class="col-12 col-xl-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="bi bi-info-circle text-primary me-1"></i> How Base Currency Works</h6>
            </div>
            <div class="card-body small text-secondary">
                <p class="mb-2">
                    Your <strong>Base Currency (<span class="base-curr-label text-dark fw-semibold"><?= e($baseCurrency) ?></span>)</strong> is the master accounting unit used across the entire system:
                </p>
                <ul class="ps-3 mb-2">
                    <li class="mb-1"><strong>Reports &amp; Dashboard:</strong> Total fleet valuation, depreciation schedules, and PO summaries are consolidated into <strong class="base-curr-label text-dark"><?= e($baseCurrency) ?></strong>.</li>
                    <li class="mb-1"><strong>Requisitions &amp; Expenses:</strong> Set your HQ reporting currency (e.g., <strong>USD</strong> for US HQ or <strong>GBP</strong> for London HQ) so regional branches convert automatically into that currency.</li>
                    <li class="mb-0"><strong>Automatic Cross-Rates:</strong> Changing the <em>Base</em> dropdown automatically recalculates all listed currencies relative to <strong>1 <span class="base-curr-label text-dark"><?= e($baseCurrency) ?></span></strong>.</li>
                </ul>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-calculator text-primary me-1"></i> Live Conversion Preview</h6>
                <span class="badge bg-light text-dark border font-monospace">1,000 <span class="base-curr-label"><?= e($baseCurrency) ?></span></span>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Currency</th>
                            <th class="text-end">1 <span class="base-curr-label"><?= e($baseCurrency) ?></span></th>
                            <th class="text-end pe-3">1,000 <span class="base-curr-label"><?= e($baseCurrency) ?></span></th>
                        </tr>
                    </thead>
                    <tbody id="currencyPreviewBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    const initialSavedBase = <?= json_encode($baseCurrency) ?>;

    function formatExchangeRate(val) {
        if (!isFinite(val) || val <= 0) return '';
        if (val >= 1) return parseFloat(val.toFixed(4)).toString();
        return parseFloat(val.toFixed(6)).toString();
    }

    function renderCurrencyPreview() {
        const previewBody = document.getElementById('currencyPreviewBody');
        const base = document.getElementById('baseCurrencySelect').value || 'USD';
        if (!previewBody) return;

        let html = '';
        document.querySelectorAll('#currencyTableBody tr').forEach(tr => {
            const code = tr.querySelector('.currency-code-input').value.trim().toUpperCase();
            const rate = parseFloat(tr.querySelector('.currency-rate-input').value);
            if (!code || !isFinite(rate) || rate <= 0) return;

            const isBase = (code === base);
            const singleVal = isBase ? '1.00' : formatExchangeRate(rate);
            const thousandVal = (rate * 1000).toLocaleString(undefined, {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });

            html += `
                <tr class="${isBase ? 'table-primary-subtle fw-semibold' : ''}">
                    <td class="ps-3 font-monospace">${code} ${isBase ? '<span class="badge text-bg-primary ms-1">Base</span>' : ''}</td>
                    <td class="text-end font-monospace">${singleVal}</td>
                    <td class="text-end pe-3 font-monospace">${thousandVal}</td>
                </tr>
            `;
        });

        previewBody.innerHTML = html || '<tr><td colspan="3" class="text-center text-secondary py-3">Add a valid currency rate to preview.</td></tr>';
    }

    function addCurrencyRow() {
        const base = document.getElementById('baseCurrencySelect').value || 'USD';
        const tbody = document.getElementById('currencyTableBody');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <input type="text" class="form-control form-control-sm font-monospace text-uppercase currency-code-input" name="currency_codes[]" maxlength="5" placeholder="e.g. GBP, PHP" oninput="syncBaseCurrencyOptions(); renderCurrencyPreview();" required>
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <span class="input-group-text">1 <span class="base-curr-label mx-1">${base}</span> =</span>
                    <input type="number" step="any" min="0.000001" class="form-control currency-rate-input" name="currency_rates[]" placeholder="0.00" oninput="renderCurrencyPreview()" required>
                </div>
            </td>
            <td class="text-end action-cell">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        renderCurrencyPreview();
    }

    function removeCurrencyRow(btn) {
        btn.closest('tr').remove();
        syncBaseCurrencyOptions();
        renderCurrencyPreview();
    }

    function syncBaseCurrencyOptions() {
        const select = document.getElementById('baseCurrencySelect');
        const repSel = document.getElementById('reqReportingCurrencySelect');
        const currentBase = select.value;
        const currentRep = repSel ? repSel.value : '';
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

        if (repSel) {
            repSel.innerHTML = `<option value="">Follow Base Currency (${select.value})</option>`;
            codes.forEach(code => {
                const opt = document.createElement('option');
                opt.value = code;
                opt.textContent = `${code} (HQ Reporting)`;
                if (code === currentRep) opt.selected = true;
                repSel.appendChild(opt);
            });
        }
    }

    function handleBaseCurrencyChange(newBase) {
        const rows = Array.from(document.querySelectorAll('#currencyTableBody tr'));

        let pivotRate = 0;
        rows.forEach(tr => {
            const code = tr.querySelector('.currency-code-input').value.trim().toUpperCase();
            const rate = parseFloat(tr.querySelector('.currency-rate-input').value);
            if (code === newBase && isFinite(rate) && rate > 0) {
                pivotRate = rate;
            }
        });

        document.querySelectorAll('.base-curr-label').forEach(el => {
            el.textContent = newBase;
        });

        const banner = document.getElementById('baseSwitchBanner');
        if (banner) {
            if (newBase !== initialSavedBase) {
                document.getElementById('bannerNewBase').textContent = newBase;
                document.getElementById('bannerNewBaseUnit').textContent = newBase;
                banner.classList.remove('d-none');
            } else {
                banner.classList.add('d-none');
            }
        }

        rows.forEach(tr => {
            const codeInput = tr.querySelector('.currency-code-input');
            const rateInput = tr.querySelector('.currency-rate-input');
            const actionCell = tr.querySelector('.action-cell');
            const code = codeInput.value.trim().toUpperCase();
            const oldRate = parseFloat(rateInput.value);

            if (code === newBase) {
                codeInput.readOnly = true;
                codeInput.classList.add('fw-bold', 'bg-light');
                rateInput.value = '1.00';
                rateInput.readOnly = true;
                rateInput.classList.add('bg-light', 'fw-semibold');
                actionCell.innerHTML = '<span class="badge text-bg-primary">Base</span>';
            } else {
                codeInput.readOnly = false;
                codeInput.classList.remove('fw-bold', 'bg-light');
                rateInput.readOnly = false;
                rateInput.classList.remove('bg-light', 'fw-semibold');

                if (pivotRate > 0 && isFinite(oldRate) && oldRate > 0) {
                    rateInput.value = formatExchangeRate(oldRate / pivotRate);
                }

                actionCell.innerHTML = `
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                        <i class="bi bi-trash"></i>
                    </button>
                `;
            }
        });

        syncBaseCurrencyOptions();
        renderCurrencyPreview();
    }

    document.addEventListener('DOMContentLoaded', renderCurrencyPreview);
</script>