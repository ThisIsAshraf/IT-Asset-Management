<?php

declare(strict_types=1);

/**
 * Automated & On-Demand CLI Backup Runner
 *
 * Respects the schedule, media inclusion, and retention settings configured in
 * Admin Panel -> Settings -> Backup & Recovery.
 *
 * Usage:
 *   php scripts/backup.php          # Cron mode: runs only when scheduled window is due
 *   php scripts/backup.php --force  # Immediate CLI backup regardless of schedule
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\BackupService;

$force = in_array('--force', $argv, true);

if (!$force && !BackupService::isScheduledBackupDue()) {
    echo '[' . date('Y-m-d H:i:s') . "] Scheduled backup not due at this hour. Exiting.\n";
    exit(0);
}

echo "=== NSG IT Assets Backup Runner ===\n";

try {
    $includeUploads = setting('backup_include_uploads', '1') === '1';
    $retentionDays  = (int)setting('backup_retention_days', '30');

    $result = BackupService::createBackup($includeUploads);
    $purged = BackupService::purgeExpired($retentionDays);

    $pdo  = Database::pdo();
    $stmt = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
    $stmt->execute(['backup_last_auto_ts', (string)time()]);
    $stmt->execute(['backup_last_status', 'Auto backup completed: ' . $result['filename'] . ' (' . $result['size_human'] . ') at ' . format_dt(gmdate('Y-m-d H:i:s'))]);

    if (function_exists('audit')) {
        audit('auto_backup', 'system', null, [
            'filename' => $result['filename'],
            'size'     => $result['size_human'],
            'tables'   => $result['tables'],
            'files'    => $result['files_included'],
            'purged'   => $purged,
        ]);
    }

    echo "✓ Created archive: {$result['filename']} ({$result['size_human']}, {$result['tables']} tables, {$result['files_included']} files)\n";
    if ($purged > 0) {
        echo "✓ Purged {$purged} expired archive(s) older than {$retentionDays} day(s).\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Backup failed: ' . $e->getMessage() . "\n");
    exit(1);
}
