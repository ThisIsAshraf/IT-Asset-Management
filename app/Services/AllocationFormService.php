<?php

declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class AllocationFormService
{
    public const DEFAULT_DECLARATION = "I hereby agree that I have received the above-mentioned equipment in sound condition, without any defect except that mentioned above. I also acknowledge that I have read and understood the Asset Guideline of the company, and agree to all the terms mentioned there. The equipment assigned to me will be my sole responsibility, and in case of any breach of the Guideline, I will be solely responsible to pay any compensation decided by the company as per the guideline. Any servicing, repair, maintenance, upgrade of hardware, replacement attempted by me will be considered as direct breach of the guideline. I will be bound to return the device at the time of my separation, or anytime the company asks it back.";

    public const DEFAULT_EMAIL_SUBJECT = "Action Required: IT Equipment Allocation & Handover Form - {{employee_name}}";

    public const DEFAULT_EMAIL_BODY = "Hello {{employee_name}},\n\n"
        . "Please review and digitally sign your IT Equipment Allocation Form for the following assigned hardware:\n\n"
        . "{{asset_summary}}\n\n"
        . "Click the secure link below to review the terms and submit your electronic signature:\n"
        . "{{sign_url}}\n\n"
        . "A PDF copy of the allocation form is also attached to this email for your records.\n\n"
        . "Best regards,\n"
        . "{{company_name}} IT Asset Desk";

    /**
     * Determine whether a category is a computing device (Laptop, Desktop, Server, etc.)
     * using the Admin Panel setting `allocation_computing_categories`.
     */
    public static function isComputingCategory(string $category): bool
    {
        $cat = strtolower(trim($category));
        if ($cat === '') {
            return true;
        }

        $configured = (string)setting('allocation_computing_categories', 'Laptop, Desktop, Workstation, MacBook, Server, Mini PC');
        $keywords   = array_filter(array_map(static fn(string $v): string => strtolower(trim($v)), explode(',', $configured)));
        if (empty($keywords)) {
            $keywords = ['laptop', 'desktop', 'workstation', 'macbook', 'server', 'mini pc'];
        }

        foreach ($keywords as $kw) {
            if ($cat === $kw || str_contains($cat, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether a category is a display/monitor device.
     */
    public static function isDisplayCategory(string $category): bool
    {
        $cat = strtolower(trim($category));
        foreach (['monitor', 'display', 'screen', 'tv', 'projector'] as $kw) {
            if ($cat === $kw || str_contains($cat, $kw)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalize common brand spelling typos so PDF checkboxes match accurately.
     */
    public static function normalizeBrand(string $brand): string
    {
        $clean = trim($brand);
        $lower = strtolower($clean);
        return match ($lower) {
            'lenevo', 'lenova' => 'Lenovo',
            'accer'            => 'Acer',
            'ausus'            => 'Asus',
            'h.p', 'hewlett-packard', 'hewlett packard' => 'HP',
            default            => $clean,
        };
    }

    public static function getEmployeeAssignedDevices(PDO $pdo, int $employeeId): array
    {
        $stmt = $pdo->prepare('
            SELECT a.*, c.name AS category_name, c.code AS category_code,
                   b.name AS branch_name, b.code AS branch_code,
                   aa.assigned_at, aa.condition_out, aa.notes AS assignment_notes
            FROM asset_assignments aa
            JOIN assets a ON a.id = aa.asset_id
            JOIN asset_categories c ON c.id = a.category_id
            JOIN branches b ON b.id = a.branch_id
            WHERE aa.employee_id = ? AND aa.returned_at IS NULL
            ORDER BY aa.assigned_at DESC, a.id ASC
        ');
        $stmt->execute([$employeeId]);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $specStmt = $pdo->prepare('
            SELECT d.field_name, d.field_label, v.field_value
            FROM asset_spec_values v
            JOIN category_spec_definitions d ON d.id = v.spec_def_id
            WHERE v.asset_id = ?
        ');

        foreach ($assets as &$asset) {
            $specStmt->execute([$asset['id']]);
            $specMap = [];
            foreach ($specStmt->fetchAll(PDO::FETCH_ASSOC) as $sp) {
                $key                = strtolower(trim((string)$sp['field_name']));
                $labelKey           = strtolower(trim((string)$sp['field_label']));
                $val                = trim((string)($sp['field_value'] ?? ''));
                $specMap[$key]      = $val;
                $specMap[$labelKey] = $val;
            }
            $asset['specs'] = $specMap;
        }
        unset($asset);

        return $assets;
    }

    public static function buildDefaultPayload(array $employee, array $devices, string $issuerName = ''): array
    {
        $formType = count($devices) > 1 ? 'multi' : 'single';
        $primary  = $devices[0] ?? [];
        $specs    = $primary['specs'] ?? [];

        // If bundle has multiple items, prefer the computing device as primary for technical specs
        foreach ($devices as $dev) {
            if (self::isComputingCategory((string)($dev['category_name'] ?? ''))) {
                $primary = $dev;
                $specs   = $dev['specs'] ?? [];
                break;
            }
        }

        $findSpec = static function (array $keys) use ($specs): string {
            foreach ($keys as $k) {
                if (!empty($specs[$k])) {
                    return $specs[$k];
                }
            }
            return '';
        };

        $items = [];
        foreach ($devices as $dev) {
            $normBrand  = self::normalizeBrand((string)($dev['manufacturer'] ?? ''));
            $brandModel = trim($normBrand . ' ' . ($dev['model'] ?? ''));
            $items[]    = [
                'asset_id'      => (int)$dev['id'],
                'category'      => $dev['category_name'] ?? '',
                'brand_model'   => $brandModel !== '' ? $brandModel : ($dev['name'] ?? ''),
                'serial_number' => $dev['serial_number'] ?? '',
                'equipment_id'  => $dev['asset_tag'] ?? '',
            ];
        }

        if ($issuerName === '') {
            $issuerName = trim((string)setting('allocation_default_issuer', ''));
        }

        $primaryCategory = (string)($primary['category_name'] ?? '');
        $isComputing     = self::isComputingCategory($primaryCategory);
        $isDisplay       = self::isDisplayCategory($primaryCategory);

        return [
            'form_type'         => $formType,
            'employee_name'     => $employee['name'] ?? '',
            'employee_id_label' => !empty($employee['email']) ? $employee['email'] : ($employee['employee_code'] ?? ''),
            'employee_email'    => $employee['email'] ?? '',
            'employee_code'     => $employee['employee_code'] ?? '',
            'issue_date'        => !empty($primary['assigned_at']) ? $primary['assigned_at'] : date('Y-m-d'),
            'category'          => $primaryCategory,
            'equipment_id'      => $primary['asset_tag'] ?? '',
            'brand'             => self::normalizeBrand((string)($primary['manufacturer'] ?? '')),
            'model'             => $primary['model'] ?? ($primary['name'] ?? ''),
            'serial_number'     => $primary['serial_number'] ?? '',
            'processor'         => $isComputing ? $findSpec(['processor', 'cpu']) : '',
            'ram'               => $isComputing ? $findSpec(['ram', 'memory']) : '',
            'storage'           => $isComputing ? $findSpec(['storage', 'ssd', 'hdd', 'storage (ssd/sata)']) : '',
            'display'           => ($isComputing || $isDisplay) ? $findSpec(['display', 'screen', 'display (inch)', 'screen size']) : '',
            'os'                => $isComputing ? $findSpec(['operating_system', 'os', 'operating system']) : '',
            'mac_wifi'          => $isComputing ? $findSpec(['mac_address', 'mac', 'wifi_mac', 'mac address', 'mac address (wi-fi)']) : '',
            'mac_lan'           => $isComputing ? $findSpec(['lan_mac', 'ethernet_mac', 'mac address (lan)']) : '',
            'lan_port'          => $isComputing ? 'Y' : '',
            'wifi'              => $isComputing ? 'Y' : '',
            'usb_ports'         => $isComputing ? $findSpec(['usb_ports', 'usb ports']) : '',
            'acc_power'         => ($isComputing || $isDisplay) ? '1' : '',
            'acc_bag'           => $isComputing ? 'N' : '',
            'acc_other'         => '',
            'defects'           => '',
            'assigned_by_name'  => $issuerName,
            'items'             => $items,
        ];
    }

    public static function renderPdfBinary(array $formRecord): string
    {
        $payload     = json_decode((string)$formRecord['payload_json'], true) ?: [];
        $formType    = $formRecord['form_type'] ?? ($payload['form_type'] ?? 'single');
        $declaration = trim((string)setting('allocation_form_declaration', self::DEFAULT_DECLARATION));
        if ($declaration === '') {
            $declaration = self::DEFAULT_DECLARATION;
        }

        $headingColor = trim((string)setting('allocation_heading_color', '#365F91'));
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $headingColor)) {
            $headingColor = '#365F91';
        }
        $labelBg = trim((string)setting('allocation_label_bg', '#E7E6E6'));
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $labelBg)) {
            $labelBg = '#E7E6E6';
        }

        $logoHeight = max(24, min(140, (int)setting('allocation_logo_height', '56')));
        $logoWidth  = max(60, min(320, (int)setting('allocation_logo_width', '190')));
        $footerNote = trim((string)setting('allocation_footer_note', ''));

        $showLogo    = setting('allocation_show_logo', '1') === '1';
        $logoDataUri = '';
        $appLogo     = (string)setting('app_logo', '');
        $logoPath    = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($appLogo, '/\\');
        if ($showLogo && $appLogo !== '' && file_exists($logoPath) && is_file($logoPath)) {
            $ext         = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
            $mime        = $ext === 'svg' ? 'image/svg+xml' : ($ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg'));
            $logoDataUri = 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($logoPath));
        }

        $opt = new Options();
        $opt->set('isRemoteEnabled', true);
        $opt->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($opt);

        $html = self::buildHtml(
            $formRecord,
            $payload,
            $formType,
            $declaration,
            $logoDataUri,
            $headingColor,
            $labelBg,
            $logoHeight,
            $logoWidth,
            $footerNote
        );
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string)$dompdf->output();
    }

    public static function sendToEmployee(array $formRecord, string $recipientEmail, string $signUrl): void
    {
        AllocationEmailService::sendAllocationEmail($formRecord, $recipientEmail, $signUrl);
    }

    private static function buildHtml(
        array $record,
        array $p,
        string $formType,
        string $declaration,
        string $logoDataUri,
        string $headingColor,
        string $labelBg,
        int $logoHeight,
        int $logoWidth,
        string $footerNote
    ): string {
        $cb = static fn(bool $checked): string => $checked ? '<span class="cb">☑</span>' : '<span class="cb">☐</span>';
        $e  = static fn(?string $v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');

        $isSigned  = ($record['status'] ?? '') === 'signed' && !empty($record['signed_by_name']);
        $issueDate = !empty($p['issue_date']) ? date('jS F Y', strtotime((string)$p['issue_date'])) : '';

        ob_start();
?>
        <!doctype html>
        <html>

        <head>
            <meta charset="utf-8">
            <style>
                @page {
                    size: A4 portrait;
                    margin: 9mm 13mm 9mm 13mm;
                }

                body {
                    font-family: "DejaVu Sans", Helvetica, Arial, sans-serif;
                    font-size: 8.5pt;
                    color: #000000;
                    margin: 0;
                    padding: 0;
                    line-height: 1.24;
                }

                .header-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 4px;
                }

                .header-table td {
                    border: none;
                    padding: 0;
                    vertical-align: middle;
                }

                .doc-title {
                    font-size: 13pt;
                    font-weight: bold;
                    letter-spacing: 0.2px;
                    color: <?= $headingColor ?>;
                    white-space: nowrap;
                }

                .section-title {
                    font-size: 9.8pt;
                    font-weight: bold;
                    margin: 7px 0 2px 0;
                    color: <?= $headingColor ?>;
                }

                .section-sub {
                    font-size: 7.8pt;
                    font-style: italic;
                    color: #222222;
                    margin: 0 0 3px 0;
                }

                table.form-grid {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 3px;
                    table-layout: fixed;
                }

                table.form-grid th,
                table.form-grid td {
                    border: 1px solid #111111;
                    padding: 3.3px 6px;
                    vertical-align: middle;
                    font-size: 8.3pt;
                    word-wrap: break-word;
                }

                table.form-grid th {
                    background-color: <?= $labelBg ?>;
                    color: #000000;
                    font-weight: bold;
                    text-align: left;
                }

                td.lbl {
                    width: 28%;
                    font-weight: bold;
                    background-color: <?= $labelBg ?>;
                    color: #000000;
                }

                .empty-row td {
                    height: 13px;
                }

                .cb {
                    font-size: 9.5pt;
                    vertical-align: middle;
                }

                .opt {
                    margin-right: 7px;
                    white-space: nowrap;
                }

                .decl-box {
                    font-size: 7.6pt;
                    text-align: justify;
                    margin-top: 2px;
                    margin-bottom: 8px;
                    line-height: 1.28;
                    color: #000000;
                }

                .sig-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 4px;
                    page-break-inside: avoid;
                }

                .sig-table td {
                    width: 50%;
                    border: none;
                    vertical-align: bottom;
                    padding: 0 18px 0 0;
                }

                .sig-spacer {
                    height: 26px;
                }

                .sig-box {
                    border: 1px solid <?= $headingColor ?>;
                    border-radius: 3px;
                    padding: 3px 7px;
                    margin-bottom: 4px;
                    background: #f8fafc;
                    font-size: 7pt;
                    line-height: 1.2;
                }

                .sig-script {
                    font-family: "DejaVu Serif", Georgia, serif;
                    font-style: italic;
                    font-size: 11pt;
                    font-weight: bold;
                    color: <?= $headingColor ?>;
                }

                .sig-line {
                    border-top: 1px solid #000000;
                    padding-top: 3px;
                    font-weight: bold;
                    font-size: 8.3pt;
                    color: #000000;
                }

                .pdf-footer {
                    margin-top: 8px;
                    font-size: 7pt;
                    color: #555555;
                    text-align: center;
                }
            </style>
        </head>

        <body>
            <table class="header-table">
                <tr>
                    <td style="width: <?= $logoDataUri !== '' ? '70%' : '100%' ?>;">
                        <div class="doc-title">
                            <?= $formType === 'multi' ? 'IT EQUIPMENT ALLOCATION FORM (MULTI-ITEM)' : 'IT EQUIPMENT ALLOCATION FORM' ?>
                        </div>
                    </td>
                    <?php if ($logoDataUri !== ''): ?>
                        <td style="width: 30%; text-align: right;">
                            <img src="<?= $logoDataUri ?>" style="height: <?= $logoHeight ?>px; max-width: <?= $logoWidth ?>px;">
                        </td>
                    <?php endif; ?>
                </tr>
            </table>

            <?php if ($formType === 'single'): ?>
                <?php
                $rawCategory  = (string)($p['category'] ?? '');
                $catVal       = strtolower(trim($rawCategory));
                $isComputing  = self::isComputingCategory($rawCategory);
                $knownCat     = ['laptop', 'monitor', 'headphone', 'keyboard', 'mouse', 'webcam'];
                $isOtherCat   = $catVal !== '' && !in_array($catVal, $knownCat, true) && $catVal !== 'headset';

                $normBrand    = self::normalizeBrand((string)($p['brand'] ?? ''));
                $brandVal     = strtolower($normBrand);
                $knownBrand   = ['hp', 'dell', 'acer', 'lenovo', 'msi', 'asus'];
                $isOtherBrand = $brandVal !== '' && !in_array($brandVal, $knownBrand, true);

                $ramVal       = $isComputing ? strtoupper(str_replace(' ', '', (string)($p['ram'] ?? ''))) : '';
                $knownRam     = ['8GB', '16GB', '32GB', '24GB'];
                $isOtherRam   = $ramVal !== '' && !in_array($ramVal, $knownRam, true);

                $stoVal       = $isComputing ? strtoupper(str_replace(' ', '', (string)($p['storage'] ?? ''))) : '';
                $knownSto     = ['128GB', '256GB', '512GB', '1TB', '2TB'];
                $isOtherSto   = $stoVal !== '' && !in_array($stoVal, $knownSto, true);

                $lanVal       = $isComputing ? (string)($p['lan_port'] ?? '') : '';
                $wifiVal      = $isComputing ? (string)($p['wifi'] ?? '') : '';
                $bagVal       = $isComputing ? (string)($p['acc_bag'] ?? '') : '';
                ?>
                <div class="section-title">1. General Asset Information</div>
                <table class="form-grid">
                    <tr>
                        <td class="lbl">Equipment Category</td>
                        <td>
                            <span class="opt"><?= $cb($catVal === 'laptop') ?> Laptop</span>
                            <span class="opt"><?= $cb($catVal === 'monitor') ?> Monitor</span>
                            <span class="opt"><?= $cb($catVal === 'headphone' || $catVal === 'headset') ?> Headphone</span>
                            <span class="opt"><?= $cb($catVal === 'keyboard') ?> Keyboard</span>
                            <span class="opt"><?= $cb($catVal === 'mouse') ?> Mouse</span>
                            <span class="opt"><?= $cb($catVal === 'webcam') ?> Webcam</span>
                            <span class="opt"><?= $cb($isOtherCat) ?> Other: <?= $isOtherCat ? '<u>' . $e($rawCategory) . '</u>' : '_________' ?></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="lbl">Equipment ID</td>
                        <td><strong><?= $e($p['equipment_id'] ?? '') ?></strong></td>
                    </tr>
                    <tr>
                        <td class="lbl">Brand</td>
                        <td>
                            <span class="opt"><?= $cb($brandVal === 'hp') ?> HP</span>
                            <span class="opt"><?= $cb($brandVal === 'dell') ?> Dell</span>
                            <span class="opt"><?= $cb($brandVal === 'acer') ?> Acer</span>
                            <span class="opt"><?= $cb($brandVal === 'lenovo') ?> Lenovo</span>
                            <span class="opt"><?= $cb($brandVal === 'msi') ?> MSI</span>
                            <span class="opt"><?= $cb($brandVal === 'asus') ?> Asus</span>
                            <span class="opt"><?= $cb($isOtherBrand) ?> Other: <?= $isOtherBrand ? '<u>' . $e($normBrand) . '</u>' : '_________' ?></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="lbl">Model</td>
                        <td><?= $e($p['model'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Serial Number</td>
                        <td><?= $e($p['serial_number'] ?? '') ?></td>
                    </tr>
                </table>

                <div class="section-title">2. Technical Specifications (If Applicable)</div>
                <div class="section-sub">Fill out this section only if assigning a computing device like a laptop or desktop.</div>
                <table class="form-grid">
                    <tr>
                        <td class="lbl">Processor</td>
                        <td><?= $isComputing ? $e($p['processor'] ?? '') : '' ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">RAM</td>
                        <td>
                            <span class="opt"><?= $cb($ramVal === '8GB') ?> 8GB</span>
                            <span class="opt"><?= $cb($ramVal === '16GB') ?> 16GB</span>
                            <span class="opt"><?= $cb($ramVal === '32GB') ?> 32GB</span>
                            <span class="opt"><?= $cb($ramVal === '24GB') ?> 24GB</span>
                            <span class="opt"><?= $cb($isOtherRam) ?> Other: <?= $isOtherRam ? '<u>' . $e($p['ram']) . '</u>' : '_________' ?></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="lbl">Storage (SSD/SATA)</td>
                        <td>
                            <span class="opt"><?= $cb($stoVal === '128GB') ?> 128GB</span>
                            <span class="opt"><?= $cb($stoVal === '256GB') ?> 256GB</span>
                            <span class="opt"><?= $cb($stoVal === '512GB') ?> 512GB</span>
                            <span class="opt"><?= $cb($stoVal === '1TB') ?> 1TB</span>
                            <span class="opt"><?= $cb($stoVal === '2TB') ?> 2TB</span>
                            <span class="opt"><?= $cb($isOtherSto) ?> Other: <?= $isOtherSto ? '<u>' . $e($p['storage']) . '</u>' : '_________' ?></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="lbl">Display (inch)</td>
                        <td><?= $e($p['display'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Operating System</td>
                        <td><?= $isComputing ? $e($p['os'] ?? '') : '' ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">MAC Address</td>
                        <td><?= $isComputing ? $e($p['mac_wifi'] ?? '') : '' ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Connectivity</td>
                        <td>
                            <span class="opt">LAN: <?= $cb($lanVal === 'Y') ?> Y <?= $cb($lanVal === 'N') ?> N</span>
                            <span class="opt">Wi-Fi: <?= $cb($wifiVal === 'Y') ?> Y <?= $cb($wifiVal === 'N') ?> N</span>
                            <span>USB Ports: <?= ($isComputing && !empty($p['usb_ports'])) ? '<u>' . $e($p['usb_ports']) . '</u>' : '_________' ?></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="lbl">Accessories Included</td>
                        <td>
                            <span class="opt"><?= $cb(!empty($p['acc_power'])) ?> Power Adapter/Cable</span>
                            <span class="opt">Bags: <?= $cb($bagVal === 'Y') ?> Y <?= $cb($bagVal === 'N') ?> N</span>
                            <span>Other: <?= !empty($p['acc_other']) ? '<u>' . $e($p['acc_other']) . '</u>' : '______________________' ?></span>
                        </td>
                    </tr>
                </table>

                <div class="section-title">3. Condition & Assignment Details</div>
                <table class="form-grid">
                    <tr>
                        <td class="lbl">Defect Issues (if any)</td>
                        <td><?= $e($p['defects'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Assigned to (Name)</td>
                        <td><strong><?= $e($p['employee_name'] ?? '') ?></strong></td>
                    </tr>
                    <tr>
                        <td class="lbl">Employee ID</td>
                        <td><?= $e($p['employee_id_label'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Date</td>
                        <td><?= $e($issueDate) ?></td>
                    </tr>
                </table>

                <div class="section-title">4. Declaration</div>
            <?php else: ?>
                <div class="section-title">1. Employee Details</div>
                <table class="form-grid">
                    <tr>
                        <td class="lbl">Assigned to (Name)</td>
                        <td><strong><?= $e($p['employee_name'] ?? '') ?></strong></td>
                    </tr>
                    <tr>
                        <td class="lbl">Employee ID</td>
                        <td><?= $e($p['employee_id_label'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Date of Issue</td>
                        <td><?= $e($issueDate) ?></td>
                    </tr>
                </table>

                <div class="section-title">2. Asset Inventory List</div>
                <div class="section-sub">Please list all equipment being assigned to the employee in this bundle (e.g., Laptop, Monitor, Keyboard, Mouse).</div>
                <table class="form-grid">
                    <thead>
                        <tr>
                            <th style="width: 7%; text-align: center;">No.</th>
                            <th style="width: 21%;">Equipment Category</th>
                            <th style="width: 26%;">Brand & Model</th>
                            <th style="width: 23%;">Serial Number</th>
                            <th style="width: 23%;">Equipment ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $items    = $p['items'] ?? [];
                        $rowCount = max(5, count($items));
                        for ($i = 0; $i < $rowCount; $i++):
                            $it      = $items[$i] ?? [];
                            $isEmpty = empty($it['category']) && empty($it['brand_model']) && empty($it['equipment_id']);
                        ?>
                            <tr class="<?= $isEmpty ? 'empty-row' : '' ?>">
                                <td style="text-align: center;"><?= $i + 1 ?></td>
                                <td><?= $e($it['category'] ?? '') ?></td>
                                <td><?= $e($it['brand_model'] ?? '') ?></td>
                                <td><?= $e($it['serial_number'] ?? '') ?></td>
                                <td><strong><?= $e($it['equipment_id'] ?? '') ?></strong></td>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>

                <div class="section-title">3. Primary Device Details (If Applicable)</div>
                <div class="section-sub">Fill this out only for the main computing device (like the laptop or desktop) in the bundle above.</div>
                <table class="form-grid">
                    <tr>
                        <td class="lbl">MAC Address (Wi-Fi)</td>
                        <td><?= $e($p['mac_wifi'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">MAC Address (LAN)</td>
                        <td><?= $e($p['mac_lan'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Operating System</td>
                        <td><?= $e($p['os'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">RAM / Storage</td>
                        <td><?= $e(trim(($p['ram'] ?? '') . (!empty($p['storage']) ? ' / ' . $p['storage'] : ''), ' /')) ?></td>
                    </tr>
                </table>

                <div class="section-title">4. Condition & Remarks</div>
                <table class="form-grid">
                    <tr>
                        <td class="lbl">Accessories Included (Cables, Chargers, Bags)</td>
                        <td><?= $e($p['acc_other'] ?? '') ?></td>
                    </tr>
                    <tr>
                        <td class="lbl">Defects or Missing Items (if any)</td>
                        <td><?= $e($p['defects'] ?? '') ?></td>
                    </tr>
                </table>

                <div class="section-title">5. Declaration</div>
            <?php endif; ?>

            <div class="decl-box"><?= nl2br($e($declaration)) ?></div>

            <table class="sig-table">
                <tr>
                    <td>
                        <?php if ($isSigned): ?>
                            <div class="sig-box">
                                <div style="font-size:6.5pt;color:<?= $headingColor ?>;font-weight:bold;">Signed by:</div>
                                <div class="sig-script"><?= $e($record['signed_by_name']) ?></div>
                                <div style="font-size:6.5pt;color:#4a5568;">
                                    ON <?= $e(date('M-d-Y H:i', strtotime((string)$record['signed_at']))) ?> UTC · <?= $e(substr((string)$record['signature_hash'], 0, 16)) ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="sig-spacer"></div>
                        <?php endif; ?>
                        <div class="sig-line">Signature (Employee)</div>
                    </td>
                    <td style="padding-left: 24px; padding-right: 0;">
                        <?php if (!empty($p['assigned_by_name'])): ?>
                            <div class="sig-spacer" style="padding-top: 10px; font-style: italic; color: #333333;">
                                <?= $e($p['assigned_by_name']) ?>
                            </div>
                        <?php else: ?>
                            <div class="sig-spacer"></div>
                        <?php endif; ?>
                        <div class="sig-line">Assigned By (Name & Signature)</div>
                    </td>
                </tr>
            </table>

            <?php if ($footerNote !== ''): ?>
                <div class="pdf-footer"><?= $e($footerNote) ?></div>
            <?php endif; ?>
        </body>

        </html>
<?php
        return (string)ob_get_clean();
    }
}
