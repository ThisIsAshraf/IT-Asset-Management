<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class AssignmentModel
{
    /**
     * Atomically assign one or more available assets to an active employee using FOR UPDATE locks.
     *
     * @param array<int, int> $assetIds
     * @return array{employee_name: string, assigned_tags: array<int, string>}
     */
    public static function assignAssets(
        PDO $pdo,
        int $employeeId,
        array $assetIds,
        string $assignedAt,
        string $condOut,
        ?string $notes,
        int $userId
    ): array {
        sort($assetIds);

        $pdo->beginTransaction();
        try {
            $empCheck = $pdo->prepare("SELECT id, name FROM employees WHERE id = ? AND status = 'active'");
            $empCheck->execute([$employeeId]);
            $empRow = $empCheck->fetch();
            if (!$empRow) {
                throw new RuntimeException('Selected employee is invalid or inactive.');
            }

            $lockStmt = $pdo->prepare('SELECT id, asset_tag, status FROM assets WHERE id = ? FOR UPDATE');
            $insStmt  = $pdo->prepare('
                INSERT INTO asset_assignments(asset_id, employee_id, assigned_by, assigned_at, condition_out, notes)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $updStmt  = $pdo->prepare("UPDATE assets SET status = 'assigned', updated_at = NOW() WHERE id = ?");

            $assignedTags = [];
            foreach ($assetIds as $aid) {
                $lockStmt->execute([$aid]);
                $assetRow = $lockStmt->fetch();

                if (!$assetRow || $assetRow['status'] !== 'available') {
                    $tagLabel = $assetRow['asset_tag'] ?? ('#' . $aid);
                    throw new RuntimeException("Asset {$tagLabel} is no longer available.");
                }

                $insStmt->execute([$aid, $employeeId, $userId, $assignedAt, $condOut, $notes]);
                $updStmt->execute([$aid]);
                $assignedTags[] = (string)$assetRow['asset_tag'];
            }

            $pdo->commit();

            return [
                'employee_name' => (string)$empRow['name'],
                'assigned_tags' => $assignedTags,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Process an employee offboarding batch return with per-device condition & fault notes.
     *
     * @param array<int|string, mixed> $itemConds
     * @param array<int|string, mixed> $itemNotes
     * @return array{returned_count: int, damaged_count: int, damaged_tags: array<int, string>, item_audits: array<int, array<string, mixed>>}
     */
    public static function processClearanceBatchReturn(
        PDO $pdo,
        int $empId,
        string $notes,
        array $itemConds,
        array $itemNotes,
        bool $deactivate,
        int $userId
    ): array {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('
                SELECT aa.id, aa.asset_id, a.asset_tag
                FROM asset_assignments aa
                JOIN assets a ON a.id = aa.asset_id
                WHERE aa.employee_id = ? AND aa.returned_at IS NULL
                FOR UPDATE
            ');
            $stmt->execute([$empId]);
            $assignments = $stmt->fetchAll();

            $damagedCount = 0;
            $damagedTags  = [];
            $itemAudits   = [];

            foreach ($assignments as $asn) {
                $asnId   = (int)$asn['id'];
                $assetId = (int)$asn['asset_id'];
                $tag     = (string)$asn['asset_tag'];

                $rawCond = strtolower(trim((string)($itemConds[$asnId] ?? 'good')));
                $condIn  = in_array($rawCond, ['good', 'fair', 'damaged'], true) ? $rawCond : 'good';
                $devNote = trim((string)($itemNotes[$asnId] ?? ''));

                $noteParts = [];
                if ($devNote !== '') {
                    $noteParts[] = $devNote;
                }
                if ($notes !== '') {
                    $noteParts[] = 'Clearance: ' . $notes;
                }
                $combinedNotes = !empty($noteParts) ? implode(' | ', $noteParts) : 'Employee clearance: Offboarding';

                $upAsn = $pdo->prepare('
                    UPDATE asset_assignments
                    SET returned_at = NOW(), condition_in = ?, return_notes = ?, received_by = ?
                    WHERE id = ?
                ');
                $upAsn->execute([$condIn, $combinedNotes, $userId, $asnId]);

                if ($condIn === 'damaged') {
                    $damagedCount++;
                    $damagedTags[] = $tag;
                    $upAst = $pdo->prepare('
                        UPDATE assets
                        SET status = "maintenance", condition_status = "damaged", updated_at = NOW()
                        WHERE id = ?
                    ');
                    $upAst->execute([$assetId]);
                } else {
                    $upAst = $pdo->prepare('
                        UPDATE assets
                        SET status = "available", condition_status = ?, updated_at = NOW()
                        WHERE id = ?
                    ');
                    $upAst->execute([$condIn, $assetId]);
                }

                $itemAudits[] = [
                    'asset_id'     => $assetId,
                    'condition_in' => $condIn,
                    'issue_note'   => $devNote,
                ];
            }

            if ($deactivate) {
                $upEmp = $pdo->prepare('UPDATE employees SET status = "inactive", updated_at = NOW() WHERE id = ?');
                $upEmp->execute([$empId]);
            }

            $pdo->commit();

            return [
                'returned_count' => count($assignments),
                'damaged_count'  => $damagedCount,
                'damaged_tags'   => $damagedTags,
                'item_audits'    => $itemAudits,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Fetch employee profile and assignment history for the printable IT Clearance Certificate.
     *
     * @return array{emp: array<string, mixed>, returns: array<int, array<string, mixed>>}|null
     */
    public static function getClearancePrintData(PDO $pdo, int $id): ?array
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

        $hStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, c.name AS category_name, a.serial_number
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            WHERE aa.employee_id = ?
            ORDER BY aa.returned_at DESC
        ');
        $hStmt->execute([$id]);

        return [
            'emp'     => $emp,
            'returns' => $hStmt->fetchAll(),
        ];
    }

    /**
     * Gather available assets, categories, active employees, and open custody rows for Device Assignments.
     *
     * @return array<string, mixed>
     */
    public static function getAssignmentsPageData(PDO $pdo, int $preselectEmployeeId): array
    {
        $assets = $pdo->query("
            SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, a.serial_number, a.manufacturer, a.model,
                   c.id AS category_id, c.name AS category_name,
                   b.code AS branch_code
            FROM assets a
            JOIN asset_categories c ON c.id = a.category_id
            JOIN branches b ON b.id = a.branch_id
            WHERE a.status = 'available'
            ORDER BY c.name ASC, a.asset_tag ASC
        ")->fetchAll();

        $categories = $pdo->query('
            SELECT id, name
            FROM asset_categories
            WHERE is_active = 1
            ORDER BY name ASC
        ')->fetchAll();

        $employees = $pdo->query("
            SELECT e.id, e.name, e.employee_code, e.job_title,
                   d.name AS department_name, b.code AS branch_code,
                   (SELECT COUNT(*) FROM asset_assignments WHERE employee_id = e.id AND returned_at IS NULL) AS active_assets
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN branches b ON b.id = e.branch_id
            WHERE e.status = 'active'
            ORDER BY e.name ASC
        ")->fetchAll();

        $rows = $pdo->query('
            SELECT aa.*, a.asset_tag, a.previous_asset_tag, a.name AS asset_name, a.serial_number,
                   c.name AS category_name, c.id AS category_id,
                   b.code AS branch_code,
                   e.name AS employee, e.employee_code, e.id AS employee_id,
                   d.name AS department_name
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            JOIN branches b ON b.id = a.branch_id
            JOIN employees e ON e.id = aa.employee_id
            LEFT JOIN departments d ON d.id = e.department_id
            WHERE aa.returned_at IS NULL
            ORDER BY aa.id DESC
        ')->fetchAll();

        return [
            'assets'              => $assets,
            'categories'          => $categories,
            'employees'           => $employees,
            'rows'                => $rows,
            'preselectEmployeeId' => $preselectEmployeeId,
        ];
    }

    /**
     * Gather paginated & filtered IT Clearance Directory data when no employee ID is selected.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public static function getClearanceDirectoryData(PDO $pdo, array $query): array
    {
        $allEmployees = $pdo->query('
            SELECT e.id, e.employee_code, e.name, e.job_title, e.status,
                   d.name AS department_name, b.id AS branch_id, b.code AS branch_code,
                   (SELECT COUNT(*) FROM asset_assignments WHERE employee_id = e.id AND returned_at IS NULL) AS active_assets
            FROM employees e
            LEFT JOIN departments d ON d.id = e.department_id
            LEFT JOIN branches b ON b.id = e.branch_id
            ORDER BY active_assets DESC, e.name ASC
        ')->fetchAll();

        $branches = $pdo->query('SELECT id, code, name FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();

        $search          = trim((string)($query['q'] ?? ''));
        $branchFilter    = (int)($query['branch_id'] ?? 0);
        $clearanceFilter = trim((string)($query['clearance_status'] ?? ''));

        $filteredEmployees = array_values(array_filter($allEmployees, static function (array $row) use ($search, $branchFilter, $clearanceFilter): bool {
            if ($branchFilter > 0 && (int)($row['branch_id'] ?? 0) !== $branchFilter) {
                return false;
            }
            $activeCount = (int)($row['active_assets'] ?? 0);
            if ($clearanceFilter === 'pending' && $activeCount === 0) {
                return false;
            }
            if ($clearanceFilter === 'cleared' && $activeCount > 0) {
                return false;
            }
            if ($search !== '') {
                $hay = strtolower(
                    (string)($row['employee_code'] ?? '') . ' ' .
                        (string)($row['name'] ?? '') . ' ' .
                        (string)($row['department_name'] ?? '') . ' ' .
                        (string)($row['branch_code'] ?? '')
                );
                if (!str_contains($hay, strtolower($search))) {
                    return false;
                }
            }
            return true;
        }));

        $allowedPerPage = ['10', '25', '50', '100', 'all'];
        $perPageRaw     = strtolower(trim((string)($query['per_page'] ?? '10')));
        if (!in_array($perPageRaw, $allowedPerPage, true)) {
            $perPageRaw = '10';
        }

        $totalRows   = count($filteredEmployees);
        $perPage     = ($perPageRaw === 'all') ? max(1, $totalRows) : (int)$perPageRaw;
        $totalPages  = ($perPageRaw === 'all') ? 1 : max(1, (int)ceil($totalRows / $perPage));
        $currentPage = max(1, (int)($query['p'] ?? 1));
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }
        $offset         = ($currentPage - 1) * $perPage;
        $pagedEmployees = ($perPageRaw === 'all') ? $filteredEmployees : array_slice($filteredEmployees, $offset, $perPage);

        $paginationParams = array_filter([
            'q'                => $search,
            'branch_id'        => $branchFilter > 0 ? (string)$branchFilter : '',
            'clearance_status' => $clearanceFilter,
            'per_page'         => $perPageRaw,
        ], static fn(string $v): bool => $v !== '');

        return [
            'allEmployees'     => $allEmployees,
            'employees'        => $pagedEmployees,
            'branches'         => $branches,
            'totalRows'        => $totalRows,
            'totalPages'       => $totalPages,
            'currentPage'      => $currentPage,
            'perPage'          => $perPage,
            'perPageRaw'       => $perPageRaw,
            'offset'           => $offset,
            'paginationParams' => $paginationParams,
            'filters'          => [
                'q'                => $search,
                'branch_id'        => $branchFilter,
                'clearance_status' => $clearanceFilter,
            ],
        ];
    }

    /**
     * Gather an individual employee's IT Clearance & Offboarding profile data.
     *
     * @return array<string, mixed>|null
     */
    public static function getEmployeeClearanceData(PDO $pdo, int $id): ?array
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

        $aStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, c.name AS category_name, a.serial_number
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NULL
        ');
        $aStmt->execute([$id]);
        $activeAssets = $aStmt->fetchAll();

        $hStmt = $pdo->prepare('
            SELECT aa.*, a.asset_tag, a.name AS asset_name
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NOT NULL
            ORDER BY aa.returned_at DESC
        ');
        $hStmt->execute([$id]);
        $historyAssets = $hStmt->fetchAll();

        return [
            'emp'           => $emp,
            'activeAssets'  => $activeAssets,
            'historyAssets' => $historyAssets,
            'isCleared'     => empty($activeAssets),
        ];
    }
}
