<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;

$pdo = Database::pdo();
echo "=======================================================\n";
echo "NSG IT Assets: Clearing Database (Except Users & Roles)\n";
echo "=======================================================\n";

// Disable foreign key constraints so truncation order does not fail
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

// All tables to be wiped — 'users', 'roles', and 'system_settings' are intentionally excluded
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
    'purchases',
    'vendors',
    'employees',
    'departments',
    'branches',
    'asset_categories',
];

foreach ($tablesToClear as $table) {
    try {
        $pdo->exec("DELETE FROM `{$table}`");
        $pdo->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        echo "✓ Cleared and reset: {$table}\n";
    } catch (\Throwable $e) {
        echo "! Skipped/Error on {$table}: " . $e->getMessage() . "\n";
    }
}

// Re-enable foreign key constraints
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "\n-------------------------------------------------------\n";
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
echo "Preserved Users: {$userCount} user account(s) remain intact.\n";
echo "Database successfully cleaned!\n";
echo "=======================================================\n";
