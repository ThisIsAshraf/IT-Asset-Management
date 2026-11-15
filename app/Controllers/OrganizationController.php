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

        $pdo      = self::db();
        $id       = (int)($_POST['id'] ?? 0);
        $code     = strtoupper(trim((string)($_POST['employee_code'] ?? '')));
        $name     = trim((string)($_POST['name'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $phone    = trim((string)($_POST['phone'] ?? ''));
        $deptId   = (int)($_POST['department_id'] ?? 0) ?: null;
        $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;
        $jobTitle = trim((string)($_POST['job_title'] ?? ''));
        $status   = trim((string)($_POST['status'] ?? 'active'));
        $returnTo = trim((string)($_POST['return_to'] ?? 'employees'));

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
                INSERT INTO users(name, email, password_hash, role_id, is_active, created_at, updated_at)
                VALUES (?, ?, ?, ?, 1, NOW(), NOW())
            ');
            $stmt->execute([$name, $email, $hash, $roleId]);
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

        self::view('organization/employees', [
            'employees'   => $employees,
            'branches'    => $branches,
            'departments' => $departments,
            'search'      => $search,
            'prefixMax'   => $prefixMax,
        ], 'Employee Directory & Offboarding');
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

        self::view('organization/employee_detail', [
            'emp'           => $emp,
            'activeAssets'  => $activeAssets,
            'historyAssets' => $historyAssets,
            'branches'      => $branches,
            'departments'   => $departments,
        ], 'Profile: ' . $emp['name']);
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

        self::view('organization/branches', [
            'branches' => $branches,
        ], 'Branch Management');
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

        self::view('organization/departments', [
            'departments' => $departments,
        ], 'Department Management');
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

        self::view('organization/users', [
            'users' => $users,
            'roles' => $roles,
            'uid'   => $uid,
        ], 'User & Access Management');
    }
}
