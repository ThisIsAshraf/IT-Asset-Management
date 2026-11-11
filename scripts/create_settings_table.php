<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$pdo = \App\Database::pdo();

$pdo->exec("
    CREATE TABLE IF NOT EXISTS system_settings (
        `key` VARCHAR(100) PRIMARY KEY,
        `value` TEXT NULL,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$defaults = [
    'app_name' => 'NSG IT Assets',
    'app_logo' => '',
    'sidebar_bg' => '#1e293b',
    'sidebar_text' => '#e2e8f0',
    'sidebar_active' => '#0284c7',
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => '587',
    'smtp_encryption' => 'tls',
    'smtp_username' => '',
    'smtp_password' => '',
    'smtp_from_email' => 'it-alerts@noorstaffing.com',
    'smtp_from_name' => 'NSG Asset Desk',
];

$stmt = $pdo->prepare("INSERT IGNORE INTO system_settings (`key`, `value`) VALUES (?, ?)");
foreach ($defaults as $k => $v) {
    $stmt->execute([$k, $v]);
}

echo "✓ system_settings table ready.\n";
