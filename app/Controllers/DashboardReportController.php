<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DashboardReportModel;
use App\Services\ManagementReportService;
use PDO;

/**
 * DashboardReportController
 *
 * Thin HTTP controller for executive metrics, filtered asset analytics, periodic management reports, and audit log inspection.
 */
final class DashboardReportController extends BaseController
{
    /**
     * Render the modernized Executive Dashboard overview (?page=dashboard).
     */
    public static function dashboard(): void
    {
        self::requireAuth();

        $data = DashboardReportModel::getDashboardData(self::db());

        self::view('dashboard/index', $data, 'Dashboard');
    }

    /**
     * Render filtered Asset Reports & Analytics (?page=reports).
     */
    public static function reports(): void
    {
        self::requireAuth();

        $pdo  = self::db();
        $data = DashboardReportModel::getReportsData($pdo, $_GET);

        $data['allModalAssets'] = $pdo->query('
            SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, a.serial_number, a.status,
                   b.code AS branch_code, c.name AS category_name
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
            LEFT JOIN asset_categories c ON c.id = a.category_id
            ORDER BY a.asset_tag ASC
        ')->fetchAll(PDO::FETCH_ASSOC);

        self::view('dashboard/reports', $data, 'Asset Reports & Analytics');
    }

    /**
     * Export Periodic Management Summary as CSV (?page=export-management-csv).
     */
    public static function exportManagementCsv(): never
    {
        self::requireAuth();
        audit('export_management_csv', 'reports', null, [
            'period'    => (string)($_GET['period'] ?? 'monthly'),
            'date_from' => (string)($_GET['date_from'] ?? ''),
            'date_to'   => (string)($_GET['date_to'] ?? ''),
        ]);
        ManagementReportService::exportCsv(self::db(), $_GET);
    }

    /**
     * Export Periodic Management Executive Summary as A4 PDF (?page=export-management-pdf).
     */
    public static function exportManagementPdf(): never
    {
        self::requireAuth();
        audit('export_management_pdf', 'reports', null, [
            'period'    => (string)($_GET['period'] ?? 'monthly'),
            'date_from' => (string)($_GET['date_from'] ?? ''),
            'date_to'   => (string)($_GET['date_to'] ?? ''),
        ]);
        ManagementReportService::exportPdf(self::db(), $_GET);
    }

    /**
     * Format JSON metadata into readable summary items & enrich IDs where possible.
     * Kept on controller for backwards-compatible calls from app/Views/dashboard/audit_logs.php.
     *
     * @param array<string, array<int, array<string, string>>> $entityMap
     * @return array<int, array{key: string, val: string}>
     */
    public static function formatAuditSummary(string $rawMeta, array $entityMap): array
    {
        if ($rawMeta === '' || $rawMeta === '[]' || $rawMeta === '{}') {
            return [];
        }

        $decoded = json_decode($rawMeta, true);
        if (!is_array($decoded)) {
            return [['key: ' => 'Note', 'val' => $rawMeta]];
        }

        $items = [];
        foreach ($decoded as $k => $v) {
            $label = ucwords(str_replace('_', ' ', (string)$k));
            if (is_array($v)) {
                $valStr = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($v)) {
                $valStr = $v ? 'Yes' : 'No';
            } elseif ($v === null || $v === '') {
                continue;
            } else {
                $valStr = (string)$v;
                if ($k === 'employee_id' && isset($entityMap['employee'][(int)$v])) {
                    $label  = 'Employee';
                    $valStr = $entityMap['employee'][(int)$v]['label'];
                } elseif ($k === 'asset_id' && isset($entityMap['asset'][(int)$v])) {
                    $label  = 'Asset';
                    $valStr = $entityMap['asset'][(int)$v]['label'];
                } elseif (($k === 'branch_id' || $k === 'to_branch_id' || $k === 'from_branch_id') && isset($entityMap['branch'][(int)$v])) {
                    $valStr = $entityMap['branch'][(int)$v]['label'];
                } elseif ($k === 'updated_by' && isset($entityMap['user'][(int)$v])) {
                    $valStr = $entityMap['user'][(int)$v]['label'];
                }
            }

            $items[] = ['key' => $label, 'val' => $valStr];
        }

        return $items;
    }

    /**
     * Export filtered Audit Logs as CSV (?page=export-audit-csv).
     */
    public static function exportAuditCsv(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $exportData = DashboardReportModel::getAuditLogsForExport(self::db(), $_GET);
        $rows       = $exportData['rows'];
        $qInfo      = $exportData['qInfo'];
        $entityMap  = $exportData['entityMap'];
        $typeCol    = $qInfo['typeCol'];
        $idCol      = $qInfo['idCol'];
        $metaCol    = $qInfo['metaCol'];

        audit('export_audit_csv', 'audit_logs', null, ['exported_rows' => count($rows)]);

        $filename = 'nsg_audit_trail_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Log ID',
            'Timestamp (' . tz_label() . ')',
            'Actor Name',
            'Actor Email',
            'Action',
            'Target Entity',
            'Target Record ID',
            'Resolved Target Details',
            'Event Summary',
            'Raw Metadata JSON',
            'IP Address',
        ]);

        foreach ($rows as $r) {
            $entType  = $typeCol ? strtolower(trim((string)($r[$typeCol] ?? ''))) : '';
            $entId    = ($idCol && isset($r[$idCol]) && $r[$idCol] !== null) ? (int)$r[$idCol] : null;
            $rawMeta  = $metaCol ? trim((string)($r[$metaCol] ?? '')) : '';
            $resolved = ($entType !== '' && $entId !== null && isset($entityMap[$entType][$entId]))
                ? $entityMap[$entType][$entId]['label']
                : ($entId !== null ? "#{$entId}" : '');

            $summaryParts = [];
            foreach (self::formatAuditSummary($rawMeta, $entityMap) as $item) {
                $summaryParts[] = $item['key'] . ': ' . $item['val'];
            }

            fputcsv($out, [
                $r['id'] ?? '',
                $r['created_at'] ?? '',
                $r['user_name'] ?? 'System',
                $r['user_email'] ?? '',
                $r['action'] ?? '',
                $entType,
                $entId ?? '',
                $resolved,
                implode(' | ', $summaryParts),
                $rawMeta,
                $r['ip_address'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Clear Audit Logs (?page=audit-logs-clear) — Restricted strictly to Super Admin.
     */
    public static function clearAuditLogs(): void
    {
        self::requireRoles(['Super Admin']);

        $scope  = trim((string)($_POST['clear_scope'] ?? 'all'));
        $uid    = self::userId();
        $result = DashboardReportModel::purgeAuditLogs(self::db(), $scope);

        audit('clear_audit_logs', 'audit_logs', null, [
            'scope'         => $result['scope_label'],
            'deleted_count' => $result['deleted'],
            'cleared_by'    => $uid,
        ]);

        if ($scope === 'older_90') {
            flash('success', "Purged {$result['deleted']} audit log entries older than 90 days.");
        } elseif ($scope === 'older_30') {
            flash('success', "Purged {$result['deleted']} audit log entries older than 30 days.");
        } else {
            flash('success', "All {$result['deleted']} historical audit log entries have been cleared.");
        }

        redirect(url('audit-logs'));
    }

    /**
     * Render the System Audit Trail (?page=audit-logs).
     */
    public static function auditLogsView(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $data                 = DashboardReportModel::getPaginatedAuditLogs(self::db(), $_GET, 25);
        $data['isSuperAdmin'] = (($_SESSION['user']['role'] ?? '') === 'Super Admin');

        self::view('dashboard/audit_logs', $data, 'System Audit Trail');
    }
}
