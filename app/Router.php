<?php

namespace App;

use PDO;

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

        // 3. User Session Actions
        if ($page === 'logout') {
            \App\Controllers\AuthController::logout();
            return;
        }

        // 4. APIs & Downloads
        if ($page === 'api-category-specs') {
            \App\Controllers\ScannerApiController::apiCategorySpecs();
        }

        if ($page === 'export-csv') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::csv();
        }

        if ($page === 'export-pdf') {
            Auth::requireLogin();
            require_once ROOT_PATH . '/app/Exports.php';
            Exports::pdf();
        }

        if ($page === 'import-template') {
            Auth::requireLogin();
            ImportService::downloadTemplate();
        }

        if ($page === 'label') {
            \App\Controllers\LabelController::single();
            return;
        }

        if ($page === 'label-sheet') {
            \App\Controllers\LabelController::sheet();
            return;
        }

        if ($page === 'clearance-print') {
            \App\Controllers\AssignmentController::clearancePrint();
            return;
        }

        if ($page === 'scan') {
            \App\Controllers\ScannerApiController::scanner();
            return;
        }

        if ($page === 'api-lookup-tag') {
            \App\Controllers\ScannerApiController::apiLookupTag();
        }

        if ($page === 'api-alerts') {
            \App\Controllers\ScannerApiController::apiAlerts();
        }

        if ($page === 'audit-logs') {
            \App\Controllers\DashboardReportController::auditLogsView();
            return;
        }

        if ($page === 'attachment') {
            Auth::requireLogin();
            $attId = (int)($_GET['id'] ?? 0);
            UploadService::serve($attId);
        }

        if ($page === 'settings') {
            \App\Controllers\SettingsController::index();
            return;
        }

        if ($page === 'asset') {
            \App\Controllers\AssetController::show();
            return;
        }

        if ($page === 'categories') {
            \App\Controllers\CatalogProcurementController::categoriesView();
            return;
        }

        if ($page === 'vendors') {
            \App\Controllers\CatalogProcurementController::vendorsView();
            return;
        }

        if ($page === 'purchases') {
            \App\Controllers\CatalogProcurementController::purchasesView();
            return;
        }

        if ($page === 'inventory') {
            \App\Controllers\InventoryAuditController::index();
            return;
        }

        if ($page === 'import') {
            \App\Controllers\ImportController::index();
            return;
        }

        if ($page === 'category-fields') {
            \App\Controllers\CatalogProcurementController::categoryFieldsView();
            return;
        }

        if ($page === 'assets') {
            \App\Controllers\AssetController::index();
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

        if ($page === 'maintenance') {
            \App\Controllers\MaintenanceController::index();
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

        if ($page === 'dashboard') {
            \App\Controllers\DashboardReportController::dashboard();
            return;
        }

        if ($page === 'reports') {
            \App\Controllers\DashboardReportController::reports();
            return;
        }

        if ($page === 'audit-logs') {
            \App\Controllers\DashboardReportController::auditLogsView();
            return;
        }

        if ($page === 'scan') {
            \App\Controllers\ScannerApiController::scanner();
            return;
        }

        if ($page === 'api-category-specs') {
            \App\Controllers\ScannerApiController::apiCategorySpecs();
        }

        if ($page === 'api-lookup-tag') {
            \App\Controllers\ScannerApiController::apiLookupTag();
        }

        if ($page === 'api-alerts') {
            \App\Controllers\ScannerApiController::apiAlerts();
        }

        // 5. Catch-all guard for internal views
        // 5. Fallback 404 for unknown routes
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

        // --- ASSET DISPOSAL / DECOMMISSION ACTION ---
        if ($page === 'asset-dispose') {
            \App\Controllers\AssetOperationController::dispose();
            return;
        }

        // --- VENDOR ACTIONS ---

        if ($page === 'vendor-create') {
            \App\Controllers\CatalogProcurementController::createVendor();
            return;
        }

        // --- PURCHASE ACTIONS ---
        if ($page === 'purchase-create') {
            \App\Controllers\CatalogProcurementController::createPurchase();
            return;
        }
        // --- WARRANTY ACTIONS ---
        if ($page === 'warranty-create') {
            \App\Controllers\AssetOperationController::createWarranty();
            return;
        }

        // --- SPECIFICATION DEFINITION ACTIONS ---
        if ($page === 'spec-def-create') {
            \App\Controllers\CatalogProcurementController::createSpecDef();
            return;
        }

        if ($page === 'spec-def-delete') {
            \App\Controllers\CatalogProcurementController::deleteSpecDef();
            return;
        }

        // --- EMPLOYEE CLEARANCE BATCH RETURN ---
        if ($page === 'clearance-batch-return') {
            \App\Controllers\AssignmentController::clearanceBatchReturn();
            return;
        }

        // --- BULK IMPORT ACTION ---
        if ($page === 'bulk-import') {
            \App\Controllers\ImportController::process();
            return;
        }

        // --- ASSET LIFECYCLE & ATTACHMENTS ---
        if ($page === 'transfer-asset') {
            \App\Controllers\AssetOperationController::transfer();
            return;
        }

        // --- ATTACHMENT ACTIONS ---
        if ($page === 'attachment-upload') {
            \App\Controllers\AssetOperationController::uploadAttachment();
            return;
        }

        if ($page === 'attachment-delete') {
            \App\Controllers\AssetOperationController::deleteAttachment();
            return;
        }

        if ($page === 'branch-create') {
            \App\Controllers\OrganizationController::createBranch();
            return;
        }

        if ($page === 'branch-toggle') {
            \App\Controllers\OrganizationController::toggleBranch();
            return;
        }

        // --- DEPARTMENT ACTIONS ---
        if ($page === 'department-create') {
            \App\Controllers\OrganizationController::createDepartment();
            return;
        }

        if ($page === 'department-toggle') {
            \App\Controllers\OrganizationController::toggleDepartment();
            return;
        }

        // --- CATEGORY ACTIONS ---
        if ($page === 'category-create') {
            \App\Controllers\CatalogProcurementController::createCategory();
            return;
        }

        if ($page === 'category-toggle') {
            \App\Controllers\CatalogProcurementController::toggleCategory();
            return;
        }

        // --- ORGANIZATION & DIRECTORY ACTIONS ---

        // --- EMPLOYEE ACTIONS ---
        if ($page === 'employee-create') {
            \App\Controllers\OrganizationController::createEmployee();
            return;
        }

        if ($page === 'employee-status') {
            \App\Controllers\OrganizationController::updateEmployeeStatus();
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

        if ($page === 'assign') {
            \App\Controllers\AssignmentController::assign();
            return;
        }

        if ($page === 'return-asset') {
            \App\Controllers\AssetOperationController::returnAsset();
            return;
        }

        if ($page === 'verify-asset') {
            \App\Controllers\MaintenanceController::verifyAsset();
            return;
        }

        if ($page === 'maintenance-create') {
            \App\Controllers\MaintenanceController::store();
            return;
        }

        // --- MAINTENANCE TICKET ACTIONS ---
        if ($page === 'maintenance-update') {
            \App\Controllers\MaintenanceController::update();
            return;
        }

        // --- SITE SETTINGS & BRANDING ---
        if ($page === 'settings-save') {
            \App\Controllers\SettingsController::save();
            return;
        }

        // --- SMTP TEST DISPATCH ACTION ---
        if ($page === 'settings-test-smtp') {
            \App\Controllers\SettingsController::sendTestMail();
            return;
        }
        if ($page === 'maintenance-resolve') {
            \App\Controllers\MaintenanceController::resolve();
            return;
        }

        // --- INVENTORY AUDIT SESSIONS ---
        if ($page === 'inventory-create') {
            \App\Controllers\InventoryAuditController::createSession();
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
