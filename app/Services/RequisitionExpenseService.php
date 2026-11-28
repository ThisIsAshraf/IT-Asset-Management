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
     * Resolve conversion rate from each configured currency to 1 USD
     * based on the rates configured under Site Settings -> Currency & Rates.
     *
     * @return array<string, float> Map of ISO code => units per 1 USD (e.g. ['USD' => 1.0, 'BDT' => 122.90, 'PHP' => 58.20])
     */
    public static function getRatesPerUsd(): array
    {
        $base  = SettingsController::getBaseCurrency();
        $rates = SettingsController::getCurrencyRates();

        $usdFactor = ($base === 'USD') ? 1.0 : (float)($rates['USD'] ?? 0.0);
        $perUsd    = ['USD' => 1.0];

        foreach ($rates as $iso => $val) {
            $code = strtoupper(trim((string)$iso));
            if ($code === 'USD' || (float)$val <= 0) {
                continue;
            }
            if ($base === 'USD') {
                $perUsd[$code] = round((float)$val, 4);
            } elseif ($usdFactor > 0) {
                $perUsd[$code] = round((float)$val / $usdFactor, 4);
            }
        }

        if ($base !== 'USD' && $usdFactor > 0) {
            $perUsd[$base] = round(1 / $usdFactor, 4);
        }

        return $perUsd;
    }

    /**
     * Get live BDT-to-USD conversion rate from Settings (fallback 122.90).
     */
    public static function getDefaultBdtToUsdRate(): float
    {
        $map = self::getRatesPerUsd();
        return (float)($map['BDT'] ?? 122.90);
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
}
