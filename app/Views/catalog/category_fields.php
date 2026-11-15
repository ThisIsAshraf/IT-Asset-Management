<?php

/** @var array<string, mixed> $cat */
/** @var array<int, array<string, mixed>> $fields */
$cat    = $cat ?? [];
$fields = $fields ?? [];
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Add Custom Specification Field</div>
            <div class="card-body">
                <form method="post" action="<?= url('spec-def-create') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">

                    <div class="mb-3">
                        <label class="form-label">Field Label</label>
                        <input class="form-control" name="field_label" placeholder="e.g. RAM, Screen Size, Panel Type" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Input Type</label>
                        <select class="form-select" name="field_type" id="fieldTypeSelect" onchange="toggleSelectOptions(this.value)">
                            <option value="text">Text Field</option>
                            <option value="number">Numeric Value</option>
                            <option value="select">Dropdown Selection</option>
                        </select>
                    </div>
                    <div class="mb-3 d-none" id="fieldOptionsBox">
                        <label class="form-label">Dropdown Options (Comma separated)</label>
                        <input class="form-control" name="field_options" placeholder="e.g. 8GB, 16GB, 32GB, 64GB">
                        <div class="form-text">Separate allowable dropdown choices with commas.</div>
                    </div>
                    <button class="btn btn-primary w-100">Add Field</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Configured Specification Fields for <?= e($cat['name']) ?></span>
                <a href="<?= url('categories') ?>" class="btn btn-sm btn-outline-secondary">Back to Categories</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Field Label</th>
                            <th>Attribute Key</th>
                            <th>Type</th>
                            <th>Dropdown Options</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($fields)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-4">No custom specification fields configured for this category yet.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($fields as $f): ?>
                            <tr>
                                <td class="fw-bold"><?= e($f['field_label']) ?></td>
                                <td><span class="font-monospace small text-secondary"><?= e($f['field_name']) ?></span></td>
                                <td><span class="badge text-bg-light border text-capitalize"><?= e($f['field_type']) ?></span></td>
                                <td class="small">
                                    <?php
                                    if ($f['field_options']) {
                                        $opts = json_decode($f['field_options'], true);
                                        echo e(implode(', ', $opts));
                                    } else {
                                        echo '—';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <form method="post" action="<?= url('spec-def-delete') ?>" onsubmit="return confirm('Delete this custom attribute field? Existing values will be deleted.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="spec_def_id" value="<?= $f['id'] ?>">
                                        <input type="hidden" name="category_id" value="<?= $cat['id'] ?>">
                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script>
    function toggleSelectOptions(type) {
        const box = document.getElementById('fieldOptionsBox');
        if (type === 'select') {
            box.classList.remove('d-none');
        } else {
            box.classList.add('d-none');
        }
    }
</script>