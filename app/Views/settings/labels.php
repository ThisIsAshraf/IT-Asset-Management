<div class="row g-4">
    <div class="col-12 col-lg-8">
        <form method="post" action="<?= url('settings-save') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="labels">
            <input type="hidden" name="return_tab" value="labels">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h6 class="mb-0 fw-bold">Label &amp; Sticker Style Defaults</h6>
                        <small class="text-secondary">Choose the default sticker template used when printing asset tags or custom product labels.</small>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary px-3">
                        <i class="bi bi-check2 me-1"></i> Save Label Style
                    </button>
                </div>
                <div class="card-body">
                    <?php $curStyle = $settings['default_label_style'] ?? 'classic'; ?>
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Default Sticker Template</label>
                            <select class="form-select" name="default_label_style">
                                <option value="classic" <?= $curStyle === 'classic' ? 'selected' : '' ?>>1. Classic Enterprise Header (Tag + Barcode + QR)</option>
                                <option value="hybrid" <?= $curStyle === 'hybrid' ? 'selected' : '' ?>>2. Dual Hybrid Tag (Bold Header + Left QR + Bottom Barcode)</option>
                                <option value="square_qr" <?= $curStyle === 'square_qr' ? 'selected' : '' ?>>3. Square QR Property Tag (Centered QR + Property Of)</option>
                                <option value="industrial" <?= $curStyle === 'industrial' ? 'selected' : '' ?>>4. Industrial High-Contrast (Black Banner + Barcode + Do Not Remove)</option>
                                <option value="minimal_logo" <?= $curStyle === 'minimal_logo' ? 'selected' : '' ?>>5. Minimal Logo + QR (Company Logo Left + QR Right)</option>
                                <option value="double_border" <?= $curStyle === 'double_border' ? 'selected' : '' ?>>6. Double-Border Spec Card (Framed Item / Date / Division + QR)</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label fw-semibold">Default Footer / Warning Text</label>
                            <input class="form-control" name="label_footer_text" value="<?= e($settings['label_footer_text'] ?? 'Property of Noor Staffing Group') ?>" placeholder="e.g. Property of NSG — Do not remove">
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