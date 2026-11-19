<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Models\CatalogProcurementModel;
use PDO;

final class ProcurementApiController extends BaseApiController
{
    public static function purchases(): never
    {
        self::requireAccess('procurement:read');
        $pdo = self::db();
        $pg  = self::pagination();

        $total = (int)$pdo->query('SELECT COUNT(*) FROM purchases')->fetchColumn();
        $stmt  = $pdo->prepare('
            SELECT p.id, p.po_number, p.purchase_date, p.total_amount, p.currency, p.notes,
                   v.id AS vendor_id, v.name AS vendor_name,
                   (SELECT COUNT(*) FROM assets a WHERE a.purchase_id = p.id) AS linked_assets_count
            FROM purchases p
            LEFT JOIN vendors v ON v.id = p.vendor_id
            ORDER BY p.purchase_date DESC, p.id DESC
            LIMIT ? OFFSET ?
        ');
        $stmt->bindValue(1, $pg['per_page'], PDO::PARAM_INT);
        $stmt->bindValue(2, $pg['offset'], PDO::PARAM_INT);
        $stmt->execute();

        self::ok($stmt->fetchAll(PDO::FETCH_ASSOC), 200, [
            'page'     => $pg['page'],
            'per_page' => $pg['per_page'],
            'total'    => $total,
        ]);
    }

    public static function vendors(): never
    {
        self::requireAccess('procurement:read');
        $rows = self::db()->query('SELECT * FROM vendors ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        self::ok($rows);
    }

    public static function categories(): never
    {
        self::requireAccess('assets:read');
        $rows = CatalogProcurementModel::getAllCategories(self::db());
        self::ok($rows);
    }
}
