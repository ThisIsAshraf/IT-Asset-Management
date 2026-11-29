<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiResponse;
use App\Models\CatalogProcurementModel;
use App\Models\QuoteProposalModel;
use App\Models\RequisitionExpenseModel;
use App\Models\WorkOrderModel;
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
            SELECT p.id, p.po_number, p.branch_id, b.code AS branch_code, p.purchase_date, p.total_amount, p.currency, p.notes,
                   v.id AS vendor_id, v.name AS vendor_name,
                   (SELECT COUNT(*) FROM assets a WHERE a.purchase_id = p.id) AS linked_assets_count
            FROM purchases p
            LEFT JOIN branches b ON b.id = p.branch_id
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

    public static function storePurchase(): never
    {
        $key     = self::requireAccess('procurement:write', ['Super Admin', 'IT Administrator']);
        $in      = self::jsonBody();
        $actorId = (int)($key['created_by'] ?? 1) ?: 1;

        $id = CatalogProcurementModel::createPurchase(self::db(), $in, null, $actorId);
        if (function_exists('audit')) {
            audit('api_create_purchase', 'purchase', $id, ['api_key_id' => $key['id']]);
        }

        $stmt = self::db()->prepare('SELECT * FROM purchases WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        self::ok($stmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $id], 201);
    }

    public static function quoteProposals(): never
    {
        self::requireAccess('procurement:read');
        $pdo = self::db();
        $pg  = self::pagination();

        $total = (int)$pdo->query('SELECT COUNT(*) FROM quote_proposals')->fetchColumn();
        $stmt  = $pdo->prepare('
            SELECT qp.id, qp.proposal_number, qp.title, qp.branch_id, b.code AS branch_code,
                   qp.local_currency, qp.target_currency, qp.conversion_rate,
                   qp.requested_by, qp.department_name, qp.status, qp.approval_locked,
                   qp.approved_by_name, qp.approved_at, qp.created_at,
                   (SELECT COUNT(*) FROM quote_proposal_items i WHERE i.proposal_id = qp.id) AS option_count,
                   (SELECT COUNT(*) FROM quote_proposal_items i WHERE i.proposal_id = qp.id AND i.is_approved = 1) AS approved_count
            FROM quote_proposals qp
            LEFT JOIN branches b ON b.id = qp.branch_id
            ORDER BY qp.id DESC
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

    public static function showQuoteProposal(int $id): never
    {
        self::requireAccess('procurement:read');
        $proposal = QuoteProposalModel::findProposalWithItems(self::db(), $id);
        if (!$proposal) {
            ApiResponse::error("Quote proposal #{$id} not found.", 404, 'PROPOSAL_NOT_FOUND');
        }
        self::ok($proposal);
    }

    public static function workOrders(): never
    {
        self::requireAccess('procurement:read');
        $pdo = self::db();
        $pg  = self::pagination();

        $total = (int)$pdo->query('SELECT COUNT(*) FROM work_orders')->fetchColumn();
        $stmt  = $pdo->prepare('
            SELECT w.id, w.wo_number, w.branch_id, b.code AS branch_code, w.wo_date, w.wo_mode, w.status,
                   w.vendor_id, w.vendor_company, w.reference_proposal, w.subject,
                   w.currency, w.total_amount, w.purchase_id, w.created_at
            FROM work_orders w
            LEFT JOIN branches b ON b.id = w.branch_id
            ORDER BY w.wo_date DESC, w.id DESC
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

    public static function showWorkOrder(int $id): never
    {
        self::requireAccess('procurement:read');
        $wo = WorkOrderModel::findWithItems(self::db(), $id);
        if (!$wo) {
            ApiResponse::error("Work Order #{$id} not found.", 404, 'WORK_ORDER_NOT_FOUND');
        }
        self::ok($wo);
    }

    public static function requisitions(): never
    {
        self::requireAccess('procurement:read');
        $pdo = self::db();
        $pg  = self::pagination();

        $total = (int)$pdo->query('SELECT COUNT(*) FROM requisitions')->fetchColumn();
        $stmt  = $pdo->prepare('
            SELECT r.*, b.code AS branch_code
            FROM requisitions r
            LEFT JOIN branches b ON b.id = r.branch_id
            ORDER BY r.submitted_date DESC, r.id DESC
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

    public static function showRequisition(int $id): never
    {
        self::requireAccess('procurement:read');
        $req = RequisitionExpenseModel::findRequisition(self::db(), $id);
        if (!$req) {
            ApiResponse::error("Requisition #{$id} not found.", 404, 'REQUISITION_NOT_FOUND');
        }
        self::ok($req);
    }

    public static function expenses(): never
    {
        self::requireAccess('procurement:read');
        $pdo = self::db();
        $pg  = self::pagination();

        $total = (int)$pdo->query('SELECT COUNT(*) FROM expense_claims')->fetchColumn();
        $stmt  = $pdo->prepare('
            SELECT e.*, b.code AS branch_code
            FROM expense_claims e
            LEFT JOIN branches b ON b.id = e.branch_id
            ORDER BY e.submitted_date DESC, e.id DESC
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

    public static function showExpense(int $id): never
    {
        self::requireAccess('procurement:read');
        $claim = RequisitionExpenseModel::findExpenseClaim(self::db(), $id);
        if (!$claim) {
            ApiResponse::error("Expense claim #{$id} not found.", 404, 'EXPENSE_NOT_FOUND');
        }
        self::ok($claim);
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
