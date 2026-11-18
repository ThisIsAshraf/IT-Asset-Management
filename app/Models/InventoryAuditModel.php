<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class InventoryAuditModel
{
    /**
     * Fetch active branches and verification device list for a physical audit session.
     *
     * @return array{branches: array<int, array<string, mixed>>, sid: int, devices: array<int, array<string, mixed>>}
     */
    public static function getSessionData(PDO $pdo, int $sid): array
    {
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll();
        $devices  = [];

        if ($sid > 0) {
            $q = $pdo->prepare('
                SELECT a.id, a.asset_tag, a.name, v.result, v.condition_found
                FROM assets a
                LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.session_id = ?
                WHERE a.branch_id = (SELECT branch_id FROM inventory_sessions WHERE id = ?)
                ORDER BY a.asset_tag
            ');
            $q->execute([$sid, $sid]);
            $devices = $q->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'branches' => $branches,
            'sid'      => $sid,
            'devices'  => $devices,
        ];
    }

    /**
     * Initiate a new physical inventory verification session for a branch and return its ID.
     */
    public static function createSession(PDO $pdo, string $name, int $branchId, int $userId): int
    {
        $pdo->prepare("
            INSERT INTO inventory_sessions(name, branch_id, started_by, status, started_at)
            VALUES (?, ?, ?, 'in_progress', NOW())
        ")->execute([$name, $branchId, $userId]);

        return (int)$pdo->lastInsertId();
    }
}
