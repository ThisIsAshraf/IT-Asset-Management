<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\QuoteProposalModel;
use App\Services\QuoteProposalService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

/**
 * QuoteProposalController
 *
 * Manages Vendor Quote Comparison matrices, internal & public Boss/Management approval links,
 * A4 printable/PDF comparison sheets, and 1-click conversion into Vendor Work Orders & Accounts Requisitions.
 */
final class QuoteProposalController extends BaseController
{
    /**
     * Render the Vendor Quote Comparison & Management Approval workspace (?page=quote-proposals).
     */
    public static function index(): void
    {
        self::requireAuth();

        $activeId = isset($_GET['id']) ? (int)$_GET['id'] : null;
        $editId   = isset($_GET['edit']) ? (int)$_GET['edit'] : null;

        $data = QuoteProposalModel::getWorkspaceData(self::db(), self::userId(), $activeId, $editId);

        self::view('procurement/quote_proposals', $data, 'Vendor Quote Comparisons & Approvals');
    }

    /**
     * Create or update a Vendor Quote Comparison Proposal (?page=quote-proposal-save).
     */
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

    /**
     * Record internal management approval on selected vendor options (?page=quote-proposal-approve).
     */
    public static function approveInternal(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id       = (int)($_POST['proposal_id'] ?? 0);
        $itemIds  = is_array($_POST['approved_item_ids'] ?? null) ? $_POST['approved_item_ids'] : [];
        $approver = trim((string)($_POST['approved_by_name'] ?? ''));
        $remarks  = trim((string)($_POST['approval_remarks'] ?? ''));

        if ($approver === '') {
            $approver = (string)(self::user()['name'] ?? 'Management');
        }

        try {
            QuoteProposalModel::recordApprovalSelection(
                self::db(),
                $id,
                $itemIds,
                $approver,
                $remarks,
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
            );
            audit('approve_quote_proposal', 'quote_proposal', $id, ['approved_by' => $approver, 'items' => count($itemIds)]);
            flash('success', 'Selected vendor options approved! You can now convert them into Vendor Work Orders & Accounts Requisition.');
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
        }

        redirect(url('quote-proposals', ['id' => $id]));
    }

    /**
     * Convert approved vendor options into Vendor Work Orders (1 per vendor) and/or Accounts Requisition (?page=quote-proposal-convert).
     */
    public static function convert(): void
    {
        self::requireRoles(['Super Admin', 'IT Administrator']);

        $id        = (int)($_POST['proposal_id'] ?? 0);
        $makeWo    = !empty($_POST['create_work_orders']);
        $makeReq   = !empty($_POST['create_requisition']);

        if (!$makeWo && !$makeReq) {
            flash('danger', 'Select at least one output: Vendor Work Orders or Accounts Requisition Form.');
            redirect(url('quote-proposals', ['id' => $id]));
            return;
        }

        try {
            $res   = QuoteProposalModel::convertApprovedItems(self::db(), $id, $makeWo, $makeReq, self::userId());
            $parts = [];
            if (!empty($res['work_orders'])) {
                $parts[] = 'Work Order(s) created: ' . implode(', ', $res['work_orders']);
            }
            if (!empty($res['req_number'])) {
                $parts[] = 'Accounts Requisition created: ' . $res['req_number'];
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

    /**
     * Email the Quote Comparison & Approval Link to Boss / Management (?page=quote-proposal-send-email).
     */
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

    /**
     * Delete a Quote Comparison Proposal (?page=quote-proposal-delete).
     */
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

    /**
     * Printable A4 view of the Quote Comparison Matrix (?page=quote-proposal-print&id=X).
     */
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

    /**
     * Download A4 PDF of the Quote Comparison Matrix (?page=quote-proposal-pdf&id=X).
     */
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

    /**
     * Public Boss / Management Quote Selection & Approval Portal (?page=approve-quotes&token=XYZ).
     */
    public static function publicApproveView(): void
    {
        $token = trim((string)($_GET['token'] ?? ''));
        $prop  = QuoteProposalModel::findByToken(self::db(), $token);

        if (!$prop) {
            http_response_code(404);
            echo '<div style="font-family:sans-serif;padding:40px;text-align:center;"><h3>Invalid or Expired Quote Approval Link</h3></div>';
            return;
        }

        $appName = setting('app_name', 'Noor Staffing Group');
        require ROOT_PATH . '/app/Views/procurement/public_quote_approve.php';
    }

    /**
     * Process public Boss / Management approval submission (?page=approve-quotes-submit).
     */
    public static function submitPublicApprove(): void
    {
        $token    = trim((string)($_POST['token'] ?? ''));
        $pdo      = self::db();
        $prop     = QuoteProposalModel::findByToken($pdo, $token);

        if (!$prop) {
            http_response_code(404);
            exit('Invalid proposal token.');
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
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'
            );
            if (function_exists('audit')) {
                audit('public_approve_quote_proposal', 'quote_proposal', (int)$prop['id'], [
                    'approved_by' => $approver,
                    'items'       => count($itemIds),
                ]);
            }
            flash('success', 'Thank you! Your approved vendor selections have been recorded.');
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
        }

        redirect(url('approve-quotes', ['token' => $token]));
    }
}
