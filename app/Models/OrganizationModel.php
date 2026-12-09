<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class OrganizationModel
{
    /**
     * Resolve the Admin Panel configured global organization ID prefix (e.g. "NSG").
     */
    public static function getOrgPrefix(): string
    {
        $raw   = function_exists('setting') ? (string)setting('org_prefix', 'NSG') : 'NSG';
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($raw)) ?? 'NSG');
        return $clean !== '' ? $clean : 'NSG';
    }

    /**
     * Derive a clean 2-4 letter department code from a department name.
     */
    public static function buildDepartmentCode(?string $deptName): string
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
     * Check whether an employee code is a legacy placeholder (e.g. NSG-HQ-GEN-024)
     * that should be upgraded when a real Branch or Department is assigned.
     */
    public static function isLegacyPlaceholderCode(string $code, ?string $orgPrefix = null): bool
    {
        $pfx = $orgPrefix ?? self::getOrgPrefix();
        return (bool)preg_match('/^' . preg_quote($pfx, '/') . '-HQ-GEN-\d+$/i', trim($code));
    }

    /**
     * Generate the next sequential Employee ID matching {ORG_PREFIX}-{BRANCH}-{DEPT}-{NNN}.
     */
    public static function generateEmployeeCode(PDO $pdo, ?int $branchId, ?int $departmentId): string
    {
        $orgPrefix  = self::getOrgPrefix();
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
            $deptCode  = self::buildDepartmentCode($foundDept);
        }

        $prefix = "{$orgPrefix}-{$branchCode}-{$deptCode}-";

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
            $chk       = $pdo->prepare('SELECT 1 FROM employees WHERE employee_code = ? LIMIT 1');
            $chk->execute([$candidate]);
            if (!$chk->fetchColumn()) {
                return $candidate;
            }
            $nextSeq++;
        } while (true);
    }

    /**
     * Synchronize any existing legacy {PREFIX}-HQ-GEN-* employee codes in the database
     * to match their assigned Branch and Department ({PREFIX}-{BRANCH}-{DEPT}-{NNN}).
     *
     * @return array<int, array{id: int, name: string, old_code: string, new_code: string}>
     */
    public static function syncLegacyEmployeeCodes(PDO $pdo): array
    {
        $orgPrefix = self::getOrgPrefix();
        $stmt      = $pdo->prepare('
            SELECT e.id, e.name, e.employee_code, e.branch_id, e.department_id,
                   b.code AS branch_code, d.name AS dept_name
            FROM employees e
            LEFT JOIN branches b ON b.id = e.branch_id
            LEFT JOIN departments d ON d.id = e.department_id
            WHERE e.employee_code LIKE ?
            ORDER BY e.id ASC
        ');
        $stmt->execute([$orgPrefix . '-HQ-GEN-%']);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $updated = [];
        $updStmt = $pdo->prepare('UPDATE employees SET employee_code = ?, updated_at = NOW() WHERE id = ?');

        foreach ($rows as $row) {
            $oldCode    = strtoupper(trim((string)$row['employee_code']));
            $branchId   = !empty($row['branch_id']) ? (int)$row['branch_id'] : null;
            $deptId     = !empty($row['department_id']) ? (int)$row['department_id'] : null;
            $branchCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($row['branch_code'] ?? 'HQ')) ?? 'HQ') ?: 'HQ';
            $deptCode   = self::buildDepartmentCode((string)($row['dept_name'] ?? ''));

            // Skip rows that genuinely belong to HQ + GEN
            if ($branchCode === 'HQ' && $deptCode === 'GEN') {
                continue;
            }

            $newCode = self::generateEmployeeCode($pdo, $branchId, $deptId);
            $updStmt->execute([$newCode, (int)$row['id']]);

            $updated[] = [
                'id'       => (int)$row['id'],
                'name'     => (string)$row['name'],
                'old_code' => $oldCode,
                'new_code' => $newCode,
            ];
        }

        return $updated;
    }

    /**
     * Register a new employee or manager in the corporate directory.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, code: string, name: string, work_mode: string, is_manager: int, manager_id: ?int}
     */
    public static function createEmployee(PDO $pdo, array $input): array
    {
        $orgPrefix = self::getOrgPrefix();
        $rawCode   = strtoupper(trim((string)($input['employee_code'] ?? '')));
        $name      = trim((string)($input['name'] ?? ''));
        $email     = trim((string)($input['email'] ?? ''));
        $phone     = trim((string)($input['phone'] ?? ''));
        $deptId    = (int)($input['department_id'] ?? 0) ?: null;
        $branchId  = (int)($input['branch_id'] ?? 0) ?: null;
        $workMode  = strtolower(trim((string)($input['work_mode'] ?? 'onsite')));
        if (!in_array($workMode, ['onsite', 'wfh', 'hybrid'], true)) {
            $workMode = 'onsite';
        }
        $jobTitle  = trim((string)($input['job_title'] ?? ''));
        $isManager = !empty($input['is_manager']) ? 1 : 0;
        $managerId = (int)($input['manager_id'] ?? 0) ?: null;

        $code = $rawCode !== '' ? $rawCode : self::generateEmployeeCode($pdo, $branchId, $deptId);

        if ($rawCode !== '') {
            $dupCheck = $pdo->prepare('SELECT 1 FROM employees WHERE employee_code = ? LIMIT 1');
            $dupCheck->execute([$code]);
            if ($dupCheck->fetchColumn()) {
                if (preg_match('/^' . preg_quote($orgPrefix, '/') . '-[A-Z0-9]+-[A-Z0-9]+-\d+$/', $code)) {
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

        return [
            'id'         => (int)$pdo->lastInsertId(),
            'code'       => $code,
            'name'       => $name,
            'work_mode'  => $workMode,
            'is_manager' => $isManager,
            'manager_id' => $managerId,
        ];
    }

    /**
     * Update an existing employee's directory record.
     *
     * @param array<string, mixed> $input
     * @return array{id: int, code: string, name: string, work_mode: string, is_manager: int, manager_id: ?int, status: string}
     */
    public static function updateEmployee(PDO $pdo, array $input): array
    {
        $id        = (int)($input['id'] ?? 0);
        $code      = strtoupper(trim((string)($input['employee_code'] ?? '')));
        $name      = trim((string)($input['name'] ?? ''));
        $email     = trim((string)($input['email'] ?? ''));
        $workMode  = strtolower(trim((string)($input['work_mode'] ?? 'onsite')));
        if (!in_array($workMode, ['onsite', 'wfh', 'hybrid'], true)) {
            $workMode = 'onsite';
        }
        $phone     = trim((string)($input['phone'] ?? ''));
        $deptId    = (int)($input['department_id'] ?? 0) ?: null;
        $branchId  = (int)($input['branch_id'] ?? 0) ?: null;
        $jobTitle  = trim((string)($input['job_title'] ?? ''));
        $isManager = !empty($input['is_manager']) ? 1 : 0;
        $managerId = (int)($input['manager_id'] ?? 0) ?: null;
        $status    = trim((string)($input['status'] ?? 'active'));

        if (!in_array($status, ['active', 'inactive', 'terminated'], true)) {
            $status = 'active';
        }

        // Automatically upgrade legacy HQ-GEN placeholder code if a real Branch/Department is set
        if ($code === '' || (self::isLegacyPlaceholderCode($code) && ($branchId !== null || $deptId !== null))) {
            $candidate = self::generateEmployeeCode($pdo, $branchId, $deptId);
            if (!self::isLegacyPlaceholderCode($candidate)) {
                $code = $candidate;
            }
        }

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

        return [
            'id'         => $id,
            'code'       => $code,
            'name'       => $name,
            'work_mode'  => $workMode,
            'is_manager' => $isManager,
            'manager_id' => $managerId,
            'status'     => $status,
        ];
    }

    /**
     * Bulk upsert parsed employee rows and link deferred reporting managers in a transaction.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{created: int, updated: int, errors: array<int, string>}
     */
    public static function bulkImportEmployees(PDO $pdo, array $rows): array
    {
        $branchMap = [];
        foreach ($pdo->query('SELECT id, UPPER(code) AS code, LOWER(name) AS name FROM branches')->fetchAll() as $b) {
            $branchMap[$b['code']] = (int)$b['id'];
            $branchMap[$b['name']] = (int)$b['id'];
        }

        $deptMap = [];
        foreach ($pdo->query('SELECT id, LOWER(name) AS name FROM departments')->fetchAll() as $d) {
            $deptMap[$d['name']] = (int)$d['id'];
        }

        $createdCount = 0;
        $updatedCount = 0;
        $errors       = [];
        $deferredMgrs = [];

        $pdo->beginTransaction();
        try {
            foreach ($rows as $idx => $r) {
                $rowNum = $idx + 2;
                if ($r['name'] === '') {
                    $errors[] = "Row {$rowNum}: Full name is required.";
                    continue;
                }

                $bKey     = strtoupper($r['branch']);
                $branchId = $branchMap[$bKey] ?? ($branchMap[strtolower($r['branch'])] ?? null);
                $deptId   = $deptMap[strtolower($r['department'])] ?? null;

                if ($deptId === null && $r['department'] !== '') {
                    $insDept = $pdo->prepare('INSERT INTO departments(name, is_active) VALUES (?, 1)');
                    $insDept->execute([$r['department']]);
                    $deptId = (int)$pdo->lastInsertId();
                    $deptMap[strtolower($r['department'])] = $deptId;
                }

                $existingRow = null;
                if ($r['code'] !== '') {
                    $chk = $pdo->prepare('SELECT id, employee_code, branch_id, department_id FROM employees WHERE employee_code = ? LIMIT 1');
                    $chk->execute([$r['code']]);
                    $existingRow = $chk->fetch(PDO::FETCH_ASSOC) ?: null;
                }
                if ($existingRow === null && $r['email'] !== '') {
                    $chk = $pdo->prepare('SELECT id, employee_code, branch_id, department_id FROM employees WHERE LOWER(email) = ? LIMIT 1');
                    $chk->execute([strtolower($r['email'])]);
                    $existingRow = $chk->fetch(PDO::FETCH_ASSOC) ?: null;
                }

                if ($existingRow !== null) {
                    $empId          = (int)$existingRow['id'];
                    $currentCode    = strtoupper(trim((string)$existingRow['employee_code']));
                    $finalBranchId  = $branchId ?? (!empty($existingRow['branch_id']) ? (int)$existingRow['branch_id'] : null);
                    $finalDeptId    = $deptId ?? (!empty($existingRow['department_id']) ? (int)$existingRow['department_id'] : null);
                    $upgradedCode   = $currentCode;

                    if (
                        $r['code'] === ''
                        && self::isLegacyPlaceholderCode($currentCode)
                        && ($finalBranchId !== null || $finalDeptId !== null)
                    ) {
                        $candidate = self::generateEmployeeCode($pdo, $finalBranchId, $finalDeptId);
                        if (!self::isLegacyPlaceholderCode($candidate)) {
                            $upgradedCode = $candidate;
                        }
                    }

                    $upd = $pdo->prepare('
                        UPDATE employees
                        SET employee_code = ?,
                            name = ?,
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
                        $upgradedCode,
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

            foreach ($deferredMgrs as $link) {
                $ref   = $link['ref'];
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
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'created' => $createdCount,
            'updated' => $updatedCount,
            'errors'  => $errors,
        ];
    }

    public static function updateEmployeeStatus(PDO $pdo, int $id, string $status): void
    {
        $stmt = $pdo->prepare('UPDATE employees SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
    }

    public static function createBranch(PDO $pdo, string $code, string $name, string $country, string $city, string $address, string $currencyCode = 'USD'): int
    {
        $curr = strtoupper(trim($currencyCode)) ?: 'USD';
        $stmt = $pdo->prepare('
            INSERT INTO branches(code, name, country, city, currency_code, address, is_active)
            VALUES (?, ?, ?, ?, ?, ?, 1)
        ');
        $stmt->execute([$code, $name, $country, $city, $curr, $address !== '' ? $address : null]);
        return (int)$pdo->lastInsertId();
    }

    public static function updateBranchCurrency(PDO $pdo, int $id, string $currencyCode): void
    {
        $curr = strtoupper(trim($currencyCode)) ?: 'USD';
        $pdo->prepare('UPDATE branches SET currency_code = ? WHERE id = ?')->execute([$curr, $id]);
    }

    public static function toggleBranch(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE branches SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
    }

    public static function createDepartment(PDO $pdo, string $name): int
    {
        $stmt = $pdo->prepare('INSERT INTO departments(name, is_active) VALUES (?, 1)');
        $stmt->execute([$name]);
        return (int)$pdo->lastInsertId();
    }

    public static function toggleDepartment(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE departments SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
    }

    public static function setUserAuthMode(PDO $pdo, int $userId, string $mode): void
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

    public static function createUser(PDO $pdo, string $name, string $email, string $password, int $roleId, string $authMode): int
    {
        $check = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?)');
        $check->execute([$email]);
        if ($check->fetch()) {
            throw new RuntimeException("A user with email [{$email}] already exists.");
        }

        $rawSecret = ($password !== '') ? $password : bin2hex(random_bytes(24));
        $hash      = password_hash($rawSecret, PASSWORD_BCRYPT);

        $stmt = $pdo->prepare('
            INSERT INTO users(name, email, password_hash, role_id, is_active, created_at, updated_at)
            VALUES (?, ?, ?, ?, 1, NOW(), NOW())
        ');
        $stmt->execute([$name, $email, $hash, $roleId]);
        $newId = (int)$pdo->lastInsertId();

        self::setUserAuthMode($pdo, $newId, $authMode);
        return $newId;
    }

    public static function updateUserAccess(PDO $pdo, int $targetId, int $roleId, string $authMode): void
    {
        $stmt = $pdo->prepare('UPDATE users SET role_id = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$roleId, $targetId]);
        self::setUserAuthMode($pdo, $targetId, $authMode);
    }

    public static function toggleUser(PDO $pdo, int $targetId): void
    {
        $pdo->prepare('UPDATE users SET is_active = IF(is_active = 1, 0, 1), updated_at = NOW() WHERE id = ?')->execute([$targetId]);
    }

    public static function resetUserPassword(PDO $pdo, int $targetId, string $newPassword): void
    {
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?')->execute([$hash, $targetId]);
    }

    /**
     * Build shared filter SQL & parameters for Employee Directory and CSV/PDF exports.
     *
     * @param array<string, mixed> $query
     * @return array{0: string, 1: array<int, mixed>, 2: array<string, mixed>}
     */
    public static function buildEmployeeDirectoryQuery(array $query): array
    {
        $search         = trim((string)($query['q'] ?? ''));
        $roleFilter     = trim((string)($query['role'] ?? ''));
        $branchFilter   = (int)($query['branch_id'] ?? 0);
        $workModeFilter = strtolower(trim((string)($query['work_mode'] ?? '')));
        $deptFilter     = (int)($query['department_id'] ?? 0);
        $managerFilter  = (int)($query['manager_id'] ?? 0);
        $statusFilter   = trim((string)($query['status'] ?? ''));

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

        $sql = '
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
            WHERE ' . implode(' AND ', $whereParts) . '
            ORDER BY e.is_manager DESC, e.name ASC
        ';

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
     * Gather Employee Directory KPIs, managers, filtered & paginated employees, and dropdowns.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getEmployeesDirectoryData(PDO $pdo, array $query): array
    {
        $orgPrefix   = self::getOrgPrefix();
        $branches    = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();

        foreach ($departments as &$dept) {
            $dept['short_code'] = self::buildDepartmentCode($dept['name']);
        }
        unset($dept);

        $allCodes  = $pdo->query('SELECT employee_code FROM employees')->fetchAll(PDO::FETCH_COLUMN);
        $prefixMax = [];
        foreach ($allCodes as $ec) {
            if (preg_match('/^(' . preg_quote($orgPrefix, '/') . '-[A-Z0-9]+-[A-Z0-9]+-)(\d+)$/', (string)$ec, $m)) {
                $pfx = $m[1];
                $num = (int)$m[2];
                if (!isset($prefixMax[$pfx]) || $num > $prefixMax[$pfx]) {
                    $prefixMax[$pfx] = $num;
                }
            }
        }

        $kpiRow = $pdo->query("
            SELECT
                COUNT(*) AS total_count,
                SUM(CASE WHEN is_manager = 1 THEN 1 ELSE 0 END) AS manager_count,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
                SUM(CASE WHEN work_mode = 'wfh' THEN 1 ELSE 0 END) AS wfh_count,
                (SELECT COUNT(*) FROM asset_assignments WHERE returned_at IS NULL) AS total_assigned_assets
            FROM employees
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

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

        [$sql, $params, $filters] = self::buildEmployeeDirectoryQuery($query);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $allEmployees = $stmt->fetchAll();

        $custodyFilter = trim((string)($query['custody'] ?? ''));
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

        $allowedPerPage = ['10', '25', '50', '100', 'all'];
        $perPageRaw     = strtolower(trim((string)($query['per_page'] ?? '10')));
        if (!in_array($perPageRaw, $allowedPerPage, true)) {
            $perPageRaw = '10';
        }

        $totalRows   = count($allEmployees);
        $perPage     = ($perPageRaw === 'all') ? max(1, $totalRows) : (int)$perPageRaw;
        $totalPages  = ($perPageRaw === 'all') ? 1 : max(1, (int)ceil($totalRows / $perPage));
        $currentPage = max(1, (int)($query['p'] ?? 1));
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

        return [
            'employees'        => $employees,
            'totalRows'        => $totalRows,
            'totalPages'       => $totalPages,
            'currentPage'      => $currentPage,
            'perPage'          => $perPage,
            'perPageRaw'       => $perPageRaw,
            'offset'           => $offset,
            'paginationParams' => array_merge($baseFilterParams, ['per_page' => $perPageRaw]),
            'managers'         => $managers,
            'branches'         => $branches,
            'departments'      => $departments,
            'filters'          => $filters,
            'kpis'             => $kpiRow,
            'exportQuery'      => http_build_query($baseFilterParams),
            'prefixMax'        => $prefixMax,
        ];
    }

    /**
     * Fetch filtered employee rows for CSV or PDF export.
     *
     * @param array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    public static function getFilteredEmployeesForExport(PDO $pdo, array $query): array
    {
        [$sql, $params] = self::buildEmployeeDirectoryQuery($query);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Gather an individual employee's custody profile, active assets, and assignment history.
     *
     * @return array<string, mixed>|null
     */
    public static function getEmployeeDetailData(PDO $pdo, int $id): ?array
    {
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
            return null;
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

        return [
            'emp'           => $emp,
            'activeAssets'  => $activeAssets,
            'historyAssets' => $historyAssets,
            'branches'      => $branches,
            'departments'   => $departments,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllBranches(PDO $pdo): array
    {
        return $pdo->query('
            SELECT b.*,
                   (SELECT COUNT(*) FROM assets WHERE branch_id = b.id) AS asset_count,
                   (SELECT COUNT(*) FROM employees WHERE branch_id = b.id) AS employee_count
            FROM branches b
            ORDER BY b.country, b.name
        ')->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllDepartments(PDO $pdo): array
    {
        return $pdo->query('
            SELECT d.*, (SELECT COUNT(*) FROM employees WHERE department_id = d.id) AS employee_count
            FROM departments d
            ORDER BY d.name
        ')->fetchAll();
    }

    /**
     * @return array{users: array<int, array<string, mixed>>, roles: array<int, array<string, mixed>>}
     */
    public static function getUsersAndRoles(PDO $pdo): array
    {
        $users = $pdo->query('
            SELECT u.*, r.name AS role_name
            FROM users u
            JOIN roles r ON r.id = u.role_id
            ORDER BY u.id ASC
        ')->fetchAll();

        $roles = $pdo->query('SELECT id, name FROM roles ORDER BY id ASC')->fetchAll();

        return ['users' => $users, 'roles' => $roles];
    }
}
