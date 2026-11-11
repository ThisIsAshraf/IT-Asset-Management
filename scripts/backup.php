<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$backupDir = ROOT_PATH . '/storage/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0750, true);
}

$timestamp = date('Ymd_His');
$dbBackupFile = "{$backupDir}/db_backup_{$timestamp}.sql";
$archiveFile = "{$backupDir}/nsg_backup_{$timestamp}.tar.gz";

echo "=== NSG IT Assets Automated Backup ===\n";
echo "Backup timestamp: {$timestamp}\n";

// 1. Export MySQL Database
$dbHost = $_ENV['DB_HOST'] ?? '127.0.0.1';
$dbName = $_ENV['DB_NAME'] ?? 'nsg_asset';
$dbUser = $_ENV['DB_USER'] ?? 'root';
$dbPass = $_ENV['DB_PASS'] ?? '';

// Fallback pure-PHP dump if mysqldump CLI is unavailable in Windows/XAMPP path
echo "Dumping database [{$dbName}]...\n";
$pdo = \App\Database::pdo();
$tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

$sqlDump = "-- NSG IT Asset Management Backup\n-- Date: " . date('Y-m-d H:i:s') . "\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";

foreach ($tables as $t) {
    $create = $pdo->query("SHOW CREATE TABLE `{$t}`")->fetch(\PDO::FETCH_ASSOC);
    $sqlDump .= "DROP TABLE IF EXISTS `{$t}`;\n" . $create['Create Table'] . ";\n\n";

    $rows = $pdo->query("SELECT * FROM `{$t}`")->fetchAll(\PDO::FETCH_ASSOC);
    if (!empty($rows)) {
        foreach ($rows as $row) {
            $cols = array_map(fn($c) => "`" . str_replace("`", "``", $c) . "`", array_keys($row));
            $vals = array_map(function ($val) use ($pdo) {
                return $val === null ? 'NULL' : $pdo->quote((string)$val);
            }, array_values($row));
            $sqlDump .= "INSERT INTO `{$t}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        $sqlDump .= "\n";
    }
}
$sqlDump .= "SET FOREIGN_KEY_CHECKS=1;\n";
file_put_contents($dbBackupFile, $sqlDump);
echo "✓ Database exported (" . round(filesize($dbBackupFile) / 1024, 1) . " KB).\n";

// 2. Package database dump and uploaded files into archive
echo "Compressing archive...\n";
$phar = new \PharData(str_replace('.tar.gz', '.tar', $archiveFile));
$phar->addFile($dbBackupFile, basename($dbBackupFile));

$uploadsDir = ROOT_PATH . '/storage/uploads';
if (is_dir($uploadsDir)) {
    $files = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($uploadsDir, \RecursiveDirectoryIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($files as $file) {
        if ($file->isFile() && $file->getFilename() !== '.gitkeep') {
            $phar->addFile($file->getPathname(), 'uploads/' . $file->getFilename());
        }
    }
}

$phar->compress(\Phar::GZ);
unlink(str_replace('.tar.gz', '.tar', $archiveFile)); // Remove uncompressed tar
unlink($dbBackupFile); // Remove raw SQL file

echo "✓ Archive created: " . basename($archiveFile) . " (" . round(filesize($archiveFile) / 1024, 1) . " KB)\n";

// 3. Purge backups older than 30 days
$daysToKeep = 30;
$cutoff = time() - ($daysToKeep * 86400);
foreach (glob("{$backupDir}/nsg_backup_*.tar.gz") as $oldFile) {
    if (filemtime($oldFile) < $cutoff) {
        unlink($oldFile);
        echo "Purged aged backup: " . basename($oldFile) . "\n";
    }
}

echo "=== Backup Complete ===\n";
