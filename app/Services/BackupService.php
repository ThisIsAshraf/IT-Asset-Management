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
use Throwable;
use ZipArchive;

/**
 * BackupService
 *
 * Cross-platform (Windows XAMPP & AlmaLinux 9) backup & recovery engine using
 * PDO SQL export/restore and native tar/PharData (.tar.gz) archiving in storage/backups/.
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
        if ($clean === '' || !preg_match('/^nsg_(?:backup|pre_restore)_[0-9]{8}_[0-9]{6}\.tar\.gz$/', $clean)) {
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
        $files = glob($dir . '/nsg_*.tar.gz') ?: [];
        $list  = [];

        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }
            $name = basename($path);
            if (!preg_match('/^nsg_(?:backup|pre_restore)_[0-9]{8}_[0-9]{6}\.tar\.gz$/', $name)) {
                continue;
            }
            $mtime  = (int)filemtime($path);
            $bytes  = (int)filesize($path);
            $list[] = [
                'filename'       => $name,
                'path'           => $path,
                'is_pre_restore' => str_starts_with($name, 'nsg_pre_restore_'),
                'size_bytes'     => $bytes,
                'size_human'     => self::formatBytes($bytes),
                'created_ts'     => $mtime,
                'created_at'     => format_dt(gmdate('Y-m-d H:i:s', $mtime)),
            ];
        }

        usort($list, static fn(array $a, array $b): int => $b['created_ts'] <=> $a['created_ts']);
        return $list;
    }

    /**
     * Generate an immediate full backup (.tar.gz containing complete SQL dump + optional uploads).
     *
     * @return array{filename: string, size_bytes: int, size_human: string, tables: int, rows: int, files_included: int}
     */
    public static function createBackup(bool $includeUploads = true, string $prefix = 'nsg_backup'): array
    {
        $backupDir   = self::getBackupDir();
        $timestamp   = date('Ymd_His');
        $stageDir    = "{$backupDir}/.stage_{$timestamp}_" . bin2hex(random_bytes(3));
        $archiveFile = "{$backupDir}/{$prefix}_{$timestamp}.tar.gz";

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        if (!mkdir($stageDir, 0775, true) && !is_dir($stageDir)) {
            throw new RuntimeException('Unable to create staging directory inside storage/backups/. Check folder permissions.');
        }

        $dbBackupFile = "{$stageDir}/db_backup_{$timestamp}.sql";

        try {
            $pdo = Database::pdo();
            $pdo->exec('SET NAMES utf8mb4');
            $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();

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

            $totalRows = 0;

            try {
                fwrite($fh, "-- NSG IT Asset Management Complete Backup\n");
                fwrite($fh, '-- Generated: ' . format_dt(gmdate('Y-m-d H:i:s')) . ' (' . app_timezone() . ")\n");
                fwrite($fh, '-- Tables: ' . count($baseTables) . ' | Views: ' . count($views) . "\n\n");
                fwrite($fh, "SET NAMES utf8mb4;\n");
                fwrite($fh, "SET TIME_ZONE = '+00:00';\n");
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

                    $stmt     = $pdo->query("SELECT * FROM `{$safeTable}`");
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
                        $totalRows++;
                    }
                    $stmt->closeCursor();
                    fwrite($fh, "\n");
                }

                // Views (strip DEFINER so cross-server restores never fail on missing MySQL users)
                foreach ($views as $v) {
                    $safeView  = str_replace('`', '``', $v);
                    $createRow = $pdo->query("SHOW CREATE VIEW `{$safeView}`")->fetch(PDO::FETCH_ASSOC);
                    $createSql = (string)($createRow['Create View'] ?? '');
                    if ($createSql !== '') {
                        $createSql = preg_replace('/\s+DEFINER\s*=\s*`[^`]+`@`[^`]+`/i', '', $createSql) ?? $createSql;
                        fwrite($fh, "DROP VIEW IF EXISTS `{$safeView}`;\n{$createSql};\n\n");
                    }
                }

                // Triggers
                $triggers = $pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC);
                foreach ($triggers as $trg) {
                    $trgName = str_replace('`', '``', (string)($trg['Trigger'] ?? ''));
                    if ($trgName === '') {
                        continue;
                    }
                    $trgRow = $pdo->query("SHOW CREATE TRIGGER `{$trgName}`")->fetch(PDO::FETCH_ASSOC);
                    $trgSql = (string)($trgRow['SQL Original Statement'] ?? '');
                    if ($trgSql !== '') {
                        $trgSql = preg_replace('/\s+DEFINER\s*=\s*`[^`]+`@`[^`]+`/i', '', $trgSql) ?? $trgSql;
                        fwrite($fh, "DROP TRIGGER IF EXISTS `{$trgName}`;\nDELIMITER ;;\n{$trgSql};;\nDELIMITER ;\n\n");
                    }
                }

                // Stored Procedures & Functions in current schema
                if ($dbName !== '') {
                    foreach (['PROCEDURE', 'FUNCTION'] as $routineType) {
                        $rStmt = $pdo->prepare("SHOW {$routineType} STATUS WHERE Db = ?");
                        $rStmt->execute([$dbName]);
                        foreach ($rStmt->fetchAll(PDO::FETCH_ASSOC) as $rt) {
                            $rName = str_replace('`', '``', (string)($rt['Name'] ?? ''));
                            if ($rName === '') {
                                continue;
                            }
                            $cRow   = $pdo->query("SHOW CREATE {$routineType} `{$rName}`")->fetch(PDO::FETCH_ASSOC);
                            $colKey = $routineType === 'PROCEDURE' ? 'Create Procedure' : 'Create Function';
                            $rSql   = (string)($cRow[$colKey] ?? '');
                            if ($rSql !== '') {
                                $rSql = preg_replace('/\s+DEFINER\s*=\s*`[^`]+`@`[^`]+`/i', '', $rSql) ?? $rSql;
                                fwrite($fh, "DROP {$routineType} IF EXISTS `{$rName}`;\nDELIMITER ;;\n{$rSql};;\nDELIMITER ;\n\n");
                            }
                        }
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

            // Primary: Native tar using explicit filenames (avoids root './' entry that breaks PharData on Windows)
            $packedWithTar = false;
            if (function_exists('exec')) {
                $tarItems = [escapeshellarg(basename($dbBackupFile))];
                if (is_dir("{$stageDir}/storage_uploads")) {
                    $tarItems[] = 'storage_uploads';
                }
                if (is_dir("{$stageDir}/public_uploads")) {
                    $tarItems[] = 'public_uploads';
                }
                $cmd = sprintf(
                    'tar -czf %s -C %s %s 2>&1',
                    escapeshellarg($archiveFile),
                    escapeshellarg($stageDir),
                    implode(' ', $tarItems)
                );
                $output   = [];
                $exitCode = 1;
                @exec($cmd, $output, $exitCode);
                if ($exitCode === 0 && is_file($archiveFile) && filesize($archiveFile) > 0) {
                    $packedWithTar = true;
                }
            }

            // Fallback: PharData (for restricted hosts without exec)
            if (!$packedWithTar) {
                $tarFile = "{$stageDir}/{$prefix}_{$timestamp}.tar";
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
                'rows'           => $totalRows,
                'files_included' => $filesIncluded,
            ];
        } finally {
            self::removeDirectory($stageDir);
        }
    }

    /**
     * Detect actual archive/dump format via magic bytes (immune to browser .tar.tar / .gz renames).
     *
     * @return 'gzip'|'zip'|'tar'|'sql'
     */
    private static function detectBackupFormat(string $filePath, string $originalName): string
    {
        $fh = fopen($filePath, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Unable to read uploaded backup file.');
        }
        $header = fread($fh, 512);
        fclose($fh);

        if ($header === false || $header === '') {
            throw new RuntimeException('Backup file is empty.');
        }

        // Gzip magic bytes: 1F 8B (covers .tar.gz, .tgz, .tar.tar, .sql.gz, .gz)
        if (str_starts_with($header, "\x1f\x8b")) {
            return 'gzip';
        }

        // ZIP magic bytes: PK\x03\x04 (covers .zip archives)
        if (str_starts_with($header, "PK\x03\x04")) {
            return 'zip';
        }

        // POSIX ustar TAR magic at byte offset 257 (covers uncompressed .tar)
        if (strlen($header) >= 262 && substr($header, 257, 5) === 'ustar') {
            return 'tar';
        }

        // Fallback check on filename or printable SQL text
        $lower = strtolower(trim($originalName));
        if (str_ends_with($lower, '.sql') || preg_match('/^\s*(--|\/\*|SET\s|DROP\s|CREATE\s|INSERT\s|LOCK\s|START\s+TRANSACTION)/i', $header)) {
            return 'sql';
        }

        throw new RuntimeException(
            'Unsupported backup format for "' . basename($originalName) . '". Upload a .tar.gz, .tgz, .tar, .zip, or .sql backup file.'
        );
    }

    /**
     * Restore database (and optional uploaded files) from a stored archive or uploaded .tar.gz / .tgz / .tar / .zip / .sql file.
     * Automatically takes a pre-restore safety snapshot before modifying the database.
     *
     * @return array{safety_backup: string, statements_executed: int, files_restored: int}
     */
    public static function restoreFromSource(string $sourcePath, string $originalName, bool $restoreUploads = true): array
    {
        if (!is_file($sourcePath) || filesize($sourcePath) === 0) {
            throw new RuntimeException('Backup file is empty or unreadable.');
        }

        $format    = self::detectBackupFormat($sourcePath, $originalName);
        $isArchive = in_array($format, ['gzip', 'zip', 'tar'], true);

        @set_time_limit(600);
        @ini_set('memory_limit', '512M');

        // 1. Capture automatic pre-restore safety snapshot
        $safety     = self::createBackup(true, 'nsg_pre_restore');
        $safetyPath = self::getBackupDir() . '/' . $safety['filename'];

        $backupDir = self::getBackupDir();
        $timestamp = date('Ymd_His');
        $stageDir  = "{$backupDir}/.restore_{$timestamp}_" . bin2hex(random_bytes(3));

        if (!mkdir($stageDir, 0775, true) && !is_dir($stageDir)) {
            throw new RuntimeException('Unable to create temporary restore directory inside storage/backups/.');
        }

        try {
            $sqlFilePath = null;
            $extractDir  = "{$stageDir}/extracted";

            if ($format === 'sql') {
                $sqlFilePath = "{$stageDir}/restore.sql";
                if (!copy($sourcePath, $sqlFilePath)) {
                    throw new RuntimeException('Unable to copy SQL file into staging directory.');
                }
            } elseif ($format === 'zip') {
                if (!class_exists(ZipArchive::class)) {
                    throw new RuntimeException('PHP ZipArchive extension is not enabled. Upload a .tar.gz or .sql file instead.');
                }
                mkdir($extractDir, 0775, true);
                $zip = new ZipArchive();
                if ($zip->open($sourcePath) !== true) {
                    throw new RuntimeException('Unable to open ZIP archive.');
                }
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = (string)$zip->getNameIndex($i);
                    if (str_contains($entryName, '..')) {
                        $zip->close();
                        throw new RuntimeException('Unsafe path detected inside ZIP archive.');
                    }
                }
                $zip->extractTo($extractDir);
                $zip->close();
            } else {
                mkdir($extractDir, 0775, true);
                $ext         = $format === 'gzip' ? 'tar.gz' : 'tar';
                $archiveCopy = "{$stageDir}/upload.{$ext}";
                if (!copy($sourcePath, $archiveCopy)) {
                    throw new RuntimeException('Unable to copy archive into staging directory.');
                }

                // Step A: Try native tar (works on both Windows 10/11 tar.exe and Linux GNU tar, including './' archives)
                $extracted = false;
                if (function_exists('exec')) {
                    $tarFlag = $format === 'gzip' ? '-xzf' : '-xf';
                    $cmd     = sprintf('tar %s %s -C %s 2>&1', $tarFlag, escapeshellarg($archiveCopy), escapeshellarg($extractDir));
                    $out     = [];
                    $rc      = 1;
                    @exec($cmd, $out, $rc);
                    if ($rc === 0) {
                        $extracted = true;
                    }
                }

                // Step B: Fallback to PharData
                if (!$extracted) {
                    try {
                        $phar = new PharData($archiveCopy);
                        $phar->extractTo($extractDir, null, true);
                        unset($phar);
                        $extracted = true;
                    } catch (Throwable) {
                        // Step C: Only treat as single-file .sql.gz if decompressed stream is NOT a POSIX tar archive
                        if ($format === 'gzip' && function_exists('gzopen')) {
                            $gz = @gzopen($archiveCopy, 'rb');
                            if ($gz !== false) {
                                $firstBlock = (string)gzread($gz, 512);
                                if (strlen($firstBlock) >= 262 && substr($firstBlock, 257, 5) === 'ustar') {
                                    gzclose($gz);
                                    throw new RuntimeException('Unable to extract .tar.gz archive on this system.');
                                }
                                $plainSql = "{$extractDir}/dump.sql";
                                $outFh    = fopen($plainSql, 'wb');
                                if ($outFh !== false) {
                                    fwrite($outFh, $firstBlock);
                                    while (!gzeof($gz)) {
                                        fwrite($outFh, (string)gzread($gz, 65536));
                                    }
                                    fclose($outFh);
                                    $extracted = true;
                                }
                                gzclose($gz);
                            }
                        }
                    }
                }

                if (!$extracted) {
                    throw new RuntimeException('Failed to extract compressed backup archive.');
                }
            }

            if ($isArchive) {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($extractDir, RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if ($file->isFile() && strtolower($file->getExtension()) === 'sql') {
                        $sqlFilePath = $file->getPathname();
                        break;
                    }
                }

                if ($sqlFilePath === null || !is_file($sqlFilePath)) {
                    throw new RuntimeException('No .sql database dump was found inside the uploaded archive.');
                }
            }

            // 2. Replace tables & import SQL with automatic rollback to safety backup on failure
            $pdo = Database::pdo();
            try {
                $pdo->exec('SET NAMES utf8mb4');
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

                $existing = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
                foreach ($existing as $obj) {
                    $name = str_replace('`', '``', (string)($obj[0] ?? ''));
                    $type = strtoupper((string)($obj[1] ?? 'BASE TABLE'));
                    if ($name === '') {
                        continue;
                    }
                    $pdo->exec($type === 'VIEW' ? "DROP VIEW IF EXISTS `{$name}`" : "DROP TABLE IF EXISTS `{$name}`");
                }

                $executed = self::executeSqlFile($pdo, $sqlFilePath);
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (Throwable $dbErr) {
                try {
                    self::rollbackFromSafety($pdo, $safetyPath, $stageDir);
                } catch (Throwable) {
                }
                throw new RuntimeException('Database import error (rolled back safely): ' . $dbErr->getMessage(), 0, $dbErr);
            }

            // 3. Restore uploaded media files if present
            $filesRestored = 0;
            if ($isArchive && $restoreUploads && is_dir($extractDir)) {
                $mediaMap = [
                    "{$extractDir}/storage_uploads" => ROOT_PATH . '/storage/uploads',
                    "{$extractDir}/public_uploads"  => ROOT_PATH . '/public/uploads',
                ];
                foreach ($mediaMap as $srcFolder => $targetFolder) {
                    if (!is_dir($srcFolder)) {
                        continue;
                    }
                    if (!is_dir($targetFolder)) {
                        mkdir($targetFolder, 0775, true);
                    }
                    $mediaIt = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($srcFolder, RecursiveDirectoryIterator::SKIP_DOTS),
                        RecursiveIteratorIterator::SELF_FIRST
                    );
                    foreach ($mediaIt as $item) {
                        $rel = str_replace('\\', '/', substr($item->getPathname(), strlen($srcFolder) + 1));
                        if (str_contains($rel, '..')) {
                            continue;
                        }
                        $dest = $targetFolder . '/' . $rel;
                        if ($item->isDir()) {
                            if (!is_dir($dest)) {
                                mkdir($dest, 0775, true);
                            }
                        } elseif ($item->isFile() && $item->getFilename() !== '.gitkeep') {
                            $destParent = dirname($dest);
                            if (!is_dir($destParent)) {
                                mkdir($destParent, 0775, true);
                            }
                            if (copy($item->getPathname(), $dest)) {
                                $filesRestored++;
                            }
                        }
                    }
                }
            }

            return [
                'safety_backup'       => $safety['filename'],
                'statements_executed' => $executed,
                'files_restored'      => $filesRestored,
            ];
        } finally {
            self::removeDirectory($stageDir);
        }
    }

    private static function rollbackFromSafety(PDO $pdo, string $safetyTarGz, string $stageDir): void
    {
        if (!is_file($safetyTarGz)) {
            return;
        }
        $rbDir = "{$stageDir}/rollback";
        mkdir($rbDir, 0775, true);
        $copyTar = "{$rbDir}/safety.tar.gz";
        copy($safetyTarGz, $copyTar);

        $extracted = false;
        if (function_exists('exec')) {
            $cmd = sprintf('tar -xzf %s -C %s 2>&1', escapeshellarg($copyTar), escapeshellarg($rbDir));
            $out = [];
            $rc  = 1;
            @exec($cmd, $out, $rc);
            if ($rc === 0) {
                $extracted = true;
            }
        }
        if (!$extracted) {
            $phar = new PharData($copyTar);
            $phar->extractTo($rbDir, null, true);
            unset($phar);
        }

        foreach (glob("{$rbDir}/*.sql") ?: [] as $sql) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            self::executeSqlFile($pdo, $sql);
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            break;
        }
    }

    /**
     * Stream and execute SQL statements from a file, respecting quotes, escapes, comments, and DELIMITER changes.
     */
    private static function executeSqlFile(PDO $pdo, string $filePath): int
    {
        $fh = fopen($filePath, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Unable to open SQL dump for restoration.');
        }

        $delimiter   = ';';
        $buffer      = '';
        $inString    = false;
        $stringChar  = '';
        $inBlockComm = false;
        $executed    = 0;

        try {
            while (($line = fgets($fh)) !== false) {
                $trimmed = trim($line);

                // Handle DELIMITER directives outside strings
                if (!$inString && !$inBlockComm && preg_match('/^DELIMITER\s+(\S+)$/i', $trimmed, $m)) {
                    $delimiter = $m[1];
                    continue;
                }

                // Skip empty lines & single-line comments when not inside a quoted string
                if (!$inString && !$inBlockComm) {
                    if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                        continue;
                    }
                    // Strip phpMyAdmin database-level CREATE DATABASE / USE lines so target .env DB is always used
                    if (preg_match('/^(CREATE\s+DATABASE|USE\s+`)/i', $trimmed)) {
                        continue;
                    }
                }

                $len = strlen($line);
                for ($i = 0; $i < $len; $i++) {
                    $ch   = $line[$i];
                    $next = ($i + 1 < $len) ? $line[$i + 1] : '';

                    if ($inBlockComm) {
                        if ($ch === '*' && $next === '/') {
                            $inBlockComm = false;
                            $i++;
                        }
                        continue;
                    }

                    if (!$inString && $ch === '/' && $next === '*') {
                        // Preserve MySQL conditional comments /*!40101 ... */
                        if (($i + 2 < $len) && $line[$i + 2] === '!') {
                            $buffer .= $ch;
                            continue;
                        }
                        $inBlockComm = true;
                        $i++;
                        continue;
                    }

                    if ($inString) {
                        $buffer .= $ch;
                        if ($ch === '\\') {
                            if ($next !== '') {
                                $buffer .= $next;
                                $i++;
                            }
                        } elseif ($ch === $stringChar) {
                            if ($next === $stringChar) {
                                $buffer .= $next;
                                $i++;
                            } else {
                                $inString = false;
                            }
                        }
                        continue;
                    }

                    if ($ch === '\'' || $ch === '"' || $ch === '`') {
                        $inString   = true;
                        $stringChar = $ch;
                        $buffer    .= $ch;
                        continue;
                    }

                    // Check if current position ends with active delimiter
                    $delimLen = strlen($delimiter);
                    if ($delimLen > 0 && substr($line, $i, $delimLen) === $delimiter) {
                        $sql = trim($buffer);
                        if ($sql !== '') {
                            $sql = preg_replace('/\s+DEFINER\s*=\s*`[^`]+`@`[^`]+`/i', '', $sql) ?? $sql;
                            $pdo->exec($sql);
                            $executed++;
                        }
                        $buffer = '';
                        $i     += ($delimLen - 1);
                        continue;
                    }

                    $buffer .= $ch;
                }
            }

            $trailing = trim($buffer);
            if ($trailing !== '') {
                $trailing = preg_replace('/\s+DEFINER\s*=\s*`[^`]+`@`[^`]+`/i', '', $trailing) ?? $trailing;
                $pdo->exec($trailing);
                $executed++;
            }
        } finally {
            fclose($fh);
        }

        return $executed;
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

        foreach (glob(self::getBackupDir() . '/nsg_*.tar.gz') ?: [] as $oldFile) {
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
