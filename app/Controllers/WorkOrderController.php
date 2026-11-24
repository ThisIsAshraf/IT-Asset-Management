<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\WorkOrderModel;
use App\Services\WorkOrderService;
use Throwable;

/**
 * WorkOrderController
 *
 * Manages Vendor Work Orders (creation, editing, duplication, printable A4 generation,
 * CSV export, and one-click conversion to Purchase Orders).
 */
final class WorkOrderController extends BaseController
{
    public static function index(): void
    {
        self::requireAuth();

        $editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : null;
        $cloneId = isset($_GET['clone']) ? (int)$_GET['clone'] : null;
        $data    = WorkOrderModel::getIndexData(self::db(), $editId, $cloneId);

        self::view('procurement/work_orders', $data, 'Vendor Work Orders');
    }

    public static function save(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        try {
            $woId   = WorkOrderModel::saveWorkOrder(self::db(), $_POST, self::userId());
            $action = ((int)($_POST['id'] ?? 0) > 0) ? 'update' : 'create';
            audit($action, 'work_order', $woId, [
                'wo_number' => trim((string)($_POST['wo_number'] ?? '')),
                'vendor'    => trim((string)($_POST['vendor_company'] ?? '')),
            ]);

            flash('success', 'Work Order saved successfully.');

            if (!empty($_POST['save_and_print'])) {
                redirect(url('work-order-print', ['id' => $woId]));
                return;
            }
        } catch (Throwable $e) {
            flash('danger', 'Failed to save Work Order: ' . $e->getMessage());
        }

        redirect(url('work-orders'));
    }

    public static function printView(): void
    {
        self::requireAuth();

        $id = (int)($_GET['id'] ?? 0);
        $wo = WorkOrderModel::findWithItems(self::db(), $id);

        if (!$wo) {
            http_response_code(404);
            exit('Work Order not found.');
        }

        $companyName = (string)setting('app_name', 'Noor Staffing Group');
        require ROOT_PATH . '/app/Views/procurement/work_order_print.php';
        exit;
    }

    public static function updateStatus(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id     = (int)($_POST['id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? 'issued'));

        if ($id > 0) {
            WorkOrderModel::updateStatus(self::db(), $id, $status);
            audit('update_status', 'work_order', $id, ['status' => $status]);
            flash('success', 'Work Order status updated to ' . ucfirst($status) . '.');
        }

        redirect(url('work-orders'));
    }

    public static function convertToPo(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id = (int)($_POST['id'] ?? 0);
        try {
            $poId = WorkOrderModel::convertToPurchaseOrder(self::db(), $id, self::userId());
            audit('convert_wo_to_po', 'work_order', $id, ['purchase_id' => $poId]);
            flash('success', 'Work Order converted and logged in Procurement & Purchase Orders.');
        } catch (Throwable $e) {
            flash('danger', 'Conversion failed: ' . $e->getMessage());
        }

        redirect(url('work-orders'));
    }

    public static function delete(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            WorkOrderModel::deleteWorkOrder(self::db(), $id);
            audit('delete', 'work_order', $id);
            flash('success', 'Work Order deleted.');
        }

        redirect(url('work-orders'));
    }

    public static function apiNextNumber(): void
    {
        self::requireAuth();

        $date = trim((string)($_GET['date'] ?? date('Y-m-d'))) ?: date('Y-m-d');
        $num  = WorkOrderService::nextWorkOrderNumber(self::db(), $date);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['wo_number' => $num]);
        exit;
    }

    public static function apiAmountWords(): void
    {
        self::requireAuth();

        $amount   = is_numeric($_GET['amount'] ?? null) ? (float)$_GET['amount'] : 0.0;
        $currency = trim((string)($_GET['currency'] ?? 'BDT')) ?: 'BDT';
        $words    = WorkOrderService::amountToWords($amount, $currency);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['words' => $words]);
        exit;
    }

    public static function exportCsv(): void
    {
        self::requireAuth();

        $data = WorkOrderModel::getIndexData(self::db());
        $rows = $data['workOrders'] ?? [];

        audit('export_work_orders_csv', 'work_order', null, ['rows' => count($rows)]);

        $filename = 'nsg_work_orders_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Work Order No',
            'Date',
            'Mode',
            'Status',
            'Vendor Company',
            'Recipient Attention',
            'Reference Proposal',
            'Subject',
            'Items Count',
            'Currency',
            'Total Amount',
            'Amount In Words',
            'Issued By',
        ]);

        foreach ($rows as $r) {
            fputcsv($out, [
                $r['wo_number'] ?? '',
                $r['wo_date'] ?? '',
                ucfirst((string)($r['wo_mode'] ?? 'priced')),
                ucfirst((string)($r['status'] ?? 'issued')),
                $r['vendor_company'] ?? '',
                $r['recipient_name'] ?? '',
                $r['reference_proposal'] ?? '',
                $r['subject'] ?? '',
                $r['item_count'] ?? 0,
                $r['currency'] ?? 'BDT',
                ($r['wo_mode'] ?? 'priced') === 'priced' ? ($r['total_amount'] ?? '0.00') : 'Pending Quote',
                $r['amount_in_words'] ?? '',
                $r['creator_name'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }
}
