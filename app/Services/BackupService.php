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
 * and native tar/PharData (.tar.gz) archiving directly inside storage/backups/.
 */
final class BackupService
{
    public static function getBackupDir(): string
    {
        $dir = ROOT_PATH . '/storage/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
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
     * Generate an immediate full backup (.tar.gz containing complete SQL dump + optional uploads).
     *
     * @return array{filename: string, size_bytes: int, size_human: string, tables: int, files_included: int}
     */
    public static function createBackup(bool $includeUploads = true): array
    {
        $backupDir   = self::getBackupDir();
        $timestamp   = date('Ymd_His');
        $stageDir    = "{$backupDir}/.stage_{$timestamp}_" . bin2hex(random_bytes(3));
        $archiveFile = "{$backupDir}/nsg_backup_{$timestamp}.tar.gz";

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        if (!mkdir($stageDir, 0775, true) && !is_dir($stageDir)) {
            throw new RuntimeException('Unable to create staging directory inside storage/backups/. Check folder permissions.');
        }

        $dbBackupFile = "{$stageDir}/db_backup_{$timestamp}.sql";

        try {
            $pdo = Database::pdo();
            $pdo->exec('SET NAMES utf8mb4');

            $allObjects = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
            $baseTables = [];
            $views      = [];

            foreach ($allObjects as $obj) {
                $objName = (string)($obj[0] ?? '');
                $objType = strtoupper((string)($obj[1] ?? 'BASE TABLE'));
                if ($objName === '') {
                    continue;
                }
                if ($objType === 'VIEW') {
                    $views[] = $objName;
                } else {
                    $baseTables[] = $objName;
                }
            }

            $fh = fopen($dbBackupFile, 'wb');
            if ($fh === false) {
                throw new RuntimeException('Unable to write SQL dump in storage/backups/. Check directory permissions.');
            }

            try {
                fwrite($fh, "-- NSG IT Asset Management Complete Backup\n");
                fwrite($fh, '-- Generated: ' . format_dt(gmdate('Y-m-d H:i:s')) . ' (' . app_timezone() . ")\n\n");
                fwrite($fh, "SET NAMES utf8mb4;\n");
                fwrite($fh, "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");
                fwrite($fh, "SET FOREIGN_KEY_CHECKS = 0;\n\n");

                foreach ($baseTables as $t) {
                    $safeTable = str_replace('`', '``', $t);
                    $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_ASSOC);
                    $createSql = (string)($createRow['Create Table'] ?? '');
                    if ($createSql === '') {
                        continue;
                    }

                    fwrite($fh, "-- --------------------------------------------------------\n");
                    fwrite($fh, "-- Table structure for `{$safeTable}`\n");
                    fwrite($fh, "-- --------------------------------------------------------\n");
                    fwrite($fh, "DROP TABLE IF EXISTS `{$safeTable}`;\n{$createSql};\n\n");

                    $colMeta    = $pdo->query("SHOW COLUMNS FROM `{$safeTable}`")->fetchAll(PDO::FETCH_ASSOC);
                    $binaryCols = [];
                    foreach ($colMeta as $cm) {
                        $type = strtolower((string)($cm['Type'] ?? ''));
                        if (str_contains($type, 'blob') || str_contains($type, 'binary')) {
                            $binaryCols[(string)$cm['Field']] = true;
                        }
                    }

                    $stmt = $pdo->query("SELECT * FROM `{$safeTable}`");
                    $rowCount = 0;

                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        if ($rowCount === 0) {
                            fwrite($fh, "-- Dumping data for table `{$safeTable}`\n");
                        }
                        $cols = [];
                        $vals = [];
                        foreach ($row as $colName => $val) {
                            $cols[] = '`' . str_replace('`', '``', (string)$colName) . '`';
                            if ($val === null) {
                                $vals[] = 'NULL';
                            } elseif (isset($binaryCols[(string)$colName])) {
                                $vals[] = ($val === '') ? "''" : ('0x' . bin2hex((string)$val));
                            } else {
                                $vals[] = $pdo->quote((string)$val);
                            }
                        }
                        fwrite($fh, "INSERT INTO `{$safeTable}` (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n");
                        $rowCount++;
                    }
                    $stmt->closeCursor();
                    fwrite($fh, "\n");
                }

                foreach ($views as $v) {
                    $safeView  = str_replace('`', '``', $v);
                    $createRow = $pdo->query("SHOW CREATE VIEW `{$safeView}`")->fetch(PDO::FETCH_ASSOC);
                    $createSql = (string)($createRow['Create View'] ?? '');
                    if ($createSql !== '') {
                        fwrite($fh, "DROP VIEW IF EXISTS `{$safeView}`;\n{$createSql};\n\n");
                    }
                }

                fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
            } finally {
                fclose($fh);
            }

            $filesIncluded = 1;

            if ($includeUploads) {
                $uploadFolders = [
                    ROOT_PATH . '/storage/uploads' => 'storage_uploads',
                    ROOT_PATH . '/public/uploads'  => 'public_uploads',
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
                            $relPath  = str_replace('\\', '/', substr($file->getPathname(), strlen($dirPath) + 1));
                            $destPath = "{$stageDir}/{$archivePrefix}/{$relPath}";
                            $destDir  = dirname($destPath);
                            if (!is_dir($destDir)) {
                                mkdir($destDir, 0775, true);
                            }
                            if (copy($file->getPathname(), $destPath)) {
                                $filesIncluded++;
                            }
                        }
                    }
                }
            }

            if (is_file($archiveFile)) {
                @unlink($archiveFile);
            }

            // Primary: Native GNU tar on Linux/macOS (never touches /tmp or PharData temp files)
            $packedWithTar = false;
            if (PHP_OS_FAMILY !== 'Windows' && function_exists('exec')) {
                $cmd = sprintf(
                    'tar -czf %s -C %s . 2>&1',
                    escapeshellarg($archiveFile),
                    escapeshellarg($stageDir)
                );
                $output   = [];
                $exitCode = 1;
                @exec($cmd, $output, $exitCode);
                if ($exitCode === 0 && is_file($archiveFile) && filesize($archiveFile) > 0) {
                    $packedWithTar = true;
                }
            }

            // Fallback: PharData (for Windows XAMPP or restricted hosts without exec)
            if (!$packedWithTar) {
                $tarFile = "{$stageDir}/nsg_backup_{$timestamp}.tar";
                $phar    = new PharData($tarFile);
                $phar->buildFromDirectory($stageDir);
                $phar->compress(Phar::GZ);
                unset($phar);

                $gzTemp = "{$tarFile}.gz";
                if (is_file($gzTemp)) {
                    rename($gzTemp, $archiveFile);
                }
            }

            if (!is_file($archiveFile) || filesize($archiveFile) === 0) {
                throw new RuntimeException('Failed to finalize compressed .tar.gz backup archive.');
            }

            $bytes = (int)filesize($archiveFile);

            return [
                'filename'       => basename($archiveFile),
                'size_bytes'     => $bytes,
                'size_human'     => self::formatBytes($bytes),
                'tables'         => count($baseTables),
                'files_included' => $filesIncluded,
            ];
        } finally {
            self::removeDirectory($stageDir);
        }
    }

    /**
     * Recursively remove a temporary staging directory.
     */
    private static function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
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
            $targetDow = max(0, min(6, (int)setting('backup_schedule_dow', '0')));
            if ((int)date('w') !== $targetDow) {
                return false;
            }
        } elseif ($freq === 'monthly') {
            $targetDom = max(1, min(28, (int)setting('backup_schedule_dom', '1')));
            if ((int)date('j') !== $targetDom) {
                return false;
            }
        }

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
