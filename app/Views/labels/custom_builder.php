<?php

/** @var string $defaultStyle */
/** @var string $defaultMode */
/** @var string $companyName */
/** @var string $footerText */
/** @var array<string, string> $styles */
$defaultStyle = $defaultStyle ?? 'hybrid';
$defaultMode  = $defaultMode ?? 'thermal';
$companyName  = $companyName ?? 'Noor Staffing Group';
$footerText   = $footerText ?? ('Property of ' . $companyName);
$styles       = $styles ?? \App\Controllers\LabelController::STYLES;
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="mb-0 fw-bold">Custom Product &amp; Item Label Generator</h6>
                    <small class="text-secondary">Create and bulk-print QR &amp; barcode labels for any non-asset items, boxes, cables, mice, headphones, or peripherals.</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="addCustomLabelRow()">
                    <i class="bi bi-plus-lg me-1"></i> Add Another Item
                </button>
            </div>
            <div class="card-body">
                <form method="get" target="_blank" id="customLabelForm">
                    <input type="hidden" name="page" value="custom-label-print">

                    <div class="row g-3 mb-4 pb-3 border-bottom">
                        <div class="col-12 col-md-5">
                            <label class="form-label small fw-bold">Label Style Template</label>
                            <select class="form-select form-select-sm" name="style">
                                <?php foreach ($styles as $sKey => $sLabel): ?>
                                    <option value="<?= e($sKey) ?>" <?= $defaultStyle === $sKey ? 'selected' : '' ?>><?= e($sLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-bold">Printer Output Mode</label>
                            <select class="form-select form-select-sm" name="mode">
                                <option value="thermal" <?= $defaultMode === 'thermal' ? 'selected' : '' ?>>Thermal Roll Printer</option>
                                <option value="a4" <?= $defaultMode === 'a4' ? 'selected' : '' ?>>A4 Sticker Sheet (Grid)</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small fw-bold">Footer / Notice</label>
                            <input class="form-control form-control-sm" name="footer_text" value="<?= e($footerText) ?>">
                        </div>
                    </div>

                    <div id="customItemsContainer" class="d-grid gap-3 mb-4">
                        <div class="p-3 border rounded bg-light custom-item-row">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge text-bg-dark">Item #1</span>
                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 d-none remove-row-btn" onclick="removeCustomLabelRow(this)">Remove</button>
                            </div>
                            <div class="row g-2">
                                <div class="col-12 col-md-4">
                                    <label class="form-label small mb-1">Primary Code / SKU / Barcode *</label>
                                    <input class="form-control form-control-sm font-monospace" name="items[0][code]" placeholder="e.g. PRD-100265" required>
                                </div>
                                <div class="col-12 col-md-5">
                                    <label class="form-label small mb-1">Product / Item Title *</label>
                                    <input class="form-control form-control-sm" name="items[0][title]" placeholder="e.g. Logitech Wireless Mouse" required>
                                </div>
                                <div class="col-12 col-md-3">
                                    <label class="form-label small mb-1">Print Copies *</label>
                                    <input type="number" min="1" max="100" class="form-control form-control-sm" name="items[0][qty]" value="1" required>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small mb-1">Line 1 (e.g. Branch / Dept)</label>
                                    <input class="form-control form-control-sm" name="items[0][line1]" placeholder="e.g. Dhaka IT Store">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small mb-1">Line 2 (e.g. Serial / Batch)</label>
                                    <input class="form-control form-control-sm" name="items[0][line2]" placeholder="e.g. Batch: 2026-Q4">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small mb-1">Custom QR Payload (Optional)</label>
                                    <input class="form-control form-control-sm" name="items[0][qr_data]" placeholder="Defaults to Code above">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="small text-secondary">Opens in the interactive Label Print Studio where you can tweak mm dimensions and switch styles live.</span>
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="bi bi-printer-fill me-1"></i> Generate &amp; Preview Labels
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Visual Template Reference Guide -->
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">Included Sticker Styles</h6>
            </div>
            <div class="list-group list-group-flush small">
                <div class="list-group-item">
                    <div class="fw-bold">1. Classic Enterprise Header</div>
                    <div class="text-secondary">Top organization bar with branch pill, asset tag, model, 1D barcode, and QR code.</div>
                </div>
                <div class="list-group-item">
                    <div class="fw-bold">2. Dual Hybrid Tag</div>
                    <div class="text-secondary">Bold top title, square QR on left, 3 detail lines on right, and full-width 1D barcode at bottom.</div>
                </div>
                <div class="list-group-item">
                    <div class="fw-bold">3. Square QR Property Tag</div>
                    <div class="text-secondary">Large centered QR code with bold <code>PROPERTY OF</code> ownership callout.</div>
                </div>
                <div class="list-group-item">
                    <div class="fw-bold">4. Industrial High-Contrast</div>
                    <div class="text-secondary">Solid black header bar with white company name, centered barcode, and <code>Do not remove</code> notice.</div>
                </div>
                <div class="list-group-item">
                    <div class="fw-bold">5. Minimal Logo + QR</div>
                    <div class="text-secondary">Clean company logo on the left paired with a scannable QR code &amp; ID on the right.</div>
                </div>
                <div class="list-group-item">
                    <div class="fw-bold">6. Double-Border Spec Card</div>
                    <div class="text-secondary">Classic double-lined border with logo, ownership header, and 3 key-value spec lines next to a QR code.</div>
                </div>
                <div class="list-group-item">
                    <div class="fw-bold">7. Micro Accessory (QR + Asset ID)</div>
                    <div class="text-secondary">Compact centered QR code with crisp Asset ID below—built for mice, headphones, and dongles (<code>30×20mm</code>).</div>
                </div>
                <div class="list-group-item">
                    <div class="fw-bold">8. Micro QR Only (Ultra-Compact)</div>
                    <div class="text-secondary">Full-size scannable QR code with zero text—ideal for tiny <code>25×25mm</code> or <code>20×20mm</code> micro stickers.</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    let customRowIdx = 1;

    function addCustomLabelRow() {
        const container = document.getElementById('customItemsContainer');
        const idx = customRowIdx++;
        const div = document.createElement('div');
        div.className = 'p-3 border rounded bg-light custom-item-row';
        div.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge text-bg-dark">Item #${idx + 1}</span>
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 remove-row-btn" onclick="removeCustomLabelRow(this)">Remove</button>
            </div>
            <div class="row g-2">
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1">Primary Code / SKU / Barcode *</label>
                    <input class="form-control form-control-sm font-monospace" name="items[${idx}][code]" placeholder="e.g. PRD-100266" required>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label small mb-1">Product / Item Title *</label>
                    <input class="form-control form-control-sm" name="items[${idx}][title]" placeholder="e.g. Wireless Keyboard" required>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1">Print Copies *</label>
                    <input type="number" min="1" max="100" class="form-control form-control-sm" name="items[${idx}][qty]" value="1" required>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1">Line 1 (e.g. Branch / Dept)</label>
                    <input class="form-control form-control-sm" name="items[${idx}][line1]" placeholder="e.g. NYC Office">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1">Line 2 (e.g. Serial / Batch)</label>
                    <input class="form-control form-control-sm" name="items[${idx}][line2]" placeholder="e.g. Date: <?= date('d.m.Y') ?>">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1">Custom QR Payload (Optional)</label>
                    <input class="form-control form-control-sm" name="items[${idx}][qr_data]" placeholder="Defaults to Code above">
                </div>
            </div>
        `;
        container.appendChild(div);
        syncRemoveButtons();
    }

    function removeCustomLabelRow(btn) {
        btn.closest('.custom-item-row').remove();
        syncRemoveButtons();
    }

    function syncRemoveButtons() {
        const rows = document.querySelectorAll('.custom-item-row');
        rows.forEach((row) => {
            const btn = row.querySelector('.remove-row-btn');
            if (btn) btn.classList.toggle('d-none', rows.length <= 1);
        });
    }
</script>