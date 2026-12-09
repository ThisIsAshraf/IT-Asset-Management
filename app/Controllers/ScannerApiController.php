<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\NotificationService;
use PDO;
use Throwable;

/**
 * ScannerApiController
 *
 * Handles live barcode/QR scanning and JSON AJAX endpoints:
 * - Camera & manual lookup scanner UI (`scanner`)
 * - Category dynamic specification lookup (`apiCategorySpecs`)
 * - Asset tag / serial number lookup (`apiLookupTag`)
 * - Pending alert & persistent notification feed (`apiAlerts`)
 * - Global email recipient directory autocomplete (`apiEmailRecipients`)
 */
final class ScannerApiController extends BaseController
{
    /**
     * Render the Barcode & QR Camera Scanner screen (?page=scan).
     */
    public static function scanner(): void
    {
        self::requireAuth();
        self::view('scanner/index', [], 'Asset Barcode & QR Scanner');
    }

    /**
     * JSON endpoint returning dynamic specification fields for a category (?page=api-category-specs).
     */
    public static function apiCategorySpecs(): never
    {
        self::requireAuth();

        header('Content-Type: application/json');
        $catId = (int)($_GET['category_id'] ?? 0);

        $defs = self::db()->prepare('
            SELECT id, field_name, field_label, field_type, field_options
            FROM category_spec_definitions
            WHERE category_id = ?
            ORDER BY sort_order, id ASC
        ');
        $defs->execute([$catId]);
        $rows = $defs->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['options'] = $r['field_options'] ? json_decode($r['field_options'], true) : [];
            unset($r['field_options']);
        }
        unset($r);

        echo json_encode(['specs' => $rows]);
        exit;
    }

    /**
     * JSON endpoint resolving an asset tag or serial number to its detail URL (?page=api-lookup-tag).
     */
    public static function apiLookupTag(): never
    {
        self::requireAuth();

        header('Content-Type: application/json');
        $tag  = trim((string)($_GET['tag'] ?? ''));
        $stmt = self::db()->prepare('SELECT id, asset_tag, name, status FROM assets WHERE asset_tag = ? OR serial_number = ? LIMIT 1');
        $stmt->execute([$tag, $tag]);
        $asset = $stmt->fetch();

        echo json_encode([
            'found' => (bool)$asset,
            'asset' => $asset,
            'url'   => $asset ? url('asset', ['id' => $asset['id']]) : null,
        ]);
        exit;
    }

    /**
     * JSON endpoint returning unread inbox count and live system watchlist alerts (?page=api-alerts).
     */
    public static function apiAlerts(): never
    {
        self::requireAuth();

        $userId      = self::userId();
        $liveAlerts  = NotificationService::getActiveAlerts();
        $unreadInbox = NotificationService::countUnreadForUser($userId);

        header('Content-Type: application/json');
        echo json_encode([
            'count'        => $unreadInbox,
            'unread_inbox' => $unreadInbox,
            'live_count'   => count($liveAlerts),
            'alerts'       => $liveAlerts,
        ]);
        exit;
    }

    /**
     * Global JSON directory of active Users & Employees (and Vendors) for To/CC/BCC autocomplete (?page=api-email-recipients).
     */
    public static function apiEmailRecipients(): never
    {
        self::requireAuth();

        header('Content-Type: application/json');
        $pdo = self::db();
        $map = [];

        // 1. Registered System Users (Admins, IT, Approvers)
        try {
            $uRows = $pdo->query("
                SELECT u.name, u.email, r.name AS role_name
                FROM users u
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE u.is_active = 1 AND u.email IS NOT NULL AND TRIM(u.email) <> ''
                ORDER BY u.name ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($uRows as $u) {
                $email = strtolower(trim((string)$u['email']));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $map[$email] = [
                    'email' => trim((string)$u['email']),
                    'name'  => trim((string)$u['name']),
                    'meta'  => trim((string)($u['role_name'] ?? 'System User')),
                    'type'  => 'User',
                ];
            }
        } catch (Throwable) {
        }

        // 2. Corporate Employees Directory
        try {
            $eRows = $pdo->query("
                SELECT e.name, e.email, e.employee_code, d.name AS dept_name, b.code AS branch_code
                FROM employees e
                LEFT JOIN departments d ON d.id = e.department_id
                LEFT JOIN branches b ON b.id = e.branch_id
                WHERE e.status = 'active' AND e.email IS NOT NULL AND TRIM(e.email) <> ''
                ORDER BY e.name ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($eRows as $eRow) {
                $email = strtolower(trim((string)$eRow['email']));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $metaParts = array_filter([
                    $eRow['branch_code'] ?? '',
                    $eRow['dept_name'] ?? '',
                    $eRow['employee_code'] ?? '',
                ]);
                if (!isset($map[$email])) {
                    $map[$email] = [
                        'email' => trim((string)$eRow['email']),
                        'name'  => trim((string)$eRow['name']),
                        'meta'  => implode(' · ', $metaParts) ?: 'Employee',
                        'type'  => 'Employee',
                    ];
                } elseif (!empty($metaParts)) {
                    $map[$email]['meta'] .= ' · ' . implode(' · ', $metaParts);
                }
            }
        } catch (Throwable) {
        }

        // 3. Active Vendors (helpful for Work Order To/CC fields)
        try {
            $vRows = $pdo->query("
                SELECT name, contact_person, email
                FROM vendors
                WHERE is_active = 1 AND email IS NOT NULL AND TRIM(email) <> ''
                ORDER BY name ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($vRows as $v) {
                $email = strtolower(trim((string)$v['email']));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || isset($map[$email])) {
                    continue;
                }
                $vLabel = trim((string)($v['contact_person'] ?? '')) !== ''
                    ? ($v['contact_person'] . ' (' . $v['name'] . ')')
                    : (string)$v['name'];
                $map[$email] = [
                    'email' => trim((string)$v['email']),
                    'name'  => $vLabel,
                    'meta'  => 'Vendor',
                    'type'  => 'Vendor',
                ];
            }
        } catch (Throwable) {
        }

        echo json_encode(['recipients' => array_values($map)], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
