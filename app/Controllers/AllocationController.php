<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Models\AllocationModel;
use App\Services\AllocationEmailService;
use App\Services\AllocationFormService;
use Throwable;

/**
 * AllocationController
 *
 * Thin HTTP controller for IT Equipment Allocation Form generation,
 * PDF streaming, threaded email dispatch (initial request + automatic signed copy to CC/BCC),
 * Super Admin deletion, and public e-signature portal.
 */
final class AllocationController extends BaseController
{
    /**
     * Render the IT Equipment Allocation & Handover Form Generator (?page=allocation-forms).
     */
    public static function index(): void
    {
        self::requireAuth();

        $selectedEmpId = (int)($_GET['employee_id'] ?? 0);
        $editFormId    = (int)($_GET['form_id'] ?? 0);
        $histPage      = max(1, (int)($_GET['hp'] ?? 1));
        $issuer        = Auth::user()['name'] ?? 'IT Administrator';

        $data = AllocationModel::getBuilderPageData(self::db(), $selectedEmpId, $editFormId, $issuer, $histPage, 10);

        self::view('allocations/index', $data, 'IT Equipment Allocation Forms');
    }

    /**
     * Save Allocation Form record and either stream PDF download or email it to the employee (?page=allocation-save).
     */
    public static function saveAndAction(): void
    {
        self::requireAuth();
        $pdo = self::db();
        $uid = self::userId();

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $formId     = (int)($_POST['form_id'] ?? 0);
        $actionType = (string)($_POST['action_type'] ?? 'save_draft');
        $formType   = ($_POST['form_type'] ?? 'single') === 'multi' ? 'multi' : 'single';
        $issueDate  = !empty($_POST['issue_date']) ? (string)$_POST['issue_date'] : date('Y-m-d');

        $rawItems = $_POST['items'] ?? [];
        $items    = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $it) {
                $items[] = [
                    'category'      => trim((string)($it['category'] ?? '')),
                    'brand_model'   => trim((string)($it['brand_model'] ?? '')),
                    'serial_number' => trim((string)($it['serial_number'] ?? '')),
                    'equipment_id'  => trim((string)($it['equipment_id'] ?? '')),
                ];
            }
        }

        $category    = trim((string)($_POST['category'] ?? ''));
        $isComputing = AllocationFormService::isComputingCategory($category);
        if ($formType === 'multi') {
            foreach ($items as $it) {
                if (AllocationFormService::isComputingCategory((string)($it['category'] ?? ''))) {
                    $isComputing = true;
                    break;
                }
            }
        }

        // Respect unchecked HTML checkboxes explicitly (unchecked boxes omit the POST key)
        $lanPort = $isComputing
            ? ((!empty($_POST['lan_port']) && $_POST['lan_port'] === 'Y') ? 'Y' : 'N')
            : '';
        $wifi = $isComputing
            ? ((!empty($_POST['wifi']) && $_POST['wifi'] === 'Y') ? 'Y' : 'N')
            : '';

        $payload = [
            'form_type'         => $formType,
            'employee_name'     => trim((string)($_POST['employee_name'] ?? '')),
            'employee_id_label' => trim((string)($_POST['employee_id_label'] ?? '')),
            'employee_email'    => trim((string)($_POST['employee_email'] ?? '')),
            'email_cc'          => trim((string)($_POST['email_cc'] ?? '')),
            'email_bcc'         => trim((string)($_POST['email_bcc'] ?? '')),
            'signature_mode'    => trim((string)($_POST['signature_mode'] ?? 'default')),
            'issue_date'        => $issueDate,
            'category'          => $category,
            'equipment_id'      => trim((string)($_POST['equipment_id'] ?? '')),
            'brand'             => AllocationFormService::normalizeBrand(trim((string)($_POST['brand'] ?? ''))),
            'model'             => trim((string)($_POST['model'] ?? '')),
            'serial_number'     => trim((string)($_POST['serial_number'] ?? '')),
            'processor'         => $isComputing ? trim((string)($_POST['processor'] ?? '')) : '',
            'ram'               => $isComputing ? trim((string)($_POST['ram'] ?? '')) : '',
            'storage'           => $isComputing ? trim((string)($_POST['storage'] ?? '')) : '',
            'display'           => trim((string)($_POST['display'] ?? '')),
            'os'                => $isComputing ? trim((string)($_POST['os'] ?? '')) : '',
            'mac_wifi'          => $isComputing ? trim((string)($_POST['mac_wifi'] ?? '')) : '',
            'mac_lan'           => $isComputing ? trim((string)($_POST['mac_lan'] ?? '')) : '',
            'lan_port'          => $lanPort,
            'wifi'              => $wifi,
            'usb_ports'         => $isComputing ? trim((string)($_POST['usb_ports'] ?? '')) : '',
            'acc_power'         => !empty($_POST['acc_power']) ? '1' : '',
            'acc_bag'           => $isComputing ? (!empty($_POST['acc_bag']) ? 'Y' : 'N') : '',
            'acc_other'         => trim((string)($_POST['acc_other'] ?? '')),
            'defects'           => trim((string)($_POST['defects'] ?? '')),
            'assigned_by_name'  => trim((string)($_POST['assigned_by_name'] ?? '')),
            'items'             => $items,
        ];

        $payloadJson = (string)json_encode($payload, JSON_UNESCAPED_UNICODE);
        $record      = AllocationModel::saveForm($pdo, $formId, $employeeId, $formType, $issueDate, $payloadJson, $uid);
        $savedId     = (int)($record['id'] ?? $formId);

        if ($actionType === 'download_pdf' && $record) {
            self::streamPdf($record);
        }

        if ($actionType === 'send_email' && $record) {
            try {
                $recipient  = $payload['employee_email'];
                $ccRaw      = $payload['email_cc'];
                $bccRaw     = $payload['email_bcc'];
                $sigMode    = $payload['signature_mode'];
                $extraFiles = AllocationEmailService::extractUploadedAttachments($_FILES['extra_attachments'] ?? []);

                $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $script  = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
                $signUrl = "{$scheme}://{$host}{$script}?page=sign-allocation&token=" . urlencode((string)$record['token']);

                $sentMeta = AllocationEmailService::sendAllocationEmail(
                    $record,
                    $recipient,
                    $signUrl,
                    $ccRaw,
                    $bccRaw,
                    $sigMode,
                    $extraFiles
                );
                AllocationModel::markFormSent(
                    $pdo,
                    $savedId,
                    $recipient,
                    $sentMeta['subject'],
                    $sentMeta['message_id']
                );

                audit('send_allocation_form', 'employee', $employeeId, [
                    'form_id'     => $savedId,
                    'email'       => $recipient,
                    'cc'          => $ccRaw,
                    'bcc'         => $bccRaw,
                    'extra_files' => count($extraFiles),
                ]);

                $extraNote = count($extraFiles) > 0 ? (' (+ ' . count($extraFiles) . ' extra attachment' . (count($extraFiles) > 1 ? 's' : '') . ')') : '';
                flash('success', "Allocation Form PDF & e-signature link emailed successfully to {$recipient}{$extraNote}!");
            } catch (Throwable $e) {
                flash('danger', 'Failed to email Allocation Form: ' . $e->getMessage());
            }
            redirect(url('allocation-forms', ['employee_id' => $employeeId]));
            return;
        }

        flash('success', 'Allocation form draft saved.');
        redirect(url('allocation-forms', ['employee_id' => $employeeId]));
    }

    /**
     * Manually dispatch the Signed PDF copy into the original email thread (CC/BCC only, excluding employee TO)
     * for forms whose signed document has not been emailed yet (?page=allocation-send-signed).
     */
    public static function sendSignedCopy(): void
    {
        self::requireAuth();

        $pdo           = self::db();
        $id            = (int)($_POST['id'] ?? 0);
        $selectedEmpId = (int)($_POST['employee_id'] ?? 0);
        $histPage      = max(1, (int)($_POST['hp'] ?? 1));
        $ccRaw         = trim((string)($_POST['email_cc'] ?? ''));
        $bccRaw        = trim((string)($_POST['email_bcc'] ?? ''));

        $record = AllocationModel::findById($pdo, $id);
        if (!$record) {
            flash('danger', 'Allocation form not found.');
            redirect(url('allocation-forms'));
            return;
        }

        try {
            $res = AllocationEmailService::sendSignedCopyToThread($record, $ccRaw, $bccRaw);
            if ($res['recipients_count'] === 0) {
                flash('warning', 'Please enter at least one CC or BCC recipient (excluding the employee) to send the signed document.');
            } else {
                $allSent = array_merge($res['cc'], $res['bcc']);
                AllocationModel::markSignedCopyEmailed($pdo, $id, $allSent, $ccRaw, $bccRaw);

                audit('send_signed_allocation_copy', 'employee', (int)$record['employee_id'], [
                    'form_id'    => $id,
                    'recipients' => $allSent,
                ]);

                flash('success', 'Signed Allocation Form PDF emailed on the thread to: ' . implode(', ', $allSent));
            }
        } catch (Throwable $e) {
            flash('danger', 'Failed to email signed copy: ' . $e->getMessage());
        }

        $params = [];
        if ($selectedEmpId > 0) {
            $params['employee_id'] = $selectedEmpId;
        }
        if ($histPage > 1) {
            $params['hp'] = $histPage;
        }
        redirect(url('allocation-forms', $params));
    }

    /**
     * Permanently delete an Allocation Form record — strictly Super Admin only (?page=allocation-delete).
     */
    public static function delete(): void
    {
        self::requireRoles(['Super Admin']);

        $id            = (int)($_POST['id'] ?? 0);
        $selectedEmpId = (int)($_POST['employee_id'] ?? 0);
        $histPage      = max(1, (int)($_POST['hp'] ?? 1));

        if ($id > 0) {
            $pdo    = self::db();
            $record = AllocationModel::findById($pdo, $id);
            if ($record && AllocationModel::deleteById($pdo, $id)) {
                audit('delete_allocation_form', 'employee', (int)$record['employee_id'], [
                    'form_id'   => $id,
                    'form_type' => $record['form_type'],
                    'status'    => $record['status'],
                ]);
                flash('success', 'Allocation form history entry removed.');
            } else {
                flash('danger', 'Allocation form could not be found or was already removed.');
            }
        }

        $params = [];
        if ($selectedEmpId > 0) {
            $params['employee_id'] = $selectedEmpId;
        }
        if ($histPage > 1) {
            $params['hp'] = $histPage;
        }
        redirect(url('allocation-forms', $params));
    }

    /**
     * Download a previously saved Allocation Form PDF (?page=allocation-pdf&id=X).
     */
    public static function downloadPdf(): never
    {
        self::requireAuth();
        $id     = (int)($_GET['id'] ?? 0);
        $record = AllocationModel::findById(self::db(), $id);

        if (!$record) {
            http_response_code(404);
            exit('Allocation form not found.');
        }

        self::streamPdf($record);
    }

    /**
     * Public Employee Digital Signature Portal (?page=sign-allocation&token=XYZ).
     */
    public static function publicSignView(): void
    {
        $token  = trim((string)($_GET['token'] ?? ''));
        $record = AllocationModel::findByToken(self::db(), $token);

        if (!$record) {
            http_response_code(404);
            echo '<div style="font-family:sans-serif;padding:40px;text-align:center;"><h3>Invalid or Expired Signature Link</h3></div>';
            return;
        }

        $payload     = json_decode((string)$record['payload_json'], true) ?: [];
        $declaration = trim((string)setting('allocation_form_declaration', AllocationFormService::DEFAULT_DECLARATION));
        $appName     = setting('app_name', 'Noor Staffing Group');

        require ROOT_PATH . '/app/Views/allocations/public_sign.php';
    }

    /**
     * Process public employee e-signature submission (?page=sign-allocation-submit)
     * and automatically email the signed PDF on the same mail thread to CC/BCC recipients.
     */
    public static function submitPublicSign(): void
    {
        $token      = trim((string)($_POST['token'] ?? ''));
        $signedName = trim((string)($_POST['signed_by_name'] ?? ''));
        $pdo        = self::db();
        $record     = AllocationModel::findByToken($pdo, $token);

        if (!$record) {
            http_response_code(404);
            exit('Invalid form token.');
        }

        if ($signedName === '') {
            flash('danger', 'Please enter your full name to sign the document.');
            redirect(url('sign-allocation', ['token' => $token]));
            return;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (AllocationModel::recordSignature($pdo, $record, $token, $signedName, $ip)) {
            $signedRecord = AllocationModel::findById($pdo, (int)$record['id']);

            if (function_exists('audit')) {
                audit('sign_allocation_form', 'employee', (int)$record['employee_id'], [
                    'form_id'   => $record['id'],
                    'signed_by' => $signedName,
                    'ip'        => $ip,
                ]);
            }

            // Automatically send the signed PDF on the same email thread to CC/BCC recipients (excluding employee TO)
            if ($signedRecord) {
                try {
                    $threadRes = AllocationEmailService::sendSignedCopyToThread($signedRecord);
                    if ($threadRes['recipients_count'] > 0) {
                        $allSent = array_merge($threadRes['cc'], $threadRes['bcc']);
                        $pData   = json_decode((string)$signedRecord['payload_json'], true) ?: [];
                        AllocationModel::markSignedCopyEmailed(
                            $pdo,
                            (int)$signedRecord['id'],
                            $allSent,
                            (string)($pData['email_cc'] ?? ''),
                            (string)($pData['email_bcc'] ?? '')
                        );
                    }
                } catch (Throwable) {
                    // Never block the employee's signature confirmation if SMTP fails;
                    // IT can trigger "Email Signed Copy" from the Allocation Forms history panel.
                }
            }
        }

        flash('success', 'Thank you! Your signed IT Equipment Allocation Form has been recorded.');
        redirect(url('sign-allocation', ['token' => $token]));
    }

    /**
     * Public download of the signed PDF copy (?page=sign-allocation-pdf&token=XYZ).
     */
    public static function publicDownloadSignedPdf(): never
    {
        $token  = trim((string)($_GET['token'] ?? ''));
        $record = AllocationModel::findByToken(self::db(), $token);

        if (!$record) {
            http_response_code(404);
            exit('Document not found.');
        }

        self::streamPdf($record);
    }

    private static function streamPdf(array $record): never
    {
        $payload  = json_decode((string)$record['payload_json'], true) ?: [];
        $empSlug  = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)($payload['employee_name'] ?? 'Employee'));
        $prefix   = ($record['form_type'] === 'multi') ? 'IT_Equipment_Allocation_Form_MultiItem_' : 'IT_Equipment_Allocation_Form_';
        $suffix   = ($record['status'] === 'signed') ? '-Signed' : '';
        $filename = $prefix . $empSlug . $suffix . '.pdf';

        $pdf = AllocationFormService::renderPdfBinary($record);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $pdf;
        exit;
    }
}
