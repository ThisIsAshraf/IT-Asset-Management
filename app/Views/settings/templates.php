<?php

/** @var array<string, string> $settings */
$selectedForm = trim((string)($_GET['form'] ?? 'allocation'));
$validForms   = ['allocation', 'clearance', 'gatepass', 'workorder', 'req_exp', 'quote_prop', 'reports_pdf', 'warranty_rules'];
if (!in_array($selectedForm, $validForms, true)) {
    $selectedForm = 'allocation';
}

// Resolve uploaded organization logo as base64 Data URI for instant live preview across all partials
$previewLogoUri = '';
$rawLogoPath    = trim((string)($settings['app_logo'] ?? ''));
if ($rawLogoPath !== '') {
    $diskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($rawLogoPath, '/\\');
    if (file_exists($diskPath) && is_file($diskPath)) {
        $ext  = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            default       => 'image/png',
        };
        $bytes = @file_get_contents($diskPath);
        if ($bytes !== false) {
            $previewLogoUri = 'data:' . $mime . ';base64,' . base64_encode($bytes);
        }
    }
}

$orgFallbackName = trim((string)($settings['app_name'] ?? 'NOOR STAFFING GROUP')) ?: 'NOOR STAFFING GROUP';
$templatesDir    = __DIR__ . '/templates';
?>

<style>
    .template-preview-shell {
        background: #cbd5e1;
        border: 1px solid #94a3b8;
        border-radius: 10px;
        padding: 16px;
        position: sticky;
        top: 16px;
    }

    .template-a4-viewport {
        max-height: 820px;
        overflow-y: auto;
        padding: 4px;
        display: flex;
        justify-content: center;
    }

    /* True ISO A4 Portrait Aspect Ratio (210mm x 297mm) */
    .template-paper-a4 {
        width: 100%;
        max-width: 595px;
        aspect-ratio: 210 / 297;
        min-height: 800px;
        background: #ffffff;
        border: 1px solid #94a3b8;
        box-shadow: 0 10px 28px rgba(15, 23, 42, 0.16);
        padding: 30px 34px;
        color: #111827;
        font-family: Arial, Helvetica, sans-serif;
        font-size: 0.72rem;
        line-height: 1.4;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .template-paper-a4 table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }

    .template-paper-a4 th,
    .template-paper-a4 td {
        border: 1px solid #4b5563;
        padding: 4px 7px;
        font-size: 0.68rem;
        vertical-align: middle;
    }

    .alloc-sec-title {
        font-weight: 700;
        font-size: 0.78rem;
        margin-top: 8px;
        margin-bottom: 3px;
    }

    .alloc-sec-sub {
        font-style: italic;
        color: #374151;
        font-size: 0.65rem;
        margin-bottom: 4px;
    }
</style>

<!-- Top Form Selector Bar -->
<div class="card shadow-sm mb-4 border-primary-subtle">
    <div class="card-body py-3">
        <div class="row g-3 align-items-center">
            <div class="col-12 col-xl-4">
                <label for="templateTypeSelector" class="form-label small fw-bold text-uppercase text-secondary mb-1">
                    <i class="bi bi-sliders2 text-primary me-1"></i> Select Form / Document Template
                </label>
                <select id="templateTypeSelector" class="form-select form-select-sm fw-semibold" onchange="switchTemplateEditor(this.value)">
                    <option value="allocation" <?= $selectedForm === 'allocation' ? 'selected' : '' ?>>
                        1. IT Equipment Allocation &amp; Handover Form (PDF + E-Sign)
                    </option>
                    <option value="clearance" <?= $selectedForm === 'clearance' ? 'selected' : '' ?>>
                        2. Offboarding IT Clearance &amp; Handover Certificate
                    </option>
                    <option value="gatepass" <?= $selectedForm === 'gatepass' ? 'selected' : '' ?>>
                        3. Asset Transfer Gate Pass &amp; Movement Slip
                    </option>
                    <option value="workorder" <?= $selectedForm === 'workorder' ? 'selected' : '' ?>>
                        4. Vendor Work Order &amp; Procurement Authorization
                    </option>
                    <option value="req_exp" <?= $selectedForm === 'req_exp' ? 'selected' : '' ?>>
                        5. Requisition &amp; Expense Reimbursement Forms (A4 PDF)
                    </option>
                    <option value="quote_prop" <?= $selectedForm === 'quote_prop' ? 'selected' : '' ?>>
                        6. Vendor Quote Comparison &amp; Approval Sheet
                    </option>
                    <option value="reports_pdf" <?= $selectedForm === 'reports_pdf' ? 'selected' : '' ?>>
                        7. Exported PDF Reports — Header, Colors &amp; Subtitles
                    </option>
                    <option value="warranty_rules" <?= $selectedForm === 'warranty_rules' ? 'selected' : '' ?>>
                        8. Category Warranty Rules &amp; PO Auto-Sync Terms
                    </option>
                </select>
            </div>
            <div class="col-12 col-xl-8">
                <div class="d-flex flex-wrap gap-1.5 justify-content-xl-end pt-xl-3">
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'allocation' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="allocation" onclick="switchTemplateEditor('allocation')">
                        <i class="bi bi-file-earmark-text me-1"></i> Allocation
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'clearance' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="clearance" onclick="switchTemplateEditor('clearance')">
                        <i class="bi bi-person-check me-1"></i> Clearance
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'gatepass' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="gatepass" onclick="switchTemplateEditor('gatepass')">
                        <i class="bi bi-truck me-1"></i> Gate Pass
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'workorder' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="workorder" onclick="switchTemplateEditor('workorder')">
                        <i class="bi bi-file-earmark-richtext me-1"></i> Work Order
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'req_exp' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="req_exp" onclick="switchTemplateEditor('req_exp')">
                        <i class="bi bi-receipt me-1"></i> Requisition &amp; Expense
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'quote_prop' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="quote_prop" onclick="switchTemplateEditor('quote_prop')">
                        <i class="bi bi-kanban me-1"></i> Quote Comparison
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'reports_pdf' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="reports_pdf" onclick="switchTemplateEditor('reports_pdf')">
                        <i class="bi bi-file-earmark-pdf me-1"></i> PDF Reports
                    </button>
                    <button type="button" class="btn btn-sm <?= $selectedForm === 'warranty_rules' ? 'btn-primary' : 'btn-outline-secondary' ?> tpl-quick-pill" data-target="warranty_rules" onclick="switchTemplateEditor('warranty_rules')">
                        <i class="bi bi-shield-check me-1"></i> Warranty Rules
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
foreach ($validForms as $partialKey) {
    require $templatesDir . '/' . $partialKey . '.php';
}
?>

<script>
    const defaultOrgName = <?= json_encode($orgFallbackName, JSON_UNESCAPED_UNICODE) ?>;

    function switchTemplateEditor(formKey) {
        const selector = document.getElementById('templateTypeSelector');
        if (selector && selector.value !== formKey) {
            selector.value = formKey;
        }

        document.querySelectorAll('.template-panel').forEach(panel => {
            panel.classList.toggle('d-none', panel.id !== ('panel-' + formKey));
        });

        document.querySelectorAll('.tpl-quick-pill').forEach(btn => {
            const active = (btn.dataset.target === formKey);
            btn.classList.toggle('btn-primary', active);
            btn.classList.toggle('btn-outline-secondary', !active);
        });

        const urlObj = new URL(window.location.href);
        urlObj.searchParams.set('tab', 'templates');
        urlObj.searchParams.set('form', formKey);
        window.history.replaceState({}, '', urlObj.toString());
    }
</script>