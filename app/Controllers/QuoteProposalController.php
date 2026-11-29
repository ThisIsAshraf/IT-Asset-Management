<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Models\QuoteProposalModel;
use App\Services\QuoteProposalService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

final class QuoteProposalController extends BaseController
{
    public static function index(): void
    {
        self::requireAuth();

        $activeId = isset($_GET['id']) ? (int)$_GET['id'] : null;
        $editId   = isset($_GET['edit']) ? (int)$_GET['edit'] : null;

        $data = QuoteProposalModel::getWorkspaceData(self::db(), self::userId(), $activeId, $editId);

        self::view('procurement/quote_proposals', $data, 'Vendor Quote Comparisons & Approvals');
    }

    public static function save(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        try {
            $id = QuoteProposalModel::saveProposal(self::db(), $_POST, self::userId());
            audit('save_quote_proposal', 'quote_proposal', $id, ['title' => (string)($_POST['title'] ?? '')]);
            flash('success', 'Vendor quote comparison matrix saved.');
            redirect(url('quote-proposals', ['id' => $id]));
        } catch (Throwable $e) {
            flash('danger', 'Failed to save quote comparison: ' . $e->getMessage());
            redirect(url('quote-proposals'));
        }
    }

    public static function approveInternal(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id       = (int)($_POST['proposal_id'] ?? 0);
        $itemIds  = is_array($_POST['approved_item_ids'] ?? null) ? $_POST['approved_item_ids'] : [];
        $approver = trim((string)($_POST['approved_by_name'] ?? ''));
        $remarks  = trim((string)($_POST['approval_remarks'] ?? ''));

        if ($approver === '') {
            $approver = (string)(Auth::user()['name'] ?? 'Management');
        }

        try {
            QuoteProposalModel::recordApprovalSelection(
                self::db(),
                $id,
                $itemIds,
                $approver,
                $remarks,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                'Internal Portal'
            );
            audit('approve_quote_proposal', 'quote_proposal', $id, ['approved_by' => $approver, 'items' => count($itemIds)]);
            flash('success', 'Selected vendor options approved & locked! Convert them into Vendor Work Orders & Accounts Forms below.');
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
        }

        redirect(url('quote-proposals', ['id' => $id]));
    }

    public static function reopen(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id        = (int)($_POST['proposal_id'] ?? 0);
        $reason    = trim((string)($_POST['reopen_reason'] ?? ''));
        $adminName = (string)(Auth::user()['name'] ?? 'IT Administrator');

        try {
            QuoteProposalModel::reopenForReapproval(
                self::db(),
                $id,
                $adminName,
                $reason,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
            );
            audit('reopen_quote_proposal', 'quote_proposal', $id, ['reason' => $reason]);
            flash('success', 'Approval link unlocked and a fresh security URL has been generated. You can now email the updated link.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to reopen approval link: ' . $e->getMessage());
        }

        redirect(url('quote-proposals', ['id' => $id]));
    }

    public static function convert(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id      = (int)($_POST['proposal_id'] ?? 0);
        $makeWo  = !empty($_POST['create_work_orders']);
        $makeReq = !empty($_POST['create_requisition']);
        $makeExp = !empty($_POST['create_expense_claim']);

        if (!$makeWo && !$makeReq && !$makeExp) {
            flash('danger', 'Select at least one output: Vendor Work Orders, Accounts Requisition Form, or Expense Reimbursement Form.');
            redirect(url('quote-proposals', ['id' => $id]));
            return;
        }

        try {
            $res   = QuoteProposalModel::convertApprovedItems(self::db(), $id, $makeWo, $makeReq, $makeExp, self::userId());
            $parts = [];
            if (!empty($res['work_orders'])) {
                $parts[] = 'Work Order(s) created: ' . implode(', ', $res['work_orders']);
            }
            if (!empty($res['req_number'])) {
                $parts[] = 'Accounts Requisition created: ' . $res['req_number'];
            }
            if (!empty($res['claim_number'])) {
                $parts[] = 'Expense Reimbursement created: ' . $res['claim_number'];
            }
            if (empty($parts)) {
                $parts[] = 'All approved items were already converted.';
            }

            audit('convert_quote_proposal', 'quote_proposal', $id, $res);
            flash('success', implode(' | ', $parts));
        } catch (Throwable $e) {
            flash('danger', 'Conversion failed: ' . $e->getMessage());
        }

        redirect(url('quote-proposals', ['id' => $id]));
    }

    public static function sendEmail(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id   = (int)($_POST['proposal_id'] ?? 0);
        $pdo  = self::db();
        $prop = QuoteProposalModel::findProposalWithItems($pdo, $id);

        if (!$prop) {
            flash('danger', 'Quote comparison proposal not found.');
            redirect(url('quote-proposals'));
            return;
        }

        $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script     = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
        $approveUrl = "{$scheme}://{$host}{$script}?page=approve-quotes&token=" . urlencode((string)$prop['approval_token']);

        try {
            QuoteProposalService::sendApprovalEmail(
                $prop,
                $approveUrl,
                (string)($_POST['to_email'] ?? ''),
                (string)($_POST['cc_emails'] ?? ''),
                (string)($_POST['email_subject'] ?? ''),
                (string)($_POST['email_body'] ?? '')
            );

            $pdo->prepare('UPDATE quote_proposals SET status = IF(status = "draft", "sent", status) WHERE id = ?')->execute([$id]);
            audit('email_quote_proposal', 'quote_proposal', $id, ['to' => (string)($_POST['to_email'] ?? '')]);
            flash('success', 'Quote comparison & management approval link emailed successfully.');
        } catch (Throwable $e) {
            flash('danger', 'Failed to send email: ' . $e->getMessage());
        }

        redirect(url('quote-proposals', ['id' => $id]));
    }

    public static function delete(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            self::db()->prepare('DELETE FROM quote_proposals WHERE id = ?')->execute([$id]);
            audit('delete_quote_proposal', 'quote_proposal', $id, []);
            flash('success', 'Quote comparison proposal deleted.');
        }
        redirect(url('quote-proposals'));
    }

    public static function printView(): void
    {
        self::requireAuth();

        $id   = (int)($_GET['id'] ?? 0);
        $prop = QuoteProposalModel::findProposalWithItems(self::db(), $id);
        if (!$prop) {
            http_response_code(404);
            exit('Quote comparison not found.');
        }

        $isPdfMode = false;
        require ROOT_PATH . '/app/Views/procurement/quote_proposal_print.php';
    }

    public static function downloadPdf(): never
    {
        self::requireAuth();

        $id   = (int)($_GET['id'] ?? 0);
        $prop = QuoteProposalModel::findProposalWithItems(self::db(), $id);
        if (!$prop) {
            http_response_code(404);
            exit('Quote comparison not found.');
        }

        $isPdfMode = true;
        ob_start();
        require ROOT_PATH . '/app/Views/procurement/quote_proposal_print.php';
        $html = (string)ob_get_clean();

        $opt = new Options();
        $opt->set('isRemoteEnabled', true);
        $opt->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($opt);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $safeNum = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string)$prop['proposal_number']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeNum . '.pdf"');
        echo $dompdf->output();
        exit;
    }

    public static function publicApproveView(): void
    {
        $token = trim((string)($_GET['token'] ?? ''));
        $prop  = QuoteProposalModel::findByToken(self::db(), $token);

        if (!$prop) {
            http_response_code(404);
            echo '<div style="font-family:sans-serif;padding:40px;text-align:center;"><h3>Invalid or Expired Quote Approval Link</h3><p>If a new approval link was generated, please use the latest email link.</p></div>';
            return;
        }

        $appName = setting('app_name', 'Noor Staffing Group');
        require ROOT_PATH . '/app/Views/procurement/public_quote_approve.php';
    }

    public static function submitPublicApprove(): void
    {
        $token = trim((string)($_POST['token'] ?? ''));
        $pdo   = self::db();
        $prop  = QuoteProposalModel::findByToken($pdo, $token);

        if (!$prop) {
            http_response_code(404);
            exit('Invalid or expired proposal token.');
        }

        if ((int)($prop['approval_locked'] ?? 0) === 1) {
            flash('warning', 'This approval link has already been submitted and locked. Please request IT Procurement to resend a new approval URL to make changes.');
            redirect(url('approve-quotes', ['token' => $token]));
            return;
        }

        $itemIds  = is_array($_POST['approved_item_ids'] ?? null) ? $_POST['approved_item_ids'] : [];
        $approver = trim((string)($_POST['approved_by_name'] ?? ''));
        $remarks  = trim((string)($_POST['approval_remarks'] ?? ''));

        if ($approver === '') {
            flash('danger', 'Please enter your name to authorize the approved items.');
            redirect(url('approve-quotes', ['token' => $token]));
            return;
        }

        try {
            QuoteProposalModel::recordApprovalSelection(
                $pdo,
                (int)$prop['id'],
                $itemIds,
                $approver,
                $remarks,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                'Public Approval Link'
            );
            if (function_exists('audit')) {
                audit('public_approve_quote_proposal', 'quote_proposal', (int)$prop['id'], [
                    'approved_by' => $approver,
                    'items'       => count($itemIds),
                ]);
            }
            flash('success', 'Thank you! Your approved vendor selections have been recorded and locked.');
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
        }

        redirect(url('approve-quotes', ['token' => $token]));
    }
}
