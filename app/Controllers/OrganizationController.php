<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use PDO;
use RuntimeException;
use Throwable;

/**
 * OrganizationController
 * 
 * Manages corporate directory and access-control administration workflows:
 * - Employee directory registration & editing (`createEmployee`, `updateEmployee`)
 * - Office / branch location setup & status toggling (`createBranch`, `toggleBranch`)
 * - Corporate department registration & status toggling (`createDepartment`, `toggleDepartment`)
 * - System user & RBAC account provisioning & status toggling (`createUser`, `toggleUser`)
 */
final class OrganizationController extends BaseController
{
    /**
     * Derive a clean 2-4 letter department code from a department name
     * (e.g., "Information Technology" -> "IT", "Human Resources" -> "HR", "Finance" -> "FIN").
     */
    private static function buildDepartmentCode(?string $deptName): string
    {
        $clean = trim((string)$deptName);
        if ($clean === '') {
            return 'GEN';
        }

        $words = preg_split('/[^A-Za-z0-9]+/', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) >= 2) {
            $acronym = '';
            foreach ($words as $w) {
                $acronym .= strtoupper($w[0]);
                if (strlen($acronym) >= 4) {
                    break;
                }
            }
            return $acronym !== '' ? $acronym : 'GEN';
        }

        $single = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $clean) ?? '');
        return $single !== '' ? substr($single, 0, 3) : 'GEN';
    }

    /**
     * Generate the next sequential Employee ID matching NSG-{BRANCH}-{DEPT}-{NNN}.
     */
    private static function generateEmployeeCode(PDO $pdo, ?int $branchId, ?int $departmentId): string
    {
        $branchCode = 'HQ';
        if ($branchId !== null && $branchId > 0) {
            $bStmt = $pdo->prepare('SELECT code FROM branches WHERE id = ? LIMIT 1');
            $bStmt->execute([$branchId]);
            $foundBranch = trim((string)$bStmt->fetchColumn());
            if ($foundBranch !== '') {
                $branchCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $foundBranch) ?? 'HQ');
            }
        }

        $deptCode = 'GEN';
        if ($departmentId !== null && $departmentId > 0) {
            $dStmt = $pdo->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
            $dStmt->execute([$departmentId]);
            $foundDept = (string)$dStmt->fetchColumn();
            $deptCode = self::buildDepartmentCode($foundDept);
        }

        $prefix = "NSG-{$branchCode}-{$deptCode}-";

        $seqStmt = $pdo->prepare('SELECT employee_code FROM employees WHERE employee_code LIKE ?');
        $seqStmt->execute([$prefix . '%']);
        $existingCodes = $seqStmt->fetchAll(PDO::FETCH_COLUMN);

        $maxSeq = 0;
        foreach ($existingCodes as $existing) {
            $suffix = substr((string)$existing, strlen($prefix));
            if (ctype_digit($suffix)) {
                $num = (int)$suffix;
                if ($num > $maxSeq) {
                    $maxSeq = $num;
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        do {
            $candidate = $prefix . str_pad((string)$nextSeq, 3, '0', STR_PAD_LEFT);
            $chk = $pdo->prepare('SELECT 1 FROM employees WHERE employee_code = ? LIMIT 1');
            $chk->execute([$candidate]);
            if (!$chk->fetchColumn()) {
                return $candidate;
            }
            $nextSeq++;
        } while (true);
    }

    /**
     * Register a new employee in the corporate directory (?page=employee-create).
     */
    public static function createEmployee(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo      = self::db();
        $rawCode  = strtoupper(trim((string)($_POST['employee_code'] ?? '')));
        $name     = trim((string)($_POST['name'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $phone    = trim((string)($_POST['phone'] ?? ''));
        $deptId   = (int)($_POST['department_id'] ?? 0) ?: null;
        $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;
        $jobTitle = trim((string)($_POST['job_title'] ?? ''));

        if ($name === '') {
            flash('danger', 'Employee full name is required.');
            redirect(url('employees'));
            return;
        }

        if ($branchId === null || $deptId === null) {
            flash('danger', 'Primary Office / Branch and Department are required to generate the Employee ID.');
            redirect(url('employees'));
            return;
        }

        try {
            $code = $rawCode !== '' ? $rawCode : self::generateEmployeeCode($pdo, $branchId, $deptId);

            if ($rawCode !== '') {
                $dupCheck = $pdo->prepare('SELECT 1 FROM employees WHERE employee_code = ? LIMIT 1');
                $dupCheck->execute([$code]);
                if ($dupCheck->fetchColumn()) {
                    if (preg_match('/^NSG-[A-Z0-9]+-[A-Z0-9]+-\d+$/', $code)) {
                        $code = self::generateEmployeeCode($pdo, $branchId, $deptId);
                    } else {
                        throw new RuntimeException("Employee ID [{$code}] already exists.");
                    }
                }
            }

            $stmt = $pdo->prepare('
                INSERT INTO employees(employee_code, name, email, phone, department_id, branch_id, job_title, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, "active")
            ');
            $stmt->execute([
                $code,
                $name,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $deptId,
                $branchId,
                $jobTitle !== '' ? $jobTitle : null,
            ]);

            $id = (int)$pdo->lastInsertId();
            audit('create', 'employee', $id, ['employee_code' => $code, 'name' => $name]);
            flash('success', "Employee [{$name}] registered with ID [{$code}].");
        } catch (Throwable $e) {
            flash('danger', 'Failed to add employee: ' . $e->getMessage());
        }

        redirect(url('employees'));
    }

    /**
     * Update an existing employee's directory record (?page=employee-update).
     */
    public static function updateEmployee(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo        = self::db();
        $id         = (int)($_POST['id'] ?? 0);
        $code       = strtoupper(trim((string)($_POST['employee_code'] ?? '')));
        $name       = trim((string)($_POST['name'] ?? ''));
        $email      = trim((string)($_POST['email'] ?? ''));
        $phone      = trim((string)($_POST['phone'] ?? ''));
        $deptId     = (int)($_POST['department_id'] ?? 0) ?: null;
        $branchId   = (int)($_POST['branch_id'] ?? 0) ?: null;
        $jobTitle   = trim((string)($_POST['job_title'] ?? ''));
        $status     = trim((string)($_POST['status'] ?? 'active'));
        $returnTo   = trim((string)($_POST['return_to'] ?? 'employees'));

        if ($id <= 0 || $name === '' || $code === '') {
            flash('danger', 'Employee ID code and full name are required.');
            redirect(url('employees'));
            return;
        }

        if (!in_array($status, ['active', 'inactive', 'terminated'], true)) {
            $status = 'active';
        }

        try {
            $dup = $pdo->prepare('SELECT id FROM employees WHERE employee_code = ? AND id <> ? LIMIT 1');
            $dup->execute([$code, $id]);
            if ($dup->fetchColumn()) {
                throw new RuntimeException("Employee code [{$code}] is already assigned to another employee.");
            }

            $stmt = $pdo->prepare('
                UPDATE employees
                SET employee_code = ?, name = ?, email = ?, phone = ?,
                    department_id = ?, branch_id = ?, job_title = ?, status = ?, updated_at = NOW()
                WHERE id = ?
            ');
            $stmt->execute([
                $code,
                $name,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $deptId,
                $branchId,
                $jobTitle !== '' ? $jobTitle : null,
                $status,
                $id,
            ]);

            audit('update', 'employee', $id, ['employee_code' => $code, 'name' => $name, 'status' => $status]);
            flash('success', "Employee [{$name}] updated successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to update employee: ' . $e->getMessage());
        }

        if ($returnTo === 'employee') {
            redirect(url('employee', ['id' => $id]));
            return;
        }
        redirect(url('employees'));
    }

    /**
     * Update an employee's employment status (?page=employee-status).
     */
    public static function updateEmployeeStatus(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo    = self::db();
        $id     = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'active');

        if (in_array($status, ['active', 'inactive', 'terminated'], true)) {
            $stmt = $pdo->prepare('UPDATE employees SET status = ? WHERE id = ?');
            $stmt->execute([$status, $id]);
            audit('status_change', 'employee', $id, ['status' => $status]);
            flash('success', 'Employee status updated.');
        }

        redirect(url('employees'));
    }

    /**
     * Create a new office / branch location (?page=branch-create).
     */
    public static function createBranch(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo     = self::db();
        $code    = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name    = trim((string)($_POST['name'] ?? ''));
        $country = trim((string)($_POST['country'] ?? ''));
        $city    = trim((string)($_POST['city'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));

        if ($code === '' || $name === '' || $country === '' || $city === '') {
            flash('danger', 'Branch code, name, country, and city are required.');
            redirect(url('branches'));
            return;
        }

        try {
            $stmt = $pdo->prepare('
                INSERT INTO branches(code, name, country, city, address, is_active)
                VALUES (?, ?, ?, ?, ?, 1)
            ');
            $stmt->execute([
                $code,
                $name,
                $country,
                $city,
                $address !== '' ? $address : null,
            ]);

            $id = (int)$pdo->lastInsertId();
            audit('create', 'branch', $id, ['code' => $code, 'name' => $name]);
            flash('success', "Branch [{$code}] created successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create branch: ' . $e->getMessage());
        }

        redirect(url('branches'));
    }

    /**
     * Activate or deactivate an office / branch location (?page=branch-toggle).
     */
    public static function toggleBranch(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo = self::db();
        $id  = (int)($_POST['id'] ?? 0);

        $stmt = $pdo->prepare('UPDATE branches SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$id]);

        audit('toggle_status', 'branch', $id);
        flash('success', 'Branch status updated.');
        redirect(url('branches'));
    }

    /**
     * Add a new corporate department (?page=department-create).
     */
    public static function createDepartment(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo  = self::db();
        $name = trim((string)($_POST['name'] ?? ''));

        if ($name === '') {
            flash('danger', 'Department name is required.');
            redirect(url('departments'));
            return;
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO departments(name, is_active) VALUES (?, 1)');
            $stmt->execute([$name]);

            $id = (int)$pdo->lastInsertId();
            audit('create', 'department', $id, ['name' => $name]);
            flash('success', "Department [{$name}] added.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to add department: ' . $e->getMessage());
        }

        redirect(url('departments'));
    }

    /**
     * Activate or deactivate a corporate department (?page=department-toggle).
     */
    public static function toggleDepartment(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo = self::db();
        $id  = (int)($_POST['id'] ?? 0);

        $stmt = $pdo->prepare('UPDATE departments SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$id]);

        audit('toggle_status', 'department', $id);
        flash('success', 'Department status updated.');
        redirect(url('departments'));
    }

    /**
     * Resolve allowed sign-in mode for a user ('both' | 'google' | 'microsoft' | 'password').
     */
    public static function getUserAuthMode(int $userId): string
    {
        $mode = trim((string)setting('user_auth_mode_' . $userId, 'both'));
        return in_array($mode, ['both', 'google', 'microsoft', 'password'], true) ? $mode : 'both';
    }

    /**
     * Persist allowed sign-in mode for a user in system_settings.
     */
    private static function setUserAuthMode(PDO $pdo, int $userId, string $mode): void
    {
        if (!in_array($mode, ['both', 'google', 'microsoft', 'password'], true)) {
            $mode = 'both';
        }
        $stmt = $pdo->prepare('
            INSERT INTO system_settings (`key`, `value`)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ');
        $stmt->execute(['user_auth_mode_' . $userId, $mode]);
    }

    /**
     * Provision a new portal user account with RBAC role & SSO assignment (?page=user-create).
     */
    public static function createUser(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo      = self::db();
        $name     = trim((string)($_POST['name'] ?? ''));
        $email    = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $roleId   = (int)($_POST['role_id'] ?? 0);
        $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;
        $authMode = trim((string)($_POST['auth_mode'] ?? 'both'));

        if (!in_array($authMode, ['both', 'google', 'microsoft', 'password'], true)) {
            $authMode = 'both';
        }

        $isSsoOnly = in_array($authMode, ['google', 'microsoft'], true);

        if ($name === '' || $email === '' || $roleId <= 0) {
            flash('danger', 'Full name, email address, and role permission are required.');
            redirect(url('users'));
            return;
        }

        if (!$isSsoOnly && strlen($password) < 6) {
            flash('danger', 'Password (minimum 6 characters) is required unless Google-Only or Microsoft-Only sign-in is selected.');
            redirect(url('users'));
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Please enter a valid email address.');
            redirect(url('users'));
            return;
        }

        try {
            $check = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?)');
            $check->execute([$email]);
            if ($check->fetch()) {
                throw new RuntimeException("A user with email [{$email}] already exists.");
            }

            // For SSO-only accounts without a password, store a cryptographically random unguessable hash
            $rawSecret = ($password !== '') ? $password : bin2hex(random_bytes(24));
            $hash      = password_hash($rawSecret, PASSWORD_BCRYPT);

            $stmt = $pdo->prepare('
                INSERT INTO users(name, email, password_hash, role_id, branch_id, is_active, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())
            ');
            $stmt->execute([$name, $email, $hash, $roleId, $branchId]);
            $newId = (int)$pdo->lastInsertId();

            self::setUserAuthMode($pdo, $newId, $authMode);

            audit('create', 'user', $newId, ['email' => $email, 'role_id' => $roleId, 'auth_mode' => $authMode]);
            flash('success', "User account [{$name}] created and enabled.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create user: ' . $e->getMessage());
        }

        redirect(url('users'));
    }

    /**
     * Update a user's RBAC role and allowed SSO sign-in method (?page=user-update-access).
     */
    public static function updateUserAccess(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo      = self::db();
        $uid      = self::userId();
        $targetId = (int)($_POST['user_id'] ?? 0);
        $roleId   = (int)($_POST['role_id'] ?? 0);
        $authMode = trim((string)($_POST['auth_mode'] ?? 'both'));

        if ($targetId <= 0 || $roleId <= 0) {
            flash('danger', 'Invalid user or role selection.');
            redirect(url('users'));
            return;
        }

        if ($targetId === $uid && $roleId !== 1) {
            flash('danger', 'You cannot remove Super Admin privileges from your own account.');
            redirect(url('users'));
            return;
        }

        $stmt = $pdo->prepare('UPDATE users SET role_id = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$roleId, $targetId]);
        self::setUserAuthMode($pdo, $targetId, $authMode);

        audit('update_access', 'user', $targetId, ['role_id' => $roleId, 'auth_mode' => $authMode]);
        flash('success', 'User role and sign-in permissions updated.');
        redirect(url('users'));
    }

    /**
     * Activate or deactivate a portal user account (?page=user-toggle).
     */
    public static function toggleUser(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo      = self::db();
        $uid      = self::userId();
        $targetId = (int)($_POST['user_id'] ?? 0);

        if ($targetId === $uid) {
            flash('danger', 'You cannot disable your own active account.');
            redirect(url('users'));
            return;
        }

        $stmt = $pdo->prepare('UPDATE users SET is_active = IF(is_active = 1, 0, 1), updated_at = NOW() WHERE id = ?');
        $stmt->execute([$targetId]);

        audit('toggle_status', 'user', $targetId);
        flash('success', 'User account status updated.');
        redirect(url('users'));
    }

    /**
     * Reset a portal user's password (?page=user-reset-password).
     */
    public static function resetUserPassword(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo         = self::db();
        $targetId    = (int)($_POST['user_id'] ?? 0);
        $newPassword = (string)($_POST['new_password'] ?? '');

        if ($targetId <= 0 || strlen($newPassword) < 6) {
            flash('danger', 'New password must be at least 6 characters.');
            redirect(url('users'));
            return;
        }

        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$hash, $targetId]);

        audit('password_reset', 'user', $targetId);
        flash('success', 'User password has been updated.');
        redirect(url('users'));
    }


    /**
     * Render the Employee Directory & Offboarding screen (?page=employees).
     */
    public static function employeesView(): void
    {
        self::requireAuth();

        $pdo         = self::db();
        $branches    = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();

        foreach ($departments as &$dept) {
            $dept['short_code'] = self::buildDepartmentCode($dept['name']);
        }
        unset($dept);

        $allCodes  = $pdo->query('SELECT employee_code FROM employees')->fetchAll(PDO::FETCH_COLUMN);
        $prefixMax = [];
        foreach ($allCodes as $ec) {
            if (preg_match('/^(NSG-[A-Z0-9]+-[A-Z0-9]+-)(\d+)$/', (string)$ec, $m)) {
                $pfx = $m[1];
                $num = (int)$m[2];
                if (!isset($prefixMax[$pfx]) || $num > $prefixMax[$pfx]) {
                    $prefixMax[$pfx] = $num;
                }
            }
        }

        $search = trim((string)($_GET['q'] ?? ''));
        $where  = '1=1';
        $params = [];

        if ($search !== '') {
            $where  = '(e.name LIKE ? OR e.employee_code LIKE ? OR e.email LIKE ? OR e.job_title LIKE ?)';
            $params = ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"];
        }

        $stmt = $pdo->prepare("
            SELECT e.*, d.name AS department_name, b.name AS branch_name, b.code AS branch_code,
                   (SELECT COUNT(*) FROM asset_assignments WHERE employee_id = e.id AND returned_at IS NULL) AS active_assets
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN branches b ON b.id = e.branch_id
            WHERE {$where}
            ORDER BY e.id DESC
        ");
        $stmt->execute($params);
        $employees = $stmt->fetchAll();

        Router::layout('Employee Directory & Offboarding', function () use ($employees, $branches, $departments, $search, $prefixMax) { ?>
            <div class="row g-4">
                <div class="col-12 col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Register New Employee</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('employee-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label d-flex justify-content-between align-items-center">
                                        <span>Employee ID / Code</span>
                                        <span class="badge text-bg-light border text-secondary fw-normal">Auto-Generated</span>
                                    </label>
                                    <input class="form-control font-monospace bg-light" id="empCodeInput" name="employee_code" placeholder="Select Branch & Department..." readonly>
                                    <div class="form-text">Format: <code>NSG-[BRANCH]-[DEPT]-[SEQ]</code> (e.g., <code>NSG-DHK-IT-001</code>)</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. John Doe" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email Address</label>
                                    <input class="form-control" type="email" name="email" placeholder="john.doe@noorstaffing.com">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Phone Number</label>
                                    <input class="form-control" name="phone" placeholder="e.g. +1 555-0199">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Job Title / Designation</label>
                                    <input class="form-control" name="job_title" placeholder="e.g. Senior Recruiter">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Primary Office / Branch</label>
                                    <select class="form-select" id="empBranchSelect" name="branch_id" required>
                                        <option value="" data-code="">Select Branch...</option>
                                        <?php foreach ($branches as $b): ?>
                                            <option value="<?= $b['id'] ?>" data-code="<?= e(strtoupper($b['code'])) ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Department</label>
                                    <select class="form-select" id="empDeptSelect" name="department_id" required>
                                        <option value="" data-code="">Select Department...</option>
                                        <?php foreach ($departments as $d): ?>
                                            <option value="<?= $d['id'] ?>" data-code="<?= e($d['short_code']) ?>"><?= e($d['name']) ?> (<?= e($d['short_code']) ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn-primary w-100">Add Employee</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="fw-bold">Employee Roster (<?= count($employees) ?>)</span>
                            <form class="d-flex gap-2">
                                <input type="hidden" name="page" value="employees">
                                <input class="form-control form-control-sm" name="q" value="<?= e($search) ?>" placeholder="Search employee...">
                                <button class="btn btn-sm btn-outline-secondary">Search</button>
                            </form>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Name</th>
                                        <th>Department / Role</th>
                                        <th>Branch</th>
                                        <th>Assigned Devices</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($employees as $e): ?>
                                        <tr>
                                            <td class="text-nowrap"><span class="badge text-bg-light border font-monospace"><?= e($e['employee_code']) ?></span></td>
                                            <td>
                                                <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="fw-bold text-decoration-none"><?= e($e['name']) ?></a>
                                                <div class="small text-secondary"><?= e($e['email'] ?? 'No email') ?></div>
                                            </td>
                                            <td>
                                                <div><?= e($e['job_title'] ?? 'Staff') ?></div>
                                                <div class="small text-secondary"><?= e($e['department_name'] ?? 'Unassigned') ?></div>
                                            </td>
                                            <td><?= e($e['branch_code'] ?? '—') ?></td>
                                            <td class="text-nowrap">
                                                <?php if ($e['active_assets'] > 0): ?>
                                                    <a href="<?= url('employee', ['id' => $e['id']]) ?>" class="badge text-bg-primary text-decoration-none">
                                                        <?= $e['active_assets'] ?> Assigned
                                                    </a>
                                                <?php else: ?>
                                                    <span class="badge text-bg-light border text-secondary">0 Assets</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php $stMap = ['active' => 'success', 'inactive' => 'secondary', 'terminated' => 'danger']; ?>
                                                <span class="badge text-bg-<?= $stMap[$e['status']] ?? 'secondary' ?>"><?= ucfirst($e['status']) ?></span>
                                            </td>
                                            <td class="text-nowrap">
                                                <div class="d-flex gap-1">
                                                    <button type="button"
                                                        class="btn btn-sm btn-outline-primary edit-emp-btn"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#editEmployeeModal"
                                                        data-id="<?= (int)$e['id'] ?>"
                                                        data-code="<?= e($e['employee_code']) ?>"
                                                        data-name="<?= e($e['name']) ?>"
                                                        data-email="<?= e($e['email'] ?? '') ?>"
                                                        data-phone="<?= e($e['phone'] ?? '') ?>"
                                                        data-job="<?= e($e['job_title'] ?? '') ?>"
                                                        data-branch="<?= (int)($e['branch_id'] ?? 0) ?>"
                                                        data-dept="<?= (int)($e['department_id'] ?? 0) ?>"
                                                        data-status="<?= e($e['status']) ?>">
                                                        Edit
                                                    </button>
                                                    <a class="btn btn-sm btn-outline-danger" href="<?= url('clearance', ['id' => $e['id']]) ?>">
                                                        Offboarding
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Edit Employee Modal -->
            <div class="modal fade" id="editEmployeeModal" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Edit Employee Profile</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="post" action="<?= url('employee-update') ?>">
                            <div class="modal-body">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" id="editEmpId">
                                <input type="hidden" name="return_to" value="employees">

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Employee ID / Code</label>
                                        <input class="form-control font-monospace text-uppercase" name="employee_code" id="editEmpCode" required>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Employment Status</label>
                                        <select class="form-select" name="status" id="editEmpStatus">
                                            <option value="active">Active</option>
                                            <option value="inactive">Inactive</option>
                                            <option value="terminated">Terminated</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" id="editEmpName" required>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Email Address</label>
                                        <input class="form-control" type="email" name="email" id="editEmpEmail">
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Phone Number</label>
                                        <input class="form-control" name="phone" id="editEmpPhone">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Job Title / Designation</label>
                                    <input class="form-control" name="job_title" id="editEmpJob">
                                </div>

                                <div class="row g-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Primary Office / Branch</label>
                                        <select class="form-select" name="branch_id" id="editEmpBranch">
                                            <option value="">Select Branch...</option>
                                            <?php foreach ($branches as $b): ?>
                                                <option value="<?= $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['code']) ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Department</label>
                                        <select class="form-select" name="department_id" id="editEmpDept">
                                            <option value="">Select Department...</option>
                                            <?php foreach ($departments as $d): ?>
                                                <option value="<?= $d['id'] ?>"><?= e($d['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <script>
                (function() {
                    const branchSelect = document.getElementById('empBranchSelect');
                    const deptSelect = document.getElementById('empDeptSelect');
                    const codeInput = document.getElementById('empCodeInput');
                    const prefixMax = <?= json_encode($prefixMax, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

                    function updateEmployeeCodePreview() {
                        const bOpt = branchSelect.options[branchSelect.selectedIndex];
                        const dOpt = deptSelect.options[deptSelect.selectedIndex];
                        const bCode = bOpt ? (bOpt.dataset.code || '') : '';
                        const dCode = dOpt ? (dOpt.dataset.code || '') : '';

                        if (!bCode || !dCode) {
                            codeInput.value = '';
                            return;
                        }

                        const prefix = 'NSG-' + bCode + '-' + dCode + '-';
                        const nextNum = (prefixMax[prefix] || 0) + 1;
                        codeInput.value = prefix + String(nextNum).padStart(3, '0');
                    }

                    branchSelect.addEventListener('change', updateEmployeeCodePreview);
                    deptSelect.addEventListener('change', updateEmployeeCodePreview);

                    document.querySelectorAll('.edit-emp-btn').forEach(btn => {
                        btn.addEventListener('click', function() {
                            document.getElementById('editEmpId').value = this.dataset.id || '';
                            document.getElementById('editEmpCode').value = this.dataset.code || '';
                            document.getElementById('editEmpName').value = this.dataset.name || '';
                            document.getElementById('editEmpEmail').value = this.dataset.email || '';
                            document.getElementById('editEmpPhone').value = this.dataset.phone || '';
                            document.getElementById('editEmpJob').value = this.dataset.job || '';
                            document.getElementById('editEmpBranch').value = this.dataset.branch && this.dataset.branch !== '0' ? this.dataset.branch : '';
                            document.getElementById('editEmpDept').value = this.dataset.dept && this.dataset.dept !== '0' ? this.dataset.dept : '';
                            document.getElementById('editEmpStatus').value = this.dataset.status || 'active';
                        });
                    });
                })();
            </script>
        <?php });
    }

    /**
     * Render an individual employee's custody profile (?page=employee&id=X).
     */
    public static function employeeDetail(): void
    {
        self::requireAuth();

        $id  = (int)($_GET['id'] ?? 0);
        $pdo = self::db();

        $stmt = $pdo->prepare('
            SELECT e.*, d.name AS department_name, b.name AS branch_name, b.code AS branch_code
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN branches b ON b.id = e.branch_id
            WHERE e.id = ?
        ');
        $stmt->execute([$id]);
        $emp = $stmt->fetch();

        if (!$emp) {
            http_response_code(404);
            Router::layout('Employee Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        $branches    = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();

        $curStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, a.status AS asset_status, c.name AS category_name
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NULL
            ORDER BY aa.assigned_at DESC
        ');
        $curStmt->execute([$id]);
        $activeAssets = $curStmt->fetchAll();

        $histStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, c.name AS category_name
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NOT NULL
            ORDER BY aa.returned_at DESC
        ');
        $histStmt->execute([$id]);
        $historyAssets = $histStmt->fetchAll();

        Router::layout('Profile: ' . $emp['name'], function () use ($emp, $activeAssets, $historyAssets, $branches, $departments) { ?>
            <div class="row g-4">
                <div class="col-12 col-lg-4">
                    <div class="card shadow-sm mb-4">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <h4 class="card-title fw-bold mb-1"><?= e($emp['name']) ?></h4>
                                    <div class="text-secondary mb-3"><?= e($emp['job_title'] ?? 'Staff') ?></div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" data-bs-toggle="modal" data-bs-target="#editProfileEmployeeModal">
                                    <i class="bi bi-pencil-square me-1"></i> Edit
                                </button>
                            </div>
                            <ul class="list-group list-group-flush">
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Employee Code</span>
                                    <span class="font-monospace fw-bold"><?= e($emp['employee_code']) ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Branch</span>
                                    <span><?= e($emp['branch_name'] ?? '—') ?> (<?= e($emp['branch_code'] ?? '—') ?>)</span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Department</span>
                                    <span><?= e($emp['department_name'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Email</span>
                                    <span class="text-break"><?= e($emp['email'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Phone</span>
                                    <span><?= e($emp['phone'] ?? '—') ?></span>
                                </li>
                                <li class="list-group-item d-flex justify-content-between px-0">
                                    <span class="text-secondary">Employment Status</span>
                                    <span class="badge text-bg-<?= $emp['status'] === 'active' ? 'success' : 'secondary' ?>"><?= ucfirst($emp['status']) ?></span>
                                </li>
                            </ul>
                            <div class="mt-3">
                                <a class="btn btn-outline-danger w-100" href="<?= url('clearance', ['id' => $emp['id']]) ?>">
                                    Employee Clearance / Offboarding
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-8">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span>Currently Assigned Devices (<?= count($activeAssets) ?>)</span>
                            <a class="btn btn-sm btn-primary" href="<?= url('assignments') ?>">Assign More</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device Name</th>
                                        <th>Category</th>
                                        <th>Assigned Date</th>
                                        <th>Condition Out</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($activeAssets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-3">No devices currently in custody.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($activeAssets as $a): ?>
                                        <tr>
                                            <td class="text-nowrap"><a href="<?= url('asset', ['id' => $a['asset_id']]) ?>" class="fw-bold font-monospace"><?= e($a['asset_tag']) ?></a></td>
                                            <td><?= e($a['asset_name']) ?></td>
                                            <td><?= e($a['category_name']) ?></td>
                                            <td class="text-nowrap"><?= e($a['assigned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($a['condition_out']) ?></span></td>
                                            <td>
                                                <form method="post" action="<?= url('return-asset') ?>" class="d-flex gap-1">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                                    <input type="hidden" name="asset_id" value="<?= $a['asset_id'] ?>">
                                                    <select name="condition_in" class="form-select form-select-sm">
                                                        <option value="good">Good</option>
                                                        <option value="fair">Fair</option>
                                                        <option value="damaged">Damaged</option>
                                                    </select>
                                                    <button class="btn btn-sm btn-outline-danger">Return</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Device Custody History</div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Asset ID</th>
                                        <th>Device</th>
                                        <th>Category</th>
                                        <th>Assigned</th>
                                        <th>Returned</th>
                                        <th>Return Condition</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($historyAssets)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-secondary py-3">No historical records.</td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php foreach ($historyAssets as $h): ?>
                                        <tr>
                                            <td class="text-nowrap"><a href="<?= url('asset', ['id' => $h['asset_id']]) ?>" class="font-monospace"><?= e($h['asset_tag']) ?></a></td>
                                            <td><?= e($h['asset_name']) ?></td>
                                            <td><?= e($h['category_name']) ?></td>
                                            <td class="text-nowrap"><?= e($h['assigned_at']) ?></td>
                                            <td class="text-nowrap"><?= e($h['returned_at']) ?></td>
                                            <td><span class="badge text-bg-light border"><?= e($h['condition_in'] ?? '—') ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Edit Employee Profile Modal -->
            <div class="modal fade" id="editProfileEmployeeModal" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Edit Employee: <?= e($emp['name']) ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="post" action="<?= url('employee-update') ?>">
                            <div class="modal-body">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int)$emp['id'] ?>">
                                <input type="hidden" name="return_to" value="employee">

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Employee ID / Code</label>
                                        <input class="form-control font-monospace text-uppercase" name="employee_code" value="<?= e($emp['employee_code']) ?>" required>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Employment Status</label>
                                        <select class="form-select" name="status">
                                            <option value="active" <?= $emp['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                            <option value="inactive" <?= $emp['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                            <option value="terminated" <?= $emp['status'] === 'terminated' ? 'selected' : '' ?>>Terminated</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" value="<?= e($emp['name']) ?>" required>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Email Address</label>
                                        <input class="form-control" type="email" name="email" value="<?= e($emp['email'] ?? '') ?>">
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Phone Number</label>
                                        <input class="form-control" name="phone" value="<?= e($emp['phone'] ?? '') ?>">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Job Title / Designation</label>
                                    <input class="form-control" name="job_title" value="<?= e($emp['job_title'] ?? '') ?>">
                                </div>

                                <div class="row g-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Primary Office / Branch</label>
                                        <select class="form-select" name="branch_id">
                                            <option value="">Select Branch...</option>
                                            <?php foreach ($branches as $b): ?>
                                                <option value="<?= $b['id'] ?>" <?= (int)$b['id'] === (int)($emp['branch_id'] ?? 0) ? 'selected' : '' ?>>
                                                    <?= e($b['name']) ?> (<?= e($b['code']) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label">Department</label>
                                        <select class="form-select" name="department_id">
                                            <option value="">Select Department...</option>
                                            <?php foreach ($departments as $d): ?>
                                                <option value="<?= $d['id'] ?>" <?= (int)$d['id'] === (int)($emp['department_id'] ?? 0) ? 'selected' : '' ?>>
                                                    <?= e($d['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php });
    }

    /**
     * Render the Branch Management view (?page=branches).
     */
    public static function branchesView(): void
    {
        self::requireAuth();

        $pdo      = self::db();
        $branches = $pdo->query('
            SELECT b.*,
                   (SELECT COUNT(*) FROM assets WHERE branch_id = b.id) AS asset_count,
                   (SELECT COUNT(*) FROM employees WHERE branch_id = b.id) AS employee_count
            FROM branches b
            ORDER BY b.country, b.name
        ')->fetchAll();

        Router::layout('Branch Management', function () use ($branches) { ?>
            <div class="row g-4">
                <div class="col-12 col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add New Branch</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('branch-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Branch Code (3-4 Letters)</label>
                                    <input class="form-control text-uppercase" name="code" placeholder="e.g. DHK, NYC, MNL" maxlength="8" required>
                                    <div class="form-text">Used for global Asset &amp; Employee ID prefixes (e.g., NSG-DHK-...).</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Branch Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Dhaka Office" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Country</label>
                                    <input class="form-control" name="country" placeholder="e.g. Bangladesh" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">City</label>
                                    <input class="form-control" name="city" placeholder="e.g. Dhaka" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Office Address (Optional)</label>
                                    <textarea class="form-control" name="address" rows="2"></textarea>
                                </div>
                                <button class="btn btn-primary w-100">Save Branch</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Registered Office Locations</span>
                            <span class="badge bg-secondary"><?= count($branches) ?> Branches</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Name</th>
                                        <th>Location</th>
                                        <th>Assets</th>
                                        <th>Staff</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($branches as $b): ?>
                                        <tr>
                                            <td><span class="badge text-bg-dark font-monospace"><?= e($b['code']) ?></span></td>
                                            <td class="fw-semibold"><?= e($b['name']) ?></td>
                                            <td><?= e($b['city']) ?>, <?= e($b['country']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $b['asset_count'] ?></span></td>
                                            <td><span class="badge bg-light text-dark border"><?= $b['employee_count'] ?></span></td>
                                            <td>
                                                <?= $b['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('branch-toggle') ?>" onsubmit="return confirm('Change status for this branch?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary">
                                                        <?= $b['is_active'] ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    /**
     * Render the Department Management view (?page=departments).
     */
    public static function departmentsView(): void
    {
        self::requireAuth();

        $pdo         = self::db();
        $departments = $pdo->query('
            SELECT d.*, (SELECT COUNT(*) FROM employees WHERE department_id = d.id) AS employee_count
            FROM departments d
            ORDER BY d.name
        ')->fetchAll();

        Router::layout('Department Management', function () use ($departments) { ?>
            <div class="row g-4">
                <div class="col-12 col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Add Department</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('department-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Department Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Information Technology" required>
                                </div>
                                <button class="btn btn-primary w-100">Save Department</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Company Departments</div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Department</th>
                                        <th>Assigned Staff</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($departments as $d): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e($d['name']) ?></td>
                                            <td><span class="badge bg-light text-dark border"><?= $d['employee_count'] ?></span></td>
                                            <td>
                                                <?= $d['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?>
                                            </td>
                                            <td>
                                                <form method="post" action="<?= url('department-toggle') ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $d['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-secondary">
                                                        <?= $d['is_active'] ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php });
    }

    /**
     * Render User & Access Management (?page=users).
     */
    public static function usersView(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo   = self::db();
        $uid   = self::userId();
        $users = $pdo->query('
            SELECT u.*, r.name AS role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            ORDER BY u.id ASC
        ')->fetchAll();

        $roles = $pdo->query('SELECT id, name FROM roles ORDER BY id ASC')->fetchAll();

        Router::layout('User & Access Management', function () use ($users, $roles, $uid) { ?>
            <div class="row g-4">
                <div class="col-12 col-lg-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Create User Account</div>
                        <div class="card-body">
                            <form method="post" action="<?= url('user-create') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input class="form-control" name="name" placeholder="e.g. Alex Johnson" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Email Address (Gmail, Outlook, or Work)</label>
                                    <input class="form-control" type="email" name="email" placeholder="name@gmail.com or name@outlook.com" required>
                                    <div class="form-text">Supports personal Gmail, Outlook/Hotmail, Google Workspace, and M365 accounts.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Allowed Sign-In Method</label>
                                    <select class="form-select" name="auth_mode" id="createUserAuthMode" onchange="toggleCreatePasswordField(this.value)">
                                        <option value="both" selected>Password + Google / Microsoft SSO</option>
                                        <option value="google">Google Account Only (No Password)</option>
                                        <option value="microsoft">Microsoft Account Only (No Password)</option>
                                        <option value="password">Local Password Only (Disable SSO)</option>
                                    </select>
                                </div>
                                <div class="mb-3" id="createUserPwGroup">
                                    <label class="form-label">Password <span class="text-secondary small" id="createUserPwHint">(Required)</span></label>
                                    <input class="form-control" type="password" name="password" id="createUserPwInput" minlength="6" placeholder="Min 6 characters" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Role Permission</label>
                                    <select class="form-select" name="role_id" required>
                                        <option value="">Select Role...</option>
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button class="btn btn-primary w-100">Create &amp; Enable Account</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-8">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span>System Operators &amp; Administrators</span>
                            <span class="badge bg-secondary"><?= count($users) ?> Accounts</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Name &amp; Email</th>
                                        <th>Role</th>
                                        <th>Sign-In Access</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $u): ?>
                                        <?php $uAuthMode = self::getUserAuthMode((int)$u['id']); ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold"><?= e($u['name']) ?></div>
                                                <div class="small text-secondary"><?= e($u['email']) ?></div>
                                            </td>
                                            <td>
                                                <span class="badge <?= $u['role_name'] === 'Super Admin' ? 'text-bg-danger' : 'text-bg-primary' ?>">
                                                    <?= e($u['role_name']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($uAuthMode === 'both'): ?>
                                                    <span class="badge text-bg-light border text-dark"><i class="bi bi-key me-1"></i>Password</span>
                                                    <span class="badge text-bg-light border text-danger"><i class="bi bi-google me-1"></i>Google</span>
                                                    <span class="badge text-bg-light border text-primary"><i class="bi bi-microsoft me-1"></i>Microsoft</span>
                                                <?php elseif ($uAuthMode === 'google'): ?>
                                                    <span class="badge text-bg-light border text-danger"><i class="bi bi-google me-1"></i>Google Only</span>
                                                <?php elseif ($uAuthMode === 'microsoft'): ?>
                                                    <span class="badge text-bg-light border text-primary"><i class="bi bi-microsoft me-1"></i>Microsoft Only</span>
                                                <?php else: ?>
                                                    <span class="badge text-bg-light border text-secondary"><i class="bi bi-key me-1"></i>Password Only</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= $u['is_active']
                                                    ? '<span class="badge text-bg-success">Active</span>'
                                                    : '<span class="badge text-bg-secondary">Disabled</span>'
                                                ?>
                                            </td>
                                            <td>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#accessModal<?= $u['id'] ?>">Access</button>
                                                    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#pwModal<?= $u['id'] ?>">Password</button>
                                                    <?php if ((int)$u['id'] !== $uid): ?>
                                                        <form method="post" action="<?= url('user-toggle') ?>" onsubmit="return confirm('Toggle status for this account?');">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                            <button class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                                <?= $u['is_active'] ? 'Disable' : 'Enable' ?>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>

                                                <!-- Edit Role & Sign-In Access Modal -->
                                                <div class="modal fade" id="accessModal<?= $u['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog modal-sm modal-dialog-centered">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h6 class="modal-title fw-bold">Access &amp; SSO Settings</h6>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="post" action="<?= url('user-update-access') ?>">
                                                                <div class="modal-body">
                                                                    <?= csrf_field() ?>
                                                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                                    <div class="mb-3">
                                                                        <label class="form-label small fw-bold">Role Permission</label>
                                                                        <select class="form-select form-select-sm" name="role_id" required>
                                                                            <?php foreach ($roles as $r): ?>
                                                                                <option value="<?= $r['id'] ?>" <?= (int)$u['role_id'] === (int)$r['id'] ? 'selected' : '' ?>>
                                                                                    <?= e($r['name']) ?>
                                                                                </option>
                                                                            <?php endforeach; ?>
                                                                        </select>
                                                                    </div>
                                                                    <div class="mb-0">
                                                                        <label class="form-label small fw-bold">Allowed Sign-In Method</label>
                                                                        <select class="form-select form-select-sm" name="auth_mode">
                                                                            <option value="both" <?= $uAuthMode === 'both' ? 'selected' : '' ?>>Password + Google / Microsoft SSO</option>
                                                                            <option value="google" <?= $uAuthMode === 'google' ? 'selected' : '' ?>>Google Account Only</option>
                                                                            <option value="microsoft" <?= $uAuthMode === 'microsoft' ? 'selected' : '' ?>>Microsoft Account Only</option>
                                                                            <option value="password" <?= $uAuthMode === 'password' ? 'selected' : '' ?>>Local Password Only</option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Reset Password Modal -->
                                                <div class="modal fade" id="pwModal<?= $u['id'] ?>" tabindex="-1">
                                                    <div class="modal-dialog modal-sm modal-dialog-centered">
                                                        <div class="modal-content">
                                                            <div class="modal-header">
                                                                <h6 class="modal-title fw-bold">Reset Password</h6>
                                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <form method="post" action="<?= url('user-reset-password') ?>">
                                                                <div class="modal-body">
                                                                    <?= csrf_field() ?>
                                                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                                    <div class="mb-3">
                                                                        <label class="form-label small">New Password for <?= e($u['name']) ?></label>
                                                                        <input class="form-control form-control-sm" type="password" name="new_password" minlength="6" placeholder="Min 6 characters" required>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button class="btn btn-sm btn-primary">Update</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                function toggleCreatePasswordField(mode) {
                    const pwInput = document.getElementById('createUserPwInput');
                    const pwHint = document.getElementById('createUserPwHint');
                    if (mode === 'google' || mode === 'microsoft') {
                        pwInput.required = false;
                        pwInput.placeholder = 'Optional (SSO login enabled)';
                        pwHint.textContent = '(Optional for SSO-only)';
                    } else {
                        pwInput.required = true;
                        pwInput.placeholder = 'Min 6 characters';
                        pwHint.textContent = '(Required)';
                    }
                }
            </script>
<?php });
    }
}
