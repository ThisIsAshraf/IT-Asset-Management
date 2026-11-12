<?php

declare(strict_types=1);

namespace App\Controllers;

use App\ImportService;
use App\Router;
use RuntimeException;
use Throwable;

/**
 * ImportController
 *
 * Manages bulk Excel & CSV inventory ingestion (`index`, `process`).
 */
final class ImportController extends BaseController
{
    /**
     * Render the Bulk Excel & CSV Import view (?page=import).
     */
    public static function index(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $result       = $_SESSION['_import_result'] ?? null;
        $baseCurrency = SettingsController::getBaseCurrency();
        unset($_SESSION['_import_result']);

        Router::layout('Bulk Excel & CSV Import', function () use ($result, $baseCurrency) { ?>
            <div class="row g-4">
                <div class="col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold">Upload Inventory Spreadsheet</div>
                        <div class="card-body">
                            <p class="text-secondary small">
                                Upload your existing Excel (.xlsx, .xls) or CSV sheet. Assets will be registered atomically, duplicate serial numbers skipped, and official Asset Tags generated automatically.
                            </p>
                            <form method="post" action="<?= url('bulk-import') ?>" enctype="multipart/form-data">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Spreadsheet File (.xlsx, .xls, .csv)</label>
                                    <input class="form-control" type="file" name="spreadsheet" accept=".xlsx,.xls,.csv" required>
                                </div>
                                <button class="btn btn-primary w-100">Upload & Import Records</button>
                            </form>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small text-secondary">Need the column template?</span>
                                <a class="btn btn-sm btn-outline-secondary" href="<?= url('import-template') ?>">Download Sample Template</a>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Expected Column Structure</div>
                        <div class="card-body p-0">
                            <ul class="list-group list-group-flush small">
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 1: Asset Name</strong> <span class="text-danger">Required</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 2: Branch Code</strong> <span class="text-danger">e.g. DHK, NYC, MNL</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between">
                                    <strong>Column 3: Category Code</strong> <span class="text-danger">0-9 (1=Laptop, 2=Monitor)</span>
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
                    <?php if ($result): ?>
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white fw-bold">Import Summary</div>
                            <div class="card-body">
                                <div class="row g-3 text-center mb-3">
                                    <div class="col-6">
                                        <div class="p-3 border rounded bg-light">
                                            <div class="text-secondary small">Successfully Created</div>
                                            <div class="fs-2 fw-bold text-success"><?= $result['imported'] ?></div>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="p-3 border rounded bg-light">
                                            <div class="text-secondary small">Skipped / Failed</div>
                                            <div class="fs-2 fw-bold text-danger"><?= $result['skipped'] ?></div>
                                        </div>
                                    </div>
                                </div>

                                <?php if (!empty($result['errors'])): ?>
                                    <div class="alert alert-warning mb-0">
                                        <h6 class="fw-bold mb-2">Notice & Error Log:</h6>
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
                                <h5 class="fw-bold mb-2">Ready to Migrate Your Spreadsheets</h5>
                                <p class="text-secondary small mb-3">
                                    Click "Download Sample Template", populate your existing device inventory, and upload it on the left panel.
                                </p>
                                <a class="btn btn-outline-primary" href="<?= url('import-template') ?>">Download CSV Template</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
<?php });
    }

    /**
     * Process an uploaded spreadsheet batch import (?page=bulk-import).
     */
    public static function process(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $uid = self::userId();

        try {
            if (!isset($_FILES['spreadsheet']) || $_FILES['spreadsheet']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Please choose a valid spreadsheet file to upload.');
            }
            $result = ImportService::import($_FILES['spreadsheet'], $uid);
            $_SESSION['_import_result'] = $result;
            flash('success', "Import finished: {$result['imported']} assets created successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Import failed: ' . $e->getMessage());
        }

        redirect(url('import'));
    }
}
