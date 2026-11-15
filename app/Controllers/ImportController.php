<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ImportService;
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

        self::view('import/index', [
            'result'       => $result,
            'baseCurrency' => $baseCurrency,
        ], 'Bulk Excel & CSV Import');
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
