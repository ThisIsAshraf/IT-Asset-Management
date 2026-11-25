<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;

$pdo = Database::pdo();
echo "=======================================================\n";
echo "NSG IT Assets: Clearing Database (Except Users & Roles)\n";
echo "=======================================================\n";

// 'users', 'roles', 'system_settings', and 'schema_migrations' are intentionally preserved
$tablesToClear = [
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
    'work_order_items',
    'work_orders',
    'purchases',
    'vendors',
    'employees',
    'departments',
    'branches',
    'asset_categories',
];

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
try {
    foreach ($tablesToClear as $table) {
        try {
            $pdo->exec("DELETE FROM `{$table}`");
            $pdo->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
            echo "✓ Cleared and reset: {$table}\n";
        } catch (\Throwable $e) {
            echo "! Skipped/Error on {$table}: " . $e->getMessage() . "\n";
        }
    }

    // Ensure employees.work_mode column exists before seeding
    $hasWorkMode = (bool)$pdo->query("SHOW COLUMNS FROM `employees` LIKE 'work_mode'")->fetch();
    if (!$hasWorkMode) {
        $pdo->exec("ALTER TABLE `employees` ADD COLUMN `work_mode` ENUM('onsite', 'wfh', 'hybrid') NOT NULL DEFAULT 'onsite' AFTER `branch_id`");
        echo "✓ Schema sync: Added 'work_mode' column to employees\n";
    }
} finally {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

// Record baseline reset event in audit_logs
audit('database_reset', 'system', 1, ['mode' => 'clear_except_users_and_settings']);

echo "\n-------------------------------------------------------\n";
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
echo "Preserved Users: {$userCount} user account(s) remain intact.\n";
echo "Preserved Settings: Branding, SMTP, Timezone, and Templates kept.\n";
echo "Database successfully cleaned!\n";
echo "=======================================================\n";
