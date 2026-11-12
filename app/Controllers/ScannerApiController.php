<?php

declare(strict_types=1);

namespace App\Controllers;

use App\NotificationService;
use App\Router;
use PDO;

/**
 * ScannerApiController
 * 
 * Handles live barcode/QR scanning and JSON AJAX endpoints:
 * - Camera & manual lookup scanner UI (`scanner`)
 * - Category dynamic specification lookup (`apiCategorySpecs`)
 * - Asset tag / serial number lookup (`apiLookupTag`)
 * - Pending alert notification feed (`apiAlerts`)
 */
final class ScannerApiController extends BaseController
{
    /**
     * Render the Barcode & QR Camera Scanner screen (?page=scan).
     */
    public static function scanner(): void
    {
        self::requireAuth();

        Router::layout('Asset Barcode & QR Scanner', function () { ?>
            <div class="row justify-content-center">
                <div class="col-md-6 col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                            <span>Live Camera Scanner</span>
                            <span class="badge bg-primary">QR & Code 128</span>
                        </div>
                        <div class="card-body text-center">
                            <div id="reader" style="width: 100%; min-height: 280px; border-radius: 8px; overflow: hidden; background: #000;"></div>
                            <div id="scanFeedback" class="alert alert-info mt-3 d-none">
                                Scanning active. Hold label in front of camera...
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white fw-bold">Manual Tag / Serial Lookup</div>
                        <div class="card-body">
                            <form onsubmit="handleManualLookup(event)" class="d-flex gap-2">
                                <input class="form-control font-monospace text-uppercase" id="manualTagInput" placeholder="e.g. NSG-DHK-100001" required>
                                <button class="btn btn-primary">Find</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <script src="https://unpkg.com/html5-qrcode"></script>
            <script>
                function onScanSuccess(decodedText) {
                    let cleaned = decodedText.trim();
                    try {
                        let parsed = new URL(cleaned);
                        let id = parsed.searchParams.get('id');
                        if (id && parsed.searchParams.get('page') === 'asset') {
                            window.location.href = '?page=asset&id=' + id;
                            return;
                        }
                    } catch (e) {}

                    fetch('?page=api-lookup-tag&tag=' + encodeURIComponent(cleaned))
                        .then(r => r.json())
                        .then(res => {
                            if (res.found && res.url) {
                                window.location.href = res.url;
                            } else {
                                alert('Tag or serial not recognized: ' + cleaned);
                            }
                        });
                }

                function handleManualLookup(e) {
                    e.preventDefault();
                    let val = document.getElementById('manualTagInput').value.trim();
                    if (val) onScanSuccess(val);
                }

                let html5QrcodeScanner = new Html5QrcodeScanner(
                    "reader", {
                        fps: 10,
                        qrbox: {
                            width: 250,
                            height: 180
                        },
                        aspectRatio: 1.0
                    },
                    false
                );
                html5QrcodeScanner.render(onScanSuccess);
            </script>
<?php });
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
     * JSON endpoint returning active alert counts and items (?page=api-alerts).
     */
    public static function apiAlerts(): never
    {
        self::requireAuth();

        header('Content-Type: application/json');
        echo json_encode([
            'count'  => NotificationService::countPendingAlerts(),
            'alerts' => NotificationService::getActiveAlerts(),
        ]);
        exit;
    }
}
