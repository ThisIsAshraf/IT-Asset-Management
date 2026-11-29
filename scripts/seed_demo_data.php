<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Controllers\SettingsController;
use App\Database;
use App\Services\AllocationFormService;
use App\Services\WorkOrderService;

$pdo    = Database::pdo();
$prefix = SettingsController::getIdPrefix();
$year   = date('Y');

echo "Starting NSG IT Asset Management Seeder (Prefix: {$prefix})...\n";

// Disable foreign key checks completely for clean wipe
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

$tables = [
    'audit_logs',
    'api_request_logs',
    'notifications',
    'allocation_forms',
    'quote_proposal_items',
    'quote_proposals',
    'requisition_items',
    'requisitions',
    'expense_items',
    'expense_claims',
    'work_order_items',
    'work_orders',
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
            // Safe fallback if table lacks auto_increment
        }
    }
} finally {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}
echo "✓ Previous operational tables wiped cleanly.\n";

// 0. Ensure baseline system_settings defaults exist (without overwriting existing branding/SMTP/signature)
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS system_settings (
            `key` VARCHAR(100) PRIMARY KEY,
            `value` TEXT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $defaultSettings = [
        'org_id_prefix'             => $prefix,
        'app_name'                  => 'NSG IT Assets Management',
        'app_timezone'              => 'Asia/Dhaka',
        'app_date_format'           => 'Y-m-d',
        'app_time_format'           => 'h:i:s A',
        'base_currency'             => 'USD',
        'currency_rates'            => json_encode(['USD' => 1, 'BDT' => 124.502, 'PHP' => 58.25]),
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

// 2. Branches (with Branch Currencies: DHK=BDT, NYC=USD, MNL=PHP)
$pdo->exec("
    INSERT INTO branches (id, code, name, country, city, currency_code, address, is_active) VALUES
    (1, 'DHK', 'Dhaka Office', 'Bangladesh', 'Dhaka', 'BDT', 'Level 6, House 497, Road 33, DOHS, Mohakhali, Dhaka-1212', 1),
    (2, 'NYC', 'New York Headquarters', 'United States', 'New York', 'USD', '1350 Avenue of the Americas, NY 10019', 1),
    (3, 'MNL', 'Manila Branch Office', 'Philippines', 'Manila', 'PHP', 'BGC, Taguig, Metro Manila', 1)
    ON DUPLICATE KEY UPDATE code=VALUES(code), name=VALUES(name), currency_code=VALUES(currency_code)
");
echo "✓ Branches seeded (DHK/BDT, NYC/USD, MNL/PHP).\n";

// 3. Departments
$pdo->exec("
    INSERT INTO departments (id, name, is_active) VALUES
    (1, 'IT Enterprise', 1),
    (2, 'Products Development', 1),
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

// 5. Employees (Aligned with {PREFIX}-[BRANCH]-[DEPT]-[SEQ] convention, Managers & Work Modes)
$employees = [
    [1, "{$prefix}-DHK-IE-001",  'Ashraful Shihab',  'ashihab@noorstaffing.com',    '+880 1982-401992', 1, 1, 'onsite', 'Senior Desktop Support Specialist', 1, null],
    [2, "{$prefix}-DHK-PD-001",  'Arafat Hossain',   'ahossain@noorstaffing.com',   '+880 1711-000102', 2, 1, 'wfh',    'Software Engineer',                 0, 1],
    [3, "{$prefix}-DHK-FA-001",  'Shakil Ahmed',     'sahmed@noorstaffing.com',     '+880 1819-000103', 3, 1, 'onsite', 'AP & Accounting Manager',           1, 4],
    [4, "{$prefix}-NYC-EM-001",  'Carlos Rodriguez', 'crodriguez@noorstaffing.com', '+1 212-555-0201',  4, 2, 'onsite', 'CFO',                               1, null],
    [5, "{$prefix}-NYC-CRO-001", 'Sarah Jenkins',    's.jenkins@noorstaffing.com',  '+1 212-555-0202',  5, 2, 'onsite', 'Lead Staffing Consultant',          1, 4],
    [6, "{$prefix}-MNL-CRO-001", 'Maria Santos',     'm.santos@noorstaffing.com',   '+63 2-8123-4567',  5, 3, 'hybrid', 'Technical Recruiter',               0, 5],
];

$empStmt = $pdo->prepare("
    INSERT INTO employees (id, employee_code, name, email, phone, department_id, branch_id, work_mode, job_title, is_manager, manager_id, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 'active')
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
echo "✓ Employees seeded with {$prefix}-[BRANCH]-[DEPT]-[SEQ] codes, Managers & Work Modes.\n";

// 6. Asset Categories
$pdo->exec("
    INSERT INTO asset_categories (id, code, name, description, is_active) VALUES
    (1, 1, 'Laptop', 'Portable workstations & ultrabooks', 1),
    (2, 2, 'Monitor', 'Display screens & ultra-wide panels', 1),
    (3, 3, 'Headphone', 'USB & wireless headsets', 1),
    (4, 4, 'Keyboard&Mouse', 'Desktop & wireless input combos', 1),
    (5, 5, 'Networks', 'Routers, Switches, Firewalls & APs', 1)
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
    [2, 'screen_size', 'Display Size', 'select', json_encode(['22-inch', '24-inch', '27-inch', '32-inch'])],
    [2, 'panel_type', 'Panel Type', 'select', json_encode(['IPS', 'VA', 'OLED'])],
    [5, 'port_count', 'Port Density', 'number', null],
];
$specDefStmt = $pdo->prepare("
    INSERT INTO category_spec_definitions (category_id, field_name, field_label, field_type, field_options, sort_order)
    VALUES (?, ?, ?, ?, ?, 0)
");
foreach ($specDefs as $sd) {
    $specDefStmt->execute($sd);
}
echo "✓ Category specification schemas seeded.\n";

// 8. Vendors
$pdo->exec("
    INSERT INTO vendors (id, name, branch_id, vendor_type, contact_name, email, phone, address, payment_terms, is_active, created_at) VALUES
    (1, 'Aim Computer & Communication System', 1, 'both', 'Mr Tapas', 'aimcomputerdhaka@gmail.com', '+880 1818-171717', 'Shop-1057, Level-10, Multiplan Center, New Elephant Road, Dhaka', 'Bank Transfer', 1, NOW()),
    (2, 'Ryans Computers Ltd', 1, 'both', 'Md. Rayhan Kabir', 'corporate@ryans.com', '+880 1755-513989', 'Kusholi Bhaban, 238/1 Begum Rokeya Sharani, Agargaon, Dhaka', 'Bank Transfer', 1, NOW()),
    (3, 'Star Tech Ltd', 1, 'both', 'Mr Rohan', 'israfil@startech.com', '+880 1709-995408', 'Star Tech Banani Branch, Dhaka', 'Bank Transfer', 1, NOW()),
    (4, 'Dell Technologies Direct', 2, 'supplier', 'Marcus Vance', 'enterprise.sales@dell.com', '+1 800-456-3355', 'Round Rock, TX, USA', 'Net 30', 1, NOW())
");
echo "✓ Vendors seeded.\n";

// 9. Purchases (Using {PREFIX}-PO-{YYYY}-0001 format)
$po1 = "{$prefix}-PO-{$year}-0001";
$po2 = "{$prefix}-PO-{$year}-0002";
$po3 = "{$prefix}-PO-{$year}-0003";
$poStmt = $pdo->prepare("
    INSERT INTO purchases (id, po_number, branch_id, vendor_id, purchase_date, total_amount, currency, notes, created_by, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
");
$poStmt->execute([1, $po1, 1, 1, "{$year}-01-15", 257600.00, 'BDT', '2x Lenovo IdeaPad Slim 3 i7 for Dhaka Engineering team']);
$poStmt->execute([2, $po2, 2, 4, "{$year}-02-10", 4800.00, 'USD', '2x Dell XPS 15 Executive workstations for NYC HQ']);
$poStmt->execute([3, $po3, 3, 4, "{$year}-03-01", 84500.00, 'PHP', 'Manila recruiting workstation deployment']);
echo "✓ Purchase orders seeded ({$po1}, {$po2}, {$po3}).\n";

// 10. Assets
$assets = [
    [1, "{$prefix}-DHK-100001", 'NSGBD-LAP-0011', 'Lenovo IdeaPad Slim 3 15IRH8', 1, 1, 1, 'Lenovo', 'IdeaPad Slim 3', 'PF5SY163', 128800.00, 'BDT', 'good', 'assigned', 'Primary IT support workstation', "{$year}-01-15 10:00:00"],
    [2, "{$prefix}-DHK-100002", 'NSGBD-LAP-0012', 'Lenovo IdeaPad Slim 3 15IRH8', 1, 1, 1, 'Lenovo', 'IdeaPad Slim 3', 'PF5SZQ18', 128800.00, 'BDT', 'good', 'assigned', 'Software engineering machine', "{$year}-01-15 10:00:00"],
    [3, "{$prefix}-DHK-200001", 'NSGBD-MON-0008', 'BenQ GW2790Q 27-inch 2K IPS', 1, 2, 1, 'BenQ', 'GW2790Q', 'ET84T01080087', 26500.00, 'BDT', 'new', 'available', 'Dhaka stock pool', "{$year}-01-15 10:00:00"],
    [4, "{$prefix}-NYC-100001", null, 'Dell XPS 15 9530', 2, 1, 2, 'Dell', 'XPS 15', 'XPS9530-8849', 2400.00, 'USD', 'good', 'assigned', 'Executive workstation', "{$year}-02-10 10:00:00"],
    [5, "{$prefix}-NYC-200001", null, 'LG 34-inch UltraWide Curved', 2, 2, 2, 'LG', '34WP65C', '34LG9902341', 450.00, 'USD', 'good', 'assigned', 'Paired with XPS 15', "{$year}-02-10 10:00:00"],
    [6, "{$prefix}-MNL-100001", null, 'Dell Latitude 5450', 3, 1, 3, 'Dell', 'Latitude 5450', '5CD2410XYZ', 84500.00, 'PHP', 'good', 'assigned', 'Technical recruiting deployment', "{$year}-03-01 10:00:00"],
    [7, "{$prefix}-DHK-500001", null, 'Cisco Catalyst 1000 24-Port Gigabit', 1, 5, 1, 'Cisco', 'C1000-24T-4G-L', 'FOC2440938A', 95000.00, 'BDT', 'good', 'available', 'Server room rack 1 switch', "{$year}-01-15 10:00:00"],
    [8, "{$prefix}-DHK-100003", 'NSGBD-LAP-0004', 'HP EliteBook 840 G5', 1, 1, 1, 'HP', 'EliteBook 840 G5', '5CG9008CDC', 48000.00, 'BDT', 'damaged', 'maintenance', 'Cooling fan noise, sent for repair', "{$year}-01-15 10:00:00"],
];

$astStmt = $pdo->prepare("
    INSERT INTO assets (id, asset_tag, previous_asset_tag, name, branch_id, category_id, purchase_id, manufacturer, model, serial_number, unit_cost, currency, condition_status, status, notes, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");
foreach ($assets as $a) {
    $astStmt->execute($a);
}

$pdo->exec("
    INSERT INTO asset_counters (branch_id, category_id, last_number) VALUES
    (1, 1, 3),
    (1, 2, 1),
    (1, 5, 1),
    (2, 1, 1),
    (2, 2, 1),
    (3, 1, 1)
");
echo "✓ Assets registered with {$prefix}-[BRANCH]-[CAT][SEQ] tags (counters synced).\n";

// 11. Asset Custom Specs
$pdo->exec("
    INSERT INTO asset_spec_values (asset_id, spec_def_id, field_value) VALUES
    (1, 1, '16GB'),
    (1, 2, '512GB'),
    (1, 3, 'Intel Core i7-13420H'),
    (1, 4, 'Windows 11 Pro'),
    (1, 5, 'A4:83:E7:19:4B:20'),
    (2, 1, '16GB'),
    (2, 2, '512GB'),
    (2, 3, 'Intel Core i7-13420H'),
    (2, 4, 'Windows 11 Pro'),
    (3, 6, '27-inch'),
    (3, 7, 'IPS'),
    (4, 1, '32GB'),
    (4, 2, '1TB'),
    (4, 3, 'Intel Core i9-13900H'),
    (4, 4, 'Windows 11 Pro'),
    (4, 5, '8C:8D:28:44:91:0F'),
    (5, 6, '32-inch'),
    (5, 7, 'VA'),
    (6, 1, '16GB'),
    (6, 2, '512GB'),
    (6, 3, 'Intel Core Ultra 7 155H'),
    (6, 4, 'Windows 11 Pro'),
    (7, 8, '24')
");
echo "✓ Custom specification values mapped.\n";

// 12. Active Assignments
$assignments = [
    [1, 1, 1, "{$year}-01-16"],
    [2, 2, 1, "{$year}-01-16"],
    [4, 4, 1, "{$year}-02-11"],
    [5, 4, 1, "{$year}-02-11"],
    [6, 6, 1, "{$year}-03-02"],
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
    $hash1    = strtoupper(hash('sha256', $token1 . '|Ashraful Shihab|' . $year . '-01-16 14:30:00|127.0.0.1'));

    $allocStmt = $pdo->prepare("
        INSERT INTO allocation_forms (token, employee_id, form_type, issue_date, payload_json, status, sent_to_email, sent_at, signed_by_name, signed_at, signed_ip, signature_hash, created_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
    ");
    $allocStmt->execute([
        $token1,
        1,
        'single',
        "{$year}-01-16",
        json_encode($payload1, JSON_UNESCAPED_UNICODE),
        'signed',
        $emp1['email'],
        "{$year}-01-16 12:00:00",
        'Ashraful Shihab',
        "{$year}-01-16 14:30:00",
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
        "{$year}-02-11",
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

// 14. Sample Vendor Quote Comparison Matrix ({PREFIX}-RFQ-{YYYY}-0001)
$rfqNo    = "{$prefix}-RFQ-{$year}-0001";
$rfqToken = bin2hex(random_bytes(24));
$qpStmt   = $pdo->prepare("
    INSERT INTO quote_proposals (
        id, proposal_number, title, branch_id, local_currency, target_currency,
        conversion_rate, requested_by, department_name, notes, approval_token,
        status, approval_locked, created_by, created_at
    ) VALUES (1, ?, 'Hardware Request for Engineering & Operations', 1, 'BDT', 'USD', 124.5020, 'Ashraful Shihab', 'IT Enterprise', 'Competitive quotes collected for laptops and 2K monitors', ?, 'sent', 0, 1, NOW())
");
$qpStmt->execute([$rfqNo, $rfqToken]);

$qpiStmt = $pdo->prepare("
    INSERT INTO quote_proposal_items (
        proposal_id, sort_order, item_group, vendor_id, vendor_name, model_name,
        specs_summary, spec_details_json, quantity, unit_price_local, unit_price_hq,
        total_local, total_hq, is_recommended, is_approved
    ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
");
$qpiStmt->execute([
    1,
    'Laptop',
    1,
    'Aim Computer & Communication System',
    'Lenovo IdeaPad Slim 3 15IRH8 (Core i7-13420H)',
    'CPU: Core i7 13th Gen | RAM: 16GB DDR5 | Storage: 512GB SSD | Display: 15.6" FHD | LAN: No',
    json_encode(['cpu' => 'Core i7 13th Gen', 'ram' => '16GB DDR5', 'storage' => '512GB SSD', 'display' => '15.6" FHD', 'lan' => 'No', 'general' => '', 'extra' => []]),
    3,
    128800.00,
    1034.52,
    386400.00,
    3103.56,
    1,
]);
$qpiStmt->execute([
    2,
    'Laptop',
    2,
    'Ryans Computers Ltd',
    'Asus ExpertBook B3 B3405CCA (Core Ultra 7 255H)',
    'CPU: Core Ultra 7 255H | RAM: 16GB DDR5 | Storage: 512GB SSD | Display: 14" FHD+ | LAN: Yes',
    json_encode(['cpu' => 'Core Ultra 7 255H', 'ram' => '16GB DDR5', 'storage' => '512GB SSD', 'display' => '14" FHD+', 'lan' => 'Yes', 'general' => '', 'extra' => []]),
    3,
    146500.00,
    1176.69,
    439500.00,
    3530.06,
    0,
]);
$qpiStmt->execute([
    3,
    'Monitor',
    2,
    'Ryans Computers Ltd',
    'BenQ GW2790Q 27-inch 2K QHD IPS 100Hz',
    '27-inch 2K QHD IPS, Dual HDMI + DP',
    json_encode(['cpu' => '', 'ram' => '', 'storage' => '', 'display' => '', 'lan' => '', 'general' => '27-inch 2K QHD IPS, Dual HDMI + DP', 'extra' => []]),
    2,
    26500.00,
    212.85,
    53000.00,
    425.70,
    1,
]);
echo "✓ Sample Vendor Quote Comparison ({$rfqNo}) seeded.\n";

// 15. Sample Vendor Work Order ({PREFIX}-WO-{YYYY}-0001)
$woNo    = "{$prefix}-WO-{$year}-0001";
$woWords = WorkOrderService::amountToWords(257600.00, 'BDT');
$woStmt  = $pdo->prepare("
    INSERT INTO work_orders (
        id, wo_number, branch_id, wo_date, wo_mode, status, vendor_id, vendor_company,
        recipient_name, vendor_address, vendor_email, vendor_phone,
        reference_proposal, subject, salutation, intro_text, item_col_label,
        currency, total_amount, amount_in_words, terms_text,
        signatory_name, signatory_title, signatory_phone, signatory_email,
        created_by, created_at
    ) VALUES (
        1, ?, 1, CURDATE(), 'priced', 'issued', 1, 'Aim Computer & Communication System',
        'Mr Tapas', 'Shop-1057, Level-10, Multiplan Center, New Elephant Road, Dhaka', 'aimcomputerdhaka@gmail.com', '+880 1818-171717',
        ?, 'Work Order for IT Hardware Supply', 'Dear Mr Tapas,', ?, 'Descriptions Of Items',
        'BDT', 257600.00, ?, ?,
        'Ashraful Alam Shihab', 'Senior Desktop Support Specialist', '+8801982401992', 'ashihab@noorstaffing.com',
        1, NOW()
    )
");
$woStmt->execute([
    $woNo,
    $rfqNo,
    WorkOrderService::DEFAULT_INTRO_PRICED,
    $woWords,
    WorkOrderService::DEFAULT_TERMS_PRICED,
]);
$pdo->exec("
    INSERT INTO work_order_items (work_order_id, sort_order, description, quantity, unit_label, unit_price, line_total)
    VALUES (1, 1, 'Lenovo IdeaPad Slim 3 15IRH8 (Core i7-13420H / 16GB / 512GB SSD)', 2.00, 'Unit', 128800.00, 257600.00)
");
echo "✓ Sample Vendor Work Order ({$woNo}) seeded.\n";

// 16. Sample Requisition ({PREFIX}-REQ-{YYYY}-0001) & Expense Claim ({PREFIX}-EXP-{YYYY}-0001)
$reqNo = "{$prefix}-REQ-{$year}-0001";
$reqStmt = $pdo->prepare("
    INSERT INTO requisitions (
        id, req_number, branch_id, local_currency, target_currency,
        requestor_name, manager_name, department_name, business_purpose,
        period_from, period_to, submitted_date, conversion_rate,
        subtotal_bdt, subtotal_usd, cash_advance_bdt, cash_advance_usd,
        total_bdt, total_usd, status, created_by, created_at
    ) VALUES (
        1, ?, 1, 'BDT', 'USD',
        'Ashraful Shihab', 'Carlos Rodriguez', 'IT Enterprise', 'IT Hardware & Accessories Procurement',
        CURDATE(), CURDATE(), CURDATE(), 124.5020,
        257600.00, 2069.04, 0.00, 0.00,
        257600.00, 2069.04, 'approved', 1, NOW()
    )
");
$reqStmt->execute([$reqNo]);
$pdo->exec("
    INSERT INTO requisition_items (requisition_id, sort_order, description, vendor_name, quantity, unit_price, currency, total_bdt, total_usd)
    VALUES (1, 1, '[Laptop] Lenovo IdeaPad Slim 3 15IRH8', 'Aim Computer & Communication System', 2.00, 128800.00, 'BDT', 257600.00, 2069.04)
");

$expNo = "{$prefix}-EXP-{$year}-0001";
$expStmt = $pdo->prepare("
    INSERT INTO expense_claims (
        id, claim_number, branch_id, local_currency, target_currency,
        employee_name, manager_name, department_name, business_purpose,
        period_from, period_to, submitted_date, conversion_rate,
        subtotal_bdt, subtotal_usd, cash_advance_bdt, cash_advance_usd,
        total_due_bdt, total_due_usd, status, created_by, created_at
    ) VALUES (
        1, ?, 1, 'BDT', 'USD',
        'Ashraful Shihab', 'Carlos Rodriguez', 'IT Enterprise', 'Network Patch Cables & Multiplan Hardware Pickup Transport',
        CURDATE(), CURDATE(), CURDATE(), 124.5020,
        3500.00, 28.11, 0.00, 0.00,
        3500.00, 28.11, 'submitted', 1, NOW()
    )
");
$expStmt->execute([$expNo]);
$pdo->exec("
    INSERT INTO expense_items (expense_claim_id, sort_order, expense_date, description, category, quantity, unit_price, currency, total_bdt, total_usd) VALUES
    (1, 1, CURDATE(), 'Cat6 Patch Cables & RJ45 Connectors', 'Tech Supplies', 1.00, 2300.00, 'BDT', 2300.00, 18.47),
    (1, 2, CURDATE(), 'Vendor Hardware Pickup Conveyance (Mohakhali - Elephant Rd)', 'Transportation', 1.00, 1200.00, 'BDT', 1200.00, 9.64)
");
echo "✓ Sample Requisition ({$reqNo}) & Expense Claim ({$expNo}) seeded.\n";

// 17. Warranties
$pdo->exec("
    INSERT INTO warranties (asset_id, provider, policy_number, start_date, expiry_date, notes) VALUES
    (1, 'Lenovo Onsite Warranty', 'LEN-PSP-88310', '{$year}-01-15', '2029-01-15', '3-year official brand warranty'),
    (4, 'Dell ProSupport Plus', 'DEL-PSP-99402', '{$year}-02-10', '2029-02-10', 'Accidental damage protection included'),
    (6, 'Dell ProSupport Plus', 'DEL-PSP-77210', '{$year}-03-01', '2029-03-01', 'Global Dell ProSupport coverage')
");
echo "✓ Warranties seeded.\n";

// 18. Maintenance Record
$pdo->exec("
    INSERT INTO maintenance_records (id, asset_id, vendor_id, issue, description, status, cost, currency, opened_at, created_by)
    VALUES (1, 8, 1, 'Cooling Fan Noise & Thermal Throttling', 'CPU fan making grinding sound under heavy load', 'open', 4500.00, 'BDT', CURDATE(), 1)
");
echo "✓ Maintenance ticket #1 seeded.\n";

// 19. Audit Logs
try {
    audit('system_initialized', 'system', 1, ['message' => 'Baseline schema & demo dataset initialized', 'prefix' => $prefix]);
    audit('create', 'purchase', 1, ['po_number' => $po1, 'vendor' => 'Aim Computer & Communication System']);
    audit('create', 'asset', 1, ['asset_tag' => "{$prefix}-DHK-100001", 'name' => 'Lenovo IdeaPad Slim 3 15IRH8']);
    audit('assign', 'asset', 1, ['employee_id' => 1, 'condition' => 'good']);
    audit('save_quote_proposal', 'quote_proposal', 1, ['proposal_number' => $rfqNo]);
    audit('create', 'work_order', 1, ['wo_number' => $woNo]);
    audit('save_requisition', 'requisition', 1, ['req_number' => $reqNo]);
} catch (\Throwable $e) {
    // Safe fallback
}
echo "✓ Base audit trails initialized.\n";

echo "\n=======================================================\n";
echo "Demo Dataset Ready! Log in at: http://localhost/nsg_asset/public/\n";
echo "User: admin@noorstaffing.com\n";
echo "Password: admin123\n";
echo "=======================================================\n";
