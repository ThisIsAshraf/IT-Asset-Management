<?php

declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class AllocationEmailService
{
    public const DEFAULT_SIGNED_EMAIL_SUBJECT = 'Re: {{original_subject}}';

    public const DEFAULT_SIGNED_EMAIL_BODY = "Hello Team,\n\n"
        . "{{signed_by}} has digitally signed the IT Equipment Allocation & Handover Form.\n\n"
        . "Assigned Equipment:\n"
        . "{{asset_summary}}\n\n"
        . "Signature Verification Details:\n"
        . "- Signed By: {{signed_by}}\n"
        . "- Signed At: {{signed_at}} UTC\n"
        . "- Verification Hash (SHA-256): {{signature_hash}}\n\n"
        . "The final signed PDF copy is attached to this thread for your records.\n\n"
        . "Best regards,\n"
        . "{{company_name}} IT Asset Desk";

    /**
     * Parse comma/semicolon/newline-separated email lists and validate every address.
     *
     * @return string[]
     */
    public static function parseEmailList(string $raw, string $fieldLabel): array
    {
        $parts  = preg_split('/[,;\r\n]+/', $raw) ?: [];
        $emails = [];
        foreach ($parts as $part) {
            $addr = trim($part);
            if ($addr === '') {
                continue;
            }
            if (!filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException("Invalid {$fieldLabel} email address: {$addr}");
            }
            $emails[] = $addr;
        }
        return array_values(array_unique($emails));
    }

    /**
     * Normalize PHP $_FILES['extra_attachments'] into a clean list of valid temporary uploads.
     *
     * @param array<string, mixed> $fileBag
     * @return array<int, array{tmp_name: string, name: string}>
     */
    public static function extractUploadedAttachments(array $fileBag): array
    {
        if (empty($fileBag) || !isset($fileBag['name'])) {
            return [];
        }

        $maxMb    = max(1, (int)($_ENV['UPLOAD_MAX_MB'] ?? 16));
        $maxBytes = $maxMb * 1024 * 1024;
        $uploads  = [];

        $names = is_array($fileBag['name']) ? $fileBag['name'] : [$fileBag['name']];
        $tmps  = is_array($fileBag['tmp_name']) ? $fileBag['tmp_name'] : [$fileBag['tmp_name']];
        $errs  = is_array($fileBag['error']) ? $fileBag['error'] : [$fileBag['error']];
        $sizes = is_array($fileBag['size']) ? $fileBag['size'] : [$fileBag['size']];

        foreach ($names as $idx => $origName) {
            $err  = (int)($errs[$idx] ?? UPLOAD_ERR_NO_FILE);
            $name = trim((string)$origName);
            if ($err === UPLOAD_ERR_NO_FILE || $name === '') {
                continue;
            }
            if ($err !== UPLOAD_ERR_OK) {
                throw new RuntimeException("Attachment upload failed for '{$name}' (error code {$err}).");
            }
            $size = (int)($sizes[$idx] ?? 0);
            if ($size > $maxBytes) {
                throw new RuntimeException("Attachment '{$name}' exceeds the {$maxMb} MB upload limit.");
            }
            $tmp = (string)($tmps[$idx] ?? '');
            if ($tmp !== '' && is_uploaded_file($tmp)) {
                $uploads[] = [
                    'tmp_name' => $tmp,
                    'name'     => basename($name),
                ];
            }
        }

        return $uploads;
    }

    private static function buildConfiguredMailer(): PHPMailer
    {
        $host     = trim((string)setting('smtp_host', ''));
        $port     = (int)setting('smtp_port', '587');
        $enc      = strtolower(trim((string)setting('smtp_encryption', 'tls')));
        $user     = trim((string)setting('smtp_username', ''));
        $pass     = trim((string)setting('smtp_password', ''));
        $from     = trim((string)setting('smtp_from_email', $user));
        $fromName = trim((string)setting('smtp_from_name', 'NSG IT Asset Desk'));

        if ($host === '' || $user === '' || $pass === '') {
            throw new RuntimeException('SMTP mail settings are not configured yet. Configure SMTP under Site Settings first.');
        }

        $mail = new PHPMailer(true);
        $mail->CharSet  = 'UTF-8';
        $mail->isSMTP();
        $mail->Host     = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->Port     = $port;
        $mail->Timeout  = 20;

        if ($enc === 'ssl' || $port === 465) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($enc === 'tls' || $port === 587) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPAutoTLS = false;
        }

        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ];

        $mail->setFrom($from ?: $user, $fromName);
        return $mail;
    }

    /**
     * Dispatch the initial IT Equipment Allocation Form PDF & e-signature link,
     * returning the exact Subject and Message-ID so subsequent signed notifications
     * thread into the exact same email conversation.
     *
     * @param array<string, mixed>                              $formRecord
     * @param array<int, array{tmp_name: string, name: string}> $extraAttachments
     * @return array{subject: string, message_id: string}
     */
    public static function sendAllocationEmail(
        array $formRecord,
        string $recipientEmail,
        string $signUrl,
        string $ccRaw = '',
        string $bccRaw = '',
        string $signatureMode = 'default',
        array $extraAttachments = []
    ): array {
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Employee does not have a valid email address on file.');
        }

        $ccList  = self::parseEmailList($ccRaw, 'CC');
        $bccList = self::parseEmailList($bccRaw, 'BCC');

        $payload     = json_decode((string)$formRecord['payload_json'], true) ?: [];
        $companyName = (string)setting('app_name', 'Noor Staffing Group');
        $empName     = (string)($payload['employee_name'] ?? 'Employee');

        $assetLines = [];
        foreach (($payload['items'] ?? []) as $it) {
            $assetLines[] = '- ' . ($it['equipment_id'] ?? '') . ': ' . ($it['brand_model'] ?? '') . (!empty($it['serial_number']) ? ' (S/N: ' . $it['serial_number'] . ')' : '');
        }
        $assetSummary = !empty($assetLines)
            ? implode("\n", $assetLines)
            : (($payload['equipment_id'] ?? '') . ' — ' . ($payload['model'] ?? ''));

        $replacements = [
            '{{employee_name}}' => $empName,
            '{{asset_summary}}' => $assetSummary,
            '{{sign_url}}'      => $signUrl,
            '{{date}}'          => (string)($payload['issue_date'] ?? date('Y-m-d')),
            '{{company_name}}'  => $companyName,
        ];

        $subjectTpl = trim((string)setting('allocation_email_subject', AllocationFormService::DEFAULT_EMAIL_SUBJECT));
        $bodyTpl    = trim((string)setting('allocation_email_body', AllocationFormService::DEFAULT_EMAIL_BODY));

        $subject = strtr($subjectTpl !== '' ? $subjectTpl : AllocationFormService::DEFAULT_EMAIL_SUBJECT, $replacements);
        $body    = strtr($bodyTpl !== '' ? $bodyTpl : AllocationFormService::DEFAULT_EMAIL_BODY, $replacements);

        $pdfBytes    = AllocationFormService::renderPdfBinary($formRecord);
        $safeEmpSlug = preg_replace('/[^A-Za-z0-9_\-]/', '_', $empName);
        $prefix      = ($formRecord['form_type'] === 'multi') ? 'IT_Equipment_Allocation_Form_MultiItem_' : 'IT_Equipment_Allocation_Form_';
        $filename    = $prefix . $safeEmpSlug . '.pdf';

        $mail = self::buildConfiguredMailer();
        $mail->addAddress($recipientEmail, $empName);

        foreach ($ccList as $ccAddr) {
            $mail->addCC($ccAddr);
        }
        foreach ($bccList as $bccAddr) {
            $mail->addBCC($bccAddr);
        }

        $mail->Subject = $subject;
        EmailSignatureService::applyToMailer($mail, $body, 'allocation', $signatureMode);
        $mail->addStringAttachment($pdfBytes, $filename, 'base64', 'application/pdf');

        foreach ($extraAttachments as $att) {
            $mail->addAttachment($att['tmp_name'], $att['name']);
        }

        $mail->send();

        return [
            'subject'    => $subject,
            'message_id' => trim((string)$mail->getLastMessageID()),
        ];
    }

    /**
     * Send the signed Allocation Form PDF into the SAME email thread (Re: <Subject> + In-Reply-To/References)
     * to all CC and BCC recipients, strictly EXCLUDING the employee's TO address,
     * using the Admin Panel configurable template (`allocation_signed_email_subject` & `allocation_signed_email_body`).
     *
     * @param array<string, mixed> $formRecord
     * @return array{recipients_count: int, cc: string[], bcc: string[]}
     */
    public static function sendSignedCopyToThread(
        array $formRecord,
        ?string $overrideCcRaw = null,
        ?string $overrideBccRaw = null
    ): array {
        if (($formRecord['status'] ?? '') !== 'signed') {
            throw new RuntimeException('Cannot send signed copy because this form has not been signed yet.');
        }

        $payload  = json_decode((string)$formRecord['payload_json'], true) ?: [];
        $empEmail = strtolower(trim((string)($payload['employee_email'] ?? ($formRecord['sent_to_email'] ?? ''))));

        $ccRaw  = $overrideCcRaw !== null ? $overrideCcRaw : (string)($payload['email_cc'] ?? '');
        $bccRaw = $overrideBccRaw !== null ? $overrideBccRaw : (string)($payload['email_bcc'] ?? '');

        $ccList  = self::parseEmailList($ccRaw, 'CC');
        $bccList = self::parseEmailList($bccRaw, 'BCC');

        // Exclude the employee's primary TO email address
        $ccList = array_values(array_filter(
            $ccList,
            static fn(string $addr): bool => $empEmail === '' || strtolower($addr) !== $empEmail
        ));
        $bccList = array_values(array_filter(
            $bccList,
            static fn(string $addr): bool => $empEmail === '' || strtolower($addr) !== $empEmail
        ));

        if (empty($ccList) && empty($bccList)) {
            return [
                'recipients_count' => 0,
                'cc'               => [],
                'bcc'              => [],
            ];
        }

        $companyName = (string)setting('app_name', 'Noor Staffing Group');
        $empName     = (string)($payload['employee_name'] ?? 'Employee');
        $signedBy    = (string)($formRecord['signed_by_name'] ?? $empName);
        $signedAt    = (string)($formRecord['signed_at'] ?? gmdate('Y-m-d H:i:s'));
        $sigHash     = (string)($formRecord['signature_hash'] ?? '');
        $sigMode     = (string)($payload['signature_mode'] ?? 'default');

        $assetLines = [];
        foreach (($payload['items'] ?? []) as $it) {
            $assetLines[] = '- ' . ($it['equipment_id'] ?? '') . ': ' . ($it['brand_model'] ?? '') . (!empty($it['serial_number']) ? ' (S/N: ' . $it['serial_number'] . ')' : '');
        }
        $assetSummary = !empty($assetLines)
            ? implode("\n", $assetLines)
            : (($payload['equipment_id'] ?? '') . ' — ' . ($payload['model'] ?? ''));

        $origSubject = trim((string)($payload['last_email_subject'] ?? ''));
        if ($origSubject === '') {
            $subjectTpl  = trim((string)setting('allocation_email_subject', AllocationFormService::DEFAULT_EMAIL_SUBJECT));
            $origSubject = strtr($subjectTpl !== '' ? $subjectTpl : AllocationFormService::DEFAULT_EMAIL_SUBJECT, [
                '{{employee_name}}' => $empName,
                '{{date}}'          => (string)($payload['issue_date'] ?? date('Y-m-d')),
                '{{company_name}}'  => $companyName,
            ]);
        }

        $replacements = [
            '{{original_subject}}' => $origSubject,
            '{{employee_name}}'    => $empName,
            '{{signed_by}}'        => $signedBy,
            '{{signed_at}}'        => $signedAt,
            '{{signature_hash}}'   => $sigHash,
            '{{asset_summary}}'    => $assetSummary,
            '{{date}}'             => (string)($payload['issue_date'] ?? date('Y-m-d')),
            '{{company_name}}'     => $companyName,
        ];

        $signedSubjTpl = trim((string)setting('allocation_signed_email_subject', self::DEFAULT_SIGNED_EMAIL_SUBJECT));
        $signedBodyTpl = trim((string)setting('allocation_signed_email_body', self::DEFAULT_SIGNED_EMAIL_BODY));

        $threadSubject = strtr($signedSubjTpl !== '' ? $signedSubjTpl : self::DEFAULT_SIGNED_EMAIL_SUBJECT, $replacements);
        $body          = strtr($signedBodyTpl !== '' ? $signedBodyTpl : self::DEFAULT_SIGNED_EMAIL_BODY, $replacements);

        $pdfBytes    = AllocationFormService::renderPdfBinary($formRecord);
        $safeEmpSlug = preg_replace('/[^A-Za-z0-9_\-]/', '_', $empName);
        $prefix      = ($formRecord['form_type'] === 'multi') ? 'IT_Equipment_Allocation_Form_MultiItem_' : 'IT_Equipment_Allocation_Form_';
        $filename    = $prefix . $safeEmpSlug . '-Signed.pdf';

        $mail = self::buildConfiguredMailer();

        foreach ($ccList as $ccAddr) {
            $mail->addCC($ccAddr);
        }
        foreach ($bccList as $bccAddr) {
            $mail->addBCC($bccAddr);
        }

        // Attach RFC-5322 threading headers so Gmail/Outlook groups this reply into the exact same thread
        $origMsgId = trim((string)($payload['last_message_id'] ?? ''));
        if ($origMsgId !== '') {
            $formattedId = str_starts_with($origMsgId, '<') ? $origMsgId : "<{$origMsgId}>";
            $mail->addCustomHeader('In-Reply-To', $formattedId);
            $mail->addCustomHeader('References', $formattedId);
        }

        $mail->Subject = $threadSubject;
        EmailSignatureService::applyToMailer($mail, $body, 'allocation', $sigMode);
        $mail->addStringAttachment($pdfBytes, $filename, 'base64', 'application/pdf');

        $mail->send();

        return [
            'recipients_count' => count($ccList) + count($bccList),
            'cc'               => $ccList,
            'bcc'              => $bccList,
        ];
    }
}
