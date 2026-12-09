<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Database;
use App\Models\OrganizationModel;

$pdo     = Database::pdo();
$updated = OrganizationModel::syncLegacyEmployeeCodes($pdo);

if (empty($updated)) {
    echo "All employee IDs already match their assigned Branch and Department.\n";
    exit(0);
}

echo "Updated " . count($updated) . " legacy employee ID(s):\n";
foreach ($updated as $row) {
    echo " - #{$row['id']} {$row['name']}: {$row['old_code']} -> {$row['new_code']}\n";
}
