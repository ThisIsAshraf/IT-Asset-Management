<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;
use Throwable;

final class InventoryAuditModel
{
    /**
     * Fetch active branches, session history list, and active session details/devices.
     *
     * @return array<string, mixed>
     */
    public static function getSessionData(PDO $pdo, int $sid): array
    {
        $branches = $pdo->query('SELECT id, name, code FROM branches WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

        $sessions = $pdo->query('
            SELECT s.*, b.name AS branch_name, b.code AS branch_code, u.name AS starter_name,
                   (SELECT COUNT(*) FROM assets a WHERE a.branch_id = s.branch_id AND a.status != "retired") AS expected_count,
                   (SELECT COUNT(*) FROM inventory_verifications v WHERE v.session_id = s.id) AS checked_count,
                   (SELECT COUNT(*) FROM inventory_verifications v WHERE v.session_id = s.id AND v.result = "verified") AS verified_count,
                   (SELECT COUNT(*) FROM inventory_verifications v WHERE v.session_id = s.id AND v.result != "verified") AS issue_count
            FROM inventory_sessions s
            JOIN branches b ON b.id = s.branch_id
            LEFT JOIN users u ON u.id = s.started_by
            ORDER BY FIELD(s.status, "in_progress", "completed", "cancelled"), s.id DESC
            LIMIT 50
        ')->fetchAll(PDO::FETCH_ASSOC);

        $session = null;
        $devices = [];

        if ($sid > 0) {
            $sStmt = $pdo->prepare('
                SELECT s.*, b.name AS branch_name, b.code AS branch_code, u.name AS starter_name
                FROM inventory_sessions s
                JOIN branches b ON b.id = s.branch_id
                LEFT JOIN users u ON u.id = s.started_by
                WHERE s.id = ?
                LIMIT 1
            ');
            $sStmt->execute([$sid]);
            $session = $sStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($session) {
                $q = $pdo->prepare('
                    SELECT a.id, a.asset_tag, a.previous_asset_tag, a.name, a.serial_number, a.status AS asset_status,
                           c.name AS category_name, e.name AS assigned_to, e.employee_code,
                           v.id AS verification_id, v.result, v.condition_found, v.notes, v.verified_at,
                           vu.name AS verified_by_name
                    FROM assets a
                    LEFT JOIN asset_categories c ON c.id = a.category_id
                    LEFT JOIN asset_assignments aa ON aa.asset_id = a.id AND aa.returned_at IS NULL
                    LEFT JOIN employees e ON e.id = aa.employee_id
                    LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.session_id = ?
                    LEFT JOIN users vu ON vu.id = v.verified_by
                    WHERE (a.branch_id = ? AND a.status != "retired")
                       OR v.id IS NOT NULL
                    ORDER BY (v.result IS NOT NULL) ASC, a.asset_tag ASC
                ');
                $q->execute([$sid, (int)$session['branch_id']]);
                $devices = $q->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $sid = 0;
            }
        }

        return [
            'branches' => $branches,
            'sessions' => $sessions,
            'sid'      => $sid,
            'session'  => $session,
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

    /**
     * Upsert a single asset verification row safely (works with or without a composite unique index).
     */
    public static function upsertVerification(
        PDO $pdo,
        int $sessionId,
        int $assetId,
        string $result,
        string $condFound,
        ?string $notes,
        int $userId
    ): void {
        $check = $pdo->prepare('SELECT id FROM inventory_verifications WHERE session_id = ? AND asset_id = ? LIMIT 1');
        $check->execute([$sessionId, $assetId]);
        $existingId = (int)($check->fetchColumn() ?: 0);

        if ($existingId > 0) {
            $pdo->prepare('
                UPDATE inventory_verifications
                SET result = ?, condition_found = ?, notes = ?, verified_by = ?, verified_at = NOW()
                WHERE id = ?
            ')->execute([$result, $condFound, $notes, $userId, $existingId]);
        } else {
            $pdo->prepare('
                INSERT INTO inventory_verifications(session_id, asset_id, result, condition_found, notes, verified_by, verified_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ')->execute([$sessionId, $assetId, $result, $condFound, $notes, $userId]);
        }
    }

    /**
     * Look up an asset by tag, previous tag, or serial number and verify it in the active session.
     * Automatically detects if the asset belongs to a different branch ('location_mismatch').
     *
     * @return array{asset_tag: string, asset_name: string, result: string, branch_code: string}
     */
    public static function scanAndVerify(PDO $pdo, int $sessionId, string $code, string $condFound, int $userId): array
    {
        $sStmt = $pdo->prepare('SELECT id, branch_id, status FROM inventory_sessions WHERE id = ? LIMIT 1');
        $sStmt->execute([$sessionId]);
        $session = $sStmt->fetch(PDO::FETCH_ASSOC);
        if (!$session) {
            throw new RuntimeException('Audit session not found.');
        }
        if ($session['status'] !== 'in_progress') {
            throw new RuntimeException('This audit session is already closed.');
        }

        $aStmt = $pdo->prepare('
            SELECT a.id, a.asset_tag, a.name, a.branch_id, a.status, b.code AS branch_code
            FROM assets a
            LEFT JOIN branches b ON b.id = a.branch_id
            WHERE a.asset_tag = ? OR a.previous_asset_tag = ? OR a.serial_number = ?
            LIMIT 1
        ');
        $aStmt->execute([$code, $code, $code]);
        $asset = $aStmt->fetch(PDO::FETCH_ASSOC);

        if (!$asset) {
            throw new RuntimeException("No asset found matching '{$code}'.");
        }

        $expectedBranchId = (int)$session['branch_id'];
        $actualBranchId   = (int)$asset['branch_id'];
        $result           = ($actualBranchId !== $expectedBranchId) ? 'location_mismatch' : 'verified';
        $note             = ($result === 'location_mismatch')
            ? 'Scanned during floor audit; registered branch is ' . ($asset['branch_code'] ?? 'other')
            : 'Verified via barcode/serial scan';

        self::upsertVerification($pdo, $sessionId, (int)$asset['id'], $result, $condFound, $note, $userId);

        return [
            'asset_tag'   => (string)$asset['asset_tag'],
            'asset_name'  => (string)$asset['name'],
            'result'      => $result,
            'branch_code' => (string)($asset['branch_code'] ?? ''),
        ];
    }

    /**
     * Finalize and lock an inventory audit session, optionally marking all unchecked devices as 'missing'.
     *
     * @return int Number of unchecked devices auto-marked as missing
     */
    public static function completeSession(
        PDO $pdo,
        int $sessionId,
        bool $markUncheckedMissing,
        bool $syncAssetStatusMissing,
        int $userId
    ): int {
        $pdo->beginTransaction();
        try {
            $sStmt = $pdo->prepare('SELECT id, branch_id, status FROM inventory_sessions WHERE id = ? FOR UPDATE');
            $sStmt->execute([$sessionId]);
            $session = $sStmt->fetch(PDO::FETCH_ASSOC);

            if (!$session) {
                throw new RuntimeException('Audit session not found.');
            }
            if ($session['status'] !== 'in_progress') {
                throw new RuntimeException('Session is already finalized.');
            }

            $markedCount = 0;
            if ($markUncheckedMissing) {
                $unStmt = $pdo->prepare('
                    SELECT a.id
                    FROM assets a
                    LEFT JOIN inventory_verifications v ON v.asset_id = a.id AND v.session_id = ?
                    WHERE a.branch_id = ? AND a.status != "retired" AND v.id IS NULL
                ');
                $unStmt->execute([$sessionId, (int)$session['branch_id']]);
                $uncheckedIds = $unStmt->fetchAll(PDO::FETCH_COLUMN);

                $insMiss = $pdo->prepare('
                    INSERT INTO inventory_verifications(session_id, asset_id, result, condition_found, notes, verified_by, verified_at)
                    VALUES (?, ?, "missing", "good", "Unaccounted at session close", ?, NOW())
                ');
                $updAsset = $pdo->prepare('UPDATE assets SET status = "missing", updated_at = NOW() WHERE id = ?');

                foreach ($uncheckedIds as $aid) {
                    $aidInt = (int)$aid;
                    $insMiss->execute([$sessionId, $aidInt, $userId]);
                    if ($syncAssetStatusMissing) {
                        $updAsset->execute([$aidInt]);
                    }
                    $markedCount++;
                }
            }

            $pdo->prepare("UPDATE inventory_sessions SET status = 'completed', completed_at = NOW() WHERE id = ?")
                ->execute([$sessionId]);

            $pdo->commit();
            return $markedCount;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}