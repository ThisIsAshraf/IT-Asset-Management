<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;

use App\Controllers\SettingsController;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

final class ImportService
{
    /**
     * Download a ready-to-use sample CSV template for bulk imports.
     */
    public static function downloadTemplate(): never
    {
        $baseCurrency = SettingsController::getBaseCurrency();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="nsg_asset_import_template.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

        // Headers (12 Columns)
        fputcsv($out, [
            'Asset Name',
            'Branch Code',
            'Category Code',
            'Manufacturer',
            'Model',
            'Serial Number',
            'Unit Cost',
            'Currency',
            'Condition',
            'Employee Code',
            'Notes',
            'Previous Asset Tag',
        ]);

        // Sample rows
        fputcsv($out, [
            'Dell Latitude 5450',
            'DHK',
            '1',
            'Dell',
            'Latitude 5450',
            '5CD98231AA',
            '1100.00',
            $baseCurrency,
            'good',
            'NSG-EMP-101',
            'Standard issue engineering laptop',
            'NSG-OLD-001',
        ]);
        fputcsv($out, [
            'Dell UltraSharp 27 Monitor',
            'NYC',
            '2',
            'Dell',
            'U2723QE',
            'CN099881BB',
            '520.00',
            $baseCurrency,
            'new',
            '',
            'Unassigned floor stock',
            '',
        ]);

        fclose($out);
        exit;
    }

    /**
     * Process an uploaded spreadsheet file (.xlsx, .xls, .csv).
     */
    public static function import(array $file, int $userId): array
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Please choose a valid spreadsheet file to upload.');
        }

        try {
            $spreadsheet = IOFactory::load($file['tmp_name']);
        } catch (Throwable $e) {
            throw new RuntimeException('Unable to read spreadsheet: ' . $e->getMessage());
        }

        $sheet = $spreadsheet->getActiveSheet();
        $rows  = $sheet->toArray(null, true, true, false);

        if (count($rows) < 2) {
            throw new RuntimeException('The spreadsheet is empty or missing data rows.');
        }

        $pdo          = Database::pdo();
        $baseCurrency = SettingsController::getBaseCurrency();

        // Preload active branches by uppercase code
        $branches = [];
        foreach ($pdo->query('SELECT id, code FROM branches WHERE is_active = 1')->fetchAll() as $b) {
            $branches[strtoupper($b['code'])] = (int)$b['id'];
        }

        // Preload active categories by code (0-9)
        $categories = [];
        foreach ($pdo->query('SELECT id, code FROM asset_categories WHERE is_active = 1')->fetchAll() as $c) {
            $categories[(int)$c['code']] = (int)$c['id'];
        }

        // Preload employees by uppercase employee_code
        $employees = [];
        foreach ($pdo->query('SELECT id, employee_code FROM employees WHERE status = "active"')->fetchAll() as $e) {
            $employees[strtoupper(trim($e['employee_code']))] = (int)$e['id'];
        }

        $imported = 0;
        $skipped  = 0;
        $errors   = [];

        // Skip header row ($index = 0)
        for ($i = 1; $i < count($rows); $i++) {
            $row    = $rows[$i];
            $rowNum = $i + 1;

            $name       = trim((string)($row[0] ?? ''));
            $branchCode = strtoupper(trim((string)($row[1] ?? '')));
            $catCodeRaw = trim((string)($row[2] ?? ''));
            $catCode    = ($catCodeRaw !== '') ? (int)$catCodeRaw : -1;
            $mfg        = trim((string)($row[3] ?? '')) ?: null;
            $model      = trim((string)($row[4] ?? '')) ?: null;
            $serial     = trim((string)($row[5] ?? '')) ?: null;
            $cost       = is_numeric($row[6] ?? null) ? (float)$row[6] : null;
            $currency   = strtoupper(trim((string)($row[7] ?? $baseCurrency))) ?: $baseCurrency;
            $condRaw    = strtolower(trim((string)($row[8] ?? 'good')));
            $condition  = in_array($condRaw, ['new', 'good', 'fair', 'damaged'], true) ? $condRaw : 'good';
            $empCode    = strtoupper(trim((string)($row[9] ?? '')));
            $notes      = trim((string)($row[10] ?? '')) ?: null;
            $prevTag    = trim((string)($row[11] ?? '')) ?: null;

            // Basic validation
            if ($name === '' && $branchCode === '') {
                continue;
            }

            if ($name === '') {
                $errors[] = "Row {$rowNum}: Asset Name is missing.";
                $skipped++;
                continue;
            }

            if (!isset($branches[$branchCode])) {
                $errors[] = "Row {$rowNum}: Branch code '{$branchCode}' not found or inactive.";
                $skipped++;
                continue;
            }

            if (!isset($categories[$catCode])) {
                $errors[] = "Row {$rowNum}: Category code '{$catCodeRaw}' not found or inactive.";
                $skipped++;
                continue;
            }

            $branchId   = $branches[$branchCode];
            $categoryId = $categories[$catCode];

            // Prevent duplicate serial numbers if provided
            if ($serial !== null) {
                $dupCheck = $pdo->prepare('SELECT asset_tag FROM assets WHERE serial_number = ? LIMIT 1');
                $dupCheck->execute([$serial]);
                $existingTag = $dupCheck->fetchColumn();
                if ($existingTag) {
                    $errors[] = "Row {$rowNum}: Serial number '{$serial}' is already assigned to asset [{$existingTag}].";
                    $skipped++;
                    continue;
                }
            }

            // Target employee check
            $employeeId = null;
            if ($empCode !== '') {
                if (isset($employees[$empCode])) {
                    $employeeId = $employees[$empCode];
                } else {
                    $errors[] = "Row {$rowNum}: Employee code '{$empCode}' does not exist or is inactive (Asset registered as in-stock).";
                }
            }

            // Create asset and generate transactional ID
            try {
                $tag    = AssetService::nextAssetTag($pdo, $branchId, $categoryId);
                $status = ($employeeId !== null) ? 'assigned' : 'available';

                $insStmt = $pdo->prepare('INSERT INTO assets(
                    asset_tag, previous_asset_tag, name, branch_id, category_id, unit_cost, currency,
                    manufacturer, model, serial_number, status, condition_status,
                    notes, created_by, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');

                $insStmt->execute([
                    $tag,
                    $prevTag,
                    $name,
                    $branchId,
                    $categoryId,
                    $cost,
                    $currency,
                    $mfg,
                    $model,
                    $serial,
                    $status,
                    $condition,
                    $notes,
                    $userId,
                ]);

                $assetId = (int)$pdo->lastInsertId();

                // If assigned directly upon import
                if ($employeeId !== null) {
                    $assignStmt = $pdo->prepare('INSERT INTO asset_assignments(
                        asset_id, employee_id, assigned_by, assigned_at, condition_out, notes
                    ) VALUES (?, ?, ?, CURDATE(), ?, ?)');
                    $assignStmt->execute([
                        $assetId,
                        $employeeId,
                        $userId,
                        $condition,
                        'Auto-assigned via Excel bulk import',
                    ]);
                }

                audit('bulk_import_row', 'asset', $assetId, [
                    'asset_tag'          => $tag,
                    'previous_asset_tag' => $prevTag,
                    'row'                => $rowNum,
                ]);

                $imported++;
            } catch (Throwable $e) {
                $errors[] = "Row {$rowNum}: " . $e->getMessage();
                $skipped++;
            }
        }

        audit('bulk_import_completed', 'import', null, [
            'imported_count' => $imported,
            'skipped_count'  => $skipped,
        ]);

        return [
            'imported' => $imported,
            'skipped'  => $skipped,
            'errors'   => $errors,
        ];
    }
}
