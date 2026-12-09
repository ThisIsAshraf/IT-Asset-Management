<?php

/**
 * Master Application Layout Template
 *
 * Expected variables passed from Router::layout():
 * @var string     $title
 * @var callable   $contentRenderer
 * @var array|null $user
 * @var bool       $isLoggedIn
 * @var string     $activePage
 * @var string     $appName
 * @var string     $appLogo
 * @var string     $sidebarBg
 * @var string     $sidebarText
 * @var string     $sidebarActive
 */

use App\Auth;

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — <?= e($appName) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/app.css">
    <style>
        :root {
            --sb-bg: <?= e($sidebarBg) ?>;
            --sb-text: <?= e($sidebarText) ?>;
            --sb-active: <?= e($sidebarActive) ?>;
        }

        body {
            background-color: #f8fafc;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            overflow-x: hidden;
        }

        .app-wrapper {
            display: flex;
            min-height: 100vh;
        }

        .app-sidebar {
            width: 250px;
            background-color: var(--sb-bg);
            color: var(--sb-text);
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            height: 100vh;
            z-index: 1040;
            border-right: 1px solid rgba(0, 0, 0, 0.1);
            transition: transform 0.25s ease-in-out;
        }

        .sidebar-brand {
            padding: 0.85rem 1.25rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            color: #fff;
            text-decoration: none;
            flex-shrink: 0;
        }

        .sidebar-menu {
            padding: 0.5rem 0;
            overflow-y: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
            flex-grow: 1;
        }

        .sidebar-menu::-webkit-scrollbar {
            display: none;
        }

        .menu-header {
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 0.55rem 1.25rem 0.2rem;
            color: rgba(255, 255, 255, 0.45);
        }

        .menu-item {
            display: flex;
            align-items: center;
            padding: 0.44rem 1.25rem;
            color: var(--sb-text);
            text-decoration: none;
            font-size: 0.84rem;
            font-weight: 500;
            line-height: 1.25;
            transition: all 0.15s ease-in-out;
        }

        .menu-item i {
            width: 20px;
            font-size: 0.98rem;
            margin-right: 0.65rem;
            opacity: 0.8;
        }

        .menu-item:hover {
            color: #ffffff;
            background-color: rgba(255, 255, 255, 0.08);
        }

        .menu-item.active {
            color: #ffffff;
            background-color: var(--sb-active);
            font-weight: 600;
        }

        .menu-item.active i {
            opacity: 1;
        }

        .menu-group-toggle {
            width: 100%;
            background: transparent;
            border: 0;
            text-align: left;
            cursor: pointer;
            margin-top: 0.25rem;
            font-weight: 600;
        }

        .menu-group-toggle:focus {
            outline: none;
        }

        .menu-group-toggle.group-open {
            color: #ffffff;
            background-color: rgba(255, 255, 255, 0.05);
        }

        .menu-group-toggle .menu-chevron {
            width: auto;
            margin-right: 0;
            font-size: 0.75rem;
            transition: transform 0.2s ease;
        }

        .menu-group-toggle[aria-expanded="true"] .menu-chevron {
            transform: rotate(180deg);
        }

        .sidebar-submenu .menu-item {
            padding-top: 0.3rem;
            padding-bottom: 0.3rem;
            font-size: 0.8rem;
            border-radius: 0.25rem;
            margin-right: 0.5rem;
        }

        .app-main {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-width: 0;
            width: calc(100% - 250px);
            max-width: calc(100% - 250px);
            margin-left: 250px;
            box-sizing: border-box;
        }

        @media (max-width: 991.98px) {
            .app-main {
                width: 100%;
                max-width: 100%;
                margin-left: 0;
            }
        }

        .top-navbar {
            min-height: 64px;
            width: 100%;
            box-sizing: border-box;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.65rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            position: sticky;
            top: 0;
            z-index: 1020;
        }

        .app-content {
            padding: 1.5rem 1.25rem;
            flex-grow: 1;
            box-sizing: border-box;
        }

        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.5);
            z-index: 1035;
        }

        .sidebar-backdrop.show {
            display: block;
        }

        @media (max-width: 991.98px) {
            .app-sidebar {
                position: fixed;
                top: 0;
                bottom: 0;
                left: 0;
                z-index: 1040;
                transform: translateX(-100%);
                max-width: 82vw;
            }

            .app-sidebar.open {
                transform: translateX(0);
            }

            .top-navbar {
                padding: 0.65rem 0.9rem;
            }

            .app-content {
                padding: 1rem;
            }
        }
    </style>
</head>

<body>
    <?php if ($isLoggedIn): ?>
        <?php
        $unreadNotifs    = \App\Services\NotificationService::countUnreadForUser((int)($user['id'] ?? 0));
        $canAssetsView   = Auth::can('assets.view') || Auth::can('assets.manage');
        $canAssetsManage = Auth::can('assets.manage');
        $canAssignments  = Auth::can('assignments.manage');
        $canAllocations  = Auth::can('allocations.manage');
        $canTransfers    = Auth::can('transfers.manage');
        $canReports      = Auth::can('reports.export');
        $showAssetOps    = $canAssetsView || $canAssetsManage || $canAssignments || $canAllocations || $canTransfers || $canReports;

        $canProcView     = Auth::can('procurement.view') || Auth::can('procurement.manage');
        $canExpenses     = Auth::can('expenses.manage');
        $canWarranties   = Auth::can('warranties.manage');
        $canAudit        = Auth::can('inventory.audit');
        $showProcurement = $canProcView || $canExpenses || $canWarranties || $canAudit;

        $showDirectory   = Auth::can('directory.view') || Auth::can('directory.manage');
        $canImport       = Auth::can('import.bulk');
        $canAuditLogs    = Auth::can('audit_logs.view');
        $canUsers        = Auth::can('users.manage');
        $canSettings     = Auth::can('settings.manage');
        $showDataAdmin   = $canReports || $canImport || $canAuditLogs || $canUsers;

        $isAssetOps     = in_array($activePage, ['assets', 'asset', 'asset-create', 'assignments', 'allocation-forms', 'clearance', 'transfers', 'scan', 'custom-labels'], true);
        $isProcurement  = in_array($activePage, ['quote-proposals', 'work-orders', 'purchases', 'requisitions-expenses', 'warranties', 'maintenance', 'inventory'], true);
        $isDirectory    = in_array($activePage, ['employees', 'employee', 'branches', 'departments', 'categories', 'category-fields', 'vendors'], true);
        $isDataAdmin    = in_array($activePage, ['reports', 'import', 'audit-logs', 'users'], true);
        $isSettingsPage = ($activePage === 'settings');
        $currentTab     = $_GET['tab'] ?? 'branding';
        ?>
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
        <div class="app-wrapper">
            <!-- Vertical Left Sidebar / Mobile Drawer -->
            <aside class="app-sidebar" id="appSidebar">
                <div class="sidebar-brand">
                    <a href="<?= url('dashboard') ?>" class="d-flex align-items-center gap-2 text-white text-decoration-none">
                        <?php
                        $showAppLogo = setting('app_show_logo', '1') === '1';
                        $logoMaxH    = max(20, min(140, (int)setting('app_logo_height', '38')));
                        $logoMaxW    = max(50, min(320, (int)setting('app_logo_width', '170')));
                        $logoFsPath  = ROOT_PATH . '/public/' . ltrim($appLogo ?? '', '/');
                        if ($showAppLogo && !empty($appLogo) && file_exists($logoFsPath)):
                        ?>
                            <img src="<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: <?= $logoMaxH ?>px; max-width: <?= $logoMaxW ?>px; object-fit: contain;">
                        <?php else: ?>
                            <i class="bi bi-cpu fs-4 text-primary"></i>
                            <span class="fw-bold tracking-tight"><?= e($appName) ?></span>
                        <?php endif; ?>
                    </a>
                    <button type="button" class="btn btn-sm text-white d-lg-none p-1" id="sidebarCloseBtn" aria-label="Close navigation">
                        <i class="bi bi-x-lg fs-5"></i>
                    </button>
                </div>

                <div class="sidebar-menu">
                    <div class="menu-header">Overview</div>
                    <a href="<?= url('dashboard') ?>" class="menu-item <?= $activePage === 'dashboard' ? 'active' : '' ?>">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    <a href="<?= url('notifications') ?>" class="menu-item d-flex justify-content-between align-items-center <?= $activePage === 'notifications' ? 'active' : '' ?>">
                        <span><i class="bi bi-bell"></i> Notifications</span>
                        <?php if ($unreadNotifs > 0): ?>
                            <span class="badge rounded-pill bg-danger" style="font-size: 0.68rem;"><?= $unreadNotifs ?></span>
                        <?php endif; ?>
                    </a>

                    <?php if ($showAssetOps || $showProcurement || $showDirectory || $showDataAdmin || $canSettings): ?>
                        <div class="menu-header">Modules</div>
                    <?php endif; ?>

                    <?php if ($showAssetOps): ?>
                        <!-- Asset Operations Dropdown -->
                        <button type="button"
                            class="menu-item menu-group-toggle d-flex justify-content-between align-items-center <?= $isAssetOps ? 'group-open' : '' ?>"
                            data-bs-toggle="collapse"
                            data-bs-target="#assetOpsSubmenu"
                            aria-expanded="<?= $isAssetOps ? 'true' : 'false' ?>"
                            aria-controls="assetOpsSubmenu">
                            <span><i class="bi bi-laptop"></i> Asset Operations</span>
                            <i class="bi bi-chevron-down menu-chevron"></i>
                        </button>
                        <div class="collapse sidebar-submenu <?= $isAssetOps ? 'show' : '' ?>" id="assetOpsSubmenu">
                            <div class="ps-3 py-1 d-flex flex-column gap-1">
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('assets') ?>" class="menu-item <?= in_array($activePage, ['assets', 'asset'], true) ? 'active' : '' ?>">
                                        <i class="bi bi-laptop"></i> All Assets
                                    </a>
                                <?php endif; ?>
                                <?php if ($canAssetsManage): ?>
                                    <a href="<?= url('asset-create') ?>" class="menu-item <?= $activePage === 'asset-create' ? 'active' : '' ?>">
                                        <i class="bi bi-plus-circle"></i> Register Asset
                                    </a>
                                <?php endif; ?>
                                <?php if ($canAssignments): ?>
                                    <a href="<?= url('assignments') ?>" class="menu-item <?= $activePage === 'assignments' ? 'active' : '' ?>">
                                        <i class="bi bi-arrow-left-right"></i> Custody / Assignments
                                    </a>
                                <?php endif; ?>
                                <?php if ($canAllocations): ?>
                                    <a href="<?= url('allocation-forms') ?>" class="menu-item <?= $activePage === 'allocation-forms' ? 'active' : '' ?>">
                                        <i class="bi bi-file-earmark-check"></i> Allocation Forms
                                    </a>
                                <?php endif; ?>
                                <?php if ($canAssignments): ?>
                                    <a href="<?= url('clearance') ?>" class="menu-item <?= $activePage === 'clearance' ? 'active' : '' ?>">
                                        <i class="bi bi-person-check"></i> IT Clearance
                                    </a>
                                <?php endif; ?>
                                <?php if ($canTransfers): ?>
                                    <a href="<?= url('transfers') ?>" class="menu-item <?= $activePage === 'transfers' ? 'active' : '' ?>">
                                        <i class="bi bi-truck"></i> Branch Transfers
                                    </a>
                                <?php endif; ?>
                                <?php if ($canAssetsView): ?>
                                    <a href="<?= url('scan') ?>" class="menu-item <?= $activePage === 'scan' ? 'active' : '' ?>">
                                        <i class="bi bi-upc-scan"></i> Scan Barcode
                                    </a>
                                <?php endif; ?>
                                <?php if ($canReports): ?>
                                    <a href="<?= url('custom-labels') ?>" class="menu-item <?= $activePage === 'custom-labels' ? 'active' : '' ?>">
                                        <i class="bi bi-printer"></i> Custom Label Studio
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($showProcurement): ?>
                        <!-- Procurement & Care Dropdown -->
                        <button type="button"
                            class="menu-item menu-group-toggle d-flex justify-content-between align-items-center <?= $isProcurement ? 'group-open' : '' ?>"
                            data-bs-toggle="collapse"
                            data-bs-target="#procurementSubmenu"
                            aria-expanded="<?= $isProcurement ? 'true' : 'false' ?>"
                            aria-controls="procurementSubmenu">
                            <span><i class="bi bi-cart3"></i> Procurement &amp; Care</span>
                            <i class="bi bi-chevron-down menu-chevron"></i>
                        </button>
                        <div class="collapse sidebar-submenu <?= $isProcurement ? 'show' : '' ?>" id="procurementSubmenu">
                            <div class="ps-3 py-1 d-flex flex-column gap-1">
                                <?php if ($canProcView): ?>
                                    <a href="<?= url('quote-proposals') ?>" class="menu-item <?= $activePage === 'quote-proposals' ? 'active' : '' ?>">
                                        <i class="bi bi-kanban"></i> Quote Comparisons
                                    </a>
                                    <a href="<?= url('work-orders') ?>" class="menu-item <?= $activePage === 'work-orders' ? 'active' : '' ?>">
                                        <i class="bi bi-file-earmark-richtext"></i> Vendor Work Orders
                                    </a>
                                    <a href="<?= url('purchases') ?>" class="menu-item <?= $activePage === 'purchases' ? 'active' : '' ?>">
                                        <i class="bi bi-cart3"></i> Procurement &amp; POs
                                    </a>
                                <?php endif; ?>
                                <?php if ($canExpenses): ?>
                                    <a href="<?= url('requisitions-expenses') ?>" class="menu-item <?= $activePage === 'requisitions-expenses' ? 'active' : '' ?>">
                                        <i class="bi bi-receipt-cutoff"></i> Requisitions &amp; Expenses
                                    </a>
                                <?php endif; ?>
                                <?php if ($canWarranties): ?>
                                    <a href="<?= url('warranties') ?>" class="menu-item <?= $activePage === 'warranties' ? 'active' : '' ?>">
                                        <i class="bi bi-shield-check"></i> Warranties
                                    </a>
                                    <a href="<?= url('maintenance') ?>" class="menu-item <?= $activePage === 'maintenance' ? 'active' : '' ?>">
                                        <i class="bi bi-tools"></i> Maintenance &amp; Repairs
                                    </a>
                                <?php endif; ?>
                                <?php if ($canAudit): ?>
                                    <a href="<?= url('inventory') ?>" class="menu-item <?= $activePage === 'inventory' ? 'active' : '' ?>">
                                        <i class="bi bi-clipboard-check"></i> Audit Sessions
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($showDirectory): ?>
                        <!-- Directory & Fleet Dropdown -->
                        <button type="button"
                            class="menu-item menu-group-toggle d-flex justify-content-between align-items-center <?= $isDirectory ? 'group-open' : '' ?>"
                            data-bs-toggle="collapse"
                            data-bs-target="#directorySubmenu"
                            aria-expanded="<?= $isDirectory ? 'true' : 'false' ?>"
                            aria-controls="directorySubmenu">
                            <span><i class="bi bi-building"></i> Directory &amp; Fleet</span>
                            <i class="bi bi-chevron-down menu-chevron"></i>
                        </button>
                        <div class="collapse sidebar-submenu <?= $isDirectory ? 'show' : '' ?>" id="directorySubmenu">
                            <div class="ps-3 py-1 d-flex flex-column gap-1">
                                <a href="<?= url('employees') ?>" class="menu-item <?= in_array($activePage, ['employees', 'employee'], true) ? 'active' : '' ?>">
                                    <i class="bi bi-people"></i> Employees
                                </a>
                                <a href="<?= url('branches') ?>" class="menu-item <?= $activePage === 'branches' ? 'active' : '' ?>">
                                    <i class="bi bi-building"></i> Branches
                                </a>
                                <a href="<?= url('departments') ?>" class="menu-item <?= $activePage === 'departments' ? 'active' : '' ?>">
                                    <i class="bi bi-diagram-3"></i> Departments
                                </a>
                                <a href="<?= url('categories') ?>" class="menu-item <?= in_array($activePage, ['categories', 'category-fields'], true) ? 'active' : '' ?>">
                                    <i class="bi bi-tags"></i> Categories &amp; Specs
                                </a>
                                <a href="<?= url('vendors') ?>" class="menu-item <?= $activePage === 'vendors' ? 'active' : '' ?>">
                                    <i class="bi bi-shop"></i> Vendors
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($showDataAdmin): ?>
                        <!-- Data & Admin Dropdown -->
                        <button type="button"
                            class="menu-item menu-group-toggle d-flex justify-content-between align-items-center <?= $isDataAdmin ? 'group-open' : '' ?>"
                            data-bs-toggle="collapse"
                            data-bs-target="#dataAdminSubmenu"
                            aria-expanded="<?= $isDataAdmin ? 'true' : 'false' ?>"
                            aria-controls="dataAdminSubmenu">
                            <span><i class="bi bi-file-earmark-bar-graph"></i> Data &amp; Admin</span>
                            <i class="bi bi-chevron-down menu-chevron"></i>
                        </button>
                        <div class="collapse sidebar-submenu <?= $isDataAdmin ? 'show' : '' ?>" id="dataAdminSubmenu">
                            <div class="ps-3 py-1 d-flex flex-column gap-1">
                                <?php if ($canReports): ?>
                                    <a href="<?= url('reports') ?>" class="menu-item <?= $activePage === 'reports' ? 'active' : '' ?>">
                                        <i class="bi bi-file-earmark-bar-graph"></i> Reports &amp; Labels
                                    </a>
                                <?php endif; ?>
                                <?php if ($canImport): ?>
                                    <a href="<?= url('import') ?>" class="menu-item <?= $activePage === 'import' ? 'active' : '' ?>">
                                        <i class="bi bi-file-earmark-spreadsheet"></i> Bulk Excel Import
                                    </a>
                                <?php endif; ?>
                                <?php if ($canAuditLogs): ?>
                                    <a href="<?= url('audit-logs') ?>" class="menu-item <?= $activePage === 'audit-logs' ? 'active' : '' ?>">
                                        <i class="bi bi-clock-history"></i> Audit Trail
                                    </a>
                                <?php endif; ?>
                                <?php if ($canUsers): ?>
                                    <a href="<?= url('users') ?>" class="menu-item <?= $activePage === 'users' ? 'active' : '' ?>">
                                        <i class="bi bi-person-lock"></i> User Accounts
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($canSettings): ?>
                        <!-- Site Settings Dropdown -->
                        <button type="button"
                            class="menu-item menu-group-toggle d-flex justify-content-between align-items-center <?= $isSettingsPage ? 'active' : '' ?>"
                            data-bs-toggle="collapse"
                            data-bs-target="#settingsSubmenu"
                            aria-expanded="<?= $isSettingsPage ? 'true' : 'false' ?>"
                            aria-controls="settingsSubmenu">
                            <span><i class="bi bi-sliders"></i> Site Settings</span>
                            <i class="bi bi-chevron-down menu-chevron"></i>
                        </button>
                        <div class="collapse sidebar-submenu <?= $isSettingsPage ? 'show' : '' ?>" id="settingsSubmenu">
                            <div class="ps-3 py-1 d-flex flex-column gap-1">
                                <a href="<?= url('settings', ['tab' => 'branding']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'branding') ? 'active' : '' ?>">
                                    <i class="bi bi-palette"></i> Branding &amp; Theme
                                </a>
                                <a href="<?= url('settings', ['tab' => 'datetime']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'datetime') ? 'active' : '' ?>">
                                    <i class="bi bi-clock"></i> Date &amp; Timezone
                                </a>
                                <a href="<?= url('settings', ['tab' => 'currency']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'currency') ? 'active' : '' ?>">
                                    <i class="bi bi-currency-exchange"></i> Currency &amp; Rates
                                </a>
                                <a href="<?= url('settings', ['tab' => 'templates']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'templates') ? 'active' : '' ?>">
                                    <i class="bi bi-file-earmark-check"></i> Forms &amp; Certificates
                                </a>
                                <a href="<?= url('settings', ['tab' => 'labels']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'labels') ? 'active' : '' ?>">
                                    <i class="bi bi-upc-scan"></i> Sticker &amp; Label Style
                                </a>
                                <a href="<?= url('settings', ['tab' => 'smtp']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'smtp') ? 'active' : '' ?>">
                                    <i class="bi bi-envelope-at"></i> Outgoing SMTP Mail
                                </a>
                                <a href="<?= url('settings', ['tab' => 'sso']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'sso') ? 'active' : '' ?>">
                                    <i class="bi bi-shield-lock"></i> Google &amp; Microsoft SSO
                                </a>
                                <a href="<?= url('settings', ['tab' => 'api']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'api') ? 'active' : '' ?>">
                                    <i class="bi bi-key"></i> API Keys &amp; RBAC
                                </a>
                                <a href="<?= url('settings', ['tab' => 'backup']) ?>" class="menu-item <?= ($isSettingsPage && $currentTab === 'backup') ? 'active' : '' ?>">
                                    <i class="bi bi-database-down"></i> Backup &amp; Recovery
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>

            <!-- Main Content Area -->
            <div class="app-main">
                <header class="top-navbar">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none flex-shrink-0" id="sidebarToggleBtn" aria-label="Open navigation">
                            <i class="bi bi-list fs-5"></i>
                        </button>
                        <h5 class="mb-0 fw-bold text-dark text-truncate"><?= e($title) ?></h5>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <?php if ($canAssetsView): ?>
                            <form method="get" class="d-none d-xl-flex align-items-center" style="width: 210px;">
                                <input type="hidden" name="page" value="assets">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                                    <input type="text" name="q" class="form-control bg-light border-start-0" placeholder="Quick search assets...">
                                </div>
                            </form>
                        <?php endif; ?>
                        <a href="<?= url('notifications') ?>" class="btn btn-sm btn-outline-secondary position-relative flex-shrink-0" title="Unread Notifications">
                            <i class="bi bi-bell"></i>
                            <?php if ($unreadNotifs > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem;">
                                    <?= $unreadNotifs ?>
                                </span>
                            <?php endif; ?>
                        </a>
                        <span class="badge bg-light text-dark border px-2 py-1 d-none d-sm-inline-block text-truncate" style="max-width: 195px;" title="<?= e($user['name']) ?> (<?= e($user['role'] ?? 'Operator') ?>)">
                            <i class="bi bi-person-circle me-1"></i><?= e($user['name']) ?> (<?= e($user['role'] ?? 'Operator') ?>)
                        </span>
                        <a href="<?= url('logout') ?>" class="btn btn-sm btn-outline-danger flex-shrink-0">
                            <i class="bi bi-box-arrow-right"></i> <span class="d-none d-md-inline">Logout</span>
                        </a>
                    </div>
                </header>

                <main class="app-content">
                    <?php if ($msg = flash('success')): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?= e($msg) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    <?php if ($msg = flash('warning')): ?>
                        <div class="alert alert-warning alert-dismissible fade show" role="alert">
                            <?= e($msg) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    <?php if ($msg = flash('danger')): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?= e($msg) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php $contentRenderer(); ?>
                </main>
            </div>
        </div>
    <?php else: ?>
        <div class="container py-4 py-md-5 px-3">
            <?php $contentRenderer(); ?>
        </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/recipient-picker.js"></script>
    <script>
        (function() {
            const sidebar = document.getElementById('appSidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            const toggleBtn = document.getElementById('sidebarToggleBtn');
            const closeBtn = document.getElementById('sidebarCloseBtn');

            if (!sidebar) return;

            function openSidebar() {
                sidebar.classList.add('open');
                if (backdrop) backdrop.classList.add('show');
                document.body.style.overflow = 'hidden';
            }

            function closeSidebar() {
                sidebar.classList.remove('open');
                if (backdrop) backdrop.classList.remove('show');
                document.body.style.overflow = '';
            }

            if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
            if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
            if (backdrop) backdrop.addEventListener('click', closeSidebar);

            // Sync sidebar submenu collapse/expand state and chevron rotation reliably
            document.querySelectorAll('.sidebar-submenu').forEach(function(submenu) {
                submenu.addEventListener('show.bs.collapse', function() {
                    const btn = document.querySelector('[data-bs-target="#' + submenu.id + '"]');
                    if (btn) {
                        btn.setAttribute('aria-expanded', 'true');
                        btn.classList.add('group-open');
                    }
                });
                submenu.addEventListener('hide.bs.collapse', function() {
                    const btn = document.querySelector('[data-bs-target="#' + submenu.id + '"]');
                    if (btn) {
                        btn.setAttribute('aria-expanded', 'false');
                        btn.classList.remove('group-open');
                    }
                });
            });
        })();
    </script>
</body>

</html>