<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\OrganizationModel;
use App\Router;
use App\Services\PermissionService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * OrganizationController
 *
 * Thin HTTP controller for corporate directory, branches, departments, and RBAC user administration.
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
     * Register a new employee or manager in the corporate directory (?page=employee-create).
     */
    public static function createEmployee(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $name     = trim((string)($_POST['name'] ?? ''));
        $branchId = (int)($_POST['branch_id'] ?? 0) ?: null;
        $deptId   = (int)($_POST['department_id'] ?? 0) ?: null;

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
            $created = OrganizationModel::createEmployee(self::db(), $_POST);
            audit('create', 'employee', $created['id'], [
                'employee_code' => $created['code'],
                'name'          => $created['name'],
                'work_mode'     => $created['work_mode'],
                'is_manager'    => $created['is_manager'],
                'manager_id'    => $created['manager_id'],
            ]);
            $roleLabel = $created['is_manager'] ? 'Manager' : 'Employee';
            flash('success', "{$roleLabel} [{$created['name']}] registered with ID [{$created['code']}].");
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

        $id        = (int)($_POST['id'] ?? 0);
        $code      = strtoupper(trim((string)($_POST['employee_code'] ?? '')));
        $name      = trim((string)($_POST['name'] ?? ''));
        $managerId = (int)($_POST['manager_id'] ?? 0) ?: null;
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

        try {
            $updated = OrganizationModel::updateEmployee(self::db(), $_POST);
            audit('update', 'employee', $updated['id'], [
                'employee_code' => $updated['code'],
                'name'          => $updated['name'],
                'work_mode'     => $updated['work_mode'],
                'is_manager'    => $updated['is_manager'],
                'manager_id'    => $updated['manager_id'],
                'status'        => $updated['status'],
            ]);
            flash('success', "Employee [{$updated['name']}] updated successfully.");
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

        $fh = fopen($_FILES['csv_file']['tmp_name'], 'r');
        if ($fh === false) {
            flash('danger', 'Unable to read uploaded CSV file.');
            redirect(url('employees'));
            return;
        }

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

        $rows = [];
        while (($line = fgetcsv($fh)) !== false) {
            if (count(array_filter($line, static fn($v): bool => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $get   = static fn(string $key): string => isset($colIdx[$key], $line[$colIdx[$key]]) ? trim((string)$line[$colIdx[$key]]) : '';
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

        try {
            $res = OrganizationModel::bulkImportEmployees(self::db(), $rows);
            audit('bulk_import', 'employee', null, [
                'created' => $res['created'],
                'updated' => $res['updated'],
                'errors'  => count($res['errors']),
            ]);

            $msg = "Bulk import completed: {$res['created']} created, {$res['updated']} updated.";
            if (!empty($res['errors'])) {
                $msg .= ' Warnings: ' . implode(' | ', array_slice($res['errors'], 0, 5));
            }
            flash(!empty($res['errors']) ? 'warning' : 'success', $msg);
        } catch (Throwable $e) {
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

        $id     = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'active');

        if (in_array($status, ['active', 'inactive', 'terminated'], true)) {
            OrganizationModel::updateEmployeeStatus(self::db(), $id, $status);
            audit('status_change', 'employee', $id, ['status' => $status]);
            flash('success', 'Employee status updated.');
        }

        redirect(url('employees'));
    }

    /**
     * Create a new office / branch location with local currency (?page=branch-create).
     */
    public static function createBranch(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $code         = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name         = trim((string)($_POST['name'] ?? ''));
        $country      = trim((string)($_POST['country'] ?? ''));
        $city         = trim((string)($_POST['city'] ?? ''));
        $currencyCode = strtoupper(trim((string)($_POST['currency_code'] ?? 'USD'))) ?: 'USD';
        $address      = trim((string)($_POST['address'] ?? ''));

        if ($code === '' || $name === '' || $country === '' || $city === '') {
            flash('danger', 'Branch code, name, country, and city are required.');
            redirect(url('branches'));
            return;
        }

        try {
            $id = OrganizationModel::createBranch(self::db(), $code, $name, $country, $city, $address, $currencyCode);
            audit('create', 'branch', $id, ['code' => $code, 'name' => $name, 'currency' => $currencyCode]);
            flash('success', "Branch [{$code}] created with local currency [{$currencyCode}].");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create branch: ' . $e->getMessage());
        }

        redirect(url('branches'));
    }

    /**
     * Update a branch's assigned local currency (?page=branch-currency).
     */
    public static function updateBranchCurrency(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id           = (int)($_POST['id'] ?? 0);
        $currencyCode = strtoupper(trim((string)($_POST['currency_code'] ?? 'USD'))) ?: 'USD';

        if ($id > 0) {
            OrganizationModel::updateBranchCurrency(self::db(), $id, $currencyCode);
            audit('update_branch_currency', 'branch', $id, ['currency' => $currencyCode]);
            flash('success', "Branch currency updated to [{$currencyCode}].");
        }

        redirect(url('branches'));
    }

    /**
     * Activate or deactivate an office / branch location (?page=branch-toggle).
     */
    public static function toggleBranch(): void
    {
        self::requireRoles(['Super Admin']);

        $id = (int)($_POST['id'] ?? 0);
        OrganizationModel::toggleBranch(self::db(), $id);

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

        $name = trim((string)($_POST['name'] ?? ''));

        if ($name === '') {
            flash('danger', 'Department name is required.');
            redirect(url('departments'));
            return;
        }

        try {
            $id = OrganizationModel::createDepartment(self::db(), $name);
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

        $id = (int)($_POST['id'] ?? 0);
        OrganizationModel::toggleDepartment(self::db(), $id);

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
     * Provision a new portal user account with RBAC role & SSO assignment (?page=user-create).
     */
    public static function createUser(): void
    {
        self::requireRoles(['Super Admin']);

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
            $newId = OrganizationModel::createUser(self::db(), $name, $email, $password, $roleId, $authMode);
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

        OrganizationModel::updateUserAccess(self::db(), $targetId, $roleId, $authMode);

        audit('update_access', 'user', $targetId, ['role_id' => $roleId, 'auth_mode' => $authMode]);
        flash('success', 'User role and sign-in permissions updated.');
        redirect(url('users'));
    }

    /**
     * Create a new custom RBAC role (?page=user-role-create).
     */
    public static function createRole(): void
    {
        self::requireRoles(['Super Admin']);

        $roleName  = trim((string)($_POST['role_name'] ?? ''));
        $presetKey = trim((string)($_POST['preset'] ?? 'readonly'));

        try {
            $newRoleId = PermissionService::createRole(self::db(), $roleName, $presetKey);
            audit('create_role', 'role', $newRoleId, ['name' => $roleName, 'preset' => $presetKey]);
            flash('success', "Custom role [{$roleName}] created. Fine-tune its permissions below.");
            redirect(url('users', ['role_tab' => $newRoleId]) . '#rolePermissionsCard');
        } catch (Throwable $e) {
            flash('danger', 'Failed to create role: ' . $e->getMessage());
            redirect(url('users') . '#rolePermissionsCard');
        }
    }

    /**
     * Rename a custom RBAC role (?page=user-role-rename).
     */
    public static function renameRole(): void
    {
        self::requireRoles(['Super Admin']);

        $roleId  = (int)($_POST['role_id'] ?? 0);
        $newName = trim((string)($_POST['role_name'] ?? ''));

        try {
            PermissionService::renameRole(self::db(), $roleId, $newName);
            audit('rename_role', 'role', $roleId, ['name' => $newName]);
            flash('success', "Role renamed to [{$newName}].");
        } catch (Throwable $e) {
            flash('danger', 'Failed to rename role: ' . $e->getMessage());
        }

        redirect(url('users', ['role_tab' => $roleId]) . '#rolePermissionsCard');
    }

    /**
     * Delete a custom RBAC role (?page=user-role-delete).
     */
    public static function deleteRole(): void
    {
        self::requireRoles(['Super Admin']);

        $roleId = (int)($_POST['role_id'] ?? 0);

        try {
            $deletedName = PermissionService::deleteRole(self::db(), $roleId);
            audit('delete_role', 'role', $roleId, ['name' => $deletedName]);
            flash('success', "Custom role [{$deletedName}] deleted.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to delete role: ' . $e->getMessage());
        }

        redirect(url('users') . '#rolePermissionsCard');
    }

    /**
     * Save granular permission matrix for a role (?page=user-role-permissions-save).
     */
    public static function saveRolePermissions(): void
    {
        self::requireRoles(['Super Admin']);

        $roleId  = (int)($_POST['role_id'] ?? 0);
        $permIds = is_array($_POST['permission_ids'] ?? null) ? $_POST['permission_ids'] : [];

        if ($roleId <= 0) {
            flash('danger', 'Invalid role selected.');
            redirect(url('users'));
            return;
        }

        try {
            PermissionService::saveRolePermissions(self::db(), $roleId, $permIds);
            audit('update_role_permissions', 'role', $roleId, ['permission_ids' => array_map('intval', $permIds)]);
            flash('success', 'Role permissions updated and saved.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to update role permissions: ' . $e->getMessage());
        }

        redirect(url('users', ['role_tab' => $roleId]) . '#rolePermissionsCard');
    }

    /**
     * Activate or deactivate a portal user account (?page=user-toggle).
     */
    public static function toggleUser(): void
    {
        self::requireRoles(['Super Admin']);

        $uid      = self::userId();
        $targetId = (int)($_POST['user_id'] ?? 0);

        if ($targetId === $uid) {
            flash('danger', 'You cannot disable your own active account.');
            redirect(url('users'));
            return;
        }

        OrganizationModel::toggleUser(self::db(), $targetId);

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

        $targetId    = (int)($_POST['user_id'] ?? 0);
        $newPassword = (string)($_POST['new_password'] ?? '');

        if ($targetId <= 0 || strlen($newPassword) < 6) {
            flash('danger', 'New password must be at least 6 characters.');
            redirect(url('users'));
            return;
        }

        OrganizationModel::resetUserPassword(self::db(), $targetId, $newPassword);

        audit('password_reset', 'user', $targetId);
        flash('success', 'User password has been updated.');
        redirect(url('users'));
    }

    /**
     * Render the Employee Directory, Managers & Offboarding screen (?page=employees).
     */
    public static function employeesView(): void
    {
        self::requireAuth();

        $data = OrganizationModel::getEmployeesDirectoryData(self::db(), $_GET);

        self::view('organization/employees', $data, 'Employee Directory & Offboarding');
    }

    /**
     * Export filtered Employee Directory to CSV (?page=employees-export-csv).
     */
    public static function exportEmployeesCsv(): never
    {
        self::requireAuth();

        $rows = OrganizationModel::getFilteredEmployeesForExport(self::db(), $_GET);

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

        foreach ($rows as $r) {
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
     * Export filtered Employee Directory to branded PDF (?page=employees-export-pdf).
     */
    public static function exportEmployeesPdf(): never
    {
        self::requireAuth();

        $rows      = OrganizationModel::getFilteredEmployeesForExport(self::db(), $_GET);
        $customSub = trim((string)setting('report_sub_employees', ''));
        $subTitle  = $customSub !== '' ? $customSub : 'CORPORATE EMPLOYEE & REPORTING MANAGER DIRECTORY';
        $pdfCfg    = \App\Services\Exports::getPdfBrandingConfig();
        $metaLine  = 'Exported on ' . format_dt(gmdate('Y-m-d H:i:s')) . ' (' . tz_label() . ') | Total Records: ' . count($rows);

        $opt = new Options();
        $opt->set('isRemoteEnabled', true);
        $opt->set('defaultFont', 'Helvetica');
        $dompdf = new Dompdf($opt);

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

                table.data-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 6px;
                }

                table.data-table th {
                    background-color: <?= htmlspecialchars($pdfCfg['table_header_bg']) ?>;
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
            <?= \App\Services\Exports::renderPdfHeaderHtml($subTitle, $metaLine) ?>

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

            <?= \App\Services\Exports::renderPdfFooterHtml() ?>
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

        $id   = (int)($_GET['id'] ?? 0);
        $data = OrganizationModel::getEmployeeDetailData(self::db(), $id);

        if ($data === null) {
            http_response_code(404);
            Router::layout('Employee Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        self::view('organization/employee_detail', $data, 'Profile: ' . $data['emp']['name']);
    }

    /**
     * Render the Branch Management view (?page=branches).
     */
    public static function branchesView(): void
    {
        self::requireAuth();

        self::view('organization/branches', [
            'branches' => OrganizationModel::getAllBranches(self::db()),
        ], 'Branch Management');
    }

    /**
     * Render the Department Management view (?page=departments).
     */
    public static function departmentsView(): void
    {
        self::requireAuth();

        self::view('organization/departments', [
            'departments' => OrganizationModel::getAllDepartments(self::db()),
        ], 'Department Management');
    }

    /**
     * Render User & Access Management with paginated users and Role Permission Matrix (?page=users).
     */
    public static function usersView(): void
    {
        self::requireRoles(['Super Admin']);
        $pdo = self::db();

        $data              = OrganizationModel::getUsersAndRoles($pdo);
        $allUsers          = $data['users'];
        $totalUsers        = count($allUsers);
        $perPage           = max(10, min(100, (int)($_GET['per_page'] ?? 10)));
        $totalPages        = max(1, (int)ceil($totalUsers / $perPage));
        $currentPage       = max(1, min($totalPages, (int)($_GET['p'] ?? 1)));
        $offset            = ($currentPage - 1) * $perPage;
        $paginatedUsers    = array_slice($allUsers, $offset, $perPage);
        $permissions       = PermissionService::allPermissions($pdo);
        $rolePermissionMap = PermissionService::rolePermissionMap($pdo);
        $rolePresets       = PermissionService::presets();
        $activeRoleTab     = (int)($_GET['role_tab'] ?? ($data['roles'][1]['id'] ?? ($data['roles'][0]['id'] ?? 1)));

        self::view('organization/users', [
            'users'             => $paginatedUsers,
            'totalUsers'        => $totalUsers,
            'currentPage'       => $currentPage,
            'perPage'           => $perPage,
            'totalPages'        => $totalPages,
            'roles'             => $data['roles'],
            'permissions'       => $permissions,
            'rolePermissionMap' => $rolePermissionMap,
            'rolePresets'       => $rolePresets,
            'activeRoleTab'     => $activeRoleTab,
            'uid'               => self::userId(),
        ], 'User & Access Management');
    }
}
