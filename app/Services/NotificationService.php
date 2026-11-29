<?php

declare(strict_types=1);

namespace App\Services;

use App\Database;
use PDO;
use Throwable;

final class NotificationService
{
    /**
     * Scans the system for live actionable items:
     * - Expiring/Expired Warranties
     * - Unverified Assets (>90 days without audit check)
     * - Inactive Employees holding active assets
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveAlerts(): array
    {
        $pdo    = Database::pdo();
        $alerts = [];

        // 1. Warranties expiring within 30 days or expired
        $wStmt = $pdo->query("
            SELECT w.id, w.asset_id, w.expiry_date, w.provider, a.asset_tag, a.name as asset_name,
                   DATEDIFF(w.expiry_date, CURDATE()) as days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            WHERE a.status NOT IN ('retired')
              AND DATEDIFF(w.expiry_date, CURDATE()) <= 30
            ORDER BY w.expiry_date ASC
            LIMIT 10
        ");
        while ($row = $wStmt->fetch(PDO::FETCH_ASSOC)) {
            $days      = (int)$row['days_left'];
            $isExpired = $days < 0;
            $alerts[]  = [
                'type'     => $isExpired ? 'danger' : 'warning',
                'category' => 'Warranty',
                'title'    => $isExpired ? "Warranty Expired: {$row['asset_tag']}" : "Warranty Expiring Soon: {$row['asset_tag']}",
                'message'  => $isExpired
                    ? "{$row['asset_name']} warranty expired " . abs($days) . " day(s) ago (" . e($row['provider'] ?? 'OEM') . ")."
                    : "{$row['asset_name']} warranty expires in {$days} day(s) (" . e($row['provider'] ?? 'OEM') . ").",
                'link'     => url('asset', ['id' => $row['asset_id']]),
            ];
        }

        // 2. Offboarded/Inactive employees holding active devices
        $eStmt = $pdo->query("
            SELECT e.id as employee_id, e.name as employee_name, e.status, COUNT(aa.id) as asset_count
            FROM employees e
            JOIN asset_assignments aa ON aa.employee_id = e.id AND aa.returned_at IS NULL
            WHERE e.status IN ('inactive', 'terminated')
            GROUP BY e.id, e.name, e.status
            LIMIT 5
        ");
        while ($row = $eStmt->fetch(PDO::FETCH_ASSOC)) {
            $alerts[] = [
                'type'     => 'danger',
                'category' => 'Offboarding',
                'title'    => "Unreturned Hardware: {$row['employee_name']}",
                'message'  => "Employee is marked as '{$row['status']}' but still has {$row['asset_count']} device(s) assigned.",
                'link'     => url('clearance', ['id' => $row['employee_id']]),
            ];
        }

        // 3. Ghost/Unverified Assets (>90 days without audit verification)
        $gStmt = $pdo->query("
            SELECT a.id, a.asset_tag, a.name, b.code as branch_code,
                   MAX(iv.verified_at) as last_verified
            FROM assets a
            JOIN branches b ON b.id = a.branch_id
            LEFT JOIN inventory_verifications iv ON iv.asset_id = a.id
            WHERE a.status = 'available'
            GROUP BY a.id, a.asset_tag, a.name, b.code
            HAVING last_verified IS NULL OR last_verified < DATE_SUB(NOW(), INTERVAL 90 DAY)
            LIMIT 5
        ");
        while ($row = $gStmt->fetch(PDO::FETCH_ASSOC)) {
            $alerts[] = [
                'type'     => 'info',
                'category' => 'Audit',
                'title'    => "Audit Overdue: {$row['asset_tag']}",
                'message'  => "{$row['name']} in branch {$row['branch_code']} has not been verified on the floor in 90+ days.",
                'link'     => url('inventory'),
            ];
        }

        return $alerts;
    }

    public static function countPendingAlerts(): int
    {
        return count(self::getActiveAlerts());
    }

    /**
     * Insert a persistent notification into `notifications` for a single user.
     */
    public static function pushToUser(int $userId, string $title, string $message, bool $deduplicate = false): bool
    {
        $cleanTitle = mb_substr(trim($title), 0, 190);
        $cleanMsg   = trim($message);

        if ($userId <= 0 || $cleanTitle === '') {
            return false;
        }

        try {
            $pdo = Database::pdo();

            if ($deduplicate) {
                $chk = $pdo->prepare('
                    SELECT id FROM notifications
                    WHERE user_id = ? AND title = ? AND is_read = 0
                    LIMIT 1
                ');
                $chk->execute([$userId, $cleanTitle]);
                if ($chk->fetchColumn()) {
                    return false;
                }
            }

            $stmt = $pdo->prepare('
                INSERT INTO notifications (user_id, title, message, is_read, created_at)
                VALUES (?, ?, ?, 0, UTC_TIMESTAMP())
            ');
            $stmt->execute([$userId, $cleanTitle, $cleanMsg]);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Broadcast a persistent notification to all active users matching the specified role names.
     *
     * @param array<int, string> $roleNames
     */
    public static function pushToRoles(array $roleNames, string $title, string $message, ?int $excludeUserId = null): void
    {
        if (empty($roleNames) || trim($title) === '') {
            return;
        }

        try {
            $pdo          = Database::pdo();
            $placeholders = implode(',', array_fill(0, count($roleNames), '?'));
            $sql          = "
                SELECT u.id
                FROM users u
                JOIN roles r ON r.id = u.role_id
                WHERE u.is_active = 1
                  AND r.name IN ({$placeholders})
            ";
            $params = array_values($roleNames);
            if ($excludeUserId !== null && $excludeUserId > 0) {
                $sql     .= ' AND u.id <> ?';
                $params[] = $excludeUserId;
            }

            $uStmt = $pdo->prepare($sql);
            $uStmt->execute($params);
            $userIds = $uStmt->fetchAll(PDO::FETCH_COLUMN);

            if (empty($userIds)) {
                return;
            }

            $ins = $pdo->prepare('
                INSERT INTO notifications (user_id, title, message, is_read, created_at)
                VALUES (?, ?, ?, 0, UTC_TIMESTAMP())
            ');
            $cleanTitle = mb_substr(trim($title), 0, 190);
            $cleanMsg   = trim($message);

            foreach ($userIds as $uid) {
                $ins->execute([(int)$uid, $cleanTitle, $cleanMsg]);
            }
        } catch (Throwable) {
        }
    }

    public static function countUnreadForUser(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        try {
            $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
            $stmt->execute([$userId]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    public static function countTotalForUser(int $userId, string $filter = 'all'): int
    {
        if ($userId <= 0) {
            return 0;
        }
        try {
            $sql = 'SELECT COUNT(*) FROM notifications WHERE user_id = ?';
            if ($filter === 'unread') {
                $sql .= ' AND is_read = 0';
            } elseif ($filter === 'read') {
                $sql .= ' AND is_read = 1';
            }
            $stmt = Database::pdo()->prepare($sql);
            $stmt->execute([$userId]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function paginatedForUser(int $userId, int $page = 1, int $perPage = 20, string $filter = 'all'): array
    {
        if ($userId <= 0) {
            return [];
        }

        $safePage    = max(1, $page);
        $safePerPage = max(5, min(100, $perPage));
        $offset      = ($safePage - 1) * $safePerPage;

        try {
            $sql = 'SELECT id, user_id, title, message, is_read, created_at FROM notifications WHERE user_id = ?';
            if ($filter === 'unread') {
                $sql .= ' AND is_read = 0';
            } elseif ($filter === 'read') {
                $sql .= ' AND is_read = 1';
            }
            $sql .= ' ORDER BY is_read ASC, id DESC LIMIT ? OFFSET ?';

            $stmt = Database::pdo()->prepare($sql);
            $stmt->bindValue(1, $userId, PDO::PARAM_INT);
            $stmt->bindValue(2, $safePerPage, PDO::PARAM_INT);
            $stmt->bindValue(3, $offset, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
    }

    public static function markRead(int $userId, int $notificationId): void
    {
        if ($userId <= 0 || $notificationId <= 0) {
            return;
        }
        $stmt = Database::pdo()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([$notificationId, $userId]);
    }

    public static function markAllRead(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
        $stmt = Database::pdo()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
    }

    public static function deleteById(int $userId, int $notificationId): bool
    {
        if ($userId <= 0 || $notificationId <= 0) {
            return false;
        }
        $stmt = Database::pdo()->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?');
        $stmt->execute([$notificationId, $userId]);
        return $stmt->rowCount() > 0;
    }

    public static function clearRead(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $stmt = Database::pdo()->prepare('DELETE FROM notifications WHERE user_id = ? AND is_read = 1');
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }

    public static function clearAll(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $stmt = Database::pdo()->prepare('DELETE FROM notifications WHERE user_id = ?');
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }
}
