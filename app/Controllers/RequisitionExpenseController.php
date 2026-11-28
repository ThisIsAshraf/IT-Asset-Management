<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\RequisitionExpenseModel;
use App\Services\RequisitionExpenseService;
use App\Services\UploadService;
use Throwable;

final class RequisitionExpenseController extends BaseController
{
    public static function index(): void
    {
        self::requireAuth();

        $activeTab = (string)($_GET['tab'] ?? 'requisitions');
        if (!in_array($activeTab, ['requisitions', 'expenses'], true)) {
            $activeTab = 'requisitions';
        }

        $editReqId = isset($_GET['edit_req']) ? (int)$_GET['edit_req'] : null;
        $editExpId = isset($_GET['edit_exp']) ? (int)$_GET['edit_exp'] : null;

        if ($editExpId !== null && $editExpId > 0) {
            $activeTab = 'expenses';
        }

        $data              = RequisitionExpenseModel::getWorkspaceData(self::db(), self::userId(), $editReqId, $editExpId);
        $data['activeTab'] = $activeTab;

        self::view('procurement/requisitions_expenses', $data, 'Requisitions & Expense Claims');
    }

    public static function saveRequisition(): void
    {
        self::requireAuth();

        try {
            $reqId = RequisitionExpenseModel::saveRequisition(self::db(), $_POST, self::userId());

            if (!empty($_FILES['receipt_files']['name'][0])) {
                self::storeMultipleAttachments('requisition', $reqId, $_FILES['receipt_files'], 'invoice');
            }

            audit('save_requisition', 'requisition', $reqId, ['req_number' => $_POST['req_number'] ?? '']);
            flash('success', 'Requisition Form saved successfully.');

            if (!empty($_POST['save_and_print'])) {
                redirect(url('requisition-print', ['id' => $reqId]));
                return;
            }
        } catch (Throwable $e) {
            flash('danger', 'Could not save Requisition Form: ' . $e->getMessage());
        }

        redirect(url('requisitions-expenses', ['tab' => 'requisitions']));
    }

    public static function saveExpense(): void
    {
        self::requireAuth();

        try {
            $claimId = RequisitionExpenseModel::saveExpenseClaim(self::db(), $_POST, self::userId());

            if (!empty($_FILES['receipt_files']['name'][0])) {
                self::storeMultipleAttachments('expense_claim', $claimId, $_FILES['receipt_files'], 'invoice');
            }

            audit('save_expense_claim', 'expense_claim', $claimId, ['claim_number' => $_POST['claim_number'] ?? '']);
            flash('success', 'Expense Reimbursement Form saved successfully.');

            if (!empty($_POST['save_and_print'])) {
                redirect(url('expense-print', ['id' => $claimId]));
                return;
            }
        } catch (Throwable $e) {
            flash('danger', 'Could not save Expense Claim: ' . $e->getMessage());
        }

        redirect(url('requisitions-expenses', ['tab' => 'expenses']));
    }

    public static function deleteRequisition(): void
    {
        self::requireAuth();
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            self::db()->prepare('DELETE FROM requisitions WHERE id = ?')->execute([$id]);
            audit('delete', 'requisition', $id);
            flash('success', 'Requisition Form deleted.');
        }
        redirect(url('requisitions-expenses', ['tab' => 'requisitions']));
    }

    public static function deleteExpense(): void
    {
        self::requireAuth();
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            self::db()->prepare('DELETE FROM expense_claims WHERE id = ?')->execute([$id]);
            audit('delete', 'expense_claim', $id);
            flash('success', 'Expense Reimbursement Claim deleted.');
        }
        redirect(url('requisitions-expenses', ['tab' => 'expenses']));
    }

    public static function printRequisition(): void
    {
        self::requireAuth();
        $id  = (int)($_GET['id'] ?? 0);
        $req = RequisitionExpenseModel::findRequisition(self::db(), $id);
        if (!$req) {
            http_response_code(404);
            exit('Requisition Form not found.');
        }
        $isPdfMode = false;
        require ROOT_PATH . '/app/Views/procurement/requisition_print.php';
        exit;
    }

    public static function downloadRequisitionPdf(): void
    {
        self::requireAuth();
        $id  = (int)($_GET['id'] ?? 0);
        $req = RequisitionExpenseModel::findRequisition(self::db(), $id);
        if (!$req) {
            http_response_code(404);
            exit('Requisition Form not found.');
        }
        $pdfBytes = RequisitionExpenseService::buildRequisitionPdfBinary($req);
        $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$req['req_number']) ?: 'Requisition_Form';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }

    public static function printExpense(): void
    {
        self::requireAuth();
        $id    = (int)($_GET['id'] ?? 0);
        $claim = RequisitionExpenseModel::findExpenseClaim(self::db(), $id);
        if (!$claim) {
            http_response_code(404);
            exit('Expense Claim not found.');
        }
        $isPdfMode = false;
        require ROOT_PATH . '/app/Views/procurement/expense_print.php';
        exit;
    }

    public static function downloadExpensePdf(): void
    {
        self::requireAuth();
        $id    = (int)($_GET['id'] ?? 0);
        $claim = RequisitionExpenseModel::findExpenseClaim(self::db(), $id);
        if (!$claim) {
            http_response_code(404);
            exit('Expense Claim not found.');
        }
        $pdfBytes = RequisitionExpenseService::buildExpensePdfBinary($claim);
        $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$claim['claim_number']) ?: 'Expense_Reimbursement';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }

    /**
     * Send Requisition or Expense Claim PDF via SMTP with CC/BCC, saved receipts, and extra file uploads.
     */
    public static function sendEmail(): void
    {
        self::requireAuth();

        $formType    = trim((string)($_POST['form_type'] ?? 'requisition')) === 'expense' ? 'expense' : 'requisition';
        $id          = (int)($_POST['id'] ?? 0);
        $returnTo    = trim((string)($_POST['return_to'] ?? 'list'));
        $toEmail     = trim((string)($_POST['to_email'] ?? ''));
        $ccEmails    = trim((string)($_POST['cc_emails'] ?? ''));
        $bccEmails   = trim((string)($_POST['bcc_emails'] ?? ''));
        $subject     = trim((string)($_POST['email_subject'] ?? ''));
        $bodyText    = trim((string)($_POST['email_body'] ?? ''));
        $attachPdf   = !empty($_POST['attach_pdf']);
        $attachSaved = !empty($_POST['attach_saved_files']);

        try {
            if ($formType === 'expense') {
                $record = RequisitionExpenseModel::findExpenseClaim(self::db(), $id);
                if (!$record) {
                    throw new \RuntimeException('Expense Reimbursement Claim not found.');
                }
                $refNumber = (string)$record['claim_number'];
                $pdfBytes  = RequisitionExpenseService::buildExpensePdfBinary($record);
                $savedAtts = $record['attachments'] ?? [];
            } else {
                $record = RequisitionExpenseModel::findRequisition(self::db(), $id);
                if (!$record) {
                    throw new \RuntimeException('Requisition Form not found.');
                }
                $refNumber = (string)$record['req_number'];
                $pdfBytes  = RequisitionExpenseService::buildRequisitionPdfBinary($record);
                $savedAtts = $record['attachments'] ?? [];
            }

            $count = RequisitionExpenseService::sendFormEmail(
                $formType,
                $refNumber,
                $pdfBytes,
                $savedAtts,
                $attachSaved,
                $toEmail,
                $ccEmails,
                $bccEmails,
                $subject,
                $bodyText,
                $attachPdf,
                $_FILES['extra_attachments'] ?? null
            );

            audit('email_' . $formType, $formType === 'expense' ? 'expense_claim' : 'requisition', $id, [
                'ref'         => $refNumber,
                'to'          => $toEmail,
                'cc'          => $ccEmails,
                'bcc'         => $bccEmails,
                'attachments' => $count,
            ]);

            flash('success', "{$refNumber} emailed successfully to {$toEmail} ({$count} attachment(s)).");
        } catch (Throwable $e) {
            flash('danger', 'Failed to send email: ' . $e->getMessage());
        }

        if ($returnTo === 'print' && $id > 0) {
            redirect(url($formType === 'expense' ? 'expense-print' : 'requisition-print', ['id' => $id]));
            return;
        }

        redirect(url('requisitions-expenses', ['tab' => $formType === 'expense' ? 'expenses' : 'requisitions']));
    }

    public static function apiImportSource(): void
    {
        self::requireAuth();
        $type = trim((string)($_GET['type'] ?? 'po'));
        $id   = (int)($_GET['id'] ?? 0);

        header('Content-Type: application/json; charset=utf-8');
        try {
            $payload = RequisitionExpenseModel::getImportItemsFromSource(self::db(), $type, $id);
            echo json_encode(['ok' => true, 'data' => $payload]);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Store uploaded receipt/invoice files into `attachments` via UploadService.
     *
     * @param array<string, mixed> $fileBag
     */
    private static function storeMultipleAttachments(string $entityType, int $entityId, array $fileBag, string $role): void
    {
        $count = count($fileBag['name'] ?? []);
        for ($i = 0; $i < $count; $i++) {
            if (($fileBag['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $singleFile = [
                'name'     => $fileBag['name'][$i],
                'type'     => $fileBag['type'][$i],
                'tmp_name' => $fileBag['tmp_name'][$i],
                'error'    => $fileBag['error'][$i],
                'size'     => $fileBag['size'][$i],
            ];
            UploadService::store($singleFile, $entityType, $entityId, $role, self::userId());
        }
    }
}
