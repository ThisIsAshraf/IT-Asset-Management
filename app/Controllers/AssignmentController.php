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
     * Check out / assign an available asset to an employee (?page=assign).
     * Uses row-level pessimistic locking (`FOR UPDATE`) to prevent double-assignment.
     */
    public static function assign(): void
    {
        self::requireAuth();

        $pdo        = self::db();
        $uid        = self::userId();
        $assetId    = (int)($_POST['asset_id'] ?? 0);
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $assignedAt = !empty($_POST['assigned_at']) ? (string)$_POST['assigned_at'] : date('Y-m-d');
        $condOut    = (string)($_POST['condition_out'] ?? 'good');
        $notes      = !empty($_POST['notes']) ? (string)$_POST['notes'] : null;

        $pdo->beginTransaction();
        try {
            $a = $pdo->prepare('SELECT status FROM assets WHERE id = ? FOR UPDATE');
            $a->execute([$assetId]);
            $st = $a->fetchColumn();

            if (!$st || $st !== 'available') {
                throw new RuntimeException('Asset is not available.');
            }

            $s = $pdo->prepare('
                INSERT INTO asset_assignments(asset_id, employee_id, assigned_by, assigned_at, condition_out, notes)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $s->execute([$assetId, $employeeId, $uid, $assignedAt, $condOut, $notes]);

            $pdo->prepare("UPDATE assets SET status = 'assigned', updated_at = NOW() WHERE id = ?")
                ->execute([$assetId]);

            $pdo->commit();

            audit('assign', 'asset', $assetId, ['employee_id' => $employeeId]);
            flash('success', 'Asset assigned successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('danger', $e->getMessage());
        }

        redirect(url('assignments'));
    }

    /**
     * Process an employee offboarding batch return and deactivate employee (?page=clearance-batch-return).
     */
    public static function clearanceBatchReturn(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $pdo   = self::db();
        $uid   = self::userId();
        $empId = (int)($_POST['employee_id'] ?? 0);
        $notes = trim((string)($_POST['clearance_notes'] ?? ''));

        if ($empId <= 0) {
            flash('danger', 'Invalid employee specified for clearance.');
            redirect(url('employees'));
            return;
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT id, asset_id FROM asset_assignments WHERE employee_id = ? AND returned_at IS NULL FOR UPDATE');
            $stmt->execute([$empId]);
            $assignments = $stmt->fetchAll();

            foreach ($assignments as $asn) {
                $upAsn = $pdo->prepare('
                    UPDATE asset_assignments
                    SET returned_at = NOW(), condition_in = "good", return_notes = CONCAT("Employee clearance: ", ?), received_by = ?
                    WHERE id = ?
                ');
                $upAsn->execute([$notes !== '' ? $notes : 'Offboarding', $uid, $asn['id']]);

                $upAst = $pdo->prepare('UPDATE assets SET status = "available", updated_at = NOW() WHERE id = ?');
                $upAst->execute([$asn['asset_id']]);

                audit('clearance_return', 'asset', (int)$asn['asset_id'], ['employee_id' => $empId]);
            }

            $upEmp = $pdo->prepare('UPDATE employees SET status = "inactive", updated_at = NOW() WHERE id = ?');
            $upEmp->execute([$empId]);

            $pdo->commit();
            audit('employee_clearance_completed', 'employee', $empId, ['returned_count' => count($assignments)]);
            flash('success', 'Clearance complete: ' . count($assignments) . ' devices returned to stock pool.');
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

        $pdo       = self::db();
        $assets    = $pdo->query("SELECT id, asset_tag, name FROM assets WHERE status = 'available' ORDER BY asset_tag")->fetchAll();
        $employees = $pdo->query("SELECT id, name, employee_code FROM employees WHERE status = 'active' ORDER BY name")->fetchAll();
        $rows      = $pdo->query('
            SELECT aa.*, a.asset_tag, a.name AS asset_name, e.name AS employee, e.id AS employee_id
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN employees e ON e.id = aa.employee_id
            WHERE aa.returned_at IS NULL
            ORDER BY aa.assigned_at DESC
        ')->fetchAll();

        self::view('assignments/index', [
            'assets'    => $assets,
            'employees' => $employees,
            'rows'      => $rows,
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

        // If accessed from sidebar without ?id=X, render the IT Clearance Directory & Employee Selector
        if ($id <= 0) {
            $allEmployees = $pdo->query('
                SELECT e.id, e.employee_code, e.name, e.job_title, e.status,
                       d.name AS department_name, b.code AS branch_code,
                       (SELECT COUNT(*) FROM asset_assignments WHERE employee_id = e.id AND returned_at IS NULL) AS active_assets
                FROM employees e
                LEFT JOIN departments d ON d.id = e.department_id
                LEFT JOIN branches b ON b.id = e.branch_id
                ORDER BY active_assets DESC, e.name ASC
            ')->fetchAll();

            self::view('assignments/clearance_directory', [
                'allEmployees' => $allEmployees,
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
