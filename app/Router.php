<?php

declare(strict_types=1);

namespace App;

use App\Controllers\AllocationController;
use App\Controllers\AssetController;
use App\Controllers\AssetOperationController;
use App\Controllers\AssignmentController;
use App\Controllers\AuthController;
use App\Controllers\CatalogProcurementController;
use App\Controllers\DashboardReportController;
use App\Controllers\ImportController;
use App\Controllers\InventoryAuditController;
use App\Controllers\LabelController;
use App\Controllers\MaintenanceController;
use App\Controllers\NotificationController;
use App\Controllers\OrganizationController;
use App\Controllers\QuoteProposalController;
use App\Controllers\RequisitionExpenseController;
use App\Controllers\ScannerApiController;
use App\Controllers\SettingsController;
use App\Controllers\WorkOrderController;
use App\Services\Exports;
use App\Services\ImportService;
use App\Services\PermissionService;
use App\Services\UploadService;

final class Router
{
    /**
     * Declarative GET route map: 'page' => [ControllerClass, 'method']
     *
     * @var array<string, array{0: class-string, 1: string}>
     */
    private const GET_ROUTES = [
        // Public / Guest Routes
        'login'                      => [AuthController::class, 'showLogin'],
        'oauth-login'                => [AuthController::class, 'oauthRedirect'],
        'oauth-callback'             => [AuthController::class, 'oauthCallback'],
        'sign-allocation'            => [AllocationController::class, 'publicSignView'],
        'sign-allocation-pdf'        => [AllocationController::class, 'publicDownloadSignedPdf'],
        'approve-quotes'             => [QuoteProposalController::class, 'publicApproveView'],

        // Session Actions
        'logout'                     => [AuthController::class, 'logout'],

        // JSON APIs & Exports
        'api-category-specs'         => [ScannerApiController::class, 'apiCategorySpecs'],
        'api-lookup-tag'             => [ScannerApiController::class, 'apiLookupTag'],
        'api-alerts'                 => [ScannerApiController::class, 'apiAlerts'],
        'api-email-recipients'       => [ScannerApiController::class, 'apiEmailRecipients'],
        'export-audit-csv'           => [DashboardReportController::class, 'exportAuditCsv'],
        'export-management-csv'      => [DashboardReportController::class, 'exportManagementCsv'],
        'export-management-pdf'      => [DashboardReportController::class, 'exportManagementPdf'],

        // Labels & Print Certificates
        'label'                      => [LabelController::class, 'single'],
        'label-sheet'                => [LabelController::class, 'sheet'],
        'custom-labels'              => [LabelController::class, 'customBuilder'],
        'custom-label-print'         => [LabelController::class, 'customPrint'],
        'clearance-print'            => [AssignmentController::class, 'clearancePrint'],

        // Internal Application Views
        'dashboard'                  => [DashboardReportController::class, 'dashboard'],
        'notifications'              => [NotificationController::class, 'index'],
        'assets'                     => [AssetController::class, 'index'],
        'asset'                      => [AssetController::class, 'show'],
        'asset-create'               => [AssetController::class, 'createForm'],
        'assignments'                => [AssignmentController::class, 'assignments'],
        'clearance'                  => [AssignmentController::class, 'clearanceView'],
        'transfers'                  => [AssetOperationController::class, 'transfersView'],
        'transfers-export-csv'       => [AssetOperationController::class, 'exportTransfersCsv'],
        'transfer-slip'              => [AssetOperationController::class, 'transferSlip'],
        'warranties'                 => [AssetOperationController::class, 'warrantiesView'],
        'warranties-export-csv'      => [AssetOperationController::class, 'exportWarrantiesCsv'],
        'warranties-template'        => [AssetOperationController::class, 'downloadWarrantyCsvTemplate'],
        'scan'                       => [ScannerApiController::class, 'scanner'],
        'quote-proposals'            => [QuoteProposalController::class, 'index'],
        'quote-proposal-print'       => [QuoteProposalController::class, 'printView'],
        'quote-proposal-pdf'         => [QuoteProposalController::class, 'downloadPdf'],
        'work-orders'                => [WorkOrderController::class, 'index'],
        'work-order-print'           => [WorkOrderController::class, 'printView'],
        'work-order-pdf'             => [WorkOrderController::class, 'downloadPdf'],
        'work-orders-export-csv'     => [WorkOrderController::class, 'exportCsv'],
        'work-order-next-number'     => [WorkOrderController::class, 'apiNextNumber'],
        'work-order-amount-words'    => [WorkOrderController::class, 'apiAmountWords'],
        'purchases'                  => [CatalogProcurementController::class, 'purchasesView'],
        'requisitions-expenses'      => [RequisitionExpenseController::class, 'index'],
        'requisition-print'          => [RequisitionExpenseController::class, 'printRequisition'],
        'requisition-pdf'            => [RequisitionExpenseController::class, 'downloadRequisitionPdf'],
        'expense-print'              => [RequisitionExpenseController::class, 'printExpense'],
        'expense-pdf'                => [RequisitionExpenseController::class, 'downloadExpensePdf'],
        'requisition-import-source'  => [RequisitionExpenseController::class, 'apiImportSource'],
        'categories'                 => [CatalogProcurementController::class, 'categoriesView'],
        'category-fields'            => [CatalogProcurementController::class, 'categoryFieldsView'],
        'vendors'                    => [CatalogProcurementController::class, 'vendorsView'],
        'vendors-export-csv'         => [CatalogProcurementController::class, 'exportVendorsCsv'],
        'maintenance'                => [MaintenanceController::class, 'index'],
        'inventory'                  => [InventoryAuditController::class, 'index'],
        'inventory-export-csv'       => [InventoryAuditController::class, 'exportCsv'],
        'employees'                  => [OrganizationController::class, 'employeesView'],
        'employee'                   => [OrganizationController::class, 'employeeDetail'],
        'employees-template'         => [OrganizationController::class, 'downloadEmployeeCsvTemplate'],
        'employees-export-csv'       => [OrganizationController::class, 'exportEmployeesCsv'],
        'employees-export-pdf'       => [OrganizationController::class, 'exportEmployeesPdf'],
        'branches'                   => [OrganizationController::class, 'branchesView'],
        'departments'                => [OrganizationController::class, 'departmentsView'],
        'users'                      => [OrganizationController::class, 'usersView'],
        'reports'                    => [DashboardReportController::class, 'reports'],
        'import'                     => [ImportController::class, 'index'],
        'import-onboarding-template' => [ImportController::class, 'downloadOnboardingTemplate'],
        'import-onboarding-receipt'  => [ImportController::class, 'downloadOnboardingReceipt'],
        'audit-logs'                 => [DashboardReportController::class, 'auditLogsView'],
        'settings'                   => [SettingsController::class, 'index'],
        'settings-backup-download'   => [SettingsController::class, 'downloadBackup'],
        'settings-api-logs-csv'      => [SettingsController::class, 'exportApiLogsCsv'],
        'allocation-forms'           => [AllocationController::class, 'index'],
        'allocation-pdf'             => [AllocationController::class, 'downloadPdf'],
    ];

    /**
     * Declarative POST route map: 'page' => [ControllerClass, 'method']
     *
     * @var array<string, array{0: class-string, 1: string}>
     */
    private const POST_ROUTES = [
        // Auth & Public Signature / Quote Approval
        'login'                          => [AuthController::class, 'login'],
        'sign-allocation-submit'         => [AllocationController::class, 'submitPublicSign'],
        'allocation-save'                => [AllocationController::class, 'saveAndAction'],
        'allocation-send-signed'         => [AllocationController::class, 'sendSignedCopy'],
        'allocation-delete'              => [AllocationController::class, 'delete'],
        'approve-quotes-submit'          => [QuoteProposalController::class, 'submitPublicApprove'],

        // Notification Center
        'notifications-mark-read'        => [NotificationController::class, 'markRead'],
        'notifications-mark-all-read'    => [NotificationController::class, 'markAllRead'],
        'notifications-delete'           => [NotificationController::class, 'delete'],
        'notifications-clear-read'       => [NotificationController::class, 'clearRead'],
        'notifications-clear-all'        => [NotificationController::class, 'clearAll'],
        'notifications-sync-alerts'      => [NotificationController::class, 'syncLiveAlerts'],

        // Users & RBAC
        'user-create'                    => [OrganizationController::class, 'createUser'],
        'user-update-access'             => [OrganizationController::class, 'updateUserAccess'],
        'user-toggle'                    => [OrganizationController::class, 'toggleUser'],
        'user-reset-password'            => [OrganizationController::class, 'resetUserPassword'],
        'user-role-create'               => [OrganizationController::class, 'createRole'],
        'user-role-rename'               => [OrganizationController::class, 'renameRole'],
        'user-role-delete'               => [OrganizationController::class, 'deleteRole'],
        'user-role-permissions-save'     => [OrganizationController::class, 'saveRolePermissions'],

        // Organization & Directory
        'branch-create'                  => [OrganizationController::class, 'createBranch'],
        'branch-currency'                => [OrganizationController::class, 'updateBranchCurrency'],
        'branch-toggle'                  => [OrganizationController::class, 'toggleBranch'],
        'department-create'              => [OrganizationController::class, 'createDepartment'],
        'department-toggle'              => [OrganizationController::class, 'toggleDepartment'],
        'employee-create'                => [OrganizationController::class, 'createEmployee'],
        'employee-update'                => [OrganizationController::class, 'updateEmployee'],
        'employee-status'                => [OrganizationController::class, 'updateEmployeeStatus'],
        'employees-import'               => [OrganizationController::class, 'importEmployeesCsv'],

        // Catalog, Quote Proposals, Procurement, Work Orders, Requisitions & Expenses
        'vendor-create'                  => [CatalogProcurementController::class, 'createVendor'],
        'vendor-update'                  => [CatalogProcurementController::class, 'updateVendor'],
        'vendor-toggle'                  => [CatalogProcurementController::class, 'toggleVendor'],
        'vendor-merge'                   => [CatalogProcurementController::class, 'mergeVendor'],
        'vendor-delete'                  => [CatalogProcurementController::class, 'deleteVendor'],
        'quote-proposal-save'            => [QuoteProposalController::class, 'save'],
        'quote-proposal-approve'         => [QuoteProposalController::class, 'approveInternal'],
        'quote-proposal-reopen'          => [QuoteProposalController::class, 'reopen'],
        'quote-proposal-convert'         => [QuoteProposalController::class, 'convert'],
        'quote-proposal-send-email'      => [QuoteProposalController::class, 'sendEmail'],
        'quote-proposal-delete'          => [QuoteProposalController::class, 'delete'],
        'work-order-save'                => [WorkOrderController::class, 'save'],
        'work-order-send-email'          => [WorkOrderController::class, 'sendEmail'],
        'work-order-status'              => [WorkOrderController::class, 'updateStatus'],
        'work-order-to-po'               => [WorkOrderController::class, 'convertToPo'],
        'work-order-delete'              => [WorkOrderController::class, 'delete'],
        'purchase-create'                => [CatalogProcurementController::class, 'createPurchase'],
        'purchase-update'                => [CatalogProcurementController::class, 'updatePurchase'],
        'requisition-save'               => [RequisitionExpenseController::class, 'saveRequisition'],
        'requisition-delete'             => [RequisitionExpenseController::class, 'deleteRequisition'],
        'expense-save'                   => [RequisitionExpenseController::class, 'saveExpense'],
        'expense-delete'                 => [RequisitionExpenseController::class, 'deleteExpense'],
        'requisition-expense-send-email' => [RequisitionExpenseController::class, 'sendEmail'],
        'category-create'                => [CatalogProcurementController::class, 'createCategory'],
        'category-toggle'                => [CatalogProcurementController::class, 'toggleCategory'],
        'category-lifespan'              => [CatalogProcurementController::class, 'updateCategoryLifespan'],
        'spec-def-create'                => [CatalogProcurementController::class, 'createSpecDef'],
        'spec-def-delete'                => [CatalogProcurementController::class, 'deleteSpecDef'],

        // Assets
        'asset-create'                   => [AssetController::class, 'store'],
        'asset-update'                   => [AssetController::class, 'update'],

        // Asset Lifecycle, Warranties & Attachments
        'asset-dispose'                  => [AssetOperationController::class, 'dispose'],
        'warranty-create'                => [AssetOperationController::class, 'createWarranty'],
        'warranty-update'                => [AssetOperationController::class, 'updateWarranty'],
        'warranty-delete'                => [AssetOperationController::class, 'deleteWarranty'],
        'warranties-import'              => [AssetOperationController::class, 'importWarrantiesCsv'],
        'warranties-sync-po'             => [AssetOperationController::class, 'syncWarrantiesFromPo'],
        'transfer-asset'                 => [AssetOperationController::class, 'transfer'],
        'return-asset'                   => [AssetOperationController::class, 'returnAsset'],
        'attachment-upload'              => [AssetOperationController::class, 'uploadAttachment'],
        'attachment-delete'              => [AssetOperationController::class, 'deleteAttachment'],

        // Assignments & Clearance
        'assign'                         => [AssignmentController::class, 'assign'],
        'clearance-batch-return'         => [AssignmentController::class, 'clearanceBatchReturn'],

        // Maintenance & Floor Audit
        'verify-asset'                   => [MaintenanceController::class, 'verifyAsset'],
        'maintenance-create'             => [MaintenanceController::class, 'store'],
        'maintenance-update'             => [MaintenanceController::class, 'update'],
        'maintenance-resolve'            => [MaintenanceController::class, 'resolve'],
        'inventory-create'               => [InventoryAuditController::class, 'createSession'],
        'inventory-scan'                 => [InventoryAuditController::class, 'quickScan'],
        'inventory-complete'             => [InventoryAuditController::class, 'completeSession'],

        // Bulk Import, Settings & Audit Logs
        'bulk-import'                    => [ImportController::class, 'process'],
        'bulk-onboarding-import'         => [ImportController::class, 'processOnboarding'],
        'settings-save'                  => [SettingsController::class, 'save'],
        'settings-test-smtp'             => [SettingsController::class, 'sendTestMail'],
        'settings-backup-now'            => [SettingsController::class, 'runBackupNow'],
        'settings-backup-restore'        => [SettingsController::class, 'restoreBackup'],
        'settings-backup-delete'         => [SettingsController::class, 'deleteBackup'],
        'settings-api-create'            => [SettingsController::class, 'createApiKey'],
        'settings-api-toggle'            => [SettingsController::class, 'toggleApiKey'],
        'settings-api-update'            => [SettingsController::class, 'updateApiKey'],
        'settings-api-delete'            => [SettingsController::class, 'deleteApiKey'],
        'settings-api-logs-clear'        => [SettingsController::class, 'clearApiLogs'],
        'audit-logs-clear'               => [DashboardReportController::class, 'clearAuditLogs'],
    ];

    /**
     * All destructive/delete routes strictly restricted to Super Admin across the entire system.
     *
     * @var string[]
     */
    private const SUPER_ADMIN_ONLY_ROUTES = [
        'allocation-delete',
        'notifications-delete',
        'notifications-clear-read',
        'notifications-clear-all',
        'user-role-delete',
        'vendor-delete',
        'quote-proposal-delete',
        'work-order-delete',
        'requisition-delete',
        'expense-delete',
        'spec-def-delete',
        'warranty-delete',
        'attachment-delete',
        'settings-backup-delete',
        'settings-api-delete',
        'settings-api-logs-clear',
        'audit-logs-clear',
    ];

    public static function dispatch(): void
    {
        verify_csrf();
        $page   = (string)($_GET['page'] ?? 'dashboard');
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        self::enforceSuperAdminDeleteGuard($page);
        self::enforceRoutePermission($page, $method);

        if ($method === 'POST') {
            self::handlePost($page);
            return;
        }

        if ($page === 'export-csv') {
            Auth::requireLogin();
            Exports::csv();
            return;
        }

        if ($page === 'export-pdf') {
            Auth::requireLogin();
            Exports::pdf();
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

        if (isset(self::GET_ROUTES[$page])) {
            [$controller, $methodName] = self::GET_ROUTES[$page];
            $controller::$methodName();
            return;
        }

        Auth::requireLogin();
        http_response_code(404);
        self::layout('Not Found', static fn() => print('<div class="alert alert-warning">The requested page does not exist.</div>'));
    }

    /**
     * System-wide lock: ensure ONLY Super Admin can execute any delete/clear route.
     */
    private static function enforceSuperAdminDeleteGuard(string $page): void
    {
        $isDeleteRoute = in_array($page, self::SUPER_ADMIN_ONLY_ROUTES, true)
            || str_ends_with($page, '-delete')
            || str_contains($page, '-clear');

        if (!$isDeleteRoute) {
            return;
        }

        Auth::requireLogin();
        if ((string)(Auth::user()['role'] ?? '') !== 'Super Admin') {
            flash('danger', 'Access denied: only Super Admin has delete privileges across the system.');
            $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
            if ($referer !== '' && str_starts_with($referer, APP_URL)) {
                header('Location: ' . $referer);
                exit;
            }
            redirect(url('dashboard'));
        }
    }

    /**
     * Enforce granular `role_permissions` for all mapped GET and POST routes.
     */
    private static function enforceRoutePermission(string $page, string $method): void
    {
        $required = PermissionService::requiredPermissionForRoute($page, $method);
        if ($required === null) {
            return;
        }

        Auth::requireLogin();

        $allowed = false;
        if (is_array($required)) {
            foreach ($required as $permKey) {
                if (Auth::can($permKey)) {
                    $allowed = true;
                    break;
                }
            }
        } else {
            $allowed = Auth::can($required);
        }

        if ($allowed) {
            return;
        }

        $label = is_array($required) ? implode(' or ', $required) : $required;
        if ($method === 'POST') {
            flash('danger', "Access denied: your role does not have permission ({$label}) to perform this action.");
            $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
            if ($referer !== '' && str_starts_with($referer, APP_URL)) {
                header('Location: ' . $referer);
                exit;
            }
            redirect(url('dashboard'));
        }

        http_response_code(403);
        self::layout('Access Denied', static function () use ($label): void {
            echo '<div class="alert alert-danger shadow-sm">';
            echo '<h6 class="fw-bold mb-1"><i class="bi bi-shield-exclamation me-1"></i> Access Denied (403)</h6>';
            echo '<p class="mb-2 small">Your assigned role does not have the required permission (<code>' . e($label) . '</code>) to view this module.</p>';
            echo '<a href="' . e(url('dashboard')) . '" class="btn btn-sm btn-outline-danger">Return to Dashboard</a>';
            echo '</div>';
        });
        exit;
    }

    private static function handlePost(string $page): void
    {
        if (isset(self::POST_ROUTES[$page])) {
            [$controller, $method] = self::POST_ROUTES[$page];
            $controller::$method();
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
