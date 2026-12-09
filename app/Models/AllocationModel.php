<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\AllocationFormService;
use PDO;

final class AllocationModel
{
    /**
     * Gather employees, selected employee devices/payload, and paginated allocation form history.
     *
     * @return array<string, mixed>
     */
    public static function getBuilderPageData(
        PDO $pdo,
        int $selectedEmpId,
        int $editFormId,
        string $issuerName,
        int $page = 1,
        int $perPage = 10
    ): array {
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
                    $formPayload = AllocationFormService::buildDefaultPayload($selectedEmp, $devices, $issuerName);
                } elseif (
                    is_array($formPayload)
                    && !empty($devices)
                    && (($loadedForm['status'] ?? 'draft') !== 'signed')
                ) {
                    // Sync live Asset Register edits (Model, Brand, Serial, Specs) into unsigned draft/sent forms
                    $freshPayload = AllocationFormService::buildDefaultPayload($selectedEmp, $devices, $issuerName);
                    $savedEquipId = trim((string)($formPayload['equipment_id'] ?? ''));

                    $matchedPrimary = null;
                    foreach ($devices as $dev) {
                        if ($savedEquipId !== '' && strcasecmp(trim((string)($dev['asset_tag'] ?? '')), $savedEquipId) === 0) {
                            $matchedPrimary = $dev;
                            break;
                        }
                    }

                    if ($matchedPrimary !== null) {
                        $primaryFresh = AllocationFormService::buildDefaultPayload($selectedEmp, [$matchedPrimary], $issuerName);
                        foreach (['category', 'equipment_id', 'brand', 'model', 'serial_number', 'processor', 'ram', 'storage', 'display', 'os', 'mac_wifi', 'mac_lan', 'usb_ports'] as $syncKey) {
                            if (($primaryFresh[$syncKey] ?? '') !== '') {
                                $formPayload[$syncKey] = $primaryFresh[$syncKey];
                            }
                        }
                    }

                    if (!empty($freshPayload['items'])) {
                        $formPayload['items'] = $freshPayload['items'];
                    }
                }
            }
        }

        $totalHistory = (int)$pdo->query('SELECT COUNT(*) FROM allocation_forms')->fetchColumn();
        $perPage      = max(5, min(50, $perPage));
        $totalPages   = max(1, (int)ceil($totalHistory / $perPage));
        $currentPage  = max(1, min($totalPages, $page));
        $offset       = ($currentPage - 1) * $perPage;

        $hStmt = $pdo->prepare('
            SELECT af.*, e.name AS employee_name, e.email AS employee_email, e.employee_code, u.name AS creator_name
            FROM allocation_forms af
            JOIN employees e ON e.id = af.employee_id
            LEFT JOIN users u ON u.id = af.created_by
            ORDER BY af.id DESC
            LIMIT :limit OFFSET :offset
        ');
        $hStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $hStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $hStmt->execute();
        $history = $hStmt->fetchAll();

        return [
            'employees'     => $employees,
            'selectedEmpId' => $selectedEmpId,
            'selectedEmp'   => $selectedEmp,
            'devices'       => $devices,
            'formPayload'   => $formPayload,
            'loadedForm'    => $loadedForm,
            'history'       => $history,
            'totalHistory'  => $totalHistory,
            'totalPages'    => $totalPages,
            'currentPage'   => $currentPage,
            'perPage'       => $perPage,
        ];
    }

    /**
     * Insert or update an allocation form record and return the persisted row.
     * Preserves email thread tracking metadata across edits.
     *
     * @return array<string, mixed>|null
     */
    public static function saveForm(
        PDO $pdo,
        int $formId,
        int $employeeId,
        string $formType,
        string $issueDate,
        string $payloadJson,
        int $userId
    ): ?array {
        if ($formId > 0) {
            $existing = self::findById($pdo, $formId);
            if ($existing) {
                $oldPayload = json_decode((string)$existing['payload_json'], true) ?: [];
                $newPayload = json_decode($payloadJson, true) ?: [];
                foreach (['last_message_id', 'last_email_subject', 'signed_copy_emailed_at', 'signed_copy_recipients'] as $metaKey) {
                    if (!empty($oldPayload[$metaKey]) && empty($newPayload[$metaKey])) {
                        $newPayload[$metaKey] = $oldPayload[$metaKey];
                    }
                }
                $payloadJson = (string)json_encode($newPayload, JSON_UNESCAPED_UNICODE);
            }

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
            $ins->execute([$token, $employeeId, $formType, $issueDate, $payloadJson, $userId]);
            $formId = (int)$pdo->lastInsertId();
        }

        return self::findById($pdo, $formId);
    }

    /**
     * Merge key/value metadata into a record's payload_json column.
     *
     * @param array<string, mixed> $meta
     */
    public static function mergePayloadMeta(PDO $pdo, int $formId, array $meta): void
    {
        $record = self::findById($pdo, $formId);
        if (!$record) {
            return;
        }
        $payload = json_decode((string)$record['payload_json'], true) ?: [];
        foreach ($meta as $k => $v) {
            $payload[$k] = $v;
        }
        $pdo->prepare('UPDATE allocation_forms SET payload_json = ? WHERE id = ?')
            ->execute([(string)json_encode($payload, JSON_UNESCAPED_UNICODE), $formId]);
    }

    public static function markFormSent(
        PDO $pdo,
        int $formId,
        string $recipient,
        string $subject = '',
        string $messageId = ''
    ): void {
        $pdo->prepare('UPDATE allocation_forms SET status = IF(status="signed","signed","sent"), sent_to_email = ?, sent_at = NOW() WHERE id = ?')
            ->execute([$recipient, $formId]);

        $meta = [];
        if ($subject !== '') {
            $meta['last_email_subject'] = $subject;
        }
        if ($messageId !== '') {
            $meta['last_message_id'] = $messageId;
        }
        if (!empty($meta)) {
            self::mergePayloadMeta($pdo, $formId, $meta);
        }
    }

    /**
     * Record that the signed PDF copy has been emailed to CC/BCC recipients.
     *
     * @param string[] $recipients
     */
    public static function markSignedCopyEmailed(PDO $pdo, int $formId, array $recipients, string $ccRaw = '', string $bccRaw = ''): void
    {
        self::mergePayloadMeta($pdo, $formId, [
            'email_cc'               => $ccRaw,
            'email_bcc'              => $bccRaw,
            'signed_copy_emailed_at' => gmdate('Y-m-d H:i:s'),
            'signed_copy_recipients' => implode(', ', $recipients),
        ]);
    }

    public static function deleteById(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('DELETE FROM allocation_forms WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByToken(PDO $pdo, string $token): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM allocation_forms WHERE token = ? LIMIT 1');
        $stmt->execute([$token]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Record a tamper-evident SHA-256 e-signature on an allocation form.
     *
     * @param array<string, mixed> $record
     */
    public static function recordSignature(PDO $pdo, array $record, string $token, string $signedName, string $ip): bool
    {
        if (($record['status'] ?? '') === 'signed') {
            return false;
        }

        $now  = gmdate('Y-m-d H:i:s');
        $hash = strtoupper(hash('sha256', $token . '|' . $signedName . '|' . $now . '|' . $ip));

        $up = $pdo->prepare('
            UPDATE allocation_forms
            SET status = "signed", signed_by_name = ?, signed_at = ?, signed_ip = ?, signature_hash = ?
            WHERE id = ?
        ');
        $up->execute([$signedName, $now, $ip, $hash, $record['id']]);

        return true;
    }
}
