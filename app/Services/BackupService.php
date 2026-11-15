<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use PDO;
use Phar;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * BackupService
 *
 * Cross-platform (Windows XAMPP & AlmaLinux 9) backup engine using PDO SQL export
 * and native PharData (.tar.gz) archiving into storage/backups/.
 */
final class BackupService
{
    public static function getBackupDir(): string
    {
        $dir = ROOT_PATH . '/storage/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        return $dir;
    }

    /**
     * Validate and resolve a backup filename inside storage/backups/ (prevents path traversal).
     */
    public static function resolveArchivePath(string $filename): ?string
    {
        $clean = basename(trim($filename));
        if ($clean === '' || !preg_match('/^nsg_backup_[0-9]{8}_[0-9]{6}\.tar\.gz$/', $clean)) {
            return null;
        }
        $fullPath = self::getBackupDir() . '/' . $clean;
        return is_file($fullPath) ? $fullPath : null;
    }

    /**
     * List all existing backup archives sorted newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listBackups(): array
    {
        $dir   = self::getBackupDir();
        $files = glob($dir . '/nsg_backup_*.tar.gz') ?: [];
        $list  = [];

        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }
            $mtime = (int)filemtime($path);
            $bytes = (int)filesize($path);
            $list[] = [
                'filename'   => basename($path),
                'path'       => $path,
                'size_bytes' => $bytes,
                'size_human' => self::formatBytes($bytes),
                'created_ts' => $mtime,
                'created_at' => format_dt(gmdate('Y-m-d H:i:s', $mtime)),
            ];
        }

        usort($list, static fn(array $a, array $b): int => $b['created_ts'] <=> $a['created_ts']);
        return $list;
    }

    /**
     * Generate an immediate full backup (.tar.gz containing SQL dump + optional uploads).
     *
     * @return array{filename: string, size_bytes: int, size_human: string, tables: int, files_included: int}
     */
    public static function createBackup(bool $includeUploads = true): array
    {
        $backupDir    = self::getBackupDir();
        $timestamp    = date('Ymd_His');
        $dbBackupFile = "{$backupDir}/db_backup_{$timestamp}.sql";
        $tarFile      = "{$backupDir}/nsg_backup_{$timestamp}.tar";
        $archiveFile  = "{$backupDir}/nsg_backup_{$timestamp}.tar.gz";

        @set_time_limit(300);

        $pdo    = Database::pdo();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        $fh = fopen($dbBackupFile, 'wb');
        if ($fh === false) {
            throw new RuntimeException('Unable to write temporary SQL dump in storage/backups/.');
        }

        try {
            fwrite($fh, "-- NSG IT Asset Management Backup\n");
            fwrite($fh, '-- Generated: ' . format_dt(gmdate('Y-m-d H:i:s')) . ' (' . app_timezone() . ")\n\n");
            fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");

            foreach ($tables as $t) {
                $safeTable = str_replace('`', '``', (string)$t);
                $create    = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_ASSOC);
                fwrite($fh, "DROP TABLE IF EXISTS `{$safeTable}`;\n" . ($create['Create Table'] ?? '') . ";\n\n");

                $stmt = $pdo->query("SELECT * FROM `{$safeTable}`");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $cols = array_map(static fn($c): string => '`' . str_replace('`', '``', (string)$c) . '`', array_keys($row));
                    $vals = array_map(static fn($v): string => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
                    fwrite($fh, "INSERT INTO `{$safeTable}` (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n");
                }
                fwrite($fh, "\n");
            }

            fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($fh);
        }

        if (is_file($tarFile)) {
            @unlink($tarFile);
        }
        if (is_file($archiveFile)) {
            @unlink($archiveFile);
        }

        $filesIncluded = 1;
        $phar          = new PharData($tarFile);
        $phar->addFile($dbBackupFile, basename($dbBackupFile));

        if ($includeUploads) {
            $uploadFolders = [
                ROOT_PATH . '/storage/uploads' => 'storage_uploads/',
                ROOT_PATH . '/public/uploads'  => 'public_uploads/',
            ];

            foreach ($uploadFolders as $dirPath => $archivePrefix) {
                if (!is_dir($dirPath)) {
                    continue;
                }
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dirPath, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($iterator as $file) {
                    if ($file->isFile() && $file->getFilename() !== '.gitkeep') {
                        $phar->addFile($file->getPathname(), $archivePrefix . $file->getFilename());
                        $filesIncluded++;
                    }
                }
            }
        }

        $phar->compress(Phar::GZ);
        unset($phar);

        @unlink($tarFile);
        @unlink($dbBackupFile);

        if (!is_file($archiveFile)) {
            throw new RuntimeException('Failed to finalize compressed .tar.gz backup archive.');
        }

        $bytes = (int)filesize($archiveFile);

        return [
            'filename'       => basename($archiveFile),
            'size_bytes'     => $bytes,
            'size_human'     => self::formatBytes($bytes),
            'tables'         => count($tables),
            'files_included' => $filesIncluded,
        ];
    }

    /**
     * Delete a specific backup archive by filename.
     */
    public static function deleteBackup(string $filename): bool
    {
        $path = self::resolveArchivePath($filename);
        if ($path === null) {
            return false;
        }
        return @unlink($path);
    }

    /**
     * Purge archives older than $retentionDays (0 = keep forever).
     */
    public static function purgeExpired(int $retentionDays): int
    {
        if ($retentionDays <= 0) {
            return 0;
        }
        $cutoff  = time() - ($retentionDays * 86400);
        $deleted = 0;

        foreach (glob(self::getBackupDir() . '/nsg_backup_*.tar.gz') ?: [] as $oldFile) {
            if (is_file($oldFile) && (int)filemtime($oldFile) < $cutoff && @unlink($oldFile)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    /**
     * Determine whether an automated scheduled backup is due right now (used by scripts/backup.php).
     */
    public static function isScheduledBackupDue(): bool
    {
        $freq = strtolower(trim((string)setting('backup_schedule_freq', 'daily')));
        if ($freq === '' || $freq === 'disabled') {
            return false;
        }

        $targetHour = max(0, min(23, (int)setting('backup_schedule_hour', '2')));
        $nowHour    = (int)date('G');
        if ($nowHour !== $targetHour) {
            return false;
        }

        if ($freq === 'weekly') {
            $targetDow = max(0, min(6, (int)setting('backup_schedule_dow', '0'))); // 0 = Sunday
            if ((int)date('w') !== $targetDow) {
                return false;
            }
        } elseif ($freq === 'monthly') {
            $targetDom = max(1, min(28, (int)setting('backup_schedule_dom', '1')));
            if ((int)date('j') !== $targetDom) {
                return false;
            }
        }

        // Prevent duplicate runs within the same hour window
        $lastRun = (int)setting('backup_last_auto_ts', '0');
        if ($lastRun > 0 && (time() - $lastRun) < 3300) {
            return false;
        }

        return true;
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1048576, 2) . ' MB';
    }
}
