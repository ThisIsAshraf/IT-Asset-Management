<?php

namespace App;

use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;

final class Exports
{
    /**
     * Builds standard filter query and parameters from GET input.
     */
    public static function buildFilterQuery(): array
    {
        $where = ['1=1'];
        $params = [];

        $branchId = (int)($_GET['branch_id'] ?? 0);
        if ($branchId > 0) {
            $where[] = 'a.branch_id = ?';
            $params[] = $branchId;
        }

        $categoryId = (int)($_GET['category_id'] ?? 0);
        if ($categoryId > 0) {
            $where[] = 'a.category_id = ?';
            $params[] = $categoryId;
        }

        $status = trim($_GET['status'] ?? '');
        if ($status !== '' && in_array($status, ['available', 'assigned', 'maintenance', 'retired', 'missing'], true)) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }

        $search = trim($_GET['q'] ?? '');
        if ($search !== '') {
            $where[] = '(a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_number LIKE ? OR a.manufacturer LIKE ? OR a.model LIKE ? OR e.name LIKE ?)';
            $term = "%{$search}%";
            $params = array_merge($params, [$term, $term, $term, $term, $term, $term]);
        }

        $sql = "SELECT a.asset_tag, a.name, c.name AS category, b.code AS branch_code, b.name AS branch_name, 
                       a.manufacturer, a.model, a.serial_number, a.unit_cost, a.currency,
                       a.status, a.condition_status, e.name AS assigned_to, e.employee_code, a.created_at
                FROM assets a
                JOIN asset_categories c ON c.id = a.category_id
                JOIN branches b ON b.id = a.branch_id
                LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
                LEFT JOIN employees e ON e.id = aa.employee_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY a.id DESC";

        return [$sql, $params];
    }

    public static function csv(): never
    {
        [$sql, $params] = self::buildFilterQuery();
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nsg_asset_register_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM

        fputcsv($out, [
            'Asset Tag',
            'Device Name',
            'Category',
            'Branch Code',
            'Branch Name',
            'Manufacturer',
            'Model',
            'Serial Number',
            'Unit Cost',
            'Currency',
            'Status',
            'Condition',
            'Assigned Employee',
            'Employee Code',
            'Registered Date'
        ]);

        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, [
                $r['asset_tag'],
                $r['name'],
                $r['category'],
                $r['branch_code'],
                $r['branch_name'],
                $r['manufacturer'] ?? '',
                $r['model'] ?? '',
                $r['serial_number'] ?? '',
                $r['unit_cost'] !== null ? number_format((float)$r['unit_cost'], 2, '.', '') : '',
                $r['currency'] ?? 'USD',
                ucfirst($r['status']),
                ucfirst($r['condition_status']),
                $r['assigned_to'] ?? 'Unassigned',
                $r['employee_code'] ?? '',
                $r['created_at']
            ]);
        }

        fclose($out);
        exit;
    }

    public static function pdf(): never
    {
        [$sql, $params] = self::buildFilterQuery();
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
                    font-size: 9px;
                    color: #222;
                    margin: 15px;
                }

                .header {
                    border-bottom: 2px solid #0d6efd;
                    padding-bottom: 8px;
                    margin-bottom: 12px;
                }

                .title {
                    font-size: 16px;
                    font-weight: bold;
                    color: #111;
                }

                .meta {
                    font-size: 8px;
                    color: #666;
                    margin-top: 3px;
                }

                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 5px;
                }

                th {
                    background-color: #f1f3f5;
                    color: #333;
                    text-align: left;
                    padding: 5px 4px;
                    border: 1px solid #dee2e6;
                    font-size: 8.5px;
                }

                td {
                    padding: 4.5px 4px;
                    border: 1px solid #dee2e6;
                    vertical-align: middle;
                }

                tr:nth-child(even) {
                    background-color: #fafbfc;
                }

                .tag {
                    font-family: "Courier New", Courier, monospace;
                    font-weight: bold;
                }

                .badge {
                    padding: 2px 4px;
                    font-size: 7.5px;
                    border-radius: 3px;
                    font-weight: bold;
                }

                .badge-avail {
                    background-color: #d1e7dd;
                    color: #0f5132;
                }

                .badge-assign {
                    background-color: #cfe2ff;
                    color: #084298;
                }

                .badge-maint {
                    background-color: #fff3cd;
                    color: #664d03;
                }

                .badge-other {
                    background-color: #e2e3e5;
                    color: #41464b;
                }
            </style>
        </head>

        <body>
            <div class="header">
                <div class="title">NOOR STAFFING GROUP — IT ASSET REGISTER</div>
                <div class="meta">Exported on <?= date('Y-m-d H:i:s') ?> UTC | Total Records: <?= count($rows) ?></div>
            </div>
            <table>
                <thead>
                    <tr>
                        <th style="width: 13%;">Asset Tag</th>
                        <th style="width: 20%;">Device Name</th>
                        <th style="width: 10%;">Category</th>
                        <th style="width: 6%;">Branch</th>
                        <th style="width: 15%;">Serial Number</th>
                        <th style="width: 18%;">Assigned To</th>
                        <th style="width: 8%;">Cost</th>
                        <th style="width: 10%;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 15px; color: #777;">No records match the requested filter criteria.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="tag"><?= htmlspecialchars($r['asset_tag']) ?></td>
                            <td><?= htmlspecialchars($r['name']) ?></td>
                            <td><?= htmlspecialchars($r['category']) ?></td>
                            <td><?= htmlspecialchars($r['branch_code']) ?></td>
                            <td><?= htmlspecialchars($r['serial_number'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($r['assigned_to'] ?? 'In Stock') ?></td>
                            <td><?= $r['unit_cost'] ? htmlspecialchars($r['currency'] . ' ' . number_format((float)$r['unit_cost'], 2)) : '—' ?></td>
                            <td>
                                <?php
                                $stClass = match ($r['status']) {
                                    'available' => 'badge-avail',
                                    'assigned' => 'badge-assign',
                                    'maintenance' => 'badge-maint',
                                    default => 'badge-other'
                                };
                                ?>
                                <span class="badge <?= $stClass ?>"><?= strtoupper(htmlspecialchars($r['status'])) ?></span>
                            </td>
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
        $dompdf->stream('nsg_asset_report_' . date('Ymd_His') . '.pdf', ['Attachment' => 1]);
        exit;
    }
}
