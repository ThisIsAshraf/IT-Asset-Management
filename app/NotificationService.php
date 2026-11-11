<?php

namespace App;

use PDO;

final class NotificationService
{
    /**
     * Scans and aggregates real-time actionable system alerts.
     */
    public static function getActiveAlerts(): array
    {
        $pdo = Database::pdo();
        $alerts = [];

        // 1. Warranties expiring within 30 days or expired
        $wStmt = $pdo->query("
            SELECT w.id, w.expiry_date, w.provider, a.id AS asset_id, a.asset_tag, a.name AS asset_name, b.code AS branch_code,
                   DATEDIFF(w.expiry_date, CURDATE()) AS days_left
            FROM warranties w
            JOIN assets a ON a.id = w.asset_id
            JOIN branches b ON b.id = a.branch_id
            WHERE w.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
              AND a.status NOT IN ('retired')
            ORDER BY w.expiry_date ASC
        ");
        $expiringWarranties = $wStmt->fetchAll();

        foreach ($expiringWarranties as $w) {
            $days = (int)$w['days_left'];
            $isExpired = $days < 0;
            $alerts[] = [
                'type'     => $isExpired ? 'danger' : 'warning',
                'category' => 'Warranty',
                'title'    => $isExpired ? "Warranty Expired: {$w['asset_tag']}" : "Warranty Expiring in {$days} Days: {$w['asset_tag']}",
                'message'  => "{$w['asset_name']} ({$w['branch_code']}) coverage ends on {$w['expiry_date']}.",
                'link'     => url('asset', ['id' => $w['asset_id']])
            ];
        }

        // 2. Open maintenance tickets pending for > 14 days
        $mStmt = $pdo->query("
            SELECT m.id, m.issue, m.opened_at, a.id AS asset_id, a.asset_tag, a.name AS asset_name,
                   DATEDIFF(CURDATE(), m.opened_at) AS days_open
            FROM maintenance_records m
            JOIN assets a ON a.id = m.asset_id
            WHERE m.status IN ('open', 'in_progress')
              AND DATEDIFF(CURDATE(), m.opened_at) > 14
            ORDER BY m.opened_at ASC
        ");
        $pendingRepairs = $mStmt->fetchAll();

        foreach ($pendingRepairs as $m) {
            $alerts[] = [
                'type'     => 'info',
                'category' => 'Maintenance',
                'title'    => "Long-Running Repair: {$m['asset_tag']}",
                'message'  => "{$m['asset_name']} has been under repair for {$m['days_open']} days. Issue: {$m['issue']}.",
                'link'     => url('maintenance')
            ];
        }

        return $alerts;
    }
}
