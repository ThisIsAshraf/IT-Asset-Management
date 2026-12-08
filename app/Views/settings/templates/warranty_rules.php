<?php

/** @var array<string, string> $settings */
/** @var string $selectedForm */
$laptopMonths    = max(1, (int)($settings['warranty_laptop_months'] ?? 24));
$adapterMonths   = max(1, (int)($settings['warranty_laptop_adapter_months'] ?? 12));
$includeAdapter  = ($settings['warranty_include_laptop_adapter'] ?? '1') === '1';
$monitorMonths   = max(1, (int)($settings['warranty_monitor_months'] ?? 36));
$headphoneMonths = max(1, (int)($settings['warranty_headphone_months'] ?? 12));
$kbMouseMonths   = max(1, (int)($settings['warranty_keyboard_mouse_months'] ?? 12));
$otherMonths     = max(1, (int)($settings['warranty_default_other_months'] ?? 12));
?>
<div class="template-panel <?= $selectedForm === 'warranty_rules' ? '' : 'd-none' ?>" id="panel-warranty_rules">
    <div class="row g-4">
        <div class="col-12 col-xl-7">
            <form method="post" action="<?= url('settings-save') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="warranty_rules">
                <input type="hidden" name="return_tab" value="templates">
                <div class="card shadow-sm">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0 fw-bold">Default Hardware Warranty Rules (PO Auto-Sync)</h6>
                            <small class="text-secondary">Configure default warranty durations (in months) used when fetching PO-linked assets into Warranties.</small>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary px-3 fw-semibold">
                            <i class="bi bi-check2 me-1"></i> Save Warranty Rules
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Laptops / Notebooks (Months)</label>
                                <input type="number" min="1" max="120" class="form-control form-control-sm" name="warranty_laptop_months" value="<?= $laptopMonths ?>" required>
                                <div class="form-text small">Default: 24 months (2 years)</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Laptop Charging Adapter (Months)</label>
                                <input type="number" min="1" max="60" class="form-control form-control-sm" name="warranty_laptop_adapter_months" value="<?= $adapterMonths ?>" required>
                                <div class="form-text small">Default: 12 months (1 year)</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Monitors / Displays (Months)</label>
                                <input type="number" min="1" max="120" class="form-control form-control-sm" name="warranty_monitor_months" value="<?= $monitorMonths ?>" required>
                                <div class="form-text small">Default: 36 months (3 years)</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Headphones / Headsets (Months)</label>
                                <input type="number" min="1" max="120" class="form-control form-control-sm" name="warranty_headphone_months" value="<?= $headphoneMonths ?>" required>
                                <div class="form-text small">Default: 12 months (1 year)</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">Keyboard &amp; Mouse / Peripherals (Months)</label>
                                <input type="number" min="1" max="120" class="form-control form-control-sm" name="warranty_keyboard_mouse_months" value="<?= $kbMouseMonths ?>" required>
                                <div class="form-text small">Default: 12 months (1 year)</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold small">All Other Categories Fallback (Months)</label>
                                <input type="number" min="1" max="120" class="form-control form-control-sm" name="warranty_default_other_months" value="<?= $otherMonths ?>" required>
                                <div class="form-text small">Default: 12 months (1 year)</div>
                            </div>
                        </div>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="warrantyIncludeAdapterSwitch" name="warranty_include_laptop_adapter" value="1" <?= $includeAdapter ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold small" for="warrantyIncludeAdapterSwitch">
                                Automatically create separate 1-Year Charging Adapter warranty policies for Laptops during PO Sync
                            </label>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>