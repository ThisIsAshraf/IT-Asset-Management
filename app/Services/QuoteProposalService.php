<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class QuoteProposalService
{
    public static function nextProposalNumber(PDO $pdo, string $dateYmd): string
    {
        $prefix = SettingsController::getIdPrefix();
        $year   = date('Y', strtotime($dateYmd) ?: time());
        $base   = "{$prefix}-RFQ-{$year}-";

        $stmt = $pdo->prepare('SELECT proposal_number FROM quote_proposals WHERE proposal_number LIKE ? ORDER BY id DESC');
        $stmt->execute([$base . '%']);
        $maxSeq = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $num) {
            $tail = substr((string)$num, strlen($base));
            if (ctype_digit($tail)) {
                $maxSeq = max($maxSeq, (int)$tail);
            }
        }
        return $base . str_pad((string)($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Send the Vendor Quote Comparison Matrix link to Management / Boss via SMTP.
     *
     * @param array<string, mixed> $proposal
     */
    public static function sendApprovalEmail(
        array $proposal,
        string $approvalUrl,
        string $toRaw,
        string $ccRaw,
        string $subject,
        string $bodyText
    ): void {
        $toList = WorkOrderService::parseEmailList($toRaw);
        $ccList = WorkOrderService::parseEmailList($ccRaw);

        if (empty($toList)) {
            throw new RuntimeException('Please enter at least one valid manager/approver email address.');
        }

        $host     = trim((string)setting('smtp_host', ''));
        $port     = (int)setting('smtp_port', '587');
        $enc      = strtolower(trim((string)setting('smtp_encryption', 'tls')));
        $user     = trim((string)setting('smtp_username', ''));
        $pass     = trim((string)setting('smtp_password', ''));
        $from     = trim((string)setting('smtp_from_email', ''));
        $fromName = trim((string)setting('smtp_from_name', setting('app_name', 'NSG Asset Desk')));

        if ($host === '' || $user === '' || $pass === '') {
            throw new RuntimeException('SMTP mail settings are not configured yet. Configure SMTP under Site Settings -> Outgoing SMTP Mail.');
        }
        if ($from === '') {
            $from = $user;
        }

        $mail = new PHPMailer(true);
        $mail->CharSet  = 'UTF-8';
        $mail->isSMTP();
        $mail->Host     = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->Port     = $port;
        $mail->Timeout  = 25;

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

        $mail->setFrom($from, $fromName);
        foreach ($toList as $addr) {
            $mail->addAddress($addr);
        }
        foreach ($ccList as $addr) {
            $mail->addCC($addr);
        }

        $finalBody = $bodyText;
        if (!str_contains($finalBody, $approvalUrl)) {
            $finalBody .= "\n\nReview & Approve Vendor Quotes Online:\n{$approvalUrl}\n";
        }

        $mail->isHTML(false);
        $mail->Subject = $subject !== '' ? $subject : ('Vendor Quote Comparison: ' . $proposal['title']);
        $mail->Body    = $finalBody;
        $mail->send();
    }
}
