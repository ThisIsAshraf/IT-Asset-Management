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
     * Format a work_mode enum key into a human-readable label.
     */
    public static function formatWorkMode(?string $mode): string
    {
        return match (strtolower(trim((string)$mode))) {
            'wfh'    => 'Work From Home (WFH)',
            'hybrid' => 'Hybrid',
            default  => 'Onsite / Office',
        };
    }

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
     * Register a new employee or manager in the corporate directory (?page=employee-create).
     */
    public static function createEmployee(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo       = self::db();
        $rawCode   = strtoupper(trim((string)($_POST['employee_code'] ?? '')));
        $name      = trim((string)($_POST['name'] ?? ''));
        $email     = trim((string)($_POST['email'] ?? ''));
        $phone     = trim((string)($_POST['phone'] ?? ''));
        $deptId    = (int)($_POST['department_id'] ?? 0) ?: null;
        $branchId  = (int)($_POST['branch_id'] ?? 0) ?: null;
        $workMode  = strtolower(trim((string)($_POST['work_mode'] ?? 'onsite')));
        if (!in_array($workMode, ['onsite', 'wfh', 'hybrid'], true)) {
            $workMode = 'onsite';
        }
        $jobTitle  = trim((string)($_POST['job_title'] ?? ''));
        $isManager = !empty($_POST['is_manager']) ? 1 : 0;
        $managerId = (int)($_POST['manager_id'] ?? 0) ?: null;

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
                INSERT INTO employees(employee_code, name, email, phone, department_id, branch_id, work_mode, job_title, is_manager, manager_id, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "active")
            ');
            $stmt->execute([
                $code,
                $name,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $deptId,
                $branchId,
                $workMode,
                $jobTitle !== '' ? $jobTitle : null,
                $isManager,
                $managerId,
            ]);

            $id = (int)$pdo->lastInsertId();
            audit('create', 'employee', $id, [
                'employee_code' => $code,
                'name'          => $name,
                'work_mode'     => $workMode,
                'is_manager'    => $isManager,
                'manager_id'    => $managerId,
            ]);
            $roleLabel = $isManager ? 'Manager' : 'Employee';
            flash('success', "{$roleLabel} [{$name}] registered with ID [{$code}].");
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

        $pdo       = self::db();
        $id        = (int)($_POST['id'] ?? 0);
        $code      = strtoupper(trim((string)($_POST['employee_code'] ?? '')));
        $name      = trim((string)($_POST['name'] ?? ''));
        $email     = trim((string)($_POST['email'] ?? ''));
        $workMode  = strtolower(trim((string)($_POST['work_mode'] ?? 'onsite')));
        if (!in_array($workMode, ['onsite', 'wfh', 'hybrid'], true)) {
            $workMode = 'onsite';
        }
        $phone     = trim((string)($_POST['phone'] ?? ''));
        $deptId    = (int)($_POST['department_id'] ?? 0) ?: null;
        $branchId  = (int)($_POST['branch_id'] ?? 0) ?: null;
        $jobTitle  = trim((string)($_POST['job_title'] ?? ''));
        $isManager = !empty($_POST['is_manager']) ? 1 : 0;
        $managerId = (int)($_POST['manager_id'] ?? 0) ?: null;
        $status    = trim((string)($_POST['status'] ?? 'active'));
        $returnTo  = trim((string)($_POST['return_to'] ?? 'employees'));

        if ($id <= 0 || $name === '' || $code === '') {
            flash('danger', 'Employee ID code and full name are required.');
            redirect(url('employees'));
            return;
        }

        if ($managerId === $id) {
            flash('danger', 'An employee cannot be assigned as their own reporting manager.');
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
                    department_id = ?, branch_id = ?, work_mode = ?, job_title = ?,
                    is_manager = ?, manager_id = ?, status = ?, updated_at = NOW()
                WHERE id = ?
            ');
            $stmt->execute([
                $code,
                $name,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $deptId,
                $branchId,
                $workMode,
                $jobTitle !== '' ? $jobTitle : null,
                $isManager,
                $managerId,
                $status,
                $id,
            ]);

            audit('update', 'employee', $id, [
                'employee_code' => $code,
                'name'          => $name,
                'work_mode'     => $workMode,
                'is_manager'    => $isManager,
                'manager_id'    => $managerId,
                'status'        => $status,
            ]);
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
     * Download sample CSV template for bulk employee & manager import (?page=employees-template).
     */
    public static function downloadEmployeeCsvTemplate(): never
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nsg_employee_import_template.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, [
            'employee_code',
            'name',
            'email',
            'phone',
            'job_title',
            'branch_code',
            'work_mode',
            'department_name',
            'is_manager',
            'manager_email_or_code',
            'status',
        ]);

        fputcsv($out, [
            '',
            'Alex Morgan',
            'alex.morgan@company.com',
            '+1 555-0101',
            'Head of IT Operations',
            'DHK',
            'onsite',
            'Information Technology',
            'yes',
            '',
            'active',
        ]);

        fputcsv($out, [
            '',
            'Taylor Reed',
            'taylor.reed@company.com',
            '+1 555-0102',
            'Senior Systems Administrator',
            'DHK',
            'wfh',
            'Information Technology',
            'no',
            'alex.morgan@company.com',
            'active',
        ]);

        fclose($out);
        exit;
    }

    /**
     * Bulk import employees and managers from an uploaded CSV file (?page=employees-import).
     */
    public static function importEmployeesCsv(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        if (empty($_FILES['csv_file']['tmp_name']) || !is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
            flash('danger', 'Please select a valid CSV file to upload.');
            redirect(url('employees'));
            return;
        }

        $pdo = self::db();
        $fh  = fopen($_FILES['csv_file']['tmp_name'], 'r');
        if ($fh === false) {
            flash('danger', 'Unable to read uploaded CSV file.');
            redirect(url('employees'));
            return;
        }

        // Strip UTF-8 BOM if present
        $bom = fread($fh, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($fh);
        }

        $rawHeaders = fgetcsv($fh);
        if (!is_array($rawHeaders)) {
            fclose($fh);
            flash('danger', 'CSV file is empty or unreadable.');
            redirect(url('employees'));
            return;
        }

        $headers = array_map(static fn($h): string => strtolower(trim((string)$h)), $rawHeaders);
        $colIdx  = array_flip($headers);

        if (!isset($colIdx['name'])) {
            fclose($fh);
            flash('danger', 'Invalid CSV format: missing required column [name]. Download the sample template first.');
            redirect(url('employees'));
            return;
        }

        // Lookup maps for branches & departments
        $branchMap = [];
        foreach ($pdo->query('SELECT id, UPPER(code) AS code, LOWER(name) AS name FROM branches')->fetchAll() as $b) {
            $branchMap[$b['code']] = (int)$b['id'];
            $branchMap[$b['name']] = (int)$b['id'];
        }

        $deptMap = [];
        foreach ($pdo->query('SELECT id, LOWER(name) AS name FROM departments')->fetchAll() as $d) {
            $deptMap[$d['name']] = (int)$d['id'];
        }

        $rows = [];
        while (($line = fgetcsv($fh)) !== false) {
            if (count(array_filter($line, static fn($v): bool => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $get = static fn(string $key): string => isset($colIdx[$key], $line[$colIdx[$key]]) ? trim((string)$line[$colIdx[$key]]) : '';
            $rawWm = strtolower($get('work_mode'));
            if (in_array($rawWm, ['wfh', 'work from home', 'remote', 'home'], true)) {
                $parsedWm = 'wfh';
            } elseif (in_array($rawWm, ['hybrid'], true)) {
                $parsedWm = 'hybrid';
            } else {
                $parsedWm = 'onsite';
            }

            $rows[] = [
                'code'       => strtoupper($get('employee_code')),
                'name'       => $get('name'),
                'email'      => strtolower($get('email')),
                'phone'      => $get('phone'),
                'job_title'  => $get('job_title'),
                'branch'     => $get('branch_code'),
                'work_mode'  => $parsedWm,
                'has_wm_col' => isset($colIdx['work_mode']) && $get('work_mode') !== '',
                'department' => $get('department_name'),
                'is_manager' => in_array(strtolower($get('is_manager')), ['1', 'yes', 'true', 'y', 'manager'], true) ? 1 : 0,
                'manager'    => trim($get('manager_email_or_code')),
                'status'     => in_array(strtolower($get('status')), ['active', 'inactive', 'terminated'], true) ? strtolower($get('status')) : 'active',
            ];
        }
        fclose($fh);

        if (empty($rows)) {
            flash('warning', 'No employee rows found in the uploaded CSV.');
            redirect(url('employees'));
            return;
        }

        $createdCount = 0;
        $updatedCount = 0;
        $errors       = [];
        $deferredMgrs = [];

        try {
            $pdo->beginTransaction();

            foreach ($rows as $idx => $r) {
                $rowNum = $idx + 2;
                if ($r['name'] === '') {
                    $errors[] = "Row {$rowNum}: Full name is required.";
                    continue;
                }

                $bKey     = strtoupper($r['branch']);
                $branchId = $branchMap[$bKey] ?? ($branchMap[strtolower($r['branch'])] ?? null);
                $deptId   = $deptMap[strtolower($r['department'])] ?? null;

                // Auto-create department if a new department name is supplied
                if ($deptId === null && $r['department'] !== '') {
                    $insDept = $pdo->prepare('INSERT INTO departments(name, is_active) VALUES (?, 1)');
                    $insDept->execute([$r['department']]);
                    $deptId = (int)$pdo->lastInsertId();
                    $deptMap[strtolower($r['department'])] = $deptId;
                }

                // Match existing employee by employee_code or email
                $existingId = null;
                if ($r['code'] !== '') {
                    $chk = $pdo->prepare('SELECT id FROM employees WHERE employee_code = ? LIMIT 1');
                    $chk->execute([$r['code']]);
                    $existingId = $chk->fetchColumn() ?: null;
                }
                if ($existingId === null && $r['email'] !== '') {
                    $chk = $pdo->prepare('SELECT id FROM employees WHERE LOWER(email) = ? LIMIT 1');
                    $chk->execute([$r['email']]);
                    $existingId = $chk->fetchColumn() ?: null;
                }

                if ($existingId !== null) {
                    $empId = (int)$existingId;
                    $upd = $pdo->prepare('
                        UPDATE employees
                        SET name = ?,
                            email = COALESCE(NULLIF(?, ""), email),
                            phone = COALESCE(NULLIF(?, ""), phone),
                            job_title = COALESCE(NULLIF(?, ""), job_title),
                            branch_id = COALESCE(?, branch_id),
                            work_mode = COALESCE(NULLIF(?, ""), work_mode),
                            department_id = COALESCE(?, department_id),
                            is_manager = GREATEST(is_manager, ?),
                            status = ?,
                            updated_at = NOW()
                        WHERE id = ?
                    ');
                    $upd->execute([
                        $r['name'],
                        $r['email'],
                        $r['phone'],
                        $r['job_title'],
                        $branchId,
                        $r['has_wm_col'] ? $r['work_mode'] : '',
                        $deptId,
                        $r['is_manager'],
                        $r['status'],
                        $empId,
                    ]);
                    $updatedCount++;
                } else {
                    $code = $r['code'] !== '' ? $r['code'] : self::generateEmployeeCode($pdo, $branchId, $deptId);
                    $ins  = $pdo->prepare('
                        INSERT INTO employees(employee_code, name, email, phone, department_id, branch_id, work_mode, job_title, is_manager, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ');
                    $ins->execute([
                        $code,
                        $r['name'],
                        $r['email'] !== '' ? $r['email'] : null,
                        $r['phone'] !== '' ? $r['phone'] : null,
                        $deptId,
                        $branchId,
                        $r['work_mode'],
                        $r['job_title'] !== '' ? $r['job_title'] : null,
                        $r['is_manager'],
                        $r['status'],
                    ]);
                    $empId = (int)$pdo->lastInsertId();
                    $createdCount++;
                }

                if ($r['manager'] !== '') {
                    $deferredMgrs[] = ['emp_id' => $empId, 'ref' => $r['manager'], 'row' => $rowNum];
                }
            }

            // Second pass: link reporting managers (handles managers defined earlier or later in the same CSV)
            foreach ($deferredMgrs as $link) {
                $ref = $link['ref'];
                $mStmt = $pdo->prepare('
                    SELECT id FROM employees
                    WHERE UPPER(employee_code) = UPPER(?) OR LOWER(email) = LOWER(?)
                    LIMIT 1
                ');
                $mStmt->execute([$ref, $ref]);
                $mgrId = (int)$mStmt->fetchColumn();

                if ($mgrId > 0 && $mgrId !== $link['emp_id']) {
                    $pdo->prepare('UPDATE employees SET manager_id = ? WHERE id = ?')->execute([$mgrId, $link['emp_id']]);
                    $pdo->prepare('UPDATE employees SET is_manager = 1 WHERE id = ?')->execute([$mgrId]);
                } else {
                    $errors[] = "Row {$link['row']}: Reporting manager [{$ref}] not found.";
                }
            }

            $pdo->commit();
            audit('bulk_import', 'employee', null, [
                'created' => $createdCount,
                'updated' => $updatedCount,
                'errors'  => count($errors),
            ]);

            $msg = "Bulk import completed: {$createdCount} created, {$updatedCount} updated.";
            if (!empty($errors)) {
                $msg .= ' Warnings: ' . implode(' | ', array_slice($errors, 0, 5));
            }
            flash(!empty($errors) ? 'warning' : 'success', $msg);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', 'Bulk employee import failed: ' . $e->getMessage());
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
     * Build shared filter SQL & parameters for Employee Directory and CSV/PDF exports.
     *
     * @return array{0: string, 1: array<int, mixed>, 2: array<string, mixed>}
     */
    private static function buildEmployeeDirectoryQuery(): array
    {
        $search         = trim((string)($_GET['q'] ?? ''));
        $roleFilter     = trim((string)($_GET['role'] ?? ''));
        $branchFilter   = (int)($_GET['branch_id'] ?? 0);
        $workModeFilter = strtolower(trim((string)($_GET['work_mode'] ?? '')));
        $deptFilter     = (int)($_GET['department_id'] ?? 0);
        $managerFilter  = (int)($_GET['manager_id'] ?? 0);
        $statusFilter   = trim((string)($_GET['status'] ?? ''));

        $whereParts = ['1=1'];
        $params     = [];

        if ($search !== '') {
            $whereParts[] = '(e.name LIKE ? OR e.employee_code LIKE ? OR e.email LIKE ? OR e.phone LIKE ? OR e.job_title LIKE ? OR mgr.name LIKE ?)';
            $term         = "%{$search}%";
            $params       = array_merge($params, [$term, $term, $term, $term, $term, $term]);
        }

        if ($roleFilter === 'managers') {
            $whereParts[] = 'e.is_manager = 1';
        } elseif ($roleFilter === 'staff') {
            $whereParts[] = 'e.is_manager = 0';
        }

        if ($branchFilter > 0) {
            $whereParts[] = 'e.branch_id = ?';
            $params[]     = $branchFilter;
        }

        if (in_array($workModeFilter, ['onsite', 'wfh', 'hybrid'], true)) {
            $whereParts[] = 'e.work_mode = ?';
            $params[]     = $workModeFilter;
        } else {
            $workModeFilter = '';
        }

        if ($deptFilter > 0) {
            $whereParts[] = 'e.department_id = ?';
            $params[]     = $deptFilter;
        }

        if ($managerFilter > 0) {
            $whereParts[] = 'e.manager_id = ?';
            $params[]     = $managerFilter;
        }

        if (in_array($statusFilter, ['active', 'inactive', 'terminated'], true)) {
            $whereParts[] = 'e.status = ?';
            $params[]     = $statusFilter;
        }

        $sql = "
            SELECT e.*,
                   d.name AS department_name,
                   b.name AS branch_name,
                   b.code AS branch_code,
                   mgr.name AS manager_name,
                   mgr.employee_code AS manager_code,
                   (SELECT COUNT(*) FROM asset_assignments WHERE employee_id = e.id AND returned_at IS NULL) AS active_assets,
                   (SELECT COUNT(*) FROM employees sub WHERE sub.manager_id = e.id) AS direct_reports
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN branches b ON b.id = e.branch_id
            LEFT JOIN employees mgr ON mgr.id = e.manager_id
            WHERE " . implode(' AND ', $whereParts) . "
            ORDER BY e.is_manager DESC, e.name ASC
        ";

        $filters = [
            'q'             => $search,
            'role'          => $roleFilter,
            'branch_id'     => $branchFilter,
            'work_mode'     => $workModeFilter,
            'department_id' => $deptFilter,
            'manager_id'    => $managerFilter,
            'status'        => $statusFilter,
        ];

        return [$sql, $params, $filters];
    }

    /**
     * Render the Employee Directory, Managers & Offboarding screen (?page=employees).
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

        // Global directory KPIs
        $kpiRow = $pdo->query("
            SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN is_manager = 1 THEN 1 ELSE 0 END) AS manager_count,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN work_mode = 'wfh' THEN 1 ELSE 0 END) AS wfh_count,
                (SELECT COUNT(*) FROM asset_assignments WHERE returned_at IS NULL) AS total_assigned_assets
            FROM employees
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        // Load all designated managers with team & asset counts
        $managers = $pdo->query("
            SELECT m.id, m.employee_code, m.name, m.email, m.job_title, m.status,
                   b.code AS branch_code, d.name AS department_name,
                   (SELECT COUNT(*) FROM employees sub WHERE sub.manager_id = m.id) AS direct_reports_count,
                   (SELECT COUNT(*) FROM asset_assignments aa
                    JOIN employees sub2 ON sub2.id = aa.employee_id
                    WHERE aa.returned_at IS NULL AND (sub2.id = m.id OR sub2.manager_id = m.id)
                   ) AS team_assets_count
            FROM employees m
            LEFT JOIN branches b ON b.id = m.branch_id
            LEFT JOIN departments d ON d.id = m.department_id
            WHERE m.is_manager = 1
               OR EXISTS (SELECT 1 FROM employees sub3 WHERE sub3.manager_id = m.id)
            ORDER BY m.name ASC
        ")->fetchAll();

        [$sql, $params, $filters] = self::buildEmployeeDirectoryQuery();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $allEmployees = $stmt->fetchAll();

        // Optional Custody filter (all | with_assets | no_assets)
        $custodyFilter = trim((string)($_GET['custody'] ?? ''));
        if ($custodyFilter === 'with_assets') {
            $allEmployees = array_values(array_filter(
                $allEmployees,
                static fn(array $row): bool => (int)($row['active_assets'] ?? 0) > 0
            ));
        } elseif ($custodyFilter === 'no_assets') {
            $allEmployees = array_values(array_filter(
                $allEmployees,
                static fn(array $row): bool => (int)($row['active_assets'] ?? 0) === 0
            ));
        } else {
            $custodyFilter = '';
        }
        $filters['custody'] = $custodyFilter;

        // Pagination (defaults to 10 employees per page)
        $allowedPerPage = ['10', '25', '50', '100', 'all'];
        $perPageRaw     = strtolower(trim((string)($_GET['per_page'] ?? '10')));
        if (!in_array($perPageRaw, $allowedPerPage, true)) {
            $perPageRaw = '10';
        }

        $totalRows   = count($allEmployees);
        $perPage     = ($perPageRaw === 'all') ? max(1, $totalRows) : (int)$perPageRaw;
        $totalPages  = ($perPageRaw === 'all') ? 1 : max(1, (int)ceil($totalRows / $perPage));
        $currentPage = max(1, (int)($_GET['p'] ?? 1));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset    = ($currentPage - 1) * $perPage;
        $employees = ($perPageRaw === 'all') ? $allEmployees : array_slice($allEmployees, $offset, $perPage);

        $baseFilterParams = array_filter([
            'q'             => $filters['q'],
            'role'          => $filters['role'],
            'branch_id'     => $filters['branch_id'] ?: '',
            'work_mode'     => $filters['work_mode'],
            'department_id' => $filters['department_id'] ?: '',
            'manager_id'    => $filters['manager_id'] ?: '',
            'status'        => $filters['status'],
            'custody'       => $custodyFilter,
        ], static fn($v): bool => $v !== '' && $v !== null);

        $exportQuery      = http_build_query($baseFilterParams);
        $paginationParams = array_merge($baseFilterParams, ['per_page' => $perPageRaw]);

        self::view('organization/employees', [
            'employees'        => $employees,
            'totalRows'        => $totalRows,
            'totalPages'       => $totalPages,
            'currentPage'      => $currentPage,
            'perPage'          => $perPage,
            'perPageRaw'       => $perPageRaw,
            'offset'           => $offset,
            'paginationParams' => $paginationParams,
            'managers'         => $managers,
            'branches'         => $branches,
            'departments'      => $departments,
            'filters'          => $filters,
            'kpis'             => $kpiRow,
            'exportQuery'      => $exportQuery,
            'prefixMax'        => $prefixMax,
        ], 'Employee Directory & Offboarding');
    }

    /**
     * Export filtered Employee Directory to CSV (?page=employees-export-csv).
     */
    public static function exportEmployeesCsv(): never
    {
        self::requireAuth();

        [$sql, $params] = self::buildEmployeeDirectoryQuery();
        $stmt = self::db()->prepare($sql);
        $stmt->execute($params);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nsg_employee_directory_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, [
            'Employee Code',
            'Full Name',
            'Role Type',
            'Designation / Job Title',
            'Email Address',
            'Phone Number',
            'Branch',
            'Work Mode',
            'Department',
            'Reporting Manager',
            'Direct Reports',
            'Assigned Assets',
            'Status',
        ]);

        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, [
                (string)($r['employee_code'] ?? ''),
                (string)($r['name'] ?? ''),
                !empty($r['is_manager']) ? 'Reporting Manager' : 'Staff',
                (string)($r['job_title'] ?? '—'),
                (string)($r['email'] ?? '—'),
                (string)($r['phone'] ?? '—'),
                (string)($r['branch_code'] ?? '—'),
                self::formatWorkMode((string)($r['work_mode'] ?? 'onsite')),
                (string)($r['department_name'] ?? '—'),
                !empty($r['manager_name']) ? $r['manager_name'] . ' (' . ($r['manager_code'] ?? '') . ')' : '—',
                (int)($r['direct_reports'] ?? 0),
                (int)($r['active_assets'] ?? 0),
                ucfirst((string)($r['status'] ?? 'active')),
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Resolve uploaded company logo into a Dompdf-safe Base64 Data URI.
     */
    private static function getLogoDataUri(): string
    {
        $appLogo = trim((string)setting('app_logo', ''));
        if ($appLogo === '') {
            return '';
        }

        $diskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
        if (!file_exists($diskPath) || !is_file($diskPath)) {
            return '';
        }

        $ext  = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif'         => 'image/gif',
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            default       => 'image/png',
        };

        $raw = @file_get_contents($diskPath);
        return $raw !== false ? ('data:' . $mime . ';base64,' . base64_encode($raw)) : '';
    }

    /**
     * Export filtered Employee Directory to branded PDF (?page=employees-export-pdf).
     */
    public static function exportEmployeesPdf(): never
    {
        self::requireAuth();

        [$sql, $params] = self::buildEmployeeDirectoryQuery();
        $stmt = self::db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $companyName = strtoupper(trim((string)setting('app_name', 'NOOR STAFFING GROUP')));
        $logoDataUri = self::getLogoDataUri();

        $opt = new \Dompdf\Options();
        $opt->set('isRemoteEnabled', true);
        $opt->set('defaultFont', 'Helvetica');
        $dompdf = new \Dompdf\Dompdf($opt);

        ob_start();
?>
        <!doctype html>
        <html>

        <head>
            <meta charset="utf-8">
            <style>
                body {
                    font-family: Helvetica, Arial, sans-serif;
                    font-size: 8.5px;
                    color: #222;
                    margin: 14px;
                }

                .header-table {
                    width: 100%;
                    border-collapse: collapse;
                    border-bottom: 2px solid #0d6efd;
                    margin-bottom: 12px;
                }

                .header-table td {
                    border: none;
                    padding: 0 0 8px 0;
                    vertical-align: middle;
                }

                .title {
                    font-size: 15px;
                    font-weight: bold;
                    color: #111;
                }

                .subtitle {
                    font-size: 10px;
                    font-weight: bold;
                    color: #0d6efd;
                    margin-top: 2px;
                }

                .meta {
                    font-size: 8px;
                    color: #666;
                    margin-top: 3px;
                }

                table.data-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 6px;
                }

                table.data-table th {
                    background-color: #f1f3f5;
                    color: #333;
                    text-align: left;
                    padding: 5px 4px;
                    border: 1px solid #dee2e6;
                }

                table.data-table td {
                    padding: 4.5px 4px;
                    border: 1px solid #dee2e6;
                    vertical-align: middle;
                }

                table.data-table tr:nth-child(even) {
                    background-color: #fafbfc;
                }

                .mono {
                    font-family: "Courier New", Courier, monospace;
                    font-weight: bold;
                }

                .badge {
                    padding: 2px 4px;
                    font-size: 7px;
                    border-radius: 3px;
                    font-weight: bold;
                    background: #e9ecef;
                }
            </style>
        </head>

        <body>
            <table class="header-table">
                <tr>
                    <td>
                        <div class="title"><?= htmlspecialchars($companyName) ?></div>
                        <div class="subtitle">CORPORATE EMPLOYEE &amp; REPORTING MANAGER DIRECTORY</div>
                        <div class="meta">Exported on <?= htmlspecialchars(format_dt(gmdate('Y-m-d H:i:s'))) ?> (<?= htmlspecialchars(tz_label()) ?>) | Total Records: <?= count($rows) ?></div>
                    </td>
                    <?php if ($logoDataUri !== ''): ?>
                        <td style="text-align: right; width: 180px;">
                            <img src="<?= $logoDataUri ?>" alt="Logo" style="max-height: 46px; max-width: 170px;">
                        </td>
                    <?php endif; ?>
                </tr>
            </table>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Employee ID</th>
                        <th>Full Name</th>
                        <th>Role</th>
                        <th>Designation</th>
                        <th>Email</th>
                        <th>Branch</th>
                        <th>Work Mode</th>
                        <th>Department</th>
                        <th>Reporting Manager</th>
                        <th>Reports</th>
                        <th>Assets</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="12" style="text-align:center; padding:12px; color:#777;">No employee records match the selected filters.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="mono"><?= htmlspecialchars((string)$r['employee_code']) ?></td>
                            <td><strong><?= htmlspecialchars((string)$r['name']) ?></strong></td>
                            <td><?= !empty($r['is_manager']) ? '<span class="badge">MANAGER</span>' : 'Staff' ?></td>
                            <td><?= htmlspecialchars((string)($r['job_title'] ?? '—')) ?></td>
                            <td><?= htmlspecialchars((string)($r['email'] ?? '—')) ?></td>
                            <td><?= htmlspecialchars((string)($r['branch_code'] ?? '—')) ?></td>
                            <td><?= htmlspecialchars(self::formatWorkMode((string)($r['work_mode'] ?? 'onsite'))) ?></td>
                            <td><?= htmlspecialchars((string)($r['department_name'] ?? '—')) ?></td>
                            <td><?= htmlspecialchars((string)($r['manager_name'] ?? '—')) ?></td>
                            <td style="text-align:center;"><?= (int)($r['direct_reports'] ?? 0) ?></td>
                            <td style="text-align:center;"><?= (int)($r['active_assets'] ?? 0) ?></td>
                            <td><?= strtoupper(htmlspecialchars((string)$r['status'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </body>

        </html>
<?php
        $html = ob_get_clean();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->stream('nsg_employee_directory_' . date('Ymd_His') . '.pdf', ['Attachment' => 1]);
        exit;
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
