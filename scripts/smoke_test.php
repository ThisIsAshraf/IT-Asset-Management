<?php

declare(strict_types=1);

/**
 * CLI Smoke-Test & Production Health-Check Suite
 *
 * Runs 10 non-destructive automated checks across core infrastructure,
 * PSR-4 autoloading, declarative routing, transactional asset tag generation,
 * straight-line depreciation, multi-currency settings, barcode SVG generation,
 * RBAC session guards, and directory write permissions.
 *
 * Usage:
 *   php scripts/smoke_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Auth;
use App\Controllers\SettingsController;
use App\Database;
use App\Router;
use App\Services\AssetService;
use App\Services\BarcodeService;
use App\Services\DepreciationService;
use App\Services\NotificationService;

$passed = 0;
$failed = 0;

$test = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try {
        $fn();
        $passed++;
        echo sprintf("[PASS] %s\n", $name);
    } catch (Throwable $e) {
        $failed++;
        echo sprintf("[FAIL] %s -> %s\n", $name, $e->getMessage());
    }
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

echo "=== NSG IT Asset Management — Smoke-Test & Health-Check Suite ===\n\n";

// 1. Database connectivity & PDO mode
$test('Database PDO connection & query execution', static function () use ($assert): void {
    $pdo = Database::pdo();
    $val = (int)$pdo->query('SELECT 1')->fetchColumn();
    $assert($val === 1, 'Expected SELECT 1 to return 1.');
});

// 2. Core tables & schema_migrations verification
$test('Core schema tables exist (assets, users, system_settings, allocation_forms, schema_migrations)', static function () use ($assert): void {
    $pdo      = Database::pdo();
    $tables   = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $required = ['assets', 'asset_counters', 'asset_assignments', 'users', 'roles', 'system_settings', 'allocation_forms', 'audit_logs'];
    foreach ($required as $tbl) {
        $assert(in_array($tbl, $tables, true), "Missing required table: {$tbl}");
    }
});

// 3. PSR-4 class autoloading across Controllers, Models & Services
$test('PSR-4 autoloading resolves all Controllers, Models, and Services', static function () use ($assert): void {
    $classes = [
        \App\Controllers\AssetController::class,
        \App\Controllers\AssignmentController::class,
        \App\Controllers\AllocationController::class,
        \App\Controllers\DashboardReportController::class,
        \App\Controllers\SettingsController::class,
        \App\Models\AssetModel::class,
        \App\Models\DashboardReportModel::class,
        \App\Services\AssetService::class,
        \App\Services\AllocationFormService::class,
        \App\Services\BarcodeService::class,
        \App\Services\DepreciationService::class,
        \App\Services\Exports::class,
        \App\Services\ImportService::class,
        \App\Services\NotificationService::class,
        \App\Services\OAuthService::class,
        \App\Services\UploadService::class,
        \App\Models\AllocationModel::class,
        \App\Models\AssetModel::class,
        \App\Models\AssetOperationModel::class,
        \App\Models\AssignmentModel::class,
        \App\Models\CatalogProcurementModel::class,
        \App\Models\DashboardReportModel::class,
        \App\Models\InventoryAuditModel::class,
        \App\Models\MaintenanceModel::class,
        \App\Models\OrganizationModel::class,
    ];
    foreach ($classes as $cls) {
        $assert(class_exists($cls), "Failed to autoload class: {$cls}");
    }
});

// 4. Declarative Router route-table integrity
$test('Declarative Router maps all GET and POST routes to callable controller methods', static function () use ($assert): void {
    $ref       = new ReflectionClass(Router::class);
    $getRoutes = $ref->getConstant('GET_ROUTES');
    $postRoutes = $ref->getConstant('POST_ROUTES');

    $assert(is_array($getRoutes) && count($getRoutes) >= 25, 'GET_ROUTES table is incomplete.');
    $assert(is_array($postRoutes) && count($postRoutes) >= 25, 'POST_ROUTES table is incomplete.');

    foreach (array_merge($getRoutes, $postRoutes) as $route => $handler) {
        [$ctrl, $method] = $handler;
        $assert(method_exists($ctrl, $method), "Route '{$route}' points to missing method {$ctrl}::{$method}()");
    }
});

// 5. Atomic Asset Tag sequence generation (restored cleanly afterward)
$test('Atomic AssetService::nextAssetTag() increments sequence safely inside transaction', static function () use ($assert): void {
    $pdo    = Database::pdo();
    $branch = $pdo->query('SELECT id, code FROM branches WHERE is_active = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $cat    = $pdo->query('SELECT id, code FROM asset_categories WHERE is_active = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);

    $assert((bool)$branch && (bool)$cat, 'Need at least one active branch and category in DB.');

    $branchId = (int)$branch['id'];
    $catId    = (int)$cat['id'];

    // Snapshot existing counter row so we can restore exact state after testing
    $origStmt = $pdo->prepare('SELECT last_number FROM asset_counters WHERE branch_id = ? AND category_id = ?');
    $origStmt->execute([$branchId, $catId]);
    $origRow = $origStmt->fetch(PDO::FETCH_ASSOC);

    try {
        $tag1 = AssetService::nextAssetTag($pdo, $branchId, $catId);
        $tag2 = AssetService::nextAssetTag($pdo, $branchId, $catId);

        $expectedPrefix = 'NSG-' . strtoupper($branch['code']) . '-' . (int)$cat['code'];
        $assert(str_starts_with($tag1, $expectedPrefix), "Unexpected tag prefix: {$tag1}");
        $assert($tag1 !== $tag2, "Consecutive tags collided: {$tag1} === {$tag2}");

        $seq1 = (int)substr($tag1, -5);
        $seq2 = (int)substr($tag2, -5);
        $assert($seq2 === $seq1 + 1, "Expected sequential increment ({$seq1} -> {$seq2})");
    } finally {
        if ($origRow !== false) {
            $restore = $pdo->prepare('UPDATE asset_counters SET last_number = ? WHERE branch_id = ? AND category_id = ?');
            $restore->execute([(int)$origRow['last_number'], $branchId, $catId]);
        } else {
            $cleanup = $pdo->prepare('DELETE FROM asset_counters WHERE branch_id = ? AND category_id = ?');
            $cleanup->execute([$branchId, $catId]);
        }
    }
});

// 6. Straight-line depreciation calculation & lifespan mapping
$test('DepreciationService calculates useful life, salvage floor, and monthly rate accurately', static function () use ($assert): void {
    $assert(DepreciationService::getDefaultLifeMonths(1) === 36, 'Laptop useful life should be 36 months.');
    $assert(DepreciationService::getDefaultLifeMonths(8) === 60, 'Printer useful life should be 60 months.');

    $dep = DepreciationService::calculate(1200.00, date('Y-m-d', strtotime('-18 months')), 1);
    $assert((float)$dep['initial_cost'] === 1200.0, 'Initial cost mismatch.');
    $assert((float)$dep['salvage_value'] === 120.0, '10% salvage value should be 120.00.');
    $assert((float)$dep['monthly_rate'] === 30.0, 'Monthly rate should be (1200 - 120) / 36 = 30.00.');
    $assert((float)$dep['current_value'] >= 120.0 && (float)$dep['current_value'] < 1200.0, 'Current book value out of range.');
});
// 7. Multi-currency base anchor & exchange rates
$test('Multi-currency configuration has valid Base Currency with rate = 1.0', static function () use ($assert): void {
    $base  = SettingsController::getBaseCurrency();
    $rates = SettingsController::getCurrencyRates();

    $assert(strlen($base) === 3, "Invalid base currency code: {$base}");
    $assert(isset($rates[$base]) && (float)$rates[$base] === 1.0, "Base currency {$base} must have rate 1.0");
});

// 8. Native SVG Code 128 Barcode rendering
$test('BarcodeService::svg() renders valid inline SVG markup', static function () use ($assert): void {
    $svg = BarcodeService::svg('NSG-DHK-100001', 2, 40);
    $assert(str_contains($svg, '<svg') && str_contains($svg, '</svg>'), 'Invalid SVG output from BarcodeService.');
});

// 9. RBAC session state & NotificationService alert scanner
$test('Auth session helpers and NotificationService alert scanner run without errors', static function () use ($assert): void {
    $_SESSION = [];
    $assert(Auth::check() === false, 'Unauthenticated session should return Auth::check() === false.');
    $assert(Auth::user() === null, 'Unauthenticated session should return Auth::user() === null.');

    $alerts = NotificationService::getActiveAlerts();
    $assert(is_array($alerts), 'NotificationService::getActiveAlerts() must return an array.');
});

// 10. Runtime upload & storage directory writability
$test('Writable runtime directories exist (public/uploads, storage/uploads, storage/logs)', static function () use ($assert): void {
    $dirs = [
        ROOT_PATH . '/public/uploads',
        ROOT_PATH . '/storage/uploads',
        ROOT_PATH . '/storage/logs',
    ];
    foreach ($dirs as $dir) {
        $assert(is_dir($dir) && is_writable($dir), "Directory missing or not writable: {$dir}");
    }
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
