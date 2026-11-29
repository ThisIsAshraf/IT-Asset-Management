<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;

$pdo = Database::pdo();
echo "=======================================================\n";
echo "NSG IT Assets: Clearing Database (Except Users & Config)\n";
echo "=======================================================\n";

// 'users', 'roles', 'system_settings', and 'schema_migrations' are intentionally preserved
$tablesToClear = [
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
} finally {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

// Record baseline reset event in audit_logs
audit('database_reset', 'system', 1, ['mode' => 'clear_except_users_and_settings']);

echo "\n-------------------------------------------------------\n";
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
echo "Preserved Users: {$userCount} user account(s) remain intact.\n";
echo "Preserved Settings: Branding, Global Prefix, SMTP, Email Signature, and Templates kept.\n";
echo "Database successfully cleaned!\n";
echo "=======================================================\n";
