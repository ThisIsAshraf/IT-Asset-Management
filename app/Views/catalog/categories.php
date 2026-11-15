<?php

/** @var array<int, array<string, mixed>> $categories */
$categories = $categories ?? [];
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">New Asset Category</div>
            <div class="card-body">
                <form method="post" action="<?= url('category-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Single-Digit Code (0-9)</label>
                        <input class="form-control" type="number" min="0" max="9" name="code" placeholder="e.g. 5" required>
                        <div class="form-text">Permanent identifier for Asset IDs (e.g., Code 1 = Laptops).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Category Name</label>
                        <input class="form-control" name="name" placeholder="e.g. Tablet" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description (Optional)</label>
                        <textarea class="form-control" name="description" rows="2"></textarea>
                    </div>
                    <button class="btn btn-primary w-100">Create Category</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Registered Categories</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Category Name</th>
                            <th>Description</th>
                            <th>Custom Specs</th>
                            <th>Total Assets</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $c): ?>
                            <tr>
                                <td><span class="badge text-bg-primary fs-6"><?= $c['code'] ?></span></td>
                                <td class="fw-semibold"><?= e($c['name']) ?></td>
                                <td class="text-secondary small"><?= e($c['description'] ?? '—') ?></td>
                                <td>
                                    <a href="<?= url('category-fields', ['id' => $c['id']]) ?>" class="btn btn-sm btn-outline-primary">
                                        <?= $c['spec_count'] ?> Fields &raquo;
                                    </a>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= $c['asset_count'] ?></span></td>
                                <td>
                                    <?= $c['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                </td>
                                <td>
                                    <form method="post" action="<?= url('category-toggle') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                        <button class="btn btn-sm btn-outline-secondary" <?= $c['asset_count'] > 0 ? 'title="Assets exist under this category"' : '' ?>>
                                            <?= $c['is_active'] ? 'Disable' : 'Enable' ?>
                                        </button>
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