<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'Dashboard') ?> · <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/app.css" rel="stylesheet">
</head>

<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand fw-bold" href="<?= url('dashboard') ?>">NSG · IT Assets</a>
            <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#nav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="nav">
                <ul class="navbar-nav me-auto">
                    <?php foreach (
                        [
                            'dashboard'    => 'Dashboard',
                            'assets'       => 'Assets',
                            'asset-create' => 'Register',
                            'purchases'    => 'Procurement',
                            'warranties'   => 'Warranties',
                            'vendors'      => 'Vendors',
                            'import'       => 'Excel Import',
                            'assignments'  => 'Assignments',
                            'transfers'    => 'Transfers',
                            'inventory'    => 'Inventory',
                            'maintenance'  => 'Maintenance',
                            'reports'      => 'Reports',
                            'employees'    => 'Employees',
                            'branches'     => 'Branches',
                            'departments'  => 'Departments',
                            'categories'   => 'Categories'
                        ] as $p => $n
                    ): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= (($_GET['page'] ?? 'dashboard') === $p) ? 'active fw-bold' : '' ?>" href="<?= url($p) ?>"><?= e($n) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <span class="navbar-text me-3 text-light"><?= e(\App\Auth::user()['name'] ?? '') ?></span>
                <a class="btn btn-sm btn-outline-light" href="<?= url('logout') ?>">Logout</a>
            </div>
        </div>
    </nav>
    <main class="container-fluid p-3 p-lg-4">
        <div class="mb-3">
            <h2 class="h4 mb-0 fw-bold"><?= e($title ?? '') ?></h2>
        </div>
        <?php if ($f = get_flash()): ?>
            <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
                <?= e($f['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?= $content ?? '' ?>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>