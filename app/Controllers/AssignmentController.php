<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\AssignmentModel;
use App\Router;
use Throwable;

/**
 * AssignmentController
 *
 * Thin HTTP controller for corporate hardware custody assignments
 * and employee offboarding IT clearance workflows.
 */
final class AssignmentController extends BaseController
{
    /**
     * Check out / assign one or multiple available assets to an employee (?page=assign).
     */
    public static function assign(): void
    {
        self::requireAuth();

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $assignedAt = !empty($_POST['assigned_at']) ? (string)$_POST['assigned_at'] : date('Y-m-d');
        $condOut    = (string)($_POST['condition_out'] ?? 'good');
        $notes      = trim((string)($_POST['notes'] ?? '')) !== '' ? trim((string)$_POST['notes']) : null;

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

        try {
            $res = AssignmentModel::assignAssets(
                self::db(),
                $employeeId,
                $assetIds,
                $assignedAt,
                $condOut,
                $notes,
                self::userId()
            );

            foreach ($assetIds as $aid) {
                audit('assign', 'asset', $aid, ['employee_id' => $employeeId]);
            }

            $assignedTags = $res['assigned_tags'];
            $count        = count($assignedTags);
            $summary      = $count === 1
                ? "Asset {$assignedTags[0]} assigned to {$res['employee_name']}."
                : "{$count} assets (" . implode(', ', $assignedTags) . ") assigned to {$res['employee_name']}.";
            flash('success', $summary);
        } catch (Throwable $e) {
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

        $empId      = (int)($_POST['employee_id'] ?? 0);
        $notes      = trim((string)($_POST['clearance_notes'] ?? ''));
        $itemConds  = is_array($_POST['item_condition'] ?? null) ? $_POST['item_condition'] : [];
        $itemNotes  = is_array($_POST['item_notes'] ?? null) ? $_POST['item_notes'] : [];
        $deactivate = !isset($_POST['keep_employee_active']) || $_POST['keep_employee_active'] !== '1';

        if ($empId <= 0) {
            flash('danger', 'Invalid employee specified for clearance.');
            redirect(url('employees'));
            return;
        }

        try {
            $res = AssignmentModel::processClearanceBatchReturn(
                self::db(),
                $empId,
                $notes,
                $itemConds,
                $itemNotes,
                $deactivate,
                self::userId()
            );

            foreach ($res['item_audits'] as $itemAudit) {
                audit('clearance_return', 'asset', $itemAudit['asset_id'], [
                    'employee_id'  => $empId,
                    'condition_in' => $itemAudit['condition_in'],
                    'issue_note'   => $itemAudit['issue_note'],
                ]);
            }

            audit('employee_clearance_completed', 'employee', $empId, [
                'returned_count' => $res['returned_count'],
                'damaged_count'  => $res['damaged_count'],
            ]);

            if ($res['damaged_count'] > 0) {
                flash(
                    'warning',
                    'Clearance complete: ' . $res['returned_count'] . ' device(s) processed. '
                        . $res['damaged_count'] . ' damaged/faulty device(s) (' . implode(', ', $res['damaged_tags']) . ') moved to Maintenance for inspection.'
                );
            } else {
                flash('success', 'Clearance complete: ' . $res['returned_count'] . ' device(s) returned to available stock pool.');
            }
        } catch (Throwable $e) {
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

        $id   = (int)($_GET['id'] ?? 0);
        $data = AssignmentModel::getClearancePrintData(self::db(), $id);

        if ($data === null) {
            exit('Employee not found.');
        }

        $emp     = $data['emp'];
        $returns = $data['returns'];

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

        $preselectEmployeeId = (int)($_GET['employee_id'] ?? 0);
        $data                = AssignmentModel::getAssignmentsPageData(self::db(), $preselectEmployeeId);

        self::view('assignments/index', $data, 'Device Assignments');
    }

    /**
     * Render the Employee IT Clearance & Offboarding screen (?page=clearance or ?page=clearance&id=X).
     */
    public static function clearanceView(): void
    {
        self::requireAuth();

        $id  = (int)($_GET['id'] ?? 0);
        $pdo = self::db();

        if ($id <= 0) {
            $dirData = AssignmentModel::getClearanceDirectoryData($pdo, $_GET);
            self::view('assignments/clearance_directory', $dirData, 'IT Clearance & Offboarding');
            return;
        }

        $data = AssignmentModel::getEmployeeClearanceData($pdo, $id);

        if ($data === null) {
            http_response_code(404);
            Router::layout('Not Found', fn() => print('<div class="alert alert-danger">Employee profile not found.</div>'));
            return;
        }

        self::view('assignments/clearance', $data, 'IT Clearance: ' . $data['emp']['name']);
    }
}
