<?php

/** @var array<int, array<string, mixed>> $vendors */
$vendors = $vendors ?? [];
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">Register Hardware Supplier</div>
            <div class="card-body">
                <form method="post" action="<?= url('vendor-create') ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Vendor Company Name</label>
                        <input class="form-control" name="name" placeholder="e.g. Dell Direct, CDW, Star Tech" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Account Representative / Contact</label>
                        <input class="form-control" name="contact_name" placeholder="e.g. Jane Smith">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input class="form-control" type="email" name="email" placeholder="sales@vendor.com">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input class="form-control" name="phone" placeholder="e.g. +1 800-555-0199">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Office Address</label>
                        <textarea class="form-control" name="address" rows="2"></textarea>
                    </div>
                    <button class="btn btn-primary w-100">Save Vendor</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span>Approved Suppliers &amp; Maintenance Vendors</span>
                <span class="badge bg-secondary"><?= count($vendors) ?> Vendors</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Vendor Name</th>
                            <th>Representative</th>
                            <th>Contact Details</th>
                            <th>Purchases</th>
                            <th>Repairs</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($vendors)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-secondary py-4">No vendors registered yet.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($vendors as $v): ?>
                            <tr>
                                <td class="fw-bold"><?= e($v['name']) ?></td>
                                <td><?= e($v['contact_name'] ?? '—') ?></td>
                                <td>
                                    <div class="small"><?= e($v['email'] ?? 'No email') ?></div>
                                    <div class="small text-secondary"><?= e($v['phone'] ?? '') ?></div>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= $v['po_count'] ?> POs</span></td>
                                <td><span class="badge bg-light text-dark border"><?= $v['repair_count'] ?> Tickets</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>