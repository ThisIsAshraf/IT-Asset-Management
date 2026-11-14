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
            width: 260px;
            background-color: var(--sb-bg);
            color: var(--sb-text);
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            border-right: 1px solid rgba(0, 0, 0, 0.1);
            transition: transform 0.25s ease-in-out;
        }

        .sidebar-brand {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            color: #fff;
            text-decoration: none;
        }

        .sidebar-menu {
            padding: 1rem 0;
            overflow-y: auto;
            flex-grow: 1;
        }

        .menu-header {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 0.75rem 1.5rem 0.25rem;
            color: rgba(255, 255, 255, 0.45);
        }

        .menu-item {
            display: flex;
            align-items: center;
            padding: 0.55rem 1.5rem;
            color: var(--sb-text);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 500;
            transition: all 0.15s ease-in-out;
        }

        .menu-item i {
            width: 22px;
            font-size: 1.05rem;
            margin-right: 0.75rem;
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

        .app-main {
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
            width: 100%;
        }

        .top-navbar {
            min-height: 64px;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 0.65rem 1.75rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            position: sticky;
            top: 0;
            z-index: 1020;
        }

        .app-content {
            padding: 1.75rem;
            flex-grow: 1;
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
                padding: 0.65rem 1rem;
            }

            .app-content {
                padding: 1rem;
            }
        }
    </style>
</head>

<body>
    <?php if ($isLoggedIn): ?>
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
        <div class="app-wrapper">
            <!-- Vertical Left Sidebar / Mobile Drawer -->
            <aside class="app-sidebar" id="appSidebar">
                <div class="sidebar-brand">
                    <a href="<?= url('dashboard') ?>" class="d-flex align-items-center gap-2 text-white text-decoration-none">
                        <?php
                        $logoFsPath = ROOT_PATH . '/public/' . ltrim($appLogo ?? '', '/');
                        if (!empty($appLogo) && file_exists($logoFsPath)):
                        ?>
                            <img src="<?= e(ltrim($appLogo, '/')) ?>" alt="Logo" style="max-height: 38px; max-width: 170px; object-fit: contain;">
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

                    <div class="menu-header">Asset Operations</div>
                    <a href="<?= url('assets') ?>" class="menu-item <?= $activePage === 'assets' ? 'active' : '' ?>">
                        <i class="bi bi-laptop"></i> All Assets
                    </a>
                    <a href="<?= url('asset-create') ?>" class="menu-item <?= $activePage === 'asset-create' ? 'active' : '' ?>">
                        <i class="bi bi-plus-circle"></i> Register Asset
                    </a>
                    <a href="<?= url('assignments') ?>" class="menu-item <?= $activePage === 'assignments' ? 'active' : '' ?>">
                        <i class="bi bi-arrow-left-right"></i> Custody / Assignments
                    </a>
                    <a href="<?= url('allocation-forms') ?>" class="menu-item <?= $activePage === 'allocation-forms' ? 'active' : '' ?>">
                        <i class="bi bi-file-earmark-check"></i> Allocation Forms
                    </a>
                    <a href="<?= url('clearance') ?>" class="menu-item <?= $activePage === 'clearance' ? 'active' : '' ?>">
                        <i class="bi bi-person-check"></i> IT Clearance
                    </a>
                    <a href="<?= url('transfers') ?>" class="menu-item <?= $activePage === 'transfers' ? 'active' : '' ?>">
                        <i class="bi bi-truck"></i> Branch Transfers
                    </a>
                    <a href="<?= url('scan') ?>" class="menu-item <?= $activePage === 'scan' ? 'active' : '' ?>">
                        <i class="bi bi-upc-scan"></i> Scan Barcode
                    </a>

                    <div class="menu-header">Procurement &amp; Care</div>
                    <a href="<?= url('purchases') ?>" class="menu-item <?= $activePage === 'purchases' ? 'active' : '' ?>">
                        <i class="bi bi-cart3"></i> Procurement &amp; POs
                    </a>
                    <a href="<?= url('warranties') ?>" class="menu-item <?= $activePage === 'warranties' ? 'active' : '' ?>">
                        <i class="bi bi-shield-check"></i> Warranties
                    </a>
                    <a href="<?= url('maintenance') ?>" class="menu-item <?= $activePage === 'maintenance' ? 'active' : '' ?>">
                        <i class="bi bi-tools"></i> Maintenance &amp; Repairs
                    </a>
                    <a href="<?= url('inventory') ?>" class="menu-item <?= $activePage === 'inventory' ? 'active' : '' ?>">
                        <i class="bi bi-clipboard-check"></i> Audit Sessions
                    </a>

                    <div class="menu-header">Directory &amp; Fleet</div>
                    <a href="<?= url('employees') ?>" class="menu-item <?= $activePage === 'employees' ? 'active' : '' ?>">
                        <i class="bi bi-people"></i> Employees
                    </a>
                    <a href="<?= url('branches') ?>" class="menu-item <?= $activePage === 'branches' ? 'active' : '' ?>">
                        <i class="bi bi-building"></i> Branches
                    </a>
                    <a href="<?= url('departments') ?>" class="menu-item <?= $activePage === 'departments' ? 'active' : '' ?>">
                        <i class="bi bi-diagram-3"></i> Departments
                    </a>
                    <a href="<?= url('categories') ?>" class="menu-item <?= $activePage === 'categories' ? 'active' : '' ?>">
                        <i class="bi bi-tags"></i> Categories &amp; Specs
                    </a>
                    <a href="<?= url('vendors') ?>" class="menu-item <?= $activePage === 'vendors' ? 'active' : '' ?>">
                        <i class="bi bi-shop"></i> Vendors
                    </a>

                    <div class="menu-header">Data &amp; Admin</div>
                    <a href="<?= url('reports') ?>" class="menu-item <?= $activePage === 'reports' ? 'active' : '' ?>">
                        <i class="bi bi-file-earmark-bar-graph"></i> Reports &amp; Labels
                    </a>
                    <a href="<?= url('import') ?>" class="menu-item <?= $activePage === 'import' ? 'active' : '' ?>">
                        <i class="bi bi-file-earmark-spreadsheet"></i> Bulk Excel Import
                    </a>
                    <a href="<?= url('audit-logs') ?>" class="menu-item <?= $activePage === 'audit-logs' ? 'active' : '' ?>">
                        <i class="bi bi-clock-history"></i> Audit Trail
                    </a>
                    <?php if (($user['role'] ?? '') === 'Super Admin'): ?>
                        <a href="<?= url('users') ?>" class="menu-item <?= $activePage === 'users' ? 'active' : '' ?>">
                            <i class="bi bi-person-lock"></i> User Accounts
                        </a>
                        <a href="<?= url('settings') ?>" class="menu-item <?= $activePage === 'settings' ? 'active' : '' ?>">
                            <i class="bi bi-gear"></i> Site Settings
                        </a>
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
                        <header class="top-navbar">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <button type="button" class="btn btn-sm btn-outline-secondary d-lg-none flex-shrink-0" id="sidebarToggleBtn" aria-label="Open navigation">
                                    <i class="bi bi-list fs-5"></i>
                                </button>
                                <h5 class="mb-0 fw-bold text-dark text-truncate"><?= e($title) ?></h5>
                            </div>
                            <div class="d-flex align-items-center gap-2 gap-sm-3 flex-shrink-0">
                                <form method="get" class="d-none d-md-flex align-items-center" style="width: 240px;">
                                    <input type="hidden" name="page" value="assets">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                                        <input type="text" name="q" class="form-control bg-light border-start-0" placeholder="Quick search assets...">
                                    </div>
                                </form>
                                <span class="badge bg-light text-dark border px-2 py-1 d-none d-sm-inline-flex align-items-center">
                                    <i class="bi bi-person-circle me-1"></i> <?= e($user['name']) ?> (<?= e($user['role_name'] ?? 'Admin') ?>)
                                </span>
                                <a href="<?= url('logout') ?>" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-box-arrow-right"></i> <span class="d-none d-md-inline">Logout</span>
                                </a>
                            </div>
                        </header>
                    </div>
                    <div class="d-flex align-items-center gap-2 gap-sm-3 flex-shrink-0">
                        <span class="badge bg-light text-dark border px-2 py-1 d-none d-sm-inline-flex align-items-center">
                            <i class="bi bi-person-circle me-1"></i> <?= e($user['name']) ?> (<?= e($user['role_name'] ?? 'Admin') ?>)
                        </span>
                        <a href="<?= url('logout') ?>" class="btn btn-sm btn-outline-danger">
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
        })();
    </script>
</body>

</html>