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
 * PDF download, direct vendor email dispatch with CC/BCC, CSV export, and PO conversion).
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
            // Combine optional honorific prefix with recipient name cleanly
            $honorific = trim((string)($_POST['recipient_honorific'] ?? ''));
            $rawName   = trim((string)($_POST['recipient_name'] ?? ''));
            if ($honorific !== '' && $rawName !== '' && !preg_match('/^(Mr\.?|Ms\.?|Mrs\.?|Md\.?|Engr\.?|Dr\.?)\s+/i', $rawName)) {
                $_POST['recipient_name'] = $honorific . ' ' . $rawName;
            }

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

    /**
     * Download the Work Order directly as an A4 PDF file (?page=work-order-pdf&id=X).
     */
    public static function downloadPdf(): void
    {
        self::requireAuth();

        $id = (int)($_GET['id'] ?? 0);
        $wo = WorkOrderModel::findWithItems(self::db(), $id);

        if (!$wo) {
            http_response_code(404);
            exit('Work Order not found.');
        }

        $companyName = (string)setting('app_name', 'Noor Staffing Group');
        $pdfBytes    = WorkOrderService::buildPdfBinary($wo, $companyName);
        $safeName    = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$wo['wo_number']) ?: 'Work_Order';

        audit('download_work_order_pdf', 'work_order', $id, ['wo_number' => $wo['wo_number']]);

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }

    /**
     * Send the Work Order / Quote directly to the vendor via SMTP with CC & BCC (?page=work-order-send-email).
     */
    public static function sendEmail(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id        = (int)($_POST['id'] ?? 0);
        $returnTo  = (string)($_POST['return_to'] ?? 'list');
        $toEmail   = trim((string)($_POST['to_email'] ?? ''));
        $ccEmails  = trim((string)($_POST['cc_emails'] ?? ''));
        $bccEmails = trim((string)($_POST['bcc_emails'] ?? ''));
        $subject   = trim((string)($_POST['email_subject'] ?? ''));
        $bodyText  = trim((string)($_POST['email_body'] ?? ''));
        $attachPdf = !empty($_POST['attach_pdf']);

        $wo = WorkOrderModel::findWithItems(self::db(), $id);
        if (!$wo) {
            flash('danger', 'Work Order not found.');
            redirect(url('work-orders'));
            return;
        }

        try {
            WorkOrderService::sendWorkOrderEmail(
                self::db(),
                $wo,
                $toEmail,
                $ccEmails,
                $bccEmails,
                $subject,
                $bodyText,
                $attachPdf
            );

            audit('email_work_order', 'work_order', $id, [
                'wo_number' => $wo['wo_number'],
                'to'        => $toEmail,
                'cc'        => $ccEmails,
                'bcc'       => $bccEmails,
            ]);

            flash('success', "Work Order {$wo['wo_number']} emailed successfully to {$toEmail}.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to send Work Order email: ' . $e->getMessage());
        }

        if ($returnTo === 'print') {
            redirect(url('work-order-print', ['id' => $id]));
            return;
        }

        redirect(url('work-orders'));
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
            'Vendor Email',
            'Reference Proposal',
            'Subject',
            'Items Count',
            'Currency',
            'Total Amount',
            'Amount In Words',
            'Last Emailed To',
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
                $r['vendor_email'] ?? '',
                $r['reference_proposal'] ?? '',
                $r['subject'] ?? '',
                $r['item_count'] ?? 0,
                $r['currency'] ?? 'BDT',
                ($r['wo_mode'] ?? 'priced') === 'priced' ? ($r['total_amount'] ?? '0.00') : 'Pending Quote',
                $r['amount_in_words'] ?? '',
                $r['last_emailed_to'] ?? '',
                $r['creator_name'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }
}
