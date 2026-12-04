<div class="row g-4">
    <div class="col-12 col-lg-9">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="labels">
            <input type="hidden" name="return_tab" value="labels">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Label &amp; Sticker Style &amp; Thermal Calibration Defaults</h6>
                        <small class="text-secondary">Configure default sticker template, thermal roll dimensions, and hardware safe-zone offsets used across the entire system.</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Label Settings
                    </button>
                </div>
                <div class="card-body">
                    <?php
                    $curStyle    = $settings['default_label_style'] ?? 'hybrid';
                    $curMode     = $settings['default_label_mode'] ?? 'thermal';
                    $curThermW   = $settings['default_thermal_width_mm'] ?? '60';
                    $curThermH   = $settings['default_thermal_height_mm'] ?? '40';
                    $curPadLeft  = $settings['default_thermal_pad_left_mm'] ?? '3.0';
                    $curPadTop   = $settings['default_thermal_pad_top_mm'] ?? '2.5';
                    ?>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Default Sticker Template</label>
                            <select class="form-select" name="default_label_style">
                                <option value="classic" <?= $curStyle === 'classic' ? 'selected' : '' ?>>1. Classic Enterprise Header (Tag + Barcode + QR)</option>
                                <option value="hybrid" <?= $curStyle === 'hybrid' ? 'selected' : '' ?>>2. Dual Hybrid Tag (Bold Header + Left QR + Bottom Barcode)</option>
                                <option value="square_qr" <?= $curStyle === 'square_qr' ? 'selected' : '' ?>>3. Square QR Property Tag (Centered QR + Property Of)</option>
                                <option value="industrial" <?= $curStyle === 'industrial' ? 'selected' : '' ?>>4. Industrial High-Contrast (Black Banner + Barcode + Do Not Remove)</option>
                                <option value="minimal_logo" <?= $curStyle === 'minimal_logo' ? 'selected' : '' ?>>5. Minimal Logo + QR (Company Logo Left + QR Right)</option>
                                <option value="double_border" <?= $curStyle === 'double_border' ? 'selected' : '' ?>>6. Double-Border Spec Card (Framed Item / Date / Division + QR)</option>
                                <option value="micro_qr_id" <?= $curStyle === 'micro_qr_id' ? 'selected' : '' ?>>7. Micro Accessory (QR + Asset ID — Mouse / Headphone)</option>
                                <option value="micro_qr_only" <?= $curStyle === 'micro_qr_only' ? 'selected' : '' ?>>8. Micro QR Only (Ultra-Compact Square)</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Default Footer / Warning Text</label>
                            <input class="form-control" name="label_footer_text" value="<?= e($settings['label_footer_text'] ?? 'Property of Noor Staffing Group') ?>" placeholder="e.g. Property of NSG — Do not remove">
                        </div>
                    </div>

                    <div class="border rounded p-3 bg-light mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div>
                                <div class="fw-bold small text-dark"><i class="bi bi-printer me-1 text-primary"></i> Thermal Printer Default Roll Size &amp; Safe-Zone Offsets</div>
                                <div class="text-secondary" style="font-size: 0.78rem;">Eliminates edge clipping on Rongta / Xprinter thermal label printers by applying saved inner padding automatically.</div>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="fillThermalPreset(30, 20, 1.5, 1.2)">30×20mm Micro</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="fillThermalPreset(25, 25, 1.5, 1.2)">25×25mm Micro</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="fillThermalPreset(40, 20, 1.5, 1.2)">40×20mm Cable</button>
                                <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2 small" onclick="fillThermalPreset(60, 40, 3.0, 2.5)">60×40mm Roll</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="fillThermalPreset(50, 30, 2.5, 2.0)">50×30mm Roll</button>
                                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small" onclick="fillThermalPreset(75, 100, 7.5, 6.0)">75×100mm Roll</button>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label small fw-semibold">Default Batch Sheet Mode</label>
                                <select class="form-select form-select-sm" name="default_label_mode">
                                    <option value="thermal" <?= $curMode === 'thermal' ? 'selected' : '' ?>>Thermal Label Printer (Roll)</option>
                                    <option value="a4" <?= $curMode === 'a4' ? 'selected' : '' ?>>A4 Sticker Sheet (Grid)</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-semibold">Roll Width (mm)</label>
                                <input type="number" step="0.5" min="15" max="210" class="form-control form-control-sm" id="setThermW" name="default_thermal_width_mm" value="<?= e($curThermW) ?>">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-semibold">Roll Height (mm)</label>
                                <input type="number" step="0.5" min="10" max="297" class="form-control form-control-sm" id="setThermH" name="default_thermal_height_mm" value="<?= e($curThermH) ?>">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-semibold">Left Offset (mm)</label>
                                <input type="number" step="0.5" min="0" max="25" class="form-control form-control-sm" id="setPadLeft" name="default_thermal_pad_left_mm" value="<?= e($curPadLeft) ?>">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small fw-semibold">Top Offset (mm)</label>
                                <input type="number" step="0.5" min="0" max="25" class="form-control form-control-sm" id="setPadTop" name="default_thermal_pad_top_mm" value="<?= e($curPadTop) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top">
                        <span class="small text-secondary">Need to print stickers for non-asset products, cables, or boxes?</span>
                        <a href="<?= url('custom-labels') ?>" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-upc-scan me-1"></i> Open Custom Product Label Studio
                        </a>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
<script>
    function fillThermalPreset(w, h, pl, pt) {
        document.getElementById('setThermW').value = w;
        document.getElementById('setThermH').value = h;
        document.getElementById('setPadLeft').value = pl;
        document.getElementById('setPadTop').value = pt;
    }
</script>