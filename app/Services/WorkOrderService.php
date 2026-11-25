<?php

declare(strict_types=1);

namespace App\Services;

use App\Controllers\SettingsController;
use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class WorkOrderService
{
    public const DEFAULT_INTRO_PRICED = 'With reference to your quotation, we are pleased to issue this Work Order for the supply and delivery of the following IT hardware equipment to our organization as detailed below:';

    public const DEFAULT_INTRO_UNPRICED = 'Further to our discussion regarding the procurement of IT hardware and accessories, we are pleased to issue this Work Order for the supply of the items detailed below. Kindly confirm your best final corporate pricing for the listed products prior to delivery.';

    public const DEFAULT_INTRO_SERVICE = 'With reference to your financial proposal, we are pleased to issue this Work Order for the installation and configuration services at our premises as detailed below:';

    public const DEFAULT_TERMS_PRICED = "Product Specification: All supplied equipment must be brand new, genuine, and match the exact specifications listed above.\nDelivery Lead-time: Delivery of all items must be completed within ten (10) working days from the date of this Work Order.\nWarranty: Standard manufacturer/supplier warranty applies from the date of delivery.\nPayment Terms: Payment will be made via A/C Payee Cheque / Bank Transfer upon successful delivery, inspection, and submission of the original invoice/challan.\nTaxes: The agreed total price is inclusive of all applicable VAT and Taxes.";

    public const DEFAULT_TERMS_UNPRICED = "Pricing & Quotation: Final unit and total prices are to be confirmed by the vendor prior to delivery and billing.\nProduct Condition & Warranty: All supplied items must be brand-new, genuine, and covered under official manufacturer/brand warranty.\nDelivery Lead-time: Complete delivery within two (02) working days from final price confirmation.\nTaxes & VAT: Final quoted pricing must clearly state all applicable VAT and Taxes.\nPayment Terms: Payment will be processed upon complete delivery, inspection, and submission of the final invoice/challan.";

    public const DEFAULT_TERMS_SERVICE = "Equipment Provision: All routers, switches, cables, connectors, and mounting accessories will be provided by our IT department unless specified otherwise.\nScope: The approved pricing covers installation labour, cable labelling, and setup services only.\nImplementation: Vendor will commence implementation immediately upon receipt of this Work Order.\nDelivery Lead-time: Completion of installation within four (04) working days from the date of this Work Order.\nTaxes: The agreed installation price is inclusive of all applicable VAT and Taxes.";

    /**
     * Ensure the work_orders and work_order_items tables (and email tracking columns) exist.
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
                last_emailed_to VARCHAR(255) NULL,
                last_emailed_at DATETIME NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_wo_date (wo_date),
                INDEX idx_wo_vendor (vendor_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $cols = $pdo->query("SHOW COLUMNS FROM work_orders")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('last_emailed_to', $cols, true)) {
            $pdo->exec("ALTER TABLE work_orders ADD COLUMN last_emailed_to VARCHAR(255) NULL AFTER purchase_id");
        }
        if (!in_array('last_emailed_at', $cols, true)) {
            $pdo->exec("ALTER TABLE work_orders ADD COLUMN last_emailed_at DATETIME NULL AFTER last_emailed_to");
        }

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
     * Generate the next systematic annual Work Order number:
     * Format: {PREFIX}-WO-{YYYY}-{0001} (e.g. NSG-WO-2026-0001).
     */
    public static function nextWorkOrderNumber(PDO $pdo, string $dateYmd): string
    {
        self::ensureTables($pdo);

        $prefix = SettingsController::getIdPrefix();
        $ts     = strtotime($dateYmd) ?: time();
        $year   = date('Y', $ts);
        $base   = "{$prefix}-WO-{$year}-";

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

        return $base . str_pad((string)($maxSeq + 1), 4, '0', STR_PAD_LEFT);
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
     * Format currency amounts cleanly (South Asian lakh/crore comma grouping with /- for BDT/INR).
     */
    public static function formatMoney(float $val, string $currency): string
    {
        if (in_array(strtoupper($currency), ['BDT', 'INR'], true)) {
            $intPart = (int)round($val);
            $str     = (string)$intPart;
            if (strlen($str) > 3) {
                $last3 = substr($str, -3);
                $rest  = substr($str, 0, -3);
                $rest  = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
                return $rest . ',' . $last3 . '/-';
            }
            return $str . '/-';
        }
        return number_format($val, 2);
    }

    /**
     * Render compact, single-page A4 Dompdf-compatible HTML for Work Order PDF download/attachment.
     *
     * @param array<string, mixed> $wo
     */
    public static function buildPdfHtml(array $wo, string $companyName): string
    {
        $items    = $wo['items'] ?? [];
        $isPriced = (($wo['wo_mode'] ?? 'priced') === 'priced');
        $currency = strtoupper(trim((string)($wo['currency'] ?? 'BDT'))) ?: 'BDT';

        $showLogo   = (string)setting('wo_show_logo', '1') === '1';
        $logoHeight = max(24, min(110, (int)setting('wo_logo_height', '54')));
        $logoAlign  = (string)setting('wo_logo_align', 'center');
        $accentCol  = trim((string)setting('wo_accent_color', '#111827')) ?: '#111827';
        $thBg       = trim((string)setting('wo_table_header_bg', '#ffffff')) ?: '#ffffff';
        $footerNote = trim((string)setting('wo_footer_note', ''));

        $logoDataUri = '';
        if ($showLogo) {
            $appLogo = trim((string)setting('app_logo', ''));
            if ($appLogo !== '') {
                $diskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
                if (file_exists($diskPath) && is_file($diskPath)) {
                    $ext  = strtolower(pathinfo($diskPath, PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'png'         => 'image/png',
                        'jpg', 'jpeg' => 'image/jpeg',
                        'webp'        => 'image/webp',
                        'svg'         => 'image/svg+xml',
                        default       => 'image/png',
                    };
                    $raw = @file_get_contents($diskPath);
                    if ($raw !== false) {
                        $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode($raw);
                    }
                }
            }
        }

        $formattedDate = date('F j, Y', strtotime((string)$wo['wo_date']) ?: time());
        $termsLines    = array_values(array_filter(
            array_map('trim', explode("\n", (string)($wo['terms_text'] ?? ''))),
            static fn(string $l): bool => $l !== ''
        ));

        ob_start();
?>
        <!doctype html>
        <html lang="en">

        <head>
            <meta charset="utf-8">
            <style>
                @page {
                    size: A4 portrait;
                    margin: 10mm 14mm;
                }

                body {
                    font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
                    color: #0f172a;
                    font-size: 9pt;
                    line-height: 1.32;
                    margin: 0;
                    padding: 0;
                }

                .meta-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 10px;
                }

                .meta-table td {
                    border: none;
                    vertical-align: top;
                    padding: 0;
                }

                .wo-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin: 8px 0 8px 0;
                }

                .wo-table th,
                .wo-table td {
                    border: 1px solid #334155;
                    padding: 4px 7px;
                    vertical-align: middle;
                    font-size: 8.8pt;
                }

                .wo-table th {
                    background-color: <?= e($thBg) ?>;
                    font-weight: bold;
                    text-align: center;
                }

                .terms-list {
                    padding-left: 16px;
                    margin-top: 4px;
                    margin-bottom: 10px;
                    font-size: 8.6pt;
                    line-height: 1.3;
                }

                .terms-list li {
                    margin-bottom: 2px;
                }

                .sig-block {
                    margin-top: 10px;
                    font-size: 8.8pt;
                    line-height: 1.3;
                    page-break-inside: avoid;
                }
            </style>
        </head>

        <body>
            <?php if ($logoDataUri !== ''): ?>
                <div style="text-align: <?= e($logoAlign) ?>; margin-bottom: 8px;">
                    <img src="<?= $logoDataUri ?>" alt="<?= e($companyName) ?>" style="height: <?= $logoHeight ?>px;">
                </div>
            <?php endif; ?>

            <table class="meta-table">
                <tr>
                    <td style="width: 56%; padding-right: 10px;">
                        <div style="font-weight: bold;">To:</div>
                        <?php if (!empty($wo['recipient_name'])): ?>
                            <div style="font-weight: bold;"><?= e($wo['recipient_name']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($wo['recipient_title'])): ?>
                            <div><?= e($wo['recipient_title']) ?></div>
                        <?php endif; ?>
                        <div style="font-weight: bold;"><?= e($wo['vendor_company']) ?></div>
                        <?php if (!empty($wo['vendor_address'])): ?>
                            <div><?= nl2br(e($wo['vendor_address'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="width: 44%; text-align: right;">
                        <div style="margin-bottom: 2px;"><strong>Work Order No:</strong> <?= e($wo['wo_number']) ?></div>
                        <div style="margin-bottom: 2px;"><strong>Date:</strong> <?= e($formattedDate) ?></div>
                        <?php if (!empty($wo['reference_proposal'])): ?>
                            <div style="margin-bottom: 2px;"><strong>Reference Proposal:</strong> <?= e($wo['reference_proposal']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($wo['proposal_date'])): ?>
                            <div><strong>Proposal Date:</strong> <?= e($wo['proposal_date']) ?></div>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <div style="font-weight: bold; color: <?= e($accentCol) ?>; margin-bottom: 6px; font-size: 9.5pt;">
                Subject: <?= e($wo['subject']) ?>
            </div>

            <?php if (!empty($wo['salutation'])): ?>
                <div style="margin-bottom: 5px;"><?= e($wo['salutation']) ?></div>
            <?php endif; ?>

            <?php if (!empty($wo['intro_text'])): ?>
                <p style="margin: 0 0 7px 0;"><?= nl2br(e($wo['intro_text'])) ?></p>
            <?php endif; ?>

            <?php if (!empty($wo['secondary_note'])): ?>
                <p style="margin: 0 0 7px 0;"><?= nl2br(e($wo['secondary_note'])) ?></p>
            <?php endif; ?>

            <table class="wo-table">
                <thead>
                    <tr>
                        <th style="width: 7%;">S/N</th>
                        <th style="width: <?= $isPriced ? '47%' : '73%' ?>;"><?= e($wo['item_col_label'] ?: 'Descriptions Of Items') ?></th>
                        <th style="width: <?= $isPriced ? '14%' : '20%' ?>;">Quantity</th>
                        <?php if ($isPriced): ?>
                            <th style="width: 15%;">Unit Price</th>
                            <th style="width: 17%;">Amount in <?= e($currency) ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $idx => $it): ?>
                        <?php
                        $qNum = (float)($it['quantity'] ?? 1);
                        $qStr = rtrim(rtrim(number_format($qNum, 2, '.', ''), '0'), '.');
                        ?>
                        <tr>
                            <td style="text-align: center;"><?= $idx + 1 ?></td>
                            <td style="text-align: <?= $isPriced ? 'center' : 'left' ?>;"><?= nl2br(e($it['description'])) ?></td>
                            <td style="text-align: center;"><?= e($qStr . ' ' . ($it['unit_label'] ?? 'Unit')) ?></td>
                            <?php if ($isPriced): ?>
                                <td style="text-align: center;">
                                    <?= $it['unit_price'] !== null ? e((string)(int)round((float)$it['unit_price']) == (float)$it['unit_price'] ? (string)(int)round((float)$it['unit_price']) : number_format((float)$it['unit_price'], 2)) : '—' ?>
                                </td>
                                <td style="text-align: right;">
                                    <?= $it['line_total'] !== null ? e(self::formatMoney((float)$it['line_total'], $currency)) : '—' ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if ($isPriced): ?>
                    <tfoot>
                        <tr>
                            <td colspan="4" style="text-align: right; font-weight: bold;">Total Amount <?= e($currency) ?>:</td>
                            <td style="text-align: right; font-weight: bold;"><?= e(self::formatMoney((float)$wo['total_amount'], $currency)) ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>

            <?php if ($isPriced && !empty($wo['amount_in_words'])): ?>
                <div style="font-weight: bold; font-style: italic; margin: 6px 0 8px 0;">
                    In Words: <?= e($wo['amount_in_words']) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($termsLines)): ?>
                <div style="font-weight: bold; text-decoration: underline; margin-top: 6px;">Terms &amp; Conditions:</div>
                <ol class="terms-list">
                    <?php foreach ($termsLines as $line): ?>
                        <?php
                        $cleanLine = preg_replace('/^\d+[\.\)]\s*/', '', $line) ?? $line;
                        $colonPos  = strpos($cleanLine, ':');
                        ?>
                        <li>
                            <?php if ($colonPos !== false && $colonPos > 0 && $colonPos < 45): ?>
                                <strong><?= e(substr($cleanLine, 0, $colonPos + 1)) ?></strong><?= e(substr($cleanLine, $colonPos + 1)) ?>
                            <?php else: ?>
                                <?= e($cleanLine) ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <div class="sig-block">
                <div style="margin-bottom: 8px;">Sincerely</div>
                <?php if (!empty($wo['signatory_name'])): ?><div><?= e($wo['signatory_name']) ?></div><?php endif; ?>
                <?php if (!empty($wo['signatory_title'])): ?><div><?= e($wo['signatory_title']) ?></div><?php endif; ?>
                <?php if (!empty($wo['signatory_phone'])): ?><div><?= e($wo['signatory_phone']) ?></div><?php endif; ?>
                <?php if (!empty($wo['signatory_email'])): ?><div><?= e($wo['signatory_email']) ?></div><?php endif; ?>
            </div>

            <?php if ($footerNote !== ''): ?>
                <div style="border-top: 1px solid #cbd5e1; margin-top: 10px; padding-top: 4px; text-align: center; font-size: 8pt; color: #475569;">
                    <?= e($footerNote) ?>
                </div>
            <?php endif; ?>
        </body>

        </html>
<?php
        return (string)ob_get_clean();
    }

    /**
     * Generate binary A4 PDF bytes for a Work Order using Dompdf.
     *
     * @param array<string, mixed> $wo
     */
    public static function buildPdfBinary(array $wo, string $companyName): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(self::buildPdfHtml($wo, $companyName), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string)$dompdf->output();
    }

    /**
     * Parse a comma- or semicolon-separated string of email addresses into validated unique emails.
     *
     * @return array<int, string>
     */
    public static function parseEmailList(string $raw): array
    {
        if (trim($raw) === '') {
            return [];
        }
        $parts = preg_split('/[,;\s]+/', $raw) ?: [];
        $valid = [];
        foreach ($parts as $p) {
            $email = trim($p);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[strtolower($email)] = $email;
            }
        }
        return array_values($valid);
    }

    /**
     * Send a Work Order email to the vendor with CC/BCC support and optional A4 PDF attachment.
     *
     * @param array<string, mixed> $wo
     */
    public static function sendWorkOrderEmail(
        PDO $pdo,
        array $wo,
        string $toRaw,
        string $ccRaw,
        string $bccRaw,
        string $subject,
        string $bodyText,
        bool $attachPdf
    ): void {
        $toList  = self::parseEmailList($toRaw);
        $ccList  = self::parseEmailList($ccRaw);
        $bccList = self::parseEmailList($bccRaw);

        if (empty($toList)) {
            throw new RuntimeException('Please provide at least one valid recipient ("To") email address.');
        }

        $host     = trim((string)setting('smtp_host', ''));
        $port     = (int)setting('smtp_port', '587');
        $enc      = strtolower(trim((string)setting('smtp_encryption', 'tls')));
        $user     = trim((string)setting('smtp_username', ''));
        $pass     = trim((string)setting('smtp_password', ''));
        $from     = trim((string)setting('smtp_from_email', ''));
        $fromName = trim((string)setting('smtp_from_name', setting('app_name', 'NSG Asset Desk')));

        if ($host === '' || $user === '' || $pass === '') {
            throw new RuntimeException('SMTP mail settings are not configured yet. Configure SMTP under Site Settings → Outgoing SMTP Mail.');
        }
        if ($from === '') {
            $from = $user;
        }

        $companyName = (string)setting('app_name', 'Noor Staffing Group');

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

        $mail->setFrom($from, $fromName);
        if (!empty($wo['signatory_email']) && filter_var((string)$wo['signatory_email'], FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo((string)$wo['signatory_email'], (string)($wo['signatory_name'] ?? $fromName));
        }

        foreach ($toList as $addr) {
            $mail->addAddress($addr);
        }
        foreach ($ccList as $addr) {
            $mail->addCC($addr);
        }
        foreach ($bccList as $addr) {
            $mail->addBCC($addr);
        }

        if ($attachPdf) {
            $pdfBytes = self::buildPdfBinary($wo, $companyName);
            $safeRef  = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$wo['wo_number']) ?: 'Work_Order';
            $mail->addStringAttachment($pdfBytes, $safeRef . '.pdf', PHPMailer::ENCODING_BASE64, 'application/pdf');
        }

        $mail->isHTML(false);
        $mail->Subject = $subject !== '' ? $subject : ('Work Order: ' . $wo['wo_number'] . ' — ' . $wo['subject']);
        $mail->Body    = $bodyText;

        $mail->send();

        self::ensureTables($pdo);
        $summaryTo = implode(', ', $toList);
        if (!empty($ccList)) {
            $summaryTo .= ' (CC: ' . implode(', ', $ccList) . ')';
        }
        $pdo->prepare("
            UPDATE work_orders
            SET last_emailed_to = ?,
                last_emailed_at = NOW(),
                status = IF(status = 'draft', 'issued', status)
            WHERE id = ?
        ")->execute([substr($summaryTo, 0, 250), (int)$wo['id']]);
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

        $whole    = (int)floor(abs($amount) + 0.00001);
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
