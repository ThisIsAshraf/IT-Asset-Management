<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use App\Database;
use App\Models\OrganizationModel;
use PDO;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

final class OnboardingImportService
{
    /**
     * Column schema definition for the 24-column Unified Staff + Assigned Asset template.
     *
     * @return array<int, array{header: string, req: string, rule: string}>
     */
    public static function columnDefinitions(): array
    {
        return [
            ['header' => 'Employee Code [OPTIONAL]',               'req' => 'optional',    'rule' => 'Auto-generates {PREFIX}-BRANCH-DEPT-001 if blank'],
            ['header' => 'Employee Full Name [CONDITIONAL]',       'req' => 'conditional', 'rule' => 'Required when creating a new employee'],
            ['header' => 'Employee Email [OPTIONAL]',              'req' => 'optional',    'rule' => 'Matches existing employee across multiple rows'],
            ['header' => 'Phone [OPTIONAL]',                       'req' => 'optional',    'rule' => 'Contact number'],
            ['header' => 'Job Title [OPTIONAL]',                   'req' => 'optional',    'rule' => 'Designation / Role title'],
            ['header' => 'Department Name [OPTIONAL]',             'req' => 'optional',    'rule' => 'Auto-created if department does not exist'],
            ['header' => 'Work Mode [OPTIONAL]',                   'req' => 'optional',    'rule' => 'onsite, wfh, or hybrid (defaults to onsite)'],
            ['header' => 'Is Manager [OPTIONAL]',                  'req' => 'optional',    'rule' => 'yes or no (defaults to no)'],
            ['header' => 'Manager Email or Code [OPTIONAL]',       'req' => 'optional',    'rule' => 'Links reporting manager after rows load'],
            ['header' => 'Branch Code [MANDATORY]',                'req' => 'mandatory',   'rule' => 'Required on every row (e.g. DHK, NYC)'],
            ['header' => 'Category Code or Name [CONDITIONAL]',    'req' => 'conditional', 'rule' => 'Required when Asset Name is provided'],
            ['header' => 'Asset Name [OPTIONAL]',                  'req' => 'optional',    'rule' => 'Leave blank to import employee record only'],
            ['header' => 'Manufacturer [OPTIONAL]',                'req' => 'optional',    'rule' => 'e.g. Dell, Lenovo, Apple, HP'],
            ['header' => 'Model [OPTIONAL]',                       'req' => 'optional',    'rule' => 'e.g. Latitude 5450, ThinkPad T14'],
            ['header' => 'Serial Number [OPTIONAL]',               'req' => 'optional',    'rule' => 'Checked for duplicates across existing assets'],
            ['header' => 'Legacy / Previous Asset Tag [OPTIONAL]', 'req' => 'optional',    'rule' => 'Old spreadsheet / sticker asset ID'],
            ['header' => 'PO / Invoice Number [OPTIONAL]',         'req' => 'optional',    'rule' => 'Links to existing PO in Procurement & POs'],
            ['header' => 'Unit Cost [OPTIONAL]',                   'req' => 'optional',    'rule' => 'Numeric purchase cost (e.g. 1150.00)'],
            ['header' => 'Currency [OPTIONAL]',                    'req' => 'optional',    'rule' => '3-letter code; defaults to Branch currency'],
            ['header' => 'Condition [OPTIONAL]',                   'req' => 'optional',    'rule' => 'new, good, fair, or damaged (default: good)'],
            ['header' => 'Lifespan Months [OPTIONAL]',             'req' => 'optional',    'rule' => '1–360 months; blank uses category default'],
            ['header' => 'Assigned Date [OPTIONAL]',               'req' => 'optional',    'rule' => 'YYYY-MM-DD (defaults to today)'],
            ['header' => 'Warranty Expiry Date [OPTIONAL]',        'req' => 'optional',    'rule' => 'YYYY-MM-DD (creates warranty policy if set)'],
            ['header' => 'Notes [OPTIONAL]',                       'req' => 'optional',    'rule' => 'Asset or onboarding remarks'],
        ];
    }

    /**
     * Download a color-coded Excel (.xlsx) template with Mandatory/Conditional/Optional headers
     * plus a second Reference sheet listing live Branches & Categories.
     */
    public static function downloadTemplate(): never
    {
        $pdo          = Database::pdo();
        $prefix       = SettingsController::getIdPrefix();
        $baseCurrency = SettingsController::getBaseCurrency();
        $safePrefix   = strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', $prefix) ?: 'nsg');
        $filename     = $safePrefix . '_onboarding_import_template.xlsx';

        $branches   = $pdo->query('SELECT code, name, currency_code FROM branches WHERE is_active = 1 ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);
        $categories = $pdo->query('SELECT code, name FROM asset_categories WHERE is_active = 1 ORDER BY code ASC')->fetchAll(PDO::FETCH_ASSOC);

        $firstBranchCode = $branches[0]['code'] ?? 'DHK';
        $secondBranch    = $branches[1]['code'] ?? $firstBranchCode;

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Onboarding Import Data');

        $cols = self::columnDefinitions();
        foreach ($cols as $idx => $col) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $cellCoord = $colLetter . '1';
            $sheet->setCellValue($cellCoord, $col['header']);

            $fillColor = match ($col['req']) {
                'mandatory'   => 'B91C1C', // Crimson Red
                'conditional' => 'B45309', // Deep Amber
                default       => '1E293B', // Slate Navy
            };

            $sheet->getStyle($cellCoord)->applyFromArray([
                'font' => [
                    'bold'  => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size'  => 10,
                ],
                'fill' => [
                    'fillType'   => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $fillColor],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical'   => Alignment::VERTICAL_CENTER,
                    'wrapText'   => true,
                ],
            ]);
            $sheet->getColumnDimension($colLetter)->setWidth(max(18, min(32, strlen($col['header']) + 3)));
        }
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->freezePane('A2');

        // Sample Row 1: New employee + Laptop with PO, Historical Assigned Date & Warranty
        $sheet->fromArray([
            '',
            'Alex Morgan',
            'alex.morgan@company.com',
            '+1 555-0101',
            'Senior Software Engineer',
            'Products Development',
            'hybrid',
            'no',
            '',
            $firstBranchCode,
            'Laptop',
            'Dell Latitude 5450',
            'Dell',
            'Latitude 5450',
            '5CD98231AA',
            'OLD-LAP-001',
            '',
            '1150.00',
            $baseCurrency,
            'new',
            '36',
            '2026-01-15',
            '2029-01-14',
            'Onboarding kit - primary laptop',
        ], null, 'A2');

        // Sample Row 2: Same employee + Second assigned asset (Monitor)
        $sheet->fromArray([
            '',
            'Alex Morgan',
            'alex.morgan@company.com',
            '+1 555-0101',
            'Senior Software Engineer',
            'Products Development',
            'hybrid',
            'no',
            '',
            $firstBranchCode,
            '2',
            'Dell UltraSharp 27 Monitor',
            'Dell',
            'U2723QE',
            'CN099881BB',
            'OLD-MON-014',
            '',
            '480.00',
            $baseCurrency,
            'good',
            '',
            '2026-01-15',
            '',
            'Onboarding kit - external monitor',
        ], null, 'A3');

        // Sample Row 3: Employee only (no asset assigned yet)
        $sheet->fromArray([
            '',
            'Taylor Reed',
            'taylor.reed@company.com',
            '+1 555-0102',
            'HR Coordinator',
            'HR',
            'onsite',
            'yes',
            '',
            $secondBranch,
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            'Directory profile only (no asset yet)',
        ], null, 'A4');

        // Tab 2: Live Reference & Legend
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Reference & Rules');
        $refSheet->setCellValue('A1', 'Color Legend');
        $refSheet->setCellValue('B1', 'Meaning');
        $refSheet->getStyle('A1:B1')->getFont()->setBold(true);

        $refSheet->setCellValue('A2', '[MANDATORY] (Red Header)');
        $refSheet->setCellValue('B2', 'Must be filled on every row (Branch Code).');
        $refSheet->setCellValue('A3', '[CONDITIONAL] (Amber Header)');
        $refSheet->setCellValue('B3', 'Employee Full Name is required when creating a new employee; Category is required when Asset Name is filled.');
        $refSheet->setCellValue('A4', '[OPTIONAL] (Dark Slate Header)');
        $refSheet->setCellValue('B4', 'Leave blank to use system defaults or auto-generated IDs.');

        $refSheet->setCellValue('A6', 'Column Name');
        $refSheet->setCellValue('B6', 'Requirement');
        $refSheet->setCellValue('C6', 'Validation & Formatting Rule');
        $refSheet->getStyle('A6:C6')->getFont()->setBold(true);

        $rIdx = 7;
        foreach ($cols as $col) {
            $refSheet->setCellValue('A' . $rIdx, $col['header']);
            $refSheet->setCellValue('B' . $rIdx, strtoupper($col['req']));
            $refSheet->setCellValue('C' . $rIdx, $col['rule']);
            $rIdx++;
        }

        $refSheet->setCellValue('E1', 'Active Branch Code');
        $refSheet->setCellValue('F1', 'Branch Name');
        $refSheet->setCellValue('G1', 'Default Currency');
        $refSheet->getStyle('E1:G1')->getFont()->setBold(true);
        $bRow = 2;
        foreach ($branches as $b) {
            $refSheet->setCellValue('E' . $bRow, $b['code']);
            $refSheet->setCellValue('F' . $bRow, $b['name']);
            $refSheet->setCellValue('G' . $bRow, $b['currency_code'] ?? $baseCurrency);
            $bRow++;
        }

        $refSheet->setCellValue('I1', 'Category Code');
        $refSheet->setCellValue('J1', 'Category Name');
        $refSheet->getStyle('I1:J1')->getFont()->setBold(true);
        $cRow = 2;
        foreach ($categories as $c) {
            $refSheet->setCellValue('I' . $cRow, (int)$c['code']);
            $refSheet->setCellValue('J' . $cRow, $c['name']);
            $cRow++;
        }

        foreach (['A', 'B', 'C', 'E', 'F', 'G', 'I', 'J'] as $colL) {
            $refSheet->getColumnDimension($colL)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Parse and validate a YYYY-MM-DD date string (or Excel serial date), returning null if empty/invalid.
     */
    private static function parseIsoDate(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_numeric($raw) && (float)$raw > 20000) {
            try {
                $dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$raw);
                return $dt->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }
        $str = trim((string)$raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            [$y, $m, $d] = array_map('intval', explode('-', $str));
            return checkdate($m, $d, $y) ? $str : null;
        }
        $ts = strtotime($str);
        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    /**
     * Generate a sequential Employee ID respecting the Admin Panel configured prefix.
     */
    private static function nextEmployeeCode(PDO $pdo, ?int $branchId, ?int $departmentId, array &$reservedCodes = []): string
    {
        $orgPrefix  = SettingsController::getIdPrefix();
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
            $deptCode  = OrganizationModel::buildDepartmentCode($foundDept);
        }

        $prefix = "{$orgPrefix}-{$branchCode}-{$deptCode}-";

        $seqStmt = $pdo->prepare('SELECT employee_code FROM employees WHERE employee_code LIKE ?');
        $seqStmt->execute([$prefix . '%']);
        $existingCodes = $seqStmt->fetchAll(PDO::FETCH_COLUMN);

        $maxSeq = 0;
        foreach (array_merge($existingCodes, array_keys($reservedCodes)) as $existing) {
            $eStr = (string)$existing;
            if (str_starts_with($eStr, $prefix)) {
                $suffix = substr($eStr, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $num = (int)$suffix;
                    if ($num > $maxSeq) {
                        $maxSeq = $num;
                    }
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        do {
            $candidate = $prefix . str_pad((string)$nextSeq, 3, '0', STR_PAD_LEFT);
            if (!isset($reservedCodes[$candidate])) {
                $chk = $pdo->prepare('SELECT 1 FROM employees WHERE employee_code = ? LIMIT 1');
                $chk->execute([$candidate]);
                if (!$chk->fetchColumn()) {
                    $reservedCodes[$candidate] = true;
                    return $candidate;
                }
            }
            $nextSeq++;
        } while (true);
    }

    /**
     * Process (or Dry-Run Validate) combined Employee + Assigned Asset spreadsheet (.xlsx, .xls, .csv).
     *
     * @return array{
     *   mode: string,
     *   dry_run: bool,
     *   employees_created: int,
     *   employees_updated: int,
     *   assets_created: int,
     *   assignments_created: int,
     *   warranties_created: int,
     *   skipped: int,
     *   records: array<int, array<string, string>>,
     *   errors: array<int, string>
     * }
     */
    public static function import(array $file, int $userId, bool $dryRun = false): array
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
        foreach ($pdo->query('SELECT id, code, currency_code FROM branches WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $branches[strtoupper(trim((string)$b['code']))] = [
                'id'       => (int)$b['id'],
                'currency' => strtoupper(trim((string)($b['currency_code'] ?? $baseCurrency))) ?: $baseCurrency,
            ];
        }

        // Preload active categories by code AND lowercase name
        $categoriesByCode = [];
        $categoriesByName = [];
        foreach ($pdo->query('SELECT id, code, name FROM asset_categories WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $cid                                                    = (int)$c['id'];
            $categoriesByCode[(string)((int)$c['code'])]            = $cid;
            $categoriesByName[strtolower(trim((string)$c['name']))] = $cid;
        }

        // Preload departments by lowercase name
        $deptMap = [];
        foreach ($pdo->query('SELECT id, name FROM departments')->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $deptMap[strtolower(trim((string)$d['name']))] = (int)$d['id'];
        }

        // Preload Purchase Orders by uppercase PO number
        $poMap = [];
        foreach ($pdo->query('SELECT id, po_number FROM purchases WHERE po_number IS NOT NULL AND po_number <> ""')->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $poMap[strtoupper(trim((string)$p['po_number']))] = (int)$p['id'];
        }

        // Preload existing employees by uppercase code, lowercase email, and lowercase name+branch
        $empByCode       = [];
        $empByEmail      = [];
        $empByNameBranch = [];
        foreach ($pdo->query('SELECT id, employee_code, email, name, branch_id FROM employees')->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $eid     = (int)$e['id'];
            $ec      = strtoupper(trim((string)$e['employee_code']));
            $eName   = (string)$e['name'];
            $bId     = (int)($e['branch_id'] ?? 0);
            $empMeta = ['id' => $eid, 'code' => $ec, 'name' => $eName];

            if ($ec !== '') {
                $empByCode[$ec] = $empMeta;
            }
            $em = strtolower(trim((string)($e['email'] ?? '')));
            if ($em !== '') {
                $empByEmail[$em] = $empMeta;
            }
            $nbKey = strtolower(trim($eName)) . '|' . $bId;
            if ($eName !== '' && !isset($empByNameBranch[$nbKey])) {
                $empByNameBranch[$nbKey] = $empMeta;
            }
        }

        $employeesCreated   = 0;
        $employeesUpdated   = 0;
        $assetsCreated      = 0;
        $assignmentsCreated = 0;
        $warrantiesCreated  = 0;
        $skipped            = 0;
        $errors             = [];
        $records            = [];
        $deferredManagers   = [];
        $seenEmployeeKeys   = [];
        $reservedEmpCodes   = [];
        $seenSerialsInBatch = [];
        $virtualEmpCounter  = -1;

        for ($i = 1; $i < count($rows); $i++) {
            $row    = $rows[$i];
            $rowNum = $i + 1;

            $empCodeInput = strtoupper(trim((string)($row[0] ?? '')));
            $empName      = trim((string)($row[1] ?? ''));
            $empEmail     = strtolower(trim((string)($row[2] ?? '')));
            $empPhone     = trim((string)($row[3] ?? ''));
            $jobTitle     = trim((string)($row[4] ?? ''));
            $deptName     = trim((string)($row[5] ?? ''));
            $rawWorkMode  = strtolower(trim((string)($row[6] ?? '')));
            $rawIsMgr     = strtolower(trim((string)($row[7] ?? '')));
            $managerRef   = trim((string)($row[8] ?? ''));
            $branchCode   = strtoupper(trim((string)($row[9] ?? '')));
            $catRaw       = trim((string)($row[10] ?? ''));
            $assetName    = trim((string)($row[11] ?? ''));
            $mfg          = trim((string)($row[12] ?? '')) ?: null;
            $model        = trim((string)($row[13] ?? '')) ?: null;
            $serial       = trim((string)($row[14] ?? '')) ?: null;
            $prevTag      = trim((string)($row[15] ?? '')) ?: null;
            $poNumberRaw  = strtoupper(trim((string)($row[16] ?? '')));
            $cost         = (isset($row[17]) && $row[17] !== '' && is_numeric($row[17])) ? (float)$row[17] : null;
            $currencyRaw  = strtoupper(trim((string)($row[18] ?? '')));
            $condRaw      = strtolower(trim((string)($row[19] ?? 'good')));
            $lifespanRaw  = trim((string)($row[20] ?? ''));
            $assignedDate = self::parseIsoDate($row[21] ?? null);
            $warrantyExp  = self::parseIsoDate($row[22] ?? null);
            $notes        = trim((string)($row[23] ?? '')) ?: null;

            // Skip completely blank rows
            if ($empCodeInput === '' && $empName === '' && $empEmail === '' && $assetName === '' && $branchCode === '') {
                continue;
            }

            if ($branchCode === '' || !isset($branches[$branchCode])) {
                $errors[] = "Row {$rowNum}: [MANDATORY] Branch Code '{$branchCode}' is missing or inactive.";
                $skipped++;
                continue;
            }

            if (($row[21] ?? '') !== '' && $assignedDate === null) {
                $errors[] = "Row {$rowNum}: Invalid Assigned Date '{$row[21]}' (expected YYYY-MM-DD).";
                $skipped++;
                continue;
            }

            if (($row[22] ?? '') !== '' && $warrantyExp === null) {
                $errors[] = "Row {$rowNum}: Invalid Warranty Expiry Date '{$row[22]}' (expected YYYY-MM-DD).";
                $skipped++;
                continue;
            }

            $branchId         = $branches[$branchCode]['id'];
            $branchCurrency   = $branches[$branchCode]['currency'];
            $currency         = $currencyRaw !== '' ? $currencyRaw : ($branchCurrency ?: $baseCurrency);
            $condition        = in_array($condRaw, ['new', 'good', 'fair', 'damaged'], true) ? $condRaw : 'good';
            $usefulLifeMonths = ($lifespanRaw !== '' && ctype_digit($lifespanRaw) && (int)$lifespanRaw > 0)
                ? max(1, min(360, (int)$lifespanRaw))
                : null;

            $purchaseId = null;
            if ($poNumberRaw !== '') {
                if (isset($poMap[$poNumberRaw])) {
                    $purchaseId = $poMap[$poNumberRaw];
                } else {
                    $errors[] = "Row {$rowNum}: PO / Invoice '{$poNumberRaw}' not found in Procurement & POs (asset imported without PO link).";
                }
            }

            $workMode = match (true) {
                in_array($rawWorkMode, ['wfh', 'work from home', 'remote', 'home'], true) => 'wfh',
                $rawWorkMode === 'hybrid' => 'hybrid',
                default => 'onsite',
            };
            $isManager = in_array($rawIsMgr, ['1', 'yes', 'true', 'y', 'manager'], true) ? 1 : 0;

            // Resolve or auto-create Department
            $deptId = null;
            if ($deptName !== '') {
                $dKey = strtolower($deptName);
                if (isset($deptMap[$dKey])) {
                    $deptId = $deptMap[$dKey];
                } elseif (!$dryRun) {
                    $insDept = $pdo->prepare('INSERT INTO departments (name, is_active) VALUES (?, 1)');
                    $insDept->execute([$deptName]);
                    $deptId         = (int)$pdo->lastInsertId();
                    $deptMap[$dKey] = $deptId;
                } else {
                    $deptId         = 0;
                    $deptMap[$dKey] = 0;
                }
            }

            // 1. Resolve, Create, or Update Employee
            $employeeId       = null;
            $resolvedEmpCode  = '—';
            $resolvedEmpLabel = 'Unassigned (In Stock)';
            $empAction        = 'None';

            if ($empCodeInput !== '' || $empName !== '' || $empEmail !== '') {
                $nbLookupKey = strtolower($empName) . '|' . $branchId;
                $matchedEmp  = null;

                if ($empCodeInput !== '' && isset($empByCode[$empCodeInput])) {
                    $matchedEmp = $empByCode[$empCodeInput];
                } elseif ($empEmail !== '' && isset($empByEmail[$empEmail])) {
                    $matchedEmp = $empByEmail[$empEmail];
                } elseif ($empName !== '' && isset($empByNameBranch[$nbLookupKey])) {
                    $matchedEmp = $empByNameBranch[$nbLookupKey];
                }

                if ($matchedEmp !== null) {
                    $employeeId       = $matchedEmp['id'];
                    $resolvedEmpCode  = $matchedEmp['code'];
                    $resolvedEmpLabel = ($empName !== '' ? $empName : $matchedEmp['name']) . " ({$resolvedEmpCode})";
                    $seenKey          = 'emp_' . $employeeId;

                    if (!isset($seenEmployeeKeys[$seenKey])) {
                        if (!$dryRun && $employeeId > 0) {
                            $updEmp = $pdo->prepare('
                                UPDATE employees
                                SET name = COALESCE(NULLIF(?, ""), name),
                                    email = COALESCE(NULLIF(?, ""), email),
                                    phone = COALESCE(NULLIF(?, ""), phone),
                                    job_title = COALESCE(NULLIF(?, ""), job_title),
                                    branch_id = ?,
                                    department_id = COALESCE(?, department_id),
                                    work_mode = COALESCE(NULLIF(?, ""), work_mode),
                                    is_manager = GREATEST(is_manager, ?),
                                    status = "active",
                                    updated_at = NOW()
                                WHERE id = ?
                            ');
                            $updEmp->execute([
                                $empName,
                                $empEmail,
                                $empPhone,
                                $jobTitle,
                                $branchId,
                                ($deptId !== null && $deptId > 0) ? $deptId : null,
                                $rawWorkMode !== '' ? $workMode : '',
                                $isManager,
                                $employeeId,
                            ]);
                        }
                        $employeesUpdated++;
                        $seenEmployeeKeys[$seenKey] = true;
                        $empAction                  = $dryRun ? 'Would Update' : 'Updated';
                    } else {
                        $empAction = 'Matched';
                    }
                } else {
                    if ($empName === '') {
                        $errors[] = "Row {$rowNum}: [CONDITIONAL] Employee Full Name is required when creating a new employee.";
                        $skipped++;
                        continue;
                    }

                    $newEmpCode = $empCodeInput !== '' ? $empCodeInput : self::nextEmployeeCode($pdo, $branchId, $deptId, $reservedEmpCodes);

                    if (!$dryRun) {
                        $insEmp = $pdo->prepare('
                            INSERT INTO employees (
                                employee_code, name, email, phone, department_id, branch_id,
                                work_mode, job_title, is_manager, status, created_at, updated_at
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "active", NOW(), NOW())
                        ');
                        $insEmp->execute([
                            $newEmpCode,
                            $empName,
                            $empEmail !== '' ? $empEmail : null,
                            $empPhone !== '' ? $empPhone : null,
                            ($deptId !== null && $deptId > 0) ? $deptId : null,
                            $branchId,
                            $workMode,
                            $jobTitle !== '' ? $jobTitle : null,
                            $isManager,
                        ]);
                        $employeeId = (int)$pdo->lastInsertId();

                        audit('create', 'employee', $employeeId, [
                            'employee_code' => $newEmpCode,
                            'name'          => $empName,
                            'source'        => 'onboarding_bulk_import',
                        ]);
                    } else {
                        $employeeId = $virtualEmpCounter--;
                    }

                    $resolvedEmpCode  = $newEmpCode;
                    $resolvedEmpLabel = "{$empName} ({$newEmpCode})";
                    $empAction        = $dryRun ? 'Would Create' : 'Created';

                    $empMeta = ['id' => $employeeId, 'code' => $newEmpCode, 'name' => $empName];
                    $empByCode[$newEmpCode] = $empMeta;
                    if ($empEmail !== '') {
                        $empByEmail[$empEmail] = $empMeta;
                    }
                    $empByNameBranch[$nbLookupKey]         = $empMeta;
                    $seenEmployeeKeys['emp_' . $employeeId] = true;
                    $employeesCreated++;
                }

                if ($managerRef !== '' && $employeeId !== null) {
                    $deferredManagers[] = ['emp_id' => $employeeId, 'ref' => $managerRef, 'row' => $rowNum];
                }
            }

            // 2. Validate, Register & Assign Dedicated Asset
            $createdAssetTag = '—';
            if ($assetName !== '') {
                $categoryId = null;
                if ($catRaw !== '') {
                    if (ctype_digit($catRaw) && isset($categoriesByCode[(string)((int)$catRaw)])) {
                        $categoryId = $categoriesByCode[(string)((int)$catRaw)];
                    } elseif (isset($categoriesByName[strtolower($catRaw)])) {
                        $categoryId = $categoriesByName[strtolower($catRaw)];
                    }
                }

                if ($categoryId === null) {
                    $errors[] = "Row {$rowNum}: [CONDITIONAL] Category '{$catRaw}' not found or inactive for asset '{$assetName}'.";
                    $skipped++;
                    continue;
                }

                if ($serial !== null) {
                    $serialKey = strtolower($serial);
                    if (isset($seenSerialsInBatch[$serialKey])) {
                        $errors[] = "Row {$rowNum}: Duplicate Serial Number '{$serial}' repeated inside this spreadsheet (first seen on row {$seenSerialsInBatch[$serialKey]}).";
                        $skipped++;
                        continue;
                    }

                    $dupCheck = $pdo->prepare('SELECT asset_tag FROM assets WHERE serial_number = ? LIMIT 1');
                    $dupCheck->execute([$serial]);
                    $existingTag = $dupCheck->fetchColumn();
                    if ($existingTag) {
                        $errors[] = "Row {$rowNum}: Serial number '{$serial}' already exists under [{$existingTag}] (Asset skipped).";
                        $skipped++;
                        continue;
                    }
                    $seenSerialsInBatch[$serialKey] = $rowNum;
                }

                if ($dryRun) {
                    $createdAssetTag = 'PREVIEW-' . $branchCode;
                    $assetsCreated++;
                    if ($employeeId !== null) {
                        $assignmentsCreated++;
                    }
                    if ($warrantyExp !== null) {
                        $warrantiesCreated++;
                    }
                } else {
                    try {
                        $createdAssetTag = AssetService::nextAssetTag($pdo, $branchId, $categoryId);
                        $assetStatus     = ($employeeId !== null) ? 'assigned' : 'available';

                        $insAsset = $pdo->prepare('
                            INSERT INTO assets (
                                asset_tag, previous_asset_tag, name, branch_id, category_id, purchase_id,
                                unit_cost, currency, useful_life_months, manufacturer, model, serial_number,
                                status, condition_status, notes, created_by, created_at, updated_at
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                        ');
                        $insAsset->execute([
                            $createdAssetTag,
                            $prevTag,
                            $assetName,
                            $branchId,
                            $categoryId,
                            $purchaseId,
                            $cost,
                            $currency,
                            $usefulLifeMonths,
                            $mfg,
                            $model,
                            $serial,
                            $assetStatus,
                            $condition,
                            $notes,
                            $userId,
                        ]);

                        $assetId = (int)$pdo->lastInsertId();
                        $assetsCreated++;

                        if ($employeeId !== null) {
                            $effAssignedDate = $assignedDate ?? date('Y-m-d');
                            $insAssign       = $pdo->prepare('
                                INSERT INTO asset_assignments (
                                    asset_id, employee_id, assigned_by, assigned_at, condition_out, notes
                                ) VALUES (?, ?, ?, ?, ?, ?)
                            ');
                            $insAssign->execute([
                                $assetId,
                                $employeeId,
                                $userId,
                                $effAssignedDate,
                                $condition,
                                'Assigned via Unified Staff & Asset Onboarding Import',
                            ]);
                            $assignmentsCreated++;
                        }

                        if ($warrantyExp !== null) {
                            $insWarranty = $pdo->prepare('
                                INSERT INTO warranties (asset_id, provider, policy_number, start_date, expiry_date, notes)
                                VALUES (?, ?, NULL, ?, ?, ?)
                            ');
                            $insWarranty->execute([
                                $assetId,
                                $mfg ?: 'OEM Standard',
                                $assignedDate,
                                $warrantyExp,
                                'Imported via Unified Onboarding Sheet',
                            ]);
                            $warrantiesCreated++;
                        }

                        audit('onboarding_import_asset', 'asset', $assetId, [
                            'asset_tag'          => $createdAssetTag,
                            'previous_asset_tag' => $prevTag,
                            'purchase_id'        => $purchaseId,
                            'employee_id'        => $employeeId,
                            'assigned_at'        => $assignedDate,
                            'warranty_expiry'    => $warrantyExp,
                            'row'                => $rowNum,
                        ]);
                    } catch (Throwable $e) {
                        $errors[] = "Row {$rowNum}: " . $e->getMessage();
                        $skipped++;
                        continue;
                    }
                }
            }

            $records[] = [
                'row'       => (string)$rowNum,
                'employee'  => $resolvedEmpLabel,
                'emp_state' => $empAction,
                'branch'    => $branchCode,
                'asset_tag' => $createdAssetTag,
                'asset'     => $assetName !== '' ? $assetName : '— (Employee Only)',
                'serial'    => $serial ?? '—',
                'po'        => $poNumberRaw !== '' ? $poNumberRaw : '—',
                'cost'      => $cost !== null ? ($currency . ' ' . number_format($cost, 2)) : '—',
            ];
        }

        // Link or validate deferred reporting managers
        foreach ($deferredManagers as $link) {
            $ref   = $link['ref'];
            $found = isset($empByCode[strtoupper($ref)]) || isset($empByEmail[strtolower($ref)]);

            if (!$dryRun) {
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
                    $errors[] = "Row {$link['row']}: Reporting manager '{$ref}' was not found.";
                }
            } elseif (!$found) {
                $errors[] = "Row {$link['row']}: Reporting manager '{$ref}' was not found in DB or this spreadsheet.";
            }
        }

        if (!$dryRun) {
            audit('onboarding_bulk_import_completed', 'import', null, [
                'employees_created'   => $employeesCreated,
                'employees_updated'   => $employeesUpdated,
                'assets_created'      => $assetsCreated,
                'assignments_created' => $assignmentsCreated,
                'warranties_created'  => $warrantiesCreated,
                'skipped'             => $skipped,
            ]);
        }

        return [
            'mode'                => 'onboarding',
            'dry_run'             => $dryRun,
            'employees_created'   => $employeesCreated,
            'employees_updated'   => $employeesUpdated,
            'assets_created'      => $assetsCreated,
            'assignments_created' => $assignmentsCreated,
            'warranties_created'  => $warrantiesCreated,
            'skipped'             => $skipped,
            'records'             => $records,
            'errors'              => $errors,
        ];
    }

    /**
     * Stream the last onboarding import receipt table as a downloadable CSV file.
     *
     * @param array<int, array<string, string>> $records
     */
    public static function exportResultCsv(array $records): never
    {
        $prefix     = SettingsController::getIdPrefix();
        $safePrefix = strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', $prefix) ?: 'nsg');
        $filename   = $safePrefix . '_onboarding_import_receipt_' . date('Ymd_His') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Row #', 'Employee', 'Employee Status', 'Branch', 'Generated Asset Tag', 'Asset Name', 'Serial Number', 'Linked PO', 'Unit Cost']);

        foreach ($records as $r) {
            fputcsv($out, [
                $r['row'] ?? '',
                $r['employee'] ?? '',
                $r['emp_state'] ?? '',
                $r['branch'] ?? '',
                $r['asset_tag'] ?? '',
                $r['asset'] ?? '',
                $r['serial'] ?? '',
                $r['po'] ?? '',
                $r['cost'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }
}
