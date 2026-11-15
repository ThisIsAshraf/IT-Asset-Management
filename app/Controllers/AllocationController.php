<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AllocationFormService;
use App\Auth;
use Throwable;

final class AllocationController extends BaseController
{
    /**
     * Render the IT Equipment Allocation & Handover Form Generator (?page=allocation-forms).
     */
    public static function index(): void
    {
        self::requireAuth();
        $pdo = self::db();

        $selectedEmpId = (int)($_GET['employee_id'] ?? 0);
        $editFormId    = (int)($_GET['form_id'] ?? 0);

        // Load employees who currently have active assigned assets (plus all active employees in dropdown)
        $employees = $pdo->query('
            SELECT e.id, e.name, e.email, e.employee_code, b.code AS branch_code,
                   COUNT(aa.id) AS active_device_count
            FROM employees e
            LEFT JOIN branches b ON b.id = e.branch_id
            LEFT JOIN asset_assignments aa ON aa.employee_id = e.id AND aa.returned_at IS NULL
            WHERE e.status = "active"
            GROUP BY e.id
            ORDER BY active_device_count DESC, e.name ASC
        ')->fetchAll();

        $selectedEmp = null;
        $devices     = [];
        $formPayload = null;
        $loadedForm  = null;

        if ($editFormId > 0) {
            $fStmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE id = ? LIMIT 1');
            $fStmt->execute([$editFormId]);
            $loadedForm = $fStmt->fetch() ?: null;
            if ($loadedForm) {
                $selectedEmpId = (int)$loadedForm['employee_id'];
                $formPayload   = json_decode((string)$loadedForm['payload_json'], true) ?: null;
            }
        }

        if ($selectedEmpId > 0) {
            $eStmt = $pdo->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
            $eStmt->execute([$selectedEmpId]);
            $selectedEmp = $eStmt->fetch() ?: null;

            if ($selectedEmp) {
                $devices = AllocationFormService::getEmployeeAssignedDevices($pdo, $selectedEmpId);
                if ($formPayload === null && !empty($devices)) {
                    $issuer      = Auth::user()['name'] ?? 'IT Administrator';
                    $formPayload = AllocationFormService::buildDefaultPayload($selectedEmp, $devices, $issuer);
                }
            }
        }

        // History of generated allocation forms
        $history = $pdo->query('
            SELECT af.*, e.name AS employee_name, e.email AS employee_email, e.employee_code, u.name AS creator_name
            FROM allocation_forms af
            JOIN employees e ON e.id = af.employee_id
            LEFT JOIN users u ON u.id = af.created_by
            ORDER BY af.id DESC
            LIMIT 25
        ')->fetchAll();

        self::view('allocations/index', [
            'employees'     => $employees,
            'selectedEmpId' => $selectedEmpId,
            'selectedEmp'   => $selectedEmp,
            'devices'       => $devices,
            'formPayload'   => $formPayload,
            'loadedForm'    => $loadedForm,
            'history'       => $history,
        ], 'IT Equipment Allocation Forms');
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

        $payload = [
            'form_type'         => $formType,
            'employee_name'     => trim((string)($_POST['employee_name'] ?? '')),
            'employee_id_label' => trim((string)($_POST['employee_id_label'] ?? '')),
            'employee_email'    => trim((string)($_POST['employee_email'] ?? '')),
            'issue_date'        => $issueDate,
            'category'          => trim((string)($_POST['category'] ?? '')),
            'equipment_id'      => trim((string)($_POST['equipment_id'] ?? '')),
            'brand'             => trim((string)($_POST['brand'] ?? '')),
            'model'             => trim((string)($_POST['model'] ?? '')),
            'serial_number'     => trim((string)($_POST['serial_number'] ?? '')),
            'processor'         => trim((string)($_POST['processor'] ?? '')),
            'ram'               => trim((string)($_POST['ram'] ?? '')),
            'storage'           => trim((string)($_POST['storage'] ?? '')),
            'display'           => trim((string)($_POST['display'] ?? '')),
            'os'                => trim((string)($_POST['os'] ?? '')),
            'mac_wifi'          => trim((string)($_POST['mac_wifi'] ?? '')),
            'mac_lan'           => trim((string)($_POST['mac_lan'] ?? '')),
            'lan_port'          => 'Y',
            'wifi'              => 'Y',
            'usb_ports'         => trim((string)($_POST['usb_ports'] ?? '')),
            'acc_power'         => !empty($_POST['acc_power']) ? '1' : '',
            'acc_bag'           => !empty($_POST['acc_bag']) ? 'Y' : 'N',
            'acc_other'         => trim((string)($_POST['acc_other'] ?? '')),
            'defects'           => trim((string)($_POST['defects'] ?? '')),
            'assigned_by_name'  => trim((string)($_POST['assigned_by_name'] ?? '')),
            'items'             => $items,
        ];

        $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);

        if ($formId > 0) {
            $up = $pdo->prepare('
                UPDATE allocation_forms
                SET form_type = ?, issue_date = ?, payload_json = ?
                WHERE id = ?
            ');
            $up->execute([$formType, $issueDate, $payloadJson, $formId]);
        } else {
            $token = bin2hex(random_bytes(24));
            $ins   = $pdo->prepare('
                INSERT INTO allocation_forms (token, employee_id, form_type, issue_date, payload_json, status, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, "draft", ?, NOW())
            ');
            $ins->execute([$token, $employeeId, $formType, $issueDate, $payloadJson, $uid]);
            $formId = (int)$pdo->lastInsertId();
        }

        $recStmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE id = ? LIMIT 1');
        $recStmt->execute([$formId]);
        $record = $recStmt->fetch();

        if ($actionType === 'download_pdf' && $record) {
            self::streamPdf($record);
        }

        if ($actionType === 'send_email' && $record) {
            try {
                $recipient = $payload['employee_email'];
                $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
                $script    = $_SERVER['SCRIPT_NAME'] ?? 'index.php';
                $signUrl   = "{$scheme}://{$host}{$script}?page=sign-allocation&token=" . urlencode((string)$record['token']);

                AllocationFormService::sendToEmployee($record, $recipient, $signUrl);

                $pdo->prepare('UPDATE allocation_forms SET status = IF(status="signed","signed","sent"), sent_to_email = ?, sent_at = NOW() WHERE id = ?')
                    ->execute([$recipient, $formId]);

                audit('send_allocation_form', 'employee', $employeeId, ['form_id' => $formId, 'email' => $recipient]);
                flash('success', "Allocation Form PDF & e-signature link emailed successfully to {$recipient}!");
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
     * Download a previously saved Allocation Form PDF (?page=allocation-pdf&id=X).
     */
    public static function downloadPdf(): never
    {
        self::requireAuth();
        $id   = (int)($_GET['id'] ?? 0);
        $stmt = self::db()->prepare('SELECT * FROM allocation_forms WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $record = $stmt->fetch();

        if (!$record) {
            http_response_code(404);
            exit('Allocation form not found.');
        }

        self::streamPdf($record);
    }

    /**
     * Public Employee Digital Signature Portal (?page=sign-allocation&token=XYZ).
     * Allows employees to review their handover form and sign electronically from their email link.
     */
    public static function publicSignView(): void
    {
        $token = trim((string)($_GET['token'] ?? ''));
        $pdo   = self::db();

        $stmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        $record = $stmt->fetch();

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
     * Process public employee e-signature submission (?page=sign-allocation-submit).
     */
    public static function submitPublicSign(): void
    {
        $token      = trim((string)($_POST['token'] ?? ''));
        $signedName = trim((string)($_POST['signed_by_name'] ?? ''));
        $pdo        = self::db();

        $stmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        $record = $stmt->fetch();

        if (!$record) {
            http_response_code(404);
            exit('Invalid form token.');
        }

        if ($signedName === '') {
            flash('danger', 'Please enter your full name to sign the document.');
            redirect(url('sign-allocation', ['token' => $token]));
            return;
        }

        if ($record['status'] !== 'signed') {
            $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $now  = gmdate('Y-m-d H:i:s');
            $hash = strtoupper(hash('sha256', $token . '|' . $signedName . '|' . $now . '|' . $ip));

            $up = $pdo->prepare('
                UPDATE allocation_forms
                SET status = "signed", signed_by_name = ?, signed_at = ?, signed_ip = ?, signature_hash = ?
                WHERE id = ?
            ');
            $up->execute([$signedName, $now, $ip, $hash, $record['id']]);

            if (function_exists('audit')) {
                audit('sign_allocation_form', 'employee', (int)$record['employee_id'], [
                    'form_id'   => $record['id'],
                    'signed_by' => $signedName,
                    'ip'        => $ip,
                ]);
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
        $token = trim((string)($_GET['token'] ?? ''));
        $stmt  = self::db()->prepare('SELECT * FROM allocation_forms WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        $record = $stmt->fetch();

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
