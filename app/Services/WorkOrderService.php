<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use PDO;

final class WorkOrderService
{
    public const DEFAULT_INTRO_PRICED = 'With reference to your quotation, we are pleased to issue this Work Order for the supply and delivery of the following IT hardware equipment to Noor Staffing Group as detailed below:';

    public const DEFAULT_INTRO_UNPRICED = 'Further to our discussion regarding the procurement of IT hardware and accessories for Noor Staffing Group, we are pleased to issue this Work Order for the supply of the items detailed below. Kindly confirm your best final corporate pricing for the listed products prior to delivery.';

    public const DEFAULT_INTRO_SERVICE = 'With reference to your financial proposal, we are pleased to issue this Work Order for the installation and configuration services at our premises as detailed below:';

    public const DEFAULT_TERMS_PRICED = "Product Specification: All supplied equipment must be brand new, genuine, and match the exact specifications listed above.\nDelivery Lead-time: Delivery of all items must be completed within ten (10) working days from the date of this Work Order at Noor Staffing Group premises.\nWarranty: Standard manufacturer/supplier warranty applies from the date of delivery.\nPayment Terms: Payment will be made via A/C Payee Cheque / Bank Transfer upon successful delivery, inspection, and submission of the original invoice/challan.\nTaxes: The agreed total price is inclusive of all applicable VAT and Taxes.";

    public const DEFAULT_TERMS_UNPRICED = "Pricing & Quotation: Final unit and total prices are to be confirmed by the vendor prior to delivery and billing.\nProduct Condition & Warranty: All supplied items must be brand-new, genuine, and covered under official manufacturer/brand warranty.\nDelivery Lead-time: Complete delivery to Noor Staffing Group's premises within two (02) working days from final price confirmation.\nTaxes & VAT: Final quoted pricing must clearly state all applicable VAT and Taxes.\nPayment Terms: Payment will be processed upon complete delivery, inspection, and submission of the final invoice/challan.";

    public const DEFAULT_TERMS_SERVICE = "Equipment Provision: All routers, switches, cables, connectors, and mounting accessories will be provided by Noor Staffing Group unless specified otherwise.\nScope: The approved pricing covers installation labour, cable labelling, and setup services only.\nImplementation: Vendor will commence implementation immediately upon receipt of this Work Order.\nDelivery Lead-time: Completion of installation within four (04) working days from the date of this Work Order.\nTaxes: The agreed installation price is inclusive of all applicable VAT and Taxes.";

    /**
     * Ensure the work_orders and work_order_items tables exist.
     */
    public static function ensureTables(PDO $pdo): void
    {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS work_orders (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                wo_number VARCHAR(60) NOT NULL UNIQUE,
                wo_date DATE NOT NULL,
                wo_mode ENUM('priced','unpriced') NOT NULL DEFAULT 'priced',
                status ENUM('draft','issued','delivered','completed','cancelled') NOT NULL DEFAULT 'issued',
                vendor_id BIGINT UNSIGNED NULL,
                recipient_name VARCHAR(150) NULL,
                recipient_title VARCHAR(150) NULL,
                vendor_company VARCHAR(190) NOT NULL,
                vendor_address TEXT NULL,
                vendor_email VARCHAR(190) NULL,
                vendor_phone VARCHAR(60) NULL,
                reference_proposal VARCHAR(150) NULL,
                proposal_date VARCHAR(60) NULL,
                subject VARCHAR(255) NOT NULL,
                salutation VARCHAR(150) NULL,
                intro_text TEXT NULL,
                secondary_note TEXT NULL,
                item_col_label VARCHAR(80) NOT NULL DEFAULT 'Descriptions Of Items',
                currency CHAR(3) NOT NULL DEFAULT 'BDT',
                total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                amount_in_words VARCHAR(255) NULL,
                terms_text TEXT NULL,
                signatory_name VARCHAR(150) NULL,
                signatory_title VARCHAR(150) NULL,
                signatory_phone VARCHAR(60) NULL,
                signatory_email VARCHAR(190) NULL,
                purchase_id BIGINT UNSIGNED NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_wo_date (wo_date),
                INDEX idx_wo_vendor (vendor_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS work_order_items (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                work_order_id BIGINT UNSIGNED NOT NULL,
                sort_order INT NOT NULL DEFAULT 1,
                description TEXT NOT NULL,
                quantity DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                unit_label VARCHAR(40) NOT NULL DEFAULT 'Unit',
                unit_price DECIMAL(14,2) NULL,
                line_total DECIMAL(14,2) NULL,
                INDEX idx_wo_items_wo (work_order_id),
                CONSTRAINT fk_wo_items_wo FOREIGN KEY (work_order_id) REFERENCES work_orders(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
    }

    /**
     * Generate the next sequential Work Order number for a given date:
     * Format: {PREFIX}/WO/YYYY-MMDD-01 (e.g. NSG/WO/2026-1124-01).
     */
    public static function nextWorkOrderNumber(PDO $pdo, string $dateYmd): string
    {
        self::ensureTables($pdo);

        $prefix = SettingsController::getIdPrefix();
        $ts     = strtotime($dateYmd) ?: time();
        $stamp  = date('Y-md', $ts);
        $base   = "{$prefix}/WO/{$stamp}-";

        $stmt = $pdo->prepare('SELECT wo_number FROM work_orders WHERE wo_number LIKE ? ORDER BY id DESC');
        $stmt->execute([$base . '%']);
        $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $maxSeq = 0;
        foreach ($existing as $num) {
            $tail = substr((string)$num, strlen($base));
            if (ctype_digit($tail)) {
                $maxSeq = max($maxSeq, (int)$tail);
            }
        }

        return $base . str_pad((string)($maxSeq + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Return built-in Terms & Conditions + Intro presets for quick selection.
     *
     * @return array<string, array{label: string, mode: string, item_col: string, intro: string, terms: string}>
     */
    public static function getPresets(): array
    {
        return [
            'hardware_priced' => [
                'label'    => 'Hardware Supply — Priced (Quotation Approved)',
                'mode'     => 'priced',
                'item_col' => 'Descriptions Of Items',
                'intro'    => (string)setting('wo_preset_priced_intro', self::DEFAULT_INTRO_PRICED),
                'terms'    => (string)setting('wo_preset_priced_terms', self::DEFAULT_TERMS_PRICED),
            ],
            'hardware_unpriced' => [
                'label'    => 'Hardware Supply — Pending Final Quote (Unpriced)',
                'mode'     => 'unpriced',
                'item_col' => 'Descriptions of Items',
                'intro'    => (string)setting('wo_preset_unpriced_intro', self::DEFAULT_INTRO_UNPRICED),
                'terms'    => (string)setting('wo_preset_unpriced_terms', self::DEFAULT_TERMS_UNPRICED),
            ],
            'service_install' => [
                'label'    => 'Installation / Configuration Service Work Order',
                'mode'     => 'priced',
                'item_col' => 'Descriptions Of Services',
                'intro'    => (string)setting('wo_preset_service_intro', self::DEFAULT_INTRO_SERVICE),
                'terms'    => (string)setting('wo_preset_service_terms', self::DEFAULT_TERMS_SERVICE),
            ],
        ];
    }

    /**
     * Convert a numeric amount into formal English words.
     * Uses South Asian numbering (Crore / Lakh / Thousand) for BDT and INR,
     * and International numbering (Billion / Million / Thousand) for USD/EUR/GBP/etc.
     */
    public static function amountToWords(float $amount, string $currency = 'BDT'): string
    {
        $curr = strtoupper(trim($currency)) ?: 'BDT';
        $meta = match ($curr) {
            'BDT'   => ['major' => 'Taka',   'minor' => 'Paisa', 'system' => 'indian'],
            'INR'   => ['major' => 'Rupees', 'minor' => 'Paise', 'system' => 'indian'],
            'USD'   => ['major' => 'Dollars', 'minor' => 'Cents', 'system' => 'intl'],
            'EUR'   => ['major' => 'Euros',  'minor' => 'Cents', 'system' => 'intl'],
            'GBP'   => ['major' => 'Pounds', 'minor' => 'Pence', 'system' => 'intl'],
            default => ['major' => $curr,    'minor' => 'Cents', 'system' => 'intl'],
        };

        $whole   = (int)floor(abs($amount) + 0.00001);
        $fraction = (int)round((abs($amount) - $whole) * 100);
        if ($fraction >= 100) {
            $whole++;
            $fraction = 0;
        }

        if ($whole === 0 && $fraction === 0) {
            return 'Zero ' . $meta['major'] . ' Only.';
        }

        $words = $meta['system'] === 'indian'
            ? self::convertIndian($whole)
            : self::convertInternational($whole);

        $result = trim($words) . ' ' . $meta['major'];
        if ($fraction > 0) {
            $result .= ' and ' . trim(self::convertBelowThousand($fraction)) . ' ' . $meta['minor'];
        }

        return preg_replace('/\s+/', ' ', trim($result)) . ' Only.';
    }

    private static function convertIndian(int $num): string
    {
        if ($num === 0) {
            return 'Zero';
        }

        $parts = [];
        $crore = intdiv($num, 10000000);
        $num  %= 10000000;
        if ($crore > 0) {
            $parts[] = self::convertIndian($crore) . ' Crore';
        }

        $lakh = intdiv($num, 100000);
        $num %= 100000;
        if ($lakh > 0) {
            $parts[] = self::convertBelowThousand($lakh) . ' Lakh';
        }

        $thousand = intdiv($num, 1000);
        $num     %= 1000;
        if ($thousand > 0) {
            $parts[] = self::convertBelowThousand($thousand) . ' Thousand';
        }

        if ($num > 0) {
            $parts[] = self::convertBelowThousand($num);
        }

        return implode(' ', $parts);
    }

    private static function convertInternational(int $num): string
    {
        if ($num === 0) {
            return 'Zero';
        }

        $scales = ['', 'Thousand', 'Million', 'Billion', 'Trillion'];
        $parts  = [];
        $idx    = 0;

        while ($num > 0) {
            $chunk = $num % 1000;
            if ($chunk > 0) {
                $chunkWords = self::convertBelowThousand($chunk);
                $parts[]    = $scales[$idx] !== '' ? ($chunkWords . ' ' . $scales[$idx]) : $chunkWords;
            }
            $num = intdiv($num, 1000);
            $idx++;
        }

        return implode(' ', array_reverse($parts));
    }

    private static function convertBelowThousand(int $num): string
    {
        $ones = [
            0 => '',
            1 => 'One',
            2 => 'Two',
            3 => 'Three',
            4 => 'Four',
            5 => 'Five',
            6 => 'Six',
            7 => 'Seven',
            8 => 'Eight',
            9 => 'Nine',
            10 => 'Ten',
            11 => 'Eleven',
            12 => 'Twelve',
            13 => 'Thirteen',
            14 => 'Fourteen',
            15 => 'Fifteen',
            16 => 'Sixteen',
            17 => 'Seventeen',
            18 => 'Eighteen',
            19 => 'Nineteen',
        ];
        $tens = [
            2 => 'Twenty',
            3 => 'Thirty',
            4 => 'Forty',
            5 => 'Fifty',
            6 => 'Sixty',
            7 => 'Seventy',
            8 => 'Eighty',
            9 => 'Ninety',
        ];

        $parts    = [];
        $hundreds = intdiv($num, 100);
        $rem      = $num % 100;

        if ($hundreds > 0) {
            $parts[] = $ones[$hundreds] . ' Hundred';
        }

        if ($rem >= 20) {
            $t = intdiv($rem, 10);
            $o = $rem % 10;
            $parts[] = $tens[$t] . ($o > 0 ? ' ' . $ones[$o] : '');
        } elseif ($rem > 0) {
            $parts[] = $ones[$rem];
        }

        return implode(' ', $parts);
    }
}
