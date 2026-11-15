<?php

declare(strict_types=1);

/**
 * CLI Database Migration Runner
 *
 * Usage:
 *   php scripts/migrate.php                            # Apply all pending migrations
 *   php scripts/migrate.php --status                   # Show applied and pending migrations
 *   php scripts/migrate.php --make=add_audit_indexes   # Scaffold a new timestamped .sql migration
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;

$migrationsDir = ROOT_PATH . '/database/migrations';
if (!is_dir($migrationsDir)) {
    mkdir($migrationsDir, 0755, true);
}

// Handle --make=<name> scaffold command
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--make=')) {
        $rawName = trim(substr($arg, 7));
        $slug    = preg_replace('/[^a-z0-9_]+/i', '_', strtolower($rawName));
        $slug    = trim((string)$slug, '_');
        if ($slug === '') {
            fwrite(STDERR, "Error: Provide a valid migration name, e.g. --make=add_audit_indexes\n");
            exit(1);
        }
        $filename = date('Y_m_d_His') . '_' . $slug . '.sql';
        $filepath = $migrationsDir . '/' . $filename;
        file_put_contents($filepath, "-- Migration: {$slug}\n-- Created: " . date('Y-m-d H:i:s') . "\n\n");
        echo "Created migration: database/migrations/{$filename}\n";
        exit(0);
    }
}

$statusOnly = in_array('--status', $argv, true);
$pdo        = Database::pdo();

// 1. Ensure schema_migrations tracking table exists
$pdo->exec('
    CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `migration` varchar(255) NOT NULL,
        `batch` int(10) UNSIGNED NOT NULL DEFAULT 1,
        `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_migration_name` (`migration`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
');

// 2. Discover migration files (.sql and .php) sorted chronologically
$files = glob($migrationsDir . '/*.{sql,php}', GLOB_BRACE) ?: [];
sort($files, SORT_STRING);

$appliedRows = $pdo->query('SELECT migration, batch, applied_at FROM schema_migrations ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$appliedMap  = [];
$maxBatch    = 0;
foreach ($appliedRows as $row) {
    $appliedMap[$row['migration']] = $row;
    $maxBatch = max($maxBatch, (int)$row['batch']);
}

if ($statusOnly) {
    echo "=== Database Migration Status ===\n";
    if (empty($files)) {
        echo "No migration files found in database/migrations/.\n";
        exit(0);
    }
    foreach ($files as $file) {
        $name = basename($file);
        if (isset($appliedMap[$name])) {
            $info = $appliedMap[$name];
            echo sprintf("[APPLIED] %-55s (Batch %d @ %s)\n", $name, $info['batch'], $info['applied_at']);
        } else {
            echo sprintf("[PENDING] %-55s\n", $name);
        }
    }
    exit(0);
}

// 3. Apply pending migrations
$pending = array_filter($files, static fn(string $f): bool => !isset($appliedMap[basename($f)]));

if (empty($pending)) {
    echo "Nothing to migrate. Database schema is up to date.\n";
    exit(0);
}

$nextBatch  = $maxBatch + 1;
$insertStmt = $pdo->prepare('INSERT INTO schema_migrations (migration, batch) VALUES (?, ?)');

foreach ($pending as $file) {
    $name = basename($file);
    $ext  = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    echo "Applying: {$name} ... ";

    try {
        if ($ext === 'sql') {
            $sql     = (string)file_get_contents($file);
            $lines   = preg_split('/\R/', $sql) ?: [];
            $cleaned = [];
            foreach ($lines as $line) {
                if (preg_match('/^\s*--/', $line)) {
                    continue;
                }
                $cleaned[] = $line;
            }
            $statements = array_filter(
                array_map('trim', explode(';', implode("\n", $cleaned))),
                static fn(string $stmt): bool => $stmt !== ''
            );

            foreach ($statements as $stmt) {
                $pdo->exec($stmt);
            }
        } elseif ($ext === 'php') {
            $runner = require $file;
            if (is_callable($runner)) {
                $runner($pdo);
            }
        }

        $insertStmt->execute([$name, $nextBatch]);
        echo "OK\n";
    } catch (Throwable $e) {
        echo "FAILED!\n";
        fwrite(STDERR, "Error in {$name}: " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo "Completed " . count($pending) . " migration(s) in Batch {$nextBatch}.\n";
