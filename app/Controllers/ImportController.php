<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ImportService;
use App\Services\OnboardingImportService;
use RuntimeException;
use Throwable;

/**
 * ImportController
 *
 * Manages bulk Excel & CSV inventory ingestion and combined Employee + Asset onboarding imports.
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
        $activeMode   = (string)($_GET['mode'] ?? ($result['mode'] ?? 'onboarding'));
        $baseCurrency = SettingsController::getBaseCurrency();
        $orgPrefix    = SettingsController::getIdPrefix();

        $pdo        = self::db();
        $branches   = $pdo->query('SELECT code, name, currency_code FROM branches WHERE is_active = 1 ORDER BY code ASC')->fetchAll();
        $categories = $pdo->query('SELECT code, name FROM asset_categories WHERE is_active = 1 ORDER BY code ASC')->fetchAll();

        self::view('import/index', [
            'result'       => $result,
            'activeMode'   => in_array($activeMode, ['onboarding', 'assets'], true) ? $activeMode : 'onboarding',
            'baseCurrency' => $baseCurrency,
            'orgPrefix'    => $orgPrefix,
            'branches'     => $branches,
            'categories'   => $categories,
            'columnDefs'   => OnboardingImportService::columnDefinitions(),
        ], 'Bulk Excel & CSV Import');
    }

    /**
     * Download color-coded sample template for combined Employee + Assigned Asset import (?page=import-onboarding-template).
     */
    public static function downloadOnboardingTemplate(): never
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);
        OnboardingImportService::downloadTemplate();
    }

    /**
     * Export the last onboarding import receipt table as CSV (?page=import-onboarding-receipt).
     */
    public static function downloadOnboardingReceipt(): never
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);
        $records = $_SESSION['_import_result']['records'] ?? [];
        OnboardingImportService::exportResultCsv(is_array($records) ? $records : []);
    }

    /**
     * Process standard Asset-Only spreadsheet batch import (?page=bulk-import).
     */
    public static function process(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $uid = self::userId();

        try {
            if (!isset($_FILES['spreadsheet']) || $_FILES['spreadsheet']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Please choose a valid spreadsheet file to upload.');
            }
            $result                     = ImportService::import($_FILES['spreadsheet'], $uid);
            $result['mode']             = 'assets';
            $_SESSION['_import_result'] = $result;
            flash('success', "Asset import finished: {$result['imported']} assets created successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Import failed: ' . $e->getMessage());
        }

        redirect(url('import', ['mode' => 'assets']));
    }

    /**
     * Process combined Employee + Assigned Asset onboarding batch import (?page=bulk-onboarding-import).
     */
    public static function processOnboarding(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $uid    = self::userId();
        $dryRun = !empty($_POST['dry_run']);

        try {
            if (!isset($_FILES['onboarding_spreadsheet']) || $_FILES['onboarding_spreadsheet']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Please choose a valid spreadsheet file to upload.');
            }
            $result                     = OnboardingImportService::import($_FILES['onboarding_spreadsheet'], $uid, $dryRun);
            $_SESSION['_import_result'] = $result;

            if ($dryRun) {
                flash(
                    empty($result['errors']) ? 'info' : 'warning',
                    "Dry-Run Validation Complete (No database changes written): {$result['employees_created']} new staff, {$result['employees_updated']} updates, {$result['assets_created']} assets valid, {$result['skipped']} skipped."
                );
            } else {
                flash(
                    'success',
                    "Onboarding import finished: {$result['employees_created']} employees created, {$result['employees_updated']} updated, {$result['assets_created']} assets registered, {$result['assignments_created']} assigned, and {$result['warranties_created']} warranties logged."
                );
            }
        } catch (Throwable $e) {
            flash('danger', 'Onboarding import failed: ' . $e->getMessage());
        }

        redirect(url('import', ['mode' => 'onboarding']));
    }
}
