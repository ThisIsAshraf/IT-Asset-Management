<?php

namespace App\Services;

use App\Database;

use PDO;

final class NotificationService
{
    /**
     * Scans the system for actionable items:
     * - Expiring/Expired Warranties
     * - Unverified Assets (>90 days without audit check)
     * - Inactive Employees holding active assets
     */
    public static function getActiveAlerts(): array
    {
        $pdo = Database::pdo();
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
            $days = (int)$row['days_left'];
            $isExpired = $days < 0;
            $alerts[] = [
                'type'     => $isExpired ? 'danger' : 'warning',
                'category' => 'Warranty',
                'title'    => $isExpired ? "Warranty Expired: {$row['asset_tag']}" : "Warranty Expiring Soon: {$row['asset_tag']}",
                'message'  => $isExpired
                    ? "{$row['asset_name']} warranty expired " . abs($days) . " day(s) ago (" . e($row['provider'] ?? 'OEM') . ")."
                    : "{$row['asset_name']} warranty expires in {$days} day(s) (" . e($row['provider'] ?? 'OEM') . ").",
                'link'     => url('asset', ['id' => $row['asset_id']])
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
                'link'     => url('clearance', ['id' => $row['employee_id']])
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
                'link'     => url('inventory')
            ];
        }

        return $alerts;
    }

    public static function countPendingAlerts(): int
    {
        return count(self::getActiveAlerts());
    }
}
