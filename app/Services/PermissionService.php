<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class PermissionService
{
    private const PROTECTED_ROLES = ['super admin', 'it administrator'];

    /**
     * Master catalog of granular RBAC permission keys and human-readable labels.
     *
     * @return array<string, string>
     */
    public static function catalog(): array
    {
        return [
            'assets.view'         => 'Assets: View Register & Details',
            'assets.manage'       => 'Assets: Register, Edit & Dispose Hardware',
            'assignments.manage'  => 'Custody: Assign, Return & IT Clearance',
            'allocations.manage'  => 'Allocation Forms: Issue & Send Digital Sign-Offs',
            'transfers.manage'    => 'Transfers: Move Hardware Across Branches',
            'procurement.view'    => 'Procurement: View POs, Quotes & Work Orders',
            'procurement.manage'  => 'Procurement: Create & Approve POs, Quotes & Work Orders',
            'expenses.manage'     => 'Requisitions & Expenses: Submit & Approve Claims',
            'warranties.manage'   => 'Warranties & Maintenance: Manage Coverage & Repairs',
            'inventory.audit'     => 'Audit Sessions: Conduct Floor & Barcode Audits',
            'directory.view'      => 'Directory: View Employees, Branches & Departments',
            'directory.manage'    => 'Directory: Create/Edit Employees, Branches & Departments',
            'reports.export'      => 'Reports & Labels: Export CSV/PDF & Print Labels',
            'import.bulk'         => 'Data Import: Bulk Excel/CSV Asset & Staff Import',
            'audit_logs.view'     => 'Audit Trail: View & Export System Audit Logs',
            'settings.manage'     => 'Administration: Manage Site Settings, API Keys & Backups',
            'users.manage'        => 'Administration: Manage User Accounts & Role Permissions',
        ];
    }

    /**
     * Quick permission templates when creating a new custom role.
     *
     * @return array<string, array{label: string, keys: array<int, string>}>
     */
    public static function presets(): array
    {
        return [
            'readonly' => [
                'label' => 'Read-Only / Auditor (View & Export Only)',
                'keys'  => [
                    'assets.view',
                    'procurement.view',
                    'directory.view',
                    'reports.export',
                    'audit_logs.view',
                ],
            ],
            'procurement' => [
                'label' => 'Procurement & Finance (POs, Quotes, Work Orders & Expenses)',
                'keys'  => [
                    'assets.view',
                    'procurement.view',
                    'procurement.manage',
                    'expenses.manage',
                    'directory.view',
                    'reports.export',
                ],
            ],
            'operations' => [
                'label' => 'IT Support / Floor Operations (Custody, Audits & Repairs)',
                'keys'  => [
                    'assets.view',
                    'assets.manage',
                    'assignments.manage',
                    'allocations.manage',
                    'transfers.manage',
                    'warranties.manage',
                    'inventory.audit',
                    'directory.view',
                    'reports.export',
                ],
            ],
            'blank' => [
                'label' => 'Blank Role (Start with 0 permissions)',
                'keys'  => [],
            ],
        ];
    }

    public static function isProtectedRole(string $roleName): bool
    {
        return in_array(strtolower(trim($roleName)), self::PROTECTED_ROLES, true);
    }

    /**
     * Ensure `permissions` and default `role_permissions` rows are seeded idempotently.
     */
    public static function ensureSeeded(PDO $pdo): void
    {
        try {
            $catalog = self::catalog();
            $insPerm = $pdo->prepare('
                INSERT IGNORE INTO permissions (permission_key, label)
                VALUES (?, ?)
            ');
            foreach ($catalog as $key => $label) {
                $insPerm->execute([$key, $label]);
            }

            $permRows = $pdo->query('SELECT id, permission_key FROM permissions')->fetchAll(PDO::FETCH_KEY_PAIR);
            $keyToId  = [];
            foreach ($permRows as $id => $pKey) {
                $keyToId[(string)$pKey] = (int)$id;
            }

            $roles = $pdo->query('SELECT id, name FROM roles')->fetchAll(PDO::FETCH_ASSOC);
            $chk   = $pdo->prepare('SELECT COUNT(*) FROM role_permissions WHERE role_id = ?');
            $insRp = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');

            $itAdminKeys = [
                'assets.view',
                'assets.manage',
                'assignments.manage',
                'allocations.manage',
                'transfers.manage',
                'procurement.view',
                'procurement.manage',
                'expenses.manage',
                'warranties.manage',
                'inventory.audit',
                'directory.view',
                'directory.manage',
                'reports.export',
                'import.bulk',
                'audit_logs.view',
            ];

            $viewerKeys = self::presets()['readonly']['keys'];

            foreach ($roles as $role) {
                $roleId   = (int)$role['id'];
                $roleName = strtolower(trim((string)$role['name']));

                $chk->execute([$roleId]);
                $existingCount = (int)$chk->fetchColumn();

                if ($roleName === 'super admin') {
                    foreach ($keyToId as $pid) {
                        $insRp->execute([$roleId, $pid]);
                    }
                    continue;
                }

                if ($existingCount > 0) {
                    continue;
                }

                $targetKeys = ($roleName === 'it administrator' || $roleName === 'admin')
                    ? $itAdminKeys
                    : $viewerKeys;

                foreach ($targetKeys as $k) {
                    if (isset($keyToId[$k])) {
                        $insRp->execute([$roleId, $keyToId[$k]]);
                    }
                }
            }
        } catch (Throwable) {
        }
    }

    /**
     * Create a new custom RBAC role and apply initial permission preset.
     */
    public static function createRole(PDO $pdo, string $name, string $presetKey = 'readonly'): int
    {
        $cleanName = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($cleanName === '') {
            throw new RuntimeException('Role name is required.');
        }
        if (mb_strlen($cleanName) > 60) {
            throw new RuntimeException('Role name must be 60 characters or fewer.');
        }

        self::ensureSeeded($pdo);

        $dup = $pdo->prepare('SELECT id FROM roles WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $dup->execute([$cleanName]);
        if ($dup->fetchColumn()) {
            throw new RuntimeException("Role [{$cleanName}] already exists.");
        }

        $ins = $pdo->prepare('INSERT INTO roles (name) VALUES (?)');
        $ins->execute([$cleanName]);
        $newRoleId = (int)$pdo->lastInsertId();

        $presets  = self::presets();
        $chosen   = $presets[$presetKey]['keys'] ?? [];
        if (!empty($chosen)) {
            $permRows = $pdo->query('SELECT id, permission_key FROM permissions')->fetchAll(PDO::FETCH_KEY_PAIR);
            $keyToId  = [];
            foreach ($permRows as $id => $pKey) {
                $keyToId[(string)$pKey] = (int)$id;
            }

            $insRp = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
            foreach ($chosen as $k) {
                if (isset($keyToId[$k])) {
                    $insRp->execute([$newRoleId, $keyToId[$k]]);
                }
            }
        }

        return $newRoleId;
    }

    /**
     * Rename a custom non-protected role.
     */
    public static function renameRole(PDO $pdo, int $roleId, string $newName): void
    {
        if ($roleId <= 0) {
            throw new RuntimeException('Invalid role selected.');
        }

        $cleanName = trim(preg_replace('/\s+/', ' ', $newName) ?? '');
        if ($cleanName === '') {
            throw new RuntimeException('New role name is required.');
        }
        if (mb_strlen($cleanName) > 60) {
            throw new RuntimeException('Role name must be 60 characters or fewer.');
        }

        $curStmt = $pdo->prepare('SELECT name FROM roles WHERE id = ? LIMIT 1');
        $curStmt->execute([$roleId]);
        $currentName = (string)$curStmt->fetchColumn();
        if ($currentName === '') {
            throw new RuntimeException('Role not found.');
        }
        if (self::isProtectedRole($currentName)) {
            throw new RuntimeException("Core system role [{$currentName}] cannot be renamed.");
        }

        $dup = $pdo->prepare('SELECT id FROM roles WHERE LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
        $dup->execute([$cleanName, $roleId]);
        if ($dup->fetchColumn()) {
            throw new RuntimeException("Another role named [{$cleanName}] already exists.");
        }

        $pdo->prepare('UPDATE roles SET name = ? WHERE id = ?')->execute([$cleanName, $roleId]);
    }

    /**
     * Delete a custom non-protected role if no user accounts are currently assigned to it.
     */
    public static function deleteRole(PDO $pdo, int $roleId): string
    {
        if ($roleId <= 0) {
            throw new RuntimeException('Invalid role selected.');
        }

        $curStmt = $pdo->prepare('SELECT name FROM roles WHERE id = ? LIMIT 1');
        $curStmt->execute([$roleId]);
        $roleName = (string)$curStmt->fetchColumn();
        if ($roleName === '') {
            throw new RuntimeException('Role not found.');
        }
        if (self::isProtectedRole($roleName)) {
            throw new RuntimeException("Core system role [{$roleName}] cannot be deleted.");
        }

        $uChk = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role_id = ?');
        $uChk->execute([$roleId]);
        $assignedUsers = (int)$uChk->fetchColumn();
        if ($assignedUsers > 0) {
            throw new RuntimeException("Cannot delete [{$roleName}] because {$assignedUsers} user account(s) are still assigned to it. Reassign those users first.");
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
            $pdo->prepare('DELETE FROM roles WHERE id = ?')->execute([$roleId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $roleName;
    }

    /**
     * @return array<int, array{id: int, permission_key: string, label: string}>
     */
    public static function allPermissions(PDO $pdo): array
    {
        self::ensureSeeded($pdo);
        return $pdo->query('SELECT id, permission_key, label FROM permissions ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Map of [role_id => [permission_id, ...]] for UI rendering.
     *
     * @return array<int, array<int, int>>
     */
    public static function rolePermissionMap(PDO $pdo): array
    {
        self::ensureSeeded($pdo);
        $rows = $pdo->query('SELECT role_id, permission_id FROM role_permissions')->fetchAll(PDO::FETCH_ASSOC);
        $map  = [];
        foreach ($rows as $r) {
            $rid         = (int)$r['role_id'];
            $map[$rid][] = (int)$r['permission_id'];
        }
        return $map;
    }

    /**
     * Save updated permission IDs for a role.
     *
     * @param array<int, int|string> $permissionIds
     */
    public static function saveRolePermissions(PDO $pdo, int $roleId, array $permissionIds): void
    {
        if ($roleId <= 0) {
            return;
        }

        self::ensureSeeded($pdo);

        $roleStmt = $pdo->prepare('SELECT name FROM roles WHERE id = ? LIMIT 1');
        $roleStmt->execute([$roleId]);
        $roleName = strtolower(trim((string)$roleStmt->fetchColumn()));

        if ($roleName === 'super admin') {
            $allIds = $pdo->query('SELECT id FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
            $ins    = $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
            foreach ($allIds as $pid) {
                $ins->execute([$roleId, (int)$pid]);
            }
            return;
        }

        $validIds = array_map('intval', $pdo->query('SELECT id FROM permissions')->fetchAll(PDO::FETCH_COLUMN));
        $cleanIds = array_values(array_intersect($validIds, array_unique(array_map('intval', $permissionIds))));

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
            if (!empty($cleanIds)) {
                $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
                foreach ($cleanIds as $pid) {
                    $ins->execute([$roleId, $pid]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Check whether a role has a specific permission key.
     */
    public static function roleHasPermission(PDO $pdo, int $roleId, string $roleName, string $permissionKey): bool
    {
        if (strtolower(trim($roleName)) === 'super admin') {
            return true;
        }
        if ($roleId <= 0 || trim($permissionKey) === '') {
            return false;
        }

        try {
            $stmt = $pdo->prepare('
                SELECT 1
                FROM role_permissions rp
                JOIN permissions p ON p.id = rp.permission_id
                WHERE rp.role_id = ? AND p.permission_key = ?
                LIMIT 1
            ');
            $stmt->execute([$roleId, trim($permissionKey)]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }
}
