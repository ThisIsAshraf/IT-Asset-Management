<?php

declare(strict_types=1);

namespace App;

use App\Services\Exports;
use App\Services\ImportService;
use App\Services\UploadService;

final class Router
{
    public static function dispatch(): void
    {
        verify_csrf();
        $page = $_GET['page'] ?? 'dashboard';

        // 1. Process all form submissions first
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            self::handlePost($page);
            return;
        }

        // 2. Public / Guest GET Routes
        if ($page === 'login') {
            \App\Controllers\AuthController::showLogin();
            return;
        }

        if ($page === 'oauth-login') {
            \App\Controllers\AuthController::oauthRedirect();
            return;
        }

        if ($page === 'oauth-callback') {
            \App\Controllers\AuthController::oauthCallback();
            return;
        }

        if ($page === 'sign-allocation') {
            \App\Controllers\AllocationController::publicSignView();
            return;
        }

        if ($page === 'sign-allocation-pdf') {
            \App\Controllers\AllocationController::publicDownloadSignedPdf();
        }

        // 3. User Session Actions
        if ($page === 'logout') {
            \App\Controllers\AuthController::logout();
            return;
        }

        // 4. JSON APIs & File Downloads
        if ($page === 'api-category-specs') {
            \App\Controllers\ScannerApiController::apiCategorySpecs();
        }

        if ($page === 'api-lookup-tag') {
            \App\Controllers\ScannerApiController::apiLookupTag();
        }

        if ($page === 'api-alerts') {
            \App\Controllers\ScannerApiController::apiAlerts();
        }

        if ($page === 'export-csv') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::csv();
            return;
        }

        if ($page === 'export-pdf') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::pdf();
            return;
        }

        if ($page === 'export-audit-csv') {
            \App\Controllers\DashboardReportController::exportAuditCsv();
            return;
        }

        if ($page === 'import-template') {
            Auth::requireLogin();
            ImportService::downloadTemplate();
            return;
        }

        if ($page === 'attachment') {
            Auth::requireLogin();
            $attId = (int)($_GET['id'] ?? 0);
            UploadService::serve($attId);
            return;
        }

        if ($page === 'label') {
            \App\Controllers\LabelController::single();
            return;
        }

        if ($page === 'label-sheet') {
            \App\Controllers\LabelController::sheet();
            return;
        }

        if ($page === 'custom-labels') {
            \App\Controllers\LabelController::customBuilder();
            return;
        }

        if ($page === 'custom-label-print') {
            \App\Controllers\LabelController::customPrint();
            return;
        }

        if ($page === 'clearance-print') {
            \App\Controllers\AssignmentController::clearancePrint();
            return;
        }

        // 5. Internal Application Views
        if ($page === 'dashboard') {
            \App\Controllers\DashboardReportController::dashboard();
            return;
        }

        if ($page === 'assets') {
            \App\Controllers\AssetController::index();
            return;
        }

        if ($page === 'asset') {
            \App\Controllers\AssetController::show();
            return;
        }

        if ($page === 'asset-create') {
            \App\Controllers\AssetController::createForm();
            return;
        }

        if ($page === 'assignments') {
            \App\Controllers\AssignmentController::assignments();
            return;
        }

        if ($page === 'clearance') {
            \App\Controllers\AssignmentController::clearanceView();
            return;
        }

        if ($page === 'transfers') {
            \App\Controllers\AssetOperationController::transfersView();
            return;
        }

        if ($page === 'warranties') {
            \App\Controllers\AssetOperationController::warrantiesView();
            return;
        }

        if ($page === 'scan') {
            \App\Controllers\ScannerApiController::scanner();
            return;
        }

        if ($page === 'purchases') {
            \App\Controllers\CatalogProcurementController::purchasesView();
            return;
        }

        if ($page === 'categories') {
            \App\Controllers\CatalogProcurementController::categoriesView();
            return;
        }

        if ($page === 'category-fields') {
            \App\Controllers\CatalogProcurementController::categoryFieldsView();
            return;
        }

        if ($page === 'vendors') {
            \App\Controllers\CatalogProcurementController::vendorsView();
            return;
        }

        if ($page === 'maintenance') {
            \App\Controllers\MaintenanceController::index();
            return;
        }

        if ($page === 'inventory') {
            \App\Controllers\InventoryAuditController::index();
            return;
        }

        if ($page === 'employees') {
            \App\Controllers\OrganizationController::employeesView();
            return;
        }

        if ($page === 'employee') {
            \App\Controllers\OrganizationController::employeeDetail();
            return;
        }

        if ($page === 'branches') {
            \App\Controllers\OrganizationController::branchesView();
            return;
        }

        if ($page === 'departments') {
            \App\Controllers\OrganizationController::departmentsView();
            return;
        }

        if ($page === 'users') {
            \App\Controllers\OrganizationController::usersView();
            return;
        }

        if ($page === 'user-update-access') {
            \App\Controllers\OrganizationController::updateUserAccess();
            return;
        }

        if ($page === 'reports') {
            \App\Controllers\DashboardReportController::reports();
            return;
        }

        if ($page === 'import') {
            \App\Controllers\ImportController::index();
            return;
        }

        if ($page === 'audit-logs') {
            \App\Controllers\DashboardReportController::auditLogsView();
            return;
        }

        if ($page === 'settings') {
            \App\Controllers\SettingsController::index();
            return;
        }

        if ($page === 'allocation-forms') {
            \App\Controllers\AllocationController::index();
            return;
        }

        if ($page === 'allocation-pdf') {
            \App\Controllers\AllocationController::downloadPdf();
        }

        // 6. Fallback 404 for unknown routes
        Auth::requireLogin();
        http_response_code(404);
        self::layout('Not Found', static fn() => print('<div class="alert alert-warning">The requested page does not exist.</div>'));
    }

    private static function handlePost(string $page): void
    {
        // --- AUTHENTICATION (GUEST ACTION) ---
        if ($page === 'login') {
            \App\Controllers\AuthController::login();
            return;
        }

        if ($page === 'sign-allocation-submit') {
            \App\Controllers\AllocationController::submitPublicSign();
            return;
        }

        if ($page === 'allocation-save') {
            \App\Controllers\AllocationController::saveAndAction();
            return;
        }

        // --- USER & RBAC ACTIONS ---
        if ($page === 'user-create') {
            \App\Controllers\OrganizationController::createUser();
            return;
        }

        if ($page === 'user-toggle') {
            \App\Controllers\OrganizationController::toggleUser();
            return;
        }

        if ($page === 'user-reset-password') {
            \App\Controllers\OrganizationController::resetUserPassword();
            return;
        }

        // --- ORGANIZATION & DIRECTORY ACTIONS ---
        if ($page === 'branch-create') {
            \App\Controllers\OrganizationController::createBranch();
            return;
        }

        if ($page === 'branch-toggle') {
            \App\Controllers\OrganizationController::toggleBranch();
            return;
        }

        if ($page === 'department-create') {
            \App\Controllers\OrganizationController::createDepartment();
            return;
        }

        if ($page === 'department-toggle') {
            \App\Controllers\OrganizationController::toggleDepartment();
            return;
        }

        if ($page === 'employee-create') {
            \App\Controllers\OrganizationController::createEmployee();
            return;
        }

        if ($page === 'employee-update') {
            \App\Controllers\OrganizationController::updateEmployee();
            return;
        }

        if ($page === 'employee-status') {
            \App\Controllers\OrganizationController::updateEmployeeStatus();
            return;
        }

        // --- CATALOG & PROCUREMENT ACTIONS ---
        if ($page === 'vendor-create') {
            \App\Controllers\CatalogProcurementController::createVendor();
            return;
        }

        if ($page === 'purchase-create') {
            \App\Controllers\CatalogProcurementController::createPurchase();
            return;
        }

        if ($page === 'category-create') {
            \App\Controllers\CatalogProcurementController::createCategory();
            return;
        }

        if ($page === 'category-toggle') {
            \App\Controllers\CatalogProcurementController::toggleCategory();
            return;
        }

        if ($page === 'spec-def-create') {
            \App\Controllers\CatalogProcurementController::createSpecDef();
            return;
        }

        if ($page === 'spec-def-delete') {
            \App\Controllers\CatalogProcurementController::deleteSpecDef();
            return;
        }

        // --- ASSET ACTIONS ---
        if ($page === 'asset-create') {
            \App\Controllers\AssetController::store();
            return;
        }

        if ($page === 'asset-update') {
            \App\Controllers\AssetController::update();
            return;
        }

        // --- ASSET LIFECYCLE, WARRANTIES & ATTACHMENTS ---
        if ($page === 'asset-dispose') {
            \App\Controllers\AssetOperationController::dispose();
            return;
        }

        if ($page === 'warranty-create') {
            \App\Controllers\AssetOperationController::createWarranty();
            return;
        }

        if ($page === 'transfer-asset') {
            \App\Controllers\AssetOperationController::transfer();
            return;
        }

        if ($page === 'return-asset') {
            \App\Controllers\AssetOperationController::returnAsset();
            return;
        }

        if ($page === 'attachment-upload') {
            \App\Controllers\AssetOperationController::uploadAttachment();
            return;
        }

        if ($page === 'attachment-delete') {
            \App\Controllers\AssetOperationController::deleteAttachment();
            return;
        }

        // --- ASSIGNMENT & CLEARANCE ACTIONS ---
        if ($page === 'assign') {
            \App\Controllers\AssignmentController::assign();
            return;
        }

        if ($page === 'clearance-batch-return') {
            \App\Controllers\AssignmentController::clearanceBatchReturn();
            return;
        }

        // --- MAINTENANCE & AUDIT ACTIONS ---
        if ($page === 'verify-asset') {
            \App\Controllers\MaintenanceController::verifyAsset();
            return;
        }

        if ($page === 'maintenance-create') {
            \App\Controllers\MaintenanceController::store();
            return;
        }

        if ($page === 'maintenance-update') {
            \App\Controllers\MaintenanceController::update();
            return;
        }

        if ($page === 'maintenance-resolve') {
            \App\Controllers\MaintenanceController::resolve();
            return;
        }

        if ($page === 'inventory-create') {
            \App\Controllers\InventoryAuditController::createSession();
            return;
        }

        // --- BULK IMPORT & SETTINGS ---
        if ($page === 'bulk-import') {
            \App\Controllers\ImportController::process();
            return;
        }

        if ($page === 'settings-save') {
            \App\Controllers\SettingsController::save();
            return;
        }

        if ($page === 'settings-test-smtp') {
            \App\Controllers\SettingsController::sendTestMail();
            return;
        }

        if ($page === 'audit-logs-clear') {
            \App\Controllers\DashboardReportController::clearAuditLogs();
            return;
        }

        redirect(url('dashboard'));
    }

    public static function layout(string $title, callable $contentRenderer): void
    {
        $user          = Auth::user();
        $isLoggedIn    = (bool)$user;
        $activePage    = $_GET['page'] ?? 'dashboard';
        $appName       = setting('app_name', 'NSG IT Assets');
        $appLogo       = setting('app_logo', '');
        $sidebarBg     = setting('sidebar_bg', '#1e293b');
        $sidebarText   = setting('sidebar_text', '#e2e8f0');
        $sidebarActive = setting('sidebar_active', '#0284c7');

        require ROOT_PATH . '/app/Views/layout.php';
    }
}
