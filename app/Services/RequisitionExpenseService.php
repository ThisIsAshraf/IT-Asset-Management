<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class RequisitionExpenseService
{
    public const EXPENSE_CATEGORIES = [
        'Food Expense',
        'Transportation',
        'Office Supplies',
        'Tech Supplies',
        'Subscriptions',
    ];

    /**
     * Resolve conversion rates from every configured currency to 1 unit of $targetCurr
     * (e.g. if $targetCurr is 'GBP', returns ['GBP' => 1.0, 'BDT' => 154.20, 'PHP' => 73.10, 'USD' => 1.27]).
     *
     * @return array<string, float>
     */
    public static function getRatesPerTarget(?string $targetCurr = null): array
    {
        $target = strtoupper(trim((string)($targetCurr ?: SettingsController::getRequisitionReportingCurrency()))) ?: 'USD';
        $base   = SettingsController::getBaseCurrency();
        $rates  = SettingsController::getCurrencyRates();

        $targetFactor = ($base === $target) ? 1.0 : (float)($rates[$target] ?? 0.0);
        $perTarget    = [$target => 1.0];

        foreach ($rates as $iso => $val) {
            $code = strtoupper(trim((string)$iso));
            if ($code === $target || (float)$val <= 0) {
                continue;
            }
            if ($base === $target) {
                $perTarget[$code] = round((float)$val, 4);
            } elseif ($targetFactor > 0) {
                $perTarget[$code] = round((float)$val / $targetFactor, 4);
            }
        }

        if ($base !== $target && $targetFactor > 0) {
            $perTarget[$base] = round(1 / $targetFactor, 4);
        }

        return $perTarget;
    }

    public static function nextRequisitionNumber(PDO $pdo, string $dateYmd): string
    {
        $prefix = SettingsController::getIdPrefix();
        $year   = date('Y', strtotime($dateYmd) ?: time());
        $base   = "{$prefix}-REQ-{$year}-";

        $stmt = $pdo->prepare('SELECT req_number FROM requisitions WHERE req_number LIKE ? ORDER BY id DESC');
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

    public static function nextExpenseNumber(PDO $pdo, string $dateYmd): string
    {
        $prefix = SettingsController::getIdPrefix();
        $year   = date('Y', strtotime($dateYmd) ?: time());
        $base   = "{$prefix}-EXP-{$year}-";

        $stmt = $pdo->prepare('SELECT claim_number FROM expense_claims WHERE claim_number LIKE ? ORDER BY id DESC');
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

    public static function getLogoDataUri(): string
    {
        $appLogo = trim((string)setting('app_logo', ''));
        if ($appLogo === '') {
            return '';
        }
        $diskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
        if (!is_file($diskPath)) {
            return '';
        }
        $ext  = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp'        => 'image/webp',
            'svg'         => 'image/svg+xml',
            default       => 'image/png',
        };
        $raw = @file_get_contents($diskPath);
        return $raw !== false ? ('data:' . $mime . ';base64,' . base64_encode($raw)) : '';
    }

    /**
     * Build binary A4 PDF for Requisition Form.
     *
     * @param array<string, mixed> $req
     */
    public static function buildRequisitionPdfBinary(array $req): string
    {
        ob_start();
        $isPdfMode = true;
        require ROOT_PATH . '/app/Views/procurement/requisition_print.php';
        $html = (string)ob_get_clean();

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string)$dompdf->output();
    }

    /**
     * Build binary A4 PDF for Expense Reimbursement Form.
     *
     * @param array<string, mixed> $claim
     */
    public static function buildExpensePdfBinary(array $claim): string
    {
        ob_start();
        $isPdfMode = true;
        require ROOT_PATH . '/app/Views/procurement/expense_print.php';
        $html = (string)ob_get_clean();

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string)$dompdf->output();
    }

    /**
     * Email a Requisition Form or Expense Reimbursement Form via SMTP with CC, BCC,
     * the generated A4 PDF, optional saved receipts/invoices, and any newly uploaded files.
     *
     * @param array<string, mixed>|null $extraFilesBag
     */
    public static function sendFormEmail(
        string $formType,
        string $refNumber,
        string $pdfBytes,
        array $savedAttachments,
        bool $includeSavedAttachments,
        string $toRaw,
        string $ccRaw,
        string $bccRaw,
        string $subject,
        string $bodyText,
        bool $attachPdf,
        ?array $extraFilesBag = null
    ): int {
        $toList  = WorkOrderService::parseEmailList($toRaw);
        $ccList  = WorkOrderService::parseEmailList($ccRaw);
        $bccList = WorkOrderService::parseEmailList($bccRaw);

        if (empty($toList)) {
            throw new RuntimeException('Please enter at least one valid recipient ("To") email address.');
        }

        $extraUploads = WorkOrderService::parseUploadedAttachments($extraFilesBag);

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
        foreach ($bccList as $addr) {
            $mail->addBCC($addr);
        }

        $attachedCount = 0;
        if ($attachPdf) {
            $safeRef = preg_replace('/[^A-Za-z0-9_-]+/', '_', $refNumber) ?: ($formType === 'expense' ? 'Expense_Claim' : 'Requisition_Form');
            $mail->addStringAttachment($pdfBytes, $safeRef . '.pdf', PHPMailer::ENCODING_BASE64, 'application/pdf');
            $attachedCount++;
        }

        if ($includeSavedAttachments && !empty($savedAttachments)) {
            $uploadDir = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads';
            foreach ($savedAttachments as $att) {
                $stored = basename((string)($att['stored_name'] ?? ''));
                $orig   = basename((string)($att['original_name'] ?? $stored));
                if ($stored !== '') {
                    $fullPath = $uploadDir . DIRECTORY_SEPARATOR . $stored;
                    if (is_file($fullPath)) {
                        $mail->addAttachment($fullPath, $orig);
                        $attachedCount++;
                    }
                }
            }
        }

        foreach ($extraUploads as $extra) {
            $mail->addAttachment($extra['tmp_name'], $extra['name']);
            $attachedCount++;
        }

        $mail->isHTML(false);
        $mail->Subject = $subject !== '' ? $subject : $refNumber;
        $mail->Body    = $bodyText;

        $mail->send();
        return $attachedCount;
    }
}
