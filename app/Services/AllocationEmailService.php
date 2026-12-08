<?php

declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class AllocationEmailService
{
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

    /**
     * Dispatch the IT Equipment Allocation Form PDF & e-signature link with optional CC, BCC,
     * extra file attachments, and per-send signature control.
     *
     * @param array<string, mixed>                              $formRecord
     * @param array<int, array{tmp_name: string, name: string}> $extraAttachments
     */
    public static function sendAllocationEmail(
        array $formRecord,
        string $recipientEmail,
        string $signUrl,
        string $ccRaw = '',
        string $bccRaw = '',
        string $signatureMode = 'default',
        array $extraAttachments = []
    ): void {
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Employee does not have a valid email address on file.');
        }

        $ccList  = self::parseEmailList($ccRaw, 'CC');
        $bccList = self::parseEmailList($bccRaw, 'BCC');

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

        $mail = new PHPMailer(true);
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
    }
}
