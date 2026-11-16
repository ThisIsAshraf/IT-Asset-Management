<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Services\AllocationFormService;
use App\Controllers\SettingsController;
use App\Database;

$pdo = Database::pdo();
echo "Starting NSG IT Asset Management Seeder...\n";

// Disable foreign key checks completely
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

$tables = [
    'audit_logs',
    'allocation_forms',
    'inventory_verifications',
    'inventory_sessions',
    'maintenance_records',
    'asset_transfers',
    'warranties',
    'attachments',
    'asset_disposals',
    'asset_spec_values',
    'category_spec_definitions',
    'asset_assignments',
    'asset_counters',
    'assets',
    'purchases',
    'vendors',
    'employees',
    'departments',
    'branches',
    'asset_categories',
    'users',
    'roles',
];

try {
    foreach ($tables as $t) {
        try {
            $pdo->exec("DELETE FROM `{$t}`");
            $pdo->exec("ALTER TABLE `{$t}` AUTO_INCREMENT = 1");
        } catch (\Throwable $e) {
            // Fallback if table doesn't have auto-increment
        }
    }

    // Ensure employees.work_mode column exists on older/fresh schemas
    $hasWorkMode = (bool)$pdo->query("SHOW COLUMNS FROM `employees` LIKE 'work_mode'")->fetch();
    if (!$hasWorkMode) {
        $pdo->exec("ALTER TABLE `employees` ADD COLUMN `work_mode` ENUM('onsite', 'wfh', 'hybrid') NOT NULL DEFAULT 'onsite' AFTER `branch_id`");
        echo "✓ Schema sync: Added 'work_mode' column to employees.\n";
    }
} finally {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}
echo "✓ Previous tables wiped cleanly.\n";

// 0. Ensure baseline system_settings defaults exist (without overwriting existing branding/SMTP)
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS system_settings (
            `key` VARCHAR(100) PRIMARY KEY,
            `value` TEXT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $defaultSettings = [
        'app_name'                  => 'NSG IT Assets Management',
        'app_timezone'              => 'Asia/Dhaka',
        'app_date_format'           => 'Y-m-d',
        'app_time_format'           => 'h:i:s A',
        'clearance_show_logo'       => '1',
        'clearance_logo_height'     => '56',
        'clearance_company_header'  => 'NOOR STAFFING GROUP',
        'clearance_cert_title'      => 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE',
        'clearance_accent_color'    => '#1e293b',
        'clearance_table_header_bg' => '#f1f5f9',
        'clearance_statement'       => SettingsController::DEFAULT_CLEARANCE_STATEMENT,
        'clearance_left_sig_label'  => 'IT Administrator Signature',
        'clearance_right_sig_label' => 'Employee Signature',
    ];
    $setStmt = $pdo->prepare("INSERT IGNORE INTO system_settings (`key`, `value`) VALUES (?, ?)");
    foreach ($defaultSettings as $sk => $sv) {
        $setStmt->execute([$sk, $sv]);
    }
    echo "✓ Default system settings verified.\n";
} catch (\Throwable $e) {
    echo "! Skipped system_settings defaults: " . $e->getMessage() . "\n";
}

// 1. Roles
$pdo->exec("
    INSERT INTO roles (id, name) VALUES
    (1, 'Super Admin'),
    (2, 'IT Administrator')
    ON DUPLICATE KEY UPDATE name=VALUES(name)
");
echo "✓ Roles seeded.\n";

// 2. Branches
$pdo->exec("
    INSERT INTO branches (id, code, name, country, city, address, is_active) VALUES
    (1, 'DHK', 'Dhaka Operations Hub', 'Bangladesh', 'Dhaka', 'Gulshan-2, Dhaka 1212', 1),
    (2, 'NYC', 'New York Headquarters', 'United States', 'New York', '1350 Avenue of the Americas, NY 10019', 1),
    (3, 'MNL', 'Manila Branch Office', 'Philippines', 'Manila', 'BGC, Taguig, Metro Manila', 1)
    ON DUPLICATE KEY UPDATE code=VALUES(code), name=VALUES(name)
");
echo "✓ Branches seeded (DHK, NYC, MNL).\n";

// 3. Departments
$pdo->exec("
    INSERT INTO departments (id, name, is_active) VALUES
    (1, 'Information Technology', 1),
    (2, 'Human Resources & Talent', 1),
    (3, 'Finance & Accounting', 1),
    (4, 'Executive Management', 1),
    (5, 'Client Recruiting Operations', 1)
    ON DUPLICATE KEY UPDATE name=VALUES(name)
");
echo "✓ Departments seeded.\n";

// 4. Users (Password: admin123)
$pwHash     = password_hash('admin123', PASSWORD_BCRYPT);
$userInsert = $pdo->prepare("
    INSERT INTO users (id, name, email, password_hash, role_id, is_active, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())
    ON DUPLICATE KEY UPDATE name=VALUES(name), password_hash=VALUES(password_hash), role_id=VALUES(role_id)
");
$userInsert->execute([1, 'Super Admin', 'admin@noorstaffing.com', $pwHash, 1]);
$userInsert->execute([2, 'Dhaka IT Lead', 'it.dhk@noorstaffing.com', $pwHash, 2]);
$userInsert->execute([3, 'NYC Support Specialist', 'it.nyc@noorstaffing.com', $pwHash, 2]);
echo "✓ Users seeded (admin@noorstaffing.com / admin123).\n";

// 5. Employees (Aligned with NSG-[BRANCH]-[DEPT]-[SEQ] convention & Work Mode tracking)
// Columns: [id, employee_code, name, email, phone, department_id, branch_id, work_mode, job_title, is_manager, manager_id]
$employees = [
    [1, 'NSG-DHK-IT-001',  'Zubair Hossain',   'zubair.hossain@noorstaffing.com', '+880 1711-000101', 1, 1, 'wfh',    'Senior Systems Engineer',    1, null],
    [2, 'NSG-DHK-HRT-001', 'Afsana Begum',     'afsana.begum@noorstaffing.com',   '+880 1819-000102', 2, 1, 'wfh',    'Talent Acquisition Manager', 1, 4],
    [3, 'NSG-DHK-FA-001',  'Tanvir Ahmed',     'tanvir.ahmed@noorstaffing.com',   '+880 1912-000103', 3, 1, 'wfh',    'Senior Financial Analyst',   0, 4],
    [4, 'NSG-NYC-EM-001',  'Michael Reynolds', 'm.reynolds@noorstaffing.com',     '+1 212-555-0201',  4, 2, 'onsite', 'Managing Director',          1, null],
    [5, 'NSG-NYC-CRO-001', 'Sarah Jenkins',    's.jenkins@noorstaffing.com',      '+1 212-555-0202',  5, 2, 'onsite', 'Lead Staffing Consultant',   1, 4],
    [6, 'NSG-MNL-CRO-001', 'Maria Santos',     'm.santos@noorstaffing.com',       '+63 2-8123-4567',  5, 3, 'hybrid', 'Technical Recruiter',        0, 5],
];

$empStmt = $pdo->prepare("
    INSERT INTO employees (id, employee_code, name, email, phone, department_id, branch_id, work_mode, job_title, is_manager, manager_id, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 'active')
    ON DUPLICATE KEY UPDATE
        name=VALUES(name),
        work_mode=VALUES(work_mode),
        job_title=VALUES(job_title),
        is_manager=VALUES(is_manager)
");
foreach ($employees as $e) {
    $empStmt->execute(array_slice($e, 0, 10));
}

$mgrLinkStmt = $pdo->prepare("UPDATE employees SET manager_id = ? WHERE id = ?");
foreach ($employees as $e) {
    if ($e[10] !== null) {
        $mgrLinkStmt->execute([$e[10], $e[0]]);
    }
}
echo "✓ Employees seeded with NSG-[BRANCH]-[DEPT]-[SEQ] codes, Managers & Work Modes (Onsite/WFH/Hybrid).\n";

// 6. Asset Categories
$pdo->exec("
    INSERT INTO asset_categories (id, code, name, description, is_active) VALUES
    (1, 1, 'Laptop', 'Portable workstations & ultrabooks', 1),
    (2, 2, 'Desktop / Workstation', 'Tower PCs & CAD stations', 1),
    (3, 3, 'Monitor', 'Display screens & ultra-wide panels', 1),
    (4, 4, 'Mobile / Tablet', 'Smartphones and testing tablets', 1),
    (5, 5, 'Network & Infrastructure', 'Routers, Switches, Firewalls, & APs', 1)
    ON DUPLICATE KEY UPDATE code=VALUES(code), name=VALUES(name)
");
echo "✓ Asset Categories seeded (Codes 1-5).\n";

// 7. Category Spec Definitions
$specDefs = [
    [1, 'ram', 'RAM Capacity', 'select', json_encode(['8GB', '16GB', '24GB', '32GB', '64GB'])],
    [1, 'storage', 'Storage SSD', 'select', json_encode(['256GB', '512GB', '1TB', '2TB'])],
    [1, 'processor', 'CPU Model', 'text', null],
    [1, 'operating_system', 'Operating System', 'text', null],
    [1, 'mac_address', 'MAC Address (Wi-Fi)', 'text', null],
    [3, 'screen_size', 'Display Size', 'select', json_encode(['22-inch', '24-inch', '27-inch', '32-inch', '34-inch'])],
    [3, 'panel_type', 'Panel Type', 'select', json_encode(['IPS', 'VA', 'OLED'])],
    [5, 'port_count', 'Port Density', 'number', null],
];
$specDefStmt = $pdo->prepare("
    INSERT INTO category_spec_definitions (category_id, field_name, field_label, field_type, field_options, sort_order)
    VALUES (?, ?, ?, ?, ?, 0)
    ON DUPLICATE KEY UPDATE field_label=VALUES(field_label)
");
foreach ($specDefs as $sd) {
    $specDefStmt->execute($sd);
}
echo "✓ Category specification schemas seeded.\n";

// 8. Vendors
$pdo->exec("
    INSERT INTO vendors (id, name, contact_name, email, phone, address, created_at) VALUES
    (1, 'Dell Technologies Direct', 'Marcus Vance', 'enterprise.sales@dell.com', '+1 800-456-3355', 'Round Rock, TX, USA', NOW()),
    (2, 'Apple Enterprise B2B', 'Clara Hughes', 'business@apple.com', '+1 800-854-3680', 'Cupertino, CA, USA', NOW()),
    (3, 'Star Tech & Engineering Ltd', 'Rafiqul Islam', 'corporate@startech.com.bd', '+880 9678-002003', 'BCS Computer City, IDB Bhaban, Dhaka', NOW())
    ON DUPLICATE KEY UPDATE name=VALUES(name)
");
echo "✓ Vendors seeded.\n";

// 9. Purchases
$pdo->exec("
    INSERT INTO purchases (id, po_number, vendor_id, purchase_date, total_amount, currency, notes, created_by, created_at) VALUES
    (1, 'PO-2026-DHK-001', 3, '2026-01-15', 8500.00, 'USD', 'Q1 Hardware deployment for Dhaka Office recruiting team', 1, NOW()),
    (2, 'PO-2026-NYC-042', 1, '2026-02-10', 14200.00, 'USD', 'Executive Dell Latitude upgrades for New York HQ', 1, NOW()),
    (3, 'PO-2026-MNL-018', 2, '2026-03-01', 5400.00, 'USD', 'MacBook Air deployment for Manila technical recruiters', 1, NOW())
    ON DUPLICATE KEY UPDATE total_amount=VALUES(total_amount)
");
echo "✓ Purchase orders seeded.\n";

// 10. Assets
$assets = [
    [1, 'NSG-DHK-100001', 'NSGBD-LAP-0011', 'Dell Latitude 5450', 1, 1, 1, 'Dell', 'Latitude 5450', '5CD2410XYZ', 1250.00, 'USD', 'good', 'assigned', 'Primary engineer laptop', '2026-01-15 10:00:00'],
    [2, 'NSG-DHK-100002', 'NSGBD-LAP-0012', 'Dell Latitude 5450', 1, 1, 1, 'Dell', 'Latitude 5450', '5CD2411ABC', 1250.00, 'USD', 'good', 'assigned', 'HR manager work machine', '2026-01-15 10:00:00'],
    [3, 'NSG-DHK-300001', 'NSGBD-MON-0008', 'Dell UltraSharp 27 4K (U2723QE)', 1, 3, 1, 'Dell', 'U2723QE', 'CN039201948', 580.00, 'USD', 'new', 'available', 'Floor inventory backup pool', '2026-01-15 10:00:00'],
    [4, 'NSG-NYC-100001', null, 'Dell XPS 15 9530', 2, 1, 2, 'Dell', 'XPS 15', 'XPS9530-8849', 2400.00, 'USD', 'good', 'assigned', 'Executive workstation', '2026-02-10 10:00:00'],
    [5, 'NSG-NYC-300001', null, 'LG 34-inch UltraWide Curved', 2, 3, 2, 'LG', '34WP65C', '34LG9902341', 450.00, 'USD', 'good', 'assigned', 'Paired with XPS 15', '2026-02-10 10:00:00'],
    [6, 'NSG-MNL-100001', null, 'MacBook Air 15-inch M3', 3, 1, 3, 'Apple', 'MacBook Air M3', 'C02G9901M3X', 1499.00, 'USD', 'good', 'assigned', 'Technical recruiting deployment', '2026-03-01 10:00:00'],
    [7, 'NSG-DHK-500001', null, 'Cisco Catalyst 1000 24-Port Gigabit', 1, 5, 1, 'Cisco', 'C1000-24T-4G-L', 'FOC2440938A', 890.00, 'USD', 'good', 'available', 'Server room rack 1 top switch', '2026-01-15 10:00:00'],
    [8, 'NSG-DHK-100003', 'NSGBD-LAP-0004', 'Lenovo ThinkPad E14 Gen 4', 1, 1, 1, 'Lenovo', 'ThinkPad E14', 'PF39401920', 850.00, 'USD', 'damaged', 'maintenance', 'Fan bearing broken, sent for repair', '2026-01-15 10:00:00'],
];

$astStmt = $pdo->prepare("
    INSERT INTO assets (id, asset_tag, previous_asset_tag, name, branch_id, category_id, purchase_id, manufacturer, model, serial_number, unit_cost, currency, condition_status, status, notes, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ON DUPLICATE KEY UPDATE name=VALUES(name), status=VALUES(status), previous_asset_tag=VALUES(previous_asset_tag)
");
foreach ($assets as $a) {
    $astStmt->execute($a);
}

$pdo->exec("
    INSERT INTO asset_counters (branch_id, category_id, last_number) VALUES
    (1, 1, 3),
    (1, 3, 1),
    (1, 5, 1),
    (2, 1, 1),
    (2, 3, 1),
    (3, 1, 1)
    ON DUPLICATE KEY UPDATE last_number=VALUES(last_number)
");
echo "✓ Assets registered with permanent & legacy tags (counters synced).\n";

// 11. Asset Custom Specs
$pdo->exec("
    INSERT INTO asset_spec_values (asset_id, spec_def_id, field_value) VALUES
    (1, 1, '16GB'),
    (1, 2, '512GB'),
    (1, 3, 'Intel Core Ultra 7 155H'),
    (1, 4, 'Windows 11 Pro'),
    (1, 5, 'A4:83:E7:19:4B:20'),
    (2, 1, '16GB'),
    (2, 2, '512GB'),
    (2, 3, 'Intel Core Ultra 5 125H'),
    (2, 4, 'Windows 11 Pro'),
    (3, 6, '27-inch'),
    (3, 7, 'IPS'),
    (4, 1, '32GB'),
    (4, 2, '1TB'),
    (4, 3, 'Intel Core i9-13900H'),
    (4, 4, 'Windows 11 Pro'),
    (4, 5, '8C:8D:28:44:91:0F'),
    (5, 6, '34-inch'),
    (5, 7, 'VA'),
    (6, 1, '16GB'),
    (6, 2, '512GB'),
    (6, 3, 'Apple M3 8-core'),
    (6, 4, 'macOS Sequoia'),
    (7, 8, '24')
    ON DUPLICATE KEY UPDATE field_value=VALUES(field_value)
");
echo "✓ Custom specification values mapped.\n";

// 12. Active Assignments
$assignments = [
    [1, 1, 1, '2026-01-16'],
    [2, 2, 1, '2026-01-16'],
    [4, 4, 1, '2026-02-11'],
    [5, 4, 1, '2026-02-11'],
    [6, 6, 1, '2026-03-02'],
];
$asnStmt = $pdo->prepare("
    INSERT INTO asset_assignments (asset_id, employee_id, assigned_by, assigned_at, condition_out, notes)
    VALUES (?, ?, ?, ?, 'good', 'Initial employee equipment onboarding')
");
foreach ($assignments as $asn) {
    $asnStmt->execute($asn);
}
echo "✓ Active employee custody assignments linked.\n";

// 13. Sample Allocation / Handover Forms
try {
    $emp1     = $pdo->query("SELECT * FROM employees WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    $dev1     = AllocationFormService::getEmployeeAssignedDevices($pdo, 1);
    $payload1 = AllocationFormService::buildDefaultPayload($emp1, $dev1, 'Super Admin');
    $payload1['acc_other'] = 'HDMI Cable';
    $token1   = bin2hex(random_bytes(24));
    $hash1    = strtoupper(hash('sha256', $token1 . '|Zubair Hossain|2026-01-16 14:30:00|127.0.0.1'));

    $allocStmt = $pdo->prepare("
        INSERT INTO allocation_forms (token, employee_id, form_type, issue_date, payload_json, status, sent_to_email, sent_at, signed_by_name, signed_at, signed_ip, signature_hash, created_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
    ");
    $allocStmt->execute([
        $token1,
        1,
        'single',
        '2026-01-16',
        json_encode($payload1, JSON_UNESCAPED_UNICODE),
        'signed',
        $emp1['email'],
        '2026-01-16 12:00:00',
        'Zubair Hossain',
        '2026-01-16 14:30:00',
        '127.0.0.1',
        $hash1,
    ]);

    $emp4     = $pdo->query("SELECT * FROM employees WHERE id = 4")->fetch(PDO::FETCH_ASSOC);
    $dev4     = AllocationFormService::getEmployeeAssignedDevices($pdo, 4);
    $payload4 = AllocationFormService::buildDefaultPayload($emp4, $dev4, 'Super Admin');
    $payload4['acc_other'] = 'Backpack, USB-C Charger, HDMI Cable';
    $token4   = bin2hex(random_bytes(24));

    $allocStmt->execute([
        $token4,
        4,
        'multi',
        '2026-02-11',
        json_encode($payload4, JSON_UNESCAPED_UNICODE),
        'draft',
        $emp4['email'],
        null,
        null,
        null,
        null,
        null,
    ]);
    echo "✓ Sample Single-Item (Signed) & Multi-Item (Draft) Allocation Forms seeded.\n";
} catch (\Throwable $e) {
    echo "! Skipped Allocation Forms seeding: " . $e->getMessage() . "\n";
}

// 14. Warranties
$pdo->exec("
    INSERT INTO warranties (asset_id, provider, policy_number, start_date, expiry_date, notes) VALUES
    (1, 'Dell ProSupport Plus', 'DEL-PSP-88310', '2026-01-15', '2029-01-15', '3-year next business day on-site response'),
    (2, 'Dell ProSupport Plus', 'DEL-PSP-88311', '2026-01-15', '2026-11-25', 'Expiring within 30 days trigger testing'),
    (4, 'Dell ProSupport Plus', 'DEL-PSP-99402', '2026-02-10', '2029-02-10', 'Accidental damage protection included'),
    (6, 'AppleCare+ for Enterprise', 'APP-ENT-77210', '2026-03-01', '2029-03-01', 'Global Apple Store repair coverage')
");
echo "✓ Warranties seeded.\n";

// 15. Maintenance Record
$pdo->exec("
    INSERT INTO maintenance_records (id, asset_id, vendor_id, issue, description, status, cost, currency, opened_at, created_by)
    VALUES (1, 8, 3, 'Cooling Fan Noise & Thermal Throttling', 'CPU fan making grinding sound under heavy load', 'open', 65.00, 'USD', '2026-10-15', 1)
    ON DUPLICATE KEY UPDATE issue=VALUES(issue)
");
echo "✓ Maintenance ticket #1 seeded.\n";

// 16. Audit Logs (aligned with entity / entity_id / metadata columns)
try {
    audit('system_initialized', 'system', 1, ['message' => 'Initial baseline schema configured']);
    audit('create', 'purchase', 1, ['po_number' => 'PO-2026-DHK-001', 'vendor' => 'Star Tech & Engineering Ltd']);
    audit('create', 'asset', 1, ['asset_tag' => 'NSG-DHK-100001', 'name' => 'Dell Latitude 5450']);
    audit('assign', 'asset', 1, ['employee_id' => 1, 'condition' => 'good']);
} catch (\Throwable $e) {
    // Safe fallback
}
echo "✓ Base audit trails initialized.\n";

echo "\n=======================================================\n";
echo "Demo Dataset Ready! Log in at: http://localhost/nsg_asset/public/\n";
echo "User: admin@noorstaffing.com\n";
echo "Password: admin123\n";
echo "=======================================================\n";
