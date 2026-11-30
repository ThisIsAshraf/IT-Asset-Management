<?php

/** @var array<string, mixed>|null $result */
/** @var string $activeMode */
/** @var string $baseCurrency */
/** @var string $orgPrefix */
/** @var array<int, array<string, mixed>> $branches */
/** @var array<int, array<string, mixed>> $categories */
/** @var array<int, array{header: string, req: string, rule: string}> $columnDefs */

$result       = $result ?? null;
$activeMode   = $activeMode ?? 'onboarding';
$baseCurrency = $baseCurrency ?? 'USD';
$orgPrefix    = $orgPrefix ?? 'NSG';
$branches     = $branches ?? [];
$categories   = $categories ?? [];
$columnDefs   = $columnDefs ?? [];

// Paginate imported onboarding records
$allRecords   = is_array($result['records'] ?? null) ? $result['records'] : [];
$totalRecords = count($allRecords);
$perPage      = max(10, min(100, (int)($_GET['per_page'] ?? 10)));
$totalPages   = max(1, (int)ceil($totalRecords / $perPage));
$currentPage  = max(1, min($totalPages, (int)($_GET['p'] ?? 1)));
$offset       = ($currentPage - 1) * $perPage;
$pageRecords  = array_slice($allRecords, $offset, $perPage);
?>

<!-- Active Branch & Category Reference Strip -->
<div class="card shadow-sm mb-4">
    <div class="card-body py-2.5 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2 small">
        <div>
            <span class="fw-bold text-dark me-1"><i class="bi bi-building text-primary me-1"></i> Active Branches:</span>
            <?php if (empty($branches)): ?>
                <span class="text-danger">None configured — create branches first</span>
            <?php else: ?>
                <?php foreach ($branches as $b): ?>
                    <span class="badge text-bg-light border font-monospace me-1"><?= e($b['code']) ?> (<?= e($b['currency_code'] ?? $baseCurrency) ?>)</span>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div>
            <span class="fw-bold text-dark me-1"><i class="bi bi-tags text-primary me-1"></i> Active Categories:</span>
            <?php if (empty($categories)): ?>
                <span class="text-danger">None configured — create categories first</span>
            <?php else: ?>
                <?php foreach ($categories as $c): ?>
                    <span class="badge text-bg-light border me-1"><strong><?= (int)$c['code'] ?></strong>: <?= e($c['name']) ?></span>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Import Mode Switcher Tabs -->
<ul class="nav nav-pills mb-4 gap-2" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeMode === 'onboarding' ? 'active' : '' ?>"
            id="tab-onboarding-btn"
            data-bs-toggle="pill"
            data-bs-target="#pane-onboarding"
            type="button"
            role="tab">
            <i class="bi bi-people-fill me-1"></i> 1. Unified Staff + Assigned Assets Onboarding (Fresh DB / Full Migration)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $activeMode === 'assets' ? 'active' : '' ?>"
            id="tab-assets-btn"
            data-bs-toggle="pill"
            data-bs-target="#pane-assets"
            type="button"
            role="tab">
            <i class="bi bi-laptop me-1"></i> 2. Standard Asset-Only Import (Existing 12-Column Format)
        </button>
    </li>
</ul>

<div class="tab-content">
    <!-- TAB 1: Unified Staff + Assigned Assets Onboarding Import -->
    <div class="tab-pane fade <?= $activeMode === 'onboarding' ? 'show active' : '' ?>" id="pane-onboarding" role="tabpanel">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card shadow-sm mb-4 border-primary-subtle">
                    <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-person-plus-fill text-primary me-1"></i> Upload Staff &amp; Asset Onboarding Sheet</span>
                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= count($columnDefs) ?> Columns</span>
                    </div>
                    <div class="card-body">
                        <p class="text-secondary small">
                            Designed for a fresh database where <strong>Branches</strong> and <strong>Categories</strong> already exist. Automatically creates or matches <strong>Employees</strong> (<code><?= e($orgPrefix) ?>-BRANCH-DEPT-001</code>), registers <strong>Assets</strong> (<code><?= e($orgPrefix) ?>-BRANCH-CAT00001</code>), links <strong>POs</strong>, logs <strong>Warranties</strong>, and assigns custody with historical dates.
                        </p>
                        <form method="post" action="<?= url('bulk-onboarding-import') ?>" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Spreadsheet File (.xlsx, .xls, .csv)</label>
                                <input class="form-control" type="file" name="onboarding_spreadsheet" accept=".xlsx,.xls,.csv" required>
                            </div>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="dry_run" value="1" id="onboardingDryRunChk">
                                <label class="form-check-label small" for="onboardingDryRunChk">
                                    <strong>Validate Only (Dry Run)</strong> — Check rows for errors without saving to database
                                </label>
                            </div>
                            <button class="btn btn-primary w-100">
                                <i class="bi bi-cloud-upload me-1"></i> Upload &amp; Process Onboarding Sheet
                            </button>
                        </form>
                        <hr>
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="small text-secondary">Color-coded Excel template + Reference tab:</span>
                            <a class="btn btn-sm btn-outline-primary flex-shrink-0" href="<?= url('import-onboarding-template') ?>">
                                <i class="bi bi-file-earmark-excel me-1"></i> Download Template (.xlsx)
                            </a>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-1">
                        <span>Column Requirement Guide</span>
                        <div class="d-flex gap-1" style="font-size: 0.7rem;">
                            <span class="badge text-bg-danger">Mandatory</span>
                            <span class="badge text-bg-warning">Conditional</span>
                            <span class="badge text-bg-secondary">Optional</span>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <ul class="list-group list-group-flush small" style="max-height: 440px; overflow-y: auto;">
                            <?php foreach ($columnDefs as $idx => $col): ?>
                                <?php
                                $badgeClass = match ($col['req']) {
                                    'mandatory'   => 'text-bg-danger',
                                    'conditional' => 'text-bg-warning',
                                    default       => 'text-bg-light border text-secondary',
                                };
                                $cleanHeader = trim((string)preg_replace('/\s*\[(MANDATORY|CONDITIONAL|OPTIONAL)\]/', '', $col['header']));
                                ?>
                                <li class="list-group-item py-2">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span><strong>Col <?= $idx + 1 ?>:</strong> <?= e($cleanHeader) ?></span>
                                        <span class="badge <?= $badgeClass ?>" style="font-size: 0.68rem;"><?= strtoupper($col['req']) ?></span>
                                    </div>
                                    <div class="text-secondary" style="font-size: 0.75rem;"><?= e($col['rule']) ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <?php if ($result && ($result['mode'] ?? '') === 'onboarding'): ?>
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span>
                                <?php if (!empty($result['dry_run'])): ?>
                                    <span class="badge text-bg-warning me-1">DRY RUN PREVIEW</span> Validation Summary
                                <?php else: ?>
                                    Onboarding Import Summary
                                <?php endif; ?>
                            </span>
                            <?php if (!empty($allRecords)): ?>
                                <a href="<?= url('import-onboarding-receipt') ?>" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-download me-1"></i> Export Result CSV
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <div class="row g-2 text-center mb-3">
                                <div class="col-6 col-md-4">
                                    <div class="p-2.5 border rounded bg-light">
                                        <div class="text-secondary small">Staff Created / Updated</div>
                                        <div class="fs-5 fw-bold text-primary">
                                            <?= (int)($result['employees_created'] ?? 0) ?> <span class="small fw-normal text-secondary">/ <?= (int)($result['employees_updated'] ?? 0) ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4">
                                    <div class="p-2.5 border rounded bg-light">
                                        <div class="text-secondary small">Assets &amp; Assigned</div>
                                        <div class="fs-5 fw-bold text-success">
                                            <?= (int)($result['assets_created'] ?? 0) ?> <span class="small fw-normal text-secondary">(<?= (int)($result['assignments_created'] ?? 0) ?> assigned)</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12 col-md-4">
                                    <div class="p-2.5 border rounded bg-light">
                                        <div class="text-secondary small">Warranties / Skipped</div>
                                        <div class="fs-5 fw-bold">
                                            <span class="text-info"><?= (int)($result['warranties_created'] ?? 0) ?></span>
                                            <span class="text-secondary mx-1">/</span>
                                            <span class="text-danger"><?= (int)($result['skipped'] ?? 0) ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($result['errors'])): ?>
                                <div class="alert alert-warning mb-3">
                                    <h6 class="fw-bold mb-2">Notices &amp; Row Warnings (<?= count($result['errors']) ?>):</h6>
                                    <ul class="mb-0 small" style="max-height: 180px; overflow-y: auto;">
                                        <?php foreach ($result['errors'] as $err): ?>
                                            <li><?= e($err) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($pageRecords)): ?>
                                <div class="table-responsive border rounded">
                                    <table class="table table-sm table-hover align-middle mb-0 small">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Row</th>
                                                <th>Employee</th>
                                                <th>Branch</th>
                                                <th>Generated Tag</th>
                                                <th>Asset &amp; Serial</th>
                                                <th>PO / Cost</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pageRecords as $rec): ?>
                                                <tr>
                                                    <td class="text-secondary">#<?= e($rec['row']) ?></td>
                                                    <td>
                                                        <div class="fw-semibold text-dark"><?= e($rec['employee']) ?></div>
                                                        <span class="badge text-bg-light border" style="font-size: 0.68rem;"><?= e($rec['emp_state']) ?></span>
                                                    </td>
                                                    <td><span class="badge text-bg-dark font-monospace"><?= e($rec['branch']) ?></span></td>
                                                    <td class="font-monospace fw-bold text-primary"><?= e($rec['asset_tag']) ?></td>
                                                    <td>
                                                        <div><?= e($rec['asset']) ?></div>
                                                        <div class="text-secondary font-monospace" style="font-size: 0.72rem;">S/N: <?= e($rec['serial']) ?></div>
                                                    </td>
                                                    <td class="text-nowrap">
                                                        <div><?= e($rec['cost']) ?></div>
                                                        <?php if (($rec['po'] ?? '—') !== '—'): ?>
                                                            <div class="text-secondary font-monospace" style="font-size: 0.7rem;">PO: <?= e($rec['po']) ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <?php if ($totalPages > 1): ?>
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                                        <div class="small text-secondary">
                                            Showing <?= $offset + 1 ?>–<?= min($totalRecords, $offset + $perPage) ?> of <?= number_format($totalRecords) ?> processed rows
                                        </div>
                                        <nav aria-label="Onboarding import results pagination">
                                            <ul class="pagination pagination-sm mb-0">
                                                <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                                    <a class="page-link" href="<?= e(url('import', ['mode' => 'onboarding', 'per_page' => $perPage, 'p' => max(1, $currentPage - 1)])) ?>">&laquo; Prev</a>
                                                </li>
                                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                                    <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                                        <a class="page-link" href="<?= e(url('import', ['mode' => 'onboarding', 'per_page' => $perPage, 'p' => $p])) ?>"><?= $p ?></a>
                                                    </li>
                                                <?php endfor; ?>
                                                <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                                    <a class="page-link" href="<?= e(url('import', ['mode' => 'onboarding', 'per_page' => $perPage, 'p' => min($totalPages, $currentPage + 1)])) ?>">Next &raquo;</a>
                                                </li>
                                            </ul>
                                        </nav>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card shadow-sm">
                        <div class="card-body text-center py-5">
                            <i class="bi bi-file-earmark-excel fs-1 text-primary d-block mb-2"></i>
                            <h5 class="fw-bold mb-2">One-Step Employee &amp; Hardware Onboarding</h5>
                            <p class="text-secondary small mb-3 mx-auto" style="max-width: 500px;">
                                Download the color-coded Excel template (<strong>Red</strong> = Mandatory, <strong>Amber</strong> = Conditional, <strong>Dark Slate</strong> = Optional). Repeat an employee's email or code across multiple rows to assign multiple items (Laptop, Monitor, Headset), include PO numbers, historical assignment dates, and warranty expiry dates, and run a Dry Run first if desired.
                            </p>
                            <a class="btn btn-primary" href="<?= url('import-onboarding-template') ?>">
                                <i class="bi bi-download me-1"></i> Download Color-Coded Onboarding Template (.xlsx)
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 2: Existing Standard Asset-Only Import -->
    <div class="tab-pane fade <?= $activeMode === 'assets' ? 'show active' : '' ?>" id="pane-assets" role="tabpanel">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-white fw-bold">Upload Asset-Only Inventory Spreadsheet</div>
                    <div class="card-body">
                        <p class="text-secondary small">
                            Upload an Excel (.xlsx, .xls) or CSV sheet of hardware items. Assets will be registered atomically, duplicate serial numbers skipped, and official Asset Tags generated automatically.
                        </p>
                        <form method="post" action="<?= url('bulk-import') ?>" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <div class="mb-3">
                                <label class="form-label">Spreadsheet File (.xlsx, .xls, .csv)</label>
                                <input class="form-control" type="file" name="spreadsheet" accept=".xlsx,.xls,.csv" required>
                            </div>
                            <button class="btn btn-primary w-100">Upload &amp; Import Assets</button>
                        </form>
                        <hr>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small text-secondary">Need the 12-column template?</span>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= url('import-template') ?>">Download Asset Template</a>
                        </div>
                    </div>
                </div>

                <div class="card shadow-sm">
                    <div class="card-header bg-white fw-bold">Expected Column Structure (12 Columns)</div>
                    <div class="card-body p-0">
                        <ul class="list-group list-group-flush small">
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 1: Asset Name</strong> <span class="badge text-bg-danger">MANDATORY</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 2: Branch Code</strong> <span class="badge text-bg-danger">MANDATORY</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 3: Category Code</strong> <span class="badge text-bg-danger">MANDATORY</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 4: Manufacturer</strong> <span class="text-secondary">Optional (Dell, Apple)</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 5: Model</strong> <span class="text-secondary">Optional</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 6: Serial Number</strong> <span class="text-secondary">Checked for duplicates</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 7: Unit Cost</strong> <span class="text-secondary">e.g. 1200.00</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 8: Currency</strong> <span class="text-secondary">Defaults to <?= e($baseCurrency) ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 9: Condition</strong> <span class="text-secondary">new, good, fair, damaged</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 10: Employee Code</strong> <span class="text-secondary">Optional (Auto-assigns)</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 11: Notes</strong> <span class="text-secondary">Optional</span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between">
                                <strong>Column 12: Previous Asset Tag</strong> <span class="text-secondary">Optional (Legacy Sheet ID)</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <?php if ($result && ($result['mode'] ?? '') === 'assets'): ?>
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold">Asset Import Summary</div>
                        <div class="card-body">
                            <div class="row g-3 text-center mb-3">
                                <div class="col-6">
                                    <div class="p-3 border rounded bg-light">
                                        <div class="text-secondary small">Successfully Created</div>
                                        <div class="fs-2 fw-bold text-success"><?= (int)($result['imported'] ?? 0) ?></div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="p-3 border rounded bg-light">
                                        <div class="text-secondary small">Skipped / Failed</div>
                                        <div class="fs-2 fw-bold text-danger"><?= (int)($result['skipped'] ?? 0) ?></div>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($result['errors'])): ?>
                                <div class="alert alert-warning mb-0">
                                    <h6 class="fw-bold mb-2">Notice &amp; Error Log:</h6>
                                    <ul class="mb-0 small" style="max-height: 240px; overflow-y: auto;">
                                        <?php foreach ($result['errors'] as $err): ?>
                                            <li><?= e($err) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card shadow-sm">
                        <div class="card-body text-center py-5">
                            <h5 class="fw-bold mb-2">Standard Asset-Only Spreadsheet Import</h5>
                            <p class="text-secondary small mb-3">
                                Click "Download Asset Template", populate your existing device inventory, and upload it on the left panel.
                            </p>
                            <a class="btn btn-outline-primary" href="<?= url('import-template') ?>">Download Asset CSV Template</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>