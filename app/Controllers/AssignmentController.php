<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Router;
use RuntimeException;
use Throwable;

/**
 * AssignmentController
 *
 * Manages corporate hardware custody assignments (`assign`) and printable
 * employee offboarding IT clearance certificates (`clearancePrint`).
 */
final class AssignmentController extends BaseController
{
    /**
     * Check out / assign one or multiple available assets to an employee (?page=assign).
     * Uses row-level pessimistic locking (`FOR UPDATE`) to prevent double-assignment.
     */
    public static function assign(): void
    {
        self::requireAuth();

        $pdo        = self::db();
        $uid        = self::userId();
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $assignedAt = !empty($_POST['assigned_at']) ? (string)$_POST['assigned_at'] : date('Y-m-d');
        $condOut    = (string)($_POST['condition_out'] ?? 'good');
        $notes      = trim((string)($_POST['notes'] ?? '')) !== '' ? trim((string)$_POST['notes']) : null;

        // Collect single asset_id or array of asset_ids[]
        $rawIds = $_POST['asset_ids'] ?? [];
        if (!is_array($rawIds)) {
            $rawIds = [$rawIds];
        }
        if (!empty($_POST['asset_id'])) {
            $rawIds[] = $_POST['asset_id'];
        }

        $assetIds = array_values(array_unique(array_filter(
            array_map('intval', $rawIds),
            static fn(int $id): bool => $id > 0
        )));

        if ($employeeId <= 0) {
            flash('danger', 'Please select an employee to assign devices to.');
            redirect(url('assignments'));
            return;
        }

        if (empty($assetIds)) {
            flash('danger', 'Please select at least one available asset to assign.');
            redirect(url('assignments'));
            return;
        }

        sort($assetIds); // Consistent lock order prevents deadlocks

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

                $insStmt->execute([$aid, $employeeId, $uid, $assignedAt, $condOut, $notes]);
                $updStmt->execute([$aid]);
                $assignedTags[] = (string)$assetRow['asset_tag'];
            }

            $pdo->commit();

            foreach ($assetIds as $aid) {
                audit('assign', 'asset', $aid, ['employee_id' => $employeeId]);
            }

            $count = count($assignedTags);
            $summary = $count === 1
                ? "Asset {$assignedTags[0]} assigned to {$empRow['name']}."
                : "{$count} assets (" . implode(', ', $assignedTags) . ") assigned to {$empRow['name']}.";
            flash('success', $summary);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', $e->getMessage());
        }

        redirect(url('assignments'));
    }

    /**
     * Process an employee offboarding batch return with per-device condition & fault notes (?page=clearance-batch-return).
     */
    public static function clearanceBatchReturn(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo          = self::db();
        $uid          = self::userId();
        $empId        = (int)($_POST['employee_id'] ?? 0);
        $notes        = trim((string)($_POST['clearance_notes'] ?? ''));
        $itemConds    = is_array($_POST['item_condition'] ?? null) ? $_POST['item_condition'] : [];
        $itemNotes    = is_array($_POST['item_notes'] ?? null) ? $_POST['item_notes'] : [];
        $deactivate   = !isset($_POST['keep_employee_active']) || $_POST['keep_employee_active'] !== '1';

        if ($empId <= 0) {
            flash('danger', 'Invalid employee specified for clearance.');
            redirect(url('employees'));
            return;
        }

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

            foreach ($assignments as $asn) {
                $asnId   = (int)$asn['id'];
                $assetId = (int)$asn['asset_id'];
                $tag     = (string)$asn['asset_tag'];

                $rawCond = strtolower(trim((string)($itemConds[$asnId] ?? 'good')));
                $condIn  = in_array($rawCond, ['good', 'fair', 'damaged'], true) ? $rawCond : 'good';
                $devNote = trim((string)($itemNotes[$asnId] ?? ''));

                // Combine general clearance note + specific device condition/damage note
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
                $upAsn->execute([$condIn, $combinedNotes, $uid, $asnId]);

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

                audit('clearance_return', 'asset', $assetId, [
                    'employee_id'  => $empId,
                    'condition_in' => $condIn,
                    'issue_note'   => $devNote,
                ]);
            }

            if ($deactivate) {
                $upEmp = $pdo->prepare('UPDATE employees SET status = "inactive", updated_at = NOW() WHERE id = ?');
                $upEmp->execute([$empId]);
            }

            $pdo->commit();
            audit('employee_clearance_completed', 'employee', $empId, [
                'returned_count' => count($assignments),
                'damaged_count'  => $damagedCount,
            ]);

            if ($damagedCount > 0) {
                flash(
                    'warning',
                    'Clearance complete: ' . count($assignments) . ' device(s) processed. '
                        . $damagedCount . ' damaged/faulty device(s) (' . implode(', ', $damagedTags) . ') moved to Maintenance for inspection.'
                );
            } else {
                flash('success', 'Clearance complete: ' . count($assignments) . ' device(s) returned to available stock pool.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', 'Clearance failed: ' . $e->getMessage());
        }

        redirect(url('clearance', ['id' => $empId]));
    }

    /**
     * Render the printable IT Asset Clearance & Handover Certificate (?page=clearance-print&id=X).
     */
    public static function clearancePrint(): void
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
            exit('Employee not found.');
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
        $returns = $hStmt->fetchAll();

        $showLogo      = setting('clearance_show_logo', '1') === '1';
        $logoHeight    = max(24, min(140, (int)setting('clearance_logo_height', '56')));
        $appLogo       = trim((string)setting('app_logo', ''));
        $logoDiskPath  = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
        $hasLogoFile   = ($showLogo && $appLogo !== '' && file_exists($logoDiskPath));

        $companyHeader = trim((string)setting('clearance_company_header', '')) ?: strtoupper((string)setting('app_name', 'NOOR STAFFING GROUP'));
        $certTitle     = trim((string)setting('clearance_cert_title', 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE'));
        $accentColor   = preg_match('/^#[0-9A-Fa-f]{6}$/', (string)setting('clearance_accent_color', '#1e293b'))
            ? (string)setting('clearance_accent_color', '#1e293b')
            : '#1e293b';
        $tableHeaderBg = preg_match('/^#[0-9A-Fa-f]{6}$/', (string)setting('clearance_table_header_bg', '#f1f5f9'))
            ? (string)setting('clearance_table_header_bg', '#f1f5f9')
            : '#f1f5f9';
        $statement     = trim((string)setting('clearance_statement', SettingsController::DEFAULT_CLEARANCE_STATEMENT));
        $leftSigLabel  = trim((string)setting('clearance_left_sig_label', 'IT Administrator Signature'));
        $rightSigLabel = trim((string)setting('clearance_right_sig_label', 'Employee Signature'));
        $footerNote    = trim((string)setting('clearance_footer_note', ''));

        require ROOT_PATH . '/app/Views/assignments/clearance_print.php';
        exit;
    }

    /**
     * Render the Device Assignments view (?page=assignments).
     */
    public static function assignments(): void
    {
        self::requireAuth();

        $pdo                 = self::db();
        $preselectEmployeeId = (int)($_GET['employee_id'] ?? 0);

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

        $categories = $pdo->query("
            SELECT id, name
            FROM asset_categories
            WHERE is_active = 1
            ORDER BY name ASC
        ")->fetchAll();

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

        self::view('assignments/index', [
            'assets'              => $assets,
            'categories'          => $categories,
            'employees'           => $employees,
            'rows'                => $rows,
            'preselectEmployeeId' => $preselectEmployeeId,
        ], 'Device Assignments');
    }

    /**
     * Render the Employee IT Clearance & Offboarding screen (?page=clearance or ?page=clearance&id=X).
     */
    public static function clearanceView(): void
    {
        self::requireAuth();

        $id  = (int)($_GET['id'] ?? 0);
        $pdo = self::db();

        // If accessed from sidebar without ?id=X, render the paginated IT Clearance Directory & Employee Selector
        if ($id <= 0) {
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

            $search          = trim((string)($_GET['q'] ?? ''));
            $branchFilter    = (int)($_GET['branch_id'] ?? 0);
            $clearanceFilter = trim((string)($_GET['clearance_status'] ?? ''));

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

            // Pagination (defaults to 10 employees per page)
            $allowedPerPage = ['10', '25', '50', '100', 'all'];
            $perPageRaw     = strtolower(trim((string)($_GET['per_page'] ?? '10')));
            if (!in_array($perPageRaw, $allowedPerPage, true)) {
                $perPageRaw = '10';
            }

            $totalRows   = count($filteredEmployees);
            $perPage     = ($perPageRaw === 'all') ? max(1, $totalRows) : (int)$perPageRaw;
            $totalPages  = ($perPageRaw === 'all') ? 1 : max(1, (int)ceil($totalRows / $perPage));
            $currentPage = max(1, (int)($_GET['p'] ?? 1));
            if ($currentPage > $totalPages) {
                $currentPage = $totalPages;
            }
            $offset        = ($currentPage - 1) * $perPage;
            $pagedEmployees = ($perPageRaw === 'all') ? $filteredEmployees : array_slice($filteredEmployees, $offset, $perPage);

            $paginationParams = array_filter([
                'q'                => $search,
                'branch_id'        => $branchFilter > 0 ? (string)$branchFilter : '',
                'clearance_status' => $clearanceFilter,
                'per_page'         => $perPageRaw,
            ], static fn(string $v): bool => $v !== '');

            self::view('assignments/clearance_directory', [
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
            ], 'IT Clearance & Offboarding');
            return;
        }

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
            Router::layout('Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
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

        $isCleared = empty($activeAssets);

        self::view('assignments/clearance', [
            'emp'           => $emp,
            'activeAssets'  => $activeAssets,
            'historyAssets' => $historyAssets,
            'isCleared'     => $isCleared,
        ], 'IT Clearance: ' . $emp['name']);
    }
}
