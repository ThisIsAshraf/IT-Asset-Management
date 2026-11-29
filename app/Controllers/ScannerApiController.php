<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\NotificationService;
use PDO;

/**
 * ScannerApiController
 *
 * Handles live barcode/QR scanning and JSON AJAX endpoints:
 * - Camera & manual lookup scanner UI (`scanner`)
 * - Category dynamic specification lookup (`apiCategorySpecs`)
 * - Asset tag / serial number lookup (`apiLookupTag`)
 * - Pending alert & persistent notification feed (`apiAlerts`)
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
     * JSON endpoint returning active alert counts, unread inbox count, and items (?page=api-alerts).
     */
    public static function apiAlerts(): never
    {
        self::requireAuth();

        $userId      = self::userId();
        $liveAlerts  = NotificationService::getActiveAlerts();
        $unreadInbox = NotificationService::countUnreadForUser($userId);

        header('Content-Type: application/json');
        echo json_encode([
            'count'        => count($liveAlerts) + $unreadInbox,
            'unread_inbox' => $unreadInbox,
            'live_count'   => count($liveAlerts),
            'alerts'       => $liveAlerts,
        ]);
        exit;
    }
}
