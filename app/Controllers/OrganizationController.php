<?php

declare(strict_types=1);

namespace App\Controllers;

use RuntimeException;
use Throwable;

/**
 * OrganizationController
 * 
 * Manages corporate directory and access-control administration workflows:
 * - Employee directory registration (`createEmployee`)
 * - Office / branch location setup & status toggling (`createBranch`, `toggleBranch`)
 * - Corporate department registration & status toggling (`createDepartment`, `toggleDepartment`)
 * - System user & RBAC account provisioning & status toggling (`createUser`, `toggleUser`)
 */
final class OrganizationController extends BaseController
{
    /**
     * Register a new employee in the corporate directory (?page=employee-create).
     */
    public static function createEmployee(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo      = self::db();
        $code     = trim((string)($_POST['employee_code'] ?? ''));
        $name     = trim((string)($_POST['name'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $phone    = trim((string)($_POST['phone'] ?? ''));
        $deptId   = (int)($_POST['department_id'] ?? 0) ?: null;
        $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;
        $jobTitle = trim((string)($_POST['job_title'] ?? ''));

        if ($code === '' || $name === '') {
            flash('danger', 'Employee ID code and name are required.');
            redirect(url('employees'));
            return;
        }

        try {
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
            flash('success', "Employee [{$name}] registered.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to add employee: ' . $e->getMessage());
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
     * Provision a new portal user account with RBAC role assignment (?page=user-create).
     */
    public static function createUser(): void
    {
        self::requireRoles(['Super Admin']);

        $pdo      = self::db();
        $name     = trim((string)($_POST['name'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $roleId   = (int)($_POST['role_id'] ?? 0);
        $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;

        if ($name === '' || $email === '' || $password === '' || $roleId <= 0) {
            flash('danger', 'Name, email, password, and role are required.');
            redirect(url('users'));
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Please enter a valid email address.');
            redirect(url('users'));
            return;
        }

        try {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $check->execute([$email]);
            if ($check->fetch()) {
                throw new RuntimeException("A user with email [{$email}] already exists.");
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare('
                INSERT INTO users(name, email, password_hash, role_id, branch_id, is_active, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())
            ');
            $stmt->execute([$name, $email, $hash, $roleId, $branchId]);
            $newId = (int)$pdo->lastInsertId();

            audit('create', 'user', $newId, ['email' => $email, 'role_id' => $roleId]);
            flash('success', "User account [{$name}] created successfully.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create user: ' . $e->getMessage());
        }

        redirect(url('users'));
    }

    /**
     * Activate or deactivate a portal user account (?page=user-toggle).
     * Prevents an administrator from disabling their own active session.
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
}
