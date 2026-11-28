<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;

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
     * Get live BDT-to-USD conversion rate from Settings (fallback 122.90).
     */
    public static function getDefaultBdtToUsdRate(): float
    {
        $base  = SettingsController::getBaseCurrency();
        $rates = SettingsController::getCurrencyRates();

        if ($base === 'BDT' && !empty($rates['USD']) && (float)$rates['USD'] > 0) {
            return round(1 / (float)$rates['USD'], 2);
        }
        if ($base === 'USD' && !empty($rates['BDT']) && (float)$rates['BDT'] > 0) {
            return round((float)$rates['BDT'], 2);
        }
        return 122.90;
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
     * Build binary A4 PDF for Requisition Form - BD Office.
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
}
