<?php

declare(strict_types=1);

namespace App\Controllers;

use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * SettingsController
 *
 * Manages global system configuration, white-label branding, organization ID prefix,
 * selectable base currency & dynamic exchange rates, Requisition/Expense reporting currency,
 * Allocation Form, Clearance Certificate, Gate Pass, Vendor Work Order, Requisition/Expense,
 * and Vendor Quote Comparison Form styling/templates, plus outgoing SMTP mail dispatch.
 */
final class SettingsController extends BaseController
{
    public const DEFAULT_CLEARANCE_STATEMENT = 'This document certifies that the aforementioned employee has surrendered all assigned corporate IT equipment, mobile devices, computing hardware, and accessories listed below. The equipment has been physically verified and logged into company inventory.';

    public const DEFAULT_GATEPASS_STATEMENT = 'This gate pass authorizes the physical movement and chain-of-custody transfer of the corporate IT hardware listed below between company locations or custodians.';

    private const DEFAULT_RATES = [
        'USD' => 1.00,
        'BDT' => 120.00,
        'INR' => 86.50,
    ];

    public const TABS = [
        'branding'  => ['label' => 'Branding & Theme',       'icon' => 'bi-palette'],
        'datetime'  => ['label' => 'Date & Timezone',        'icon' => 'bi-clock'],
        'currency'  => ['label' => 'Currency & Rates',       'icon' => 'bi-currency-exchange'],
        'templates' => ['label' => 'Forms & Certificates',   'icon' => 'bi-file-earmark-check'],
        'labels'    => ['label' => 'Label & Sticker Style',  'icon' => 'bi-upc-scan'],
        'smtp'      => ['label' => 'SMTP & Test Email',      'icon' => 'bi-envelope-at'],
        'sso'       => ['label' => 'Google & Microsoft SSO', 'icon' => 'bi-shield-lock'],
        'api'       => ['label' => 'API Keys & RBAC',        'icon' => 'bi-key'],
        'backup'    => ['label' => 'Backup & Recovery',      'icon' => 'bi-database-down'],
    ];

    public static function getIdPrefix(): string
    {
        $raw   = function_exists('setting') ? (string)setting('org_id_prefix', 'NSG') : 'NSG';
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($raw)) ?? '');
        return $clean !== '' ? substr($clean, 0, 12) : 'NSG';
    }

    public static function getBaseCurrency(): string
    {
        $base = strtoupper(trim((string)setting('base_currency', 'USD')));
        return $base !== '' ? $base : 'USD';
    }

    public static function getRequisitionReportingCurrency(): string
    {
        $override = strtoupper(trim((string)setting('req_reporting_currency', '')));
        return $override !== '' ? $override : self::getBaseCurrency();
    }

    public static function getCurrencyRates(): array
    {
        $base    = self::getBaseCurrency();
        $raw     = setting('currency_rates', '');
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        if (!is_array($decoded) || empty($decoded)) {
            $fallback        = self::DEFAULT_RATES;
            $fallback[$base] = 1.00;
            return $fallback;
        }

        $rates = [$base => 1.00];
        foreach ($decoded as $code => $rate) {
            $iso = strtoupper(trim((string)$code));
            if ($iso !== '' && $iso !== $base && is_numeric($rate) && (float)$rate > 0) {
                $rates[$iso] = (float)$rate;
            }
        }

        return $rates;
    }

    public static function isMultiCurrencyEnabled(): bool
    {
        return (string)setting('show_multi_currency', '1') === '1';
    }

    public static function index(): void
    {
        self::requireRoles(['Super Admin']);
        $pdo = self::db();

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_settings (
                `key` VARCHAR(100) PRIMARY KEY,
                `value` TEXT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $defaults = [
            'org_id_prefix'               => 'NSG',
            'app_name'                    => 'NSG IT Assets',
            'app_logo'                    => '',
            'app_show_logo'               => '1',
            'app_logo_height'             => '38',
            'app_logo_width'              => '170',
            'allocation_show_logo'        => '1',
            'sidebar_bg'                  => '#1e293b',
            'sidebar_text'                => '#e2e8f0',
            'sidebar_active'              => '#0284c7',
            'smtp_host'                   => 'smtp.gmail.com',
            'smtp_port'                   => '587',
            'smtp_encryption'             => 'tls',
            'smtp_username'               => '',
            'smtp_password'               => '',
            'smtp_from_email'             => 'it-alerts@noorstaffing.com',
            'smtp_from_name'              => 'NSG Asset Desk',
            'login_headline'              => 'Enterprise Asset Intelligence',
            'login_subtitle'              => 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.',
            'login_footer'                => 'Authorized Personnel Only. All activities are monitored and audited.',
            'base_currency'               => 'USD',
            'req_reporting_currency'      => '',
            'currency_rates'              => json_encode(self::DEFAULT_RATES),
            'allocation_heading_color'    => '#365F91',
            'allocation_label_bg'         => '#E7E6E6',
            'allocation_logo_height'      => '56',
            'allocation_logo_width'       => '190',
            'allocation_default_issuer'   => '',
            'allocation_footer_note'      => '',
            'allocation_form_declaration' => \App\Services\AllocationFormService::DEFAULT_DECLARATION,
            'allocation_email_subject'    => \App\Services\AllocationFormService::DEFAULT_EMAIL_SUBJECT,
            'allocation_email_body'       => \App\Services\AllocationFormService::DEFAULT_EMAIL_BODY,
            'clearance_show_logo'         => '1',
            'clearance_logo_height'       => '56',
            'clearance_company_header'    => 'NOOR STAFFING GROUP',
            'clearance_cert_title'        => 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE',
            'clearance_accent_color'      => '#1e293b',
            'clearance_table_header_bg'   => '#f1f5f9',
            'clearance_statement'         => self::DEFAULT_CLEARANCE_STATEMENT,
            'clearance_left_sig_label'    => 'IT Administrator Signature',
            'clearance_right_sig_label'   => 'Employee Signature',
            'clearance_footer_note'       => 'This certificate confirms full hardware clearance upon separation or role transition.',
            'gatepass_show_logo'          => '1',
            'gatepass_show_qr'            => '1',
            'gatepass_logo_height'        => '52',
            'gatepass_company_header'     => 'NOOR STAFFING GROUP',
            'gatepass_title'              => 'IT ASSET MOVEMENT & GATE PASS SLIP',
            'gatepass_ref_prefix'         => 'TRF',
            'gatepass_accent_color'       => '#1e293b',
            'gatepass_table_header_bg'    => '#f1f5f9',
            'gatepass_statement'          => self::DEFAULT_GATEPASS_STATEMENT,
            'gatepass_sig1_label'         => 'Authorized By (IT)',
            'gatepass_sig2_label'         => 'Dispatched / Security',
            'gatepass_sig3_label'         => 'Received By & Date',
            'gatepass_footer_note'        => 'Present this signed gate pass to building security upon equipment exit or entry.',
            'wo_show_logo'                => '1',
            'wo_logo_height'              => '68',
            'wo_logo_align'               => 'center',
            'wo_accent_color'             => '#111827',
            'wo_table_header_bg'          => '#ffffff',
            'wo_default_sig_name'         => 'Ashraful Alam Shihab',
            'wo_default_sig_title'        => 'Senior Desktop Support Specialist',
            'wo_default_sig_phone'        => '+8801982401992',
            'wo_default_sig_email'        => 'ashihab@noorstaffing.com',
            'wo_preset_priced_intro'      => \App\Services\WorkOrderService::DEFAULT_INTRO_PRICED,
            'wo_preset_priced_terms'      => \App\Services\WorkOrderService::DEFAULT_TERMS_PRICED,
            'wo_preset_unpriced_intro'    => \App\Services\WorkOrderService::DEFAULT_INTRO_UNPRICED,
            'wo_preset_unpriced_terms'    => \App\Services\WorkOrderService::DEFAULT_TERMS_UNPRICED,
            'wo_preset_service_intro'     => \App\Services\WorkOrderService::DEFAULT_INTRO_SERVICE,
            'wo_preset_service_terms'     => \App\Services\WorkOrderService::DEFAULT_TERMS_SERVICE,
            'wo_footer_note'              => '',
            'req_exp_show_logo'           => '1',
            'req_exp_logo_height'         => '54',
            'req_exp_accent_color'        => '#8b0000',
            'req_exp_section_bg'          => '#e5e7eb',
            'req_exp_total_bg'            => '#f9e6e6',
            'req_exp_req_title'           => 'REQUISITION FORM',
            'req_exp_exp_title'           => 'EXPENSE REIMBURSEMENT FORM',
            'req_exp_sig1_label'          => 'Requestor / Employee Signature & Date',
            'req_exp_sig2_label'          => 'Manager Approval & Date',
            'req_exp_sig3_label'          => 'Accounts Verification & Date',
            'req_exp_footer_note'         => 'Receipts & quotes required for all requisitions and expense claims',
            'quote_prop_show_logo'        => '1',
            'quote_prop_logo_height'      => '52',
            'quote_prop_accent_color'     => '#1e293b',
            'quote_prop_group_bg'         => '#f8d7da',
            'quote_prop_title'            => 'VENDOR QUOTE COMPARISON & APPROVAL SHEET',
            'quote_prop_sig_left'         => 'Prepared By (IT Procurement)',
            'quote_prop_sig_right'        => 'Approved By (Management / Director)',
            'quote_prop_footer_note'      => 'Approved items authorize Work Order issuance and Accounts Requisition processing.',
            'app_timezone'                => 'Asia/Dhaka',
            'app_date_format'             => 'Y-m-d',
            'app_time_format'             => 'h:i:s A',
            'default_label_style'         => 'hybrid',
            'label_footer_text'           => 'Property of Noor Staffing Group',
            'default_label_mode'          => 'thermal',
            'default_thermal_width_mm'    => '60',
            'default_thermal_height_mm'   => '40',
            'default_thermal_pad_left_mm' => '3.0',
            'default_thermal_pad_top_mm'  => '2.5',
            'sso_google_enabled'          => '1',
            'sso_google_client_id'        => '',
            'sso_google_client_secret'    => '',
            'sso_microsoft_enabled'       => '1',
            'sso_ms_client_id'            => '',
            'sso_ms_client_secret'        => '',
            'sso_ms_tenant_id'            => 'common',
            'backup_schedule_freq'        => 'daily',
            'backup_schedule_hour'        => '2',
            'backup_schedule_dow'         => '0',
            'backup_schedule_dom'         => '1',
            'backup_retention_days'       => '30',
            'backup_include_uploads'      => '1',
            'backup_last_auto_ts'         => '0',
            'backup_last_status'          => '',
            'report_show_logo'            => '1',
            'report_logo_height'          => '46',
            'report_header_title'         => '',
            'report_subtitle_prefix'      => '',
            'report_accent_color'         => '#0d6efd',
            'report_table_header_bg'      => '#f1f3f5',
            'report_footer_note'          => '',
            'report_sub_register'         => 'COMPLETE ASSET REGISTER',
            'report_sub_custody'          => 'ASSIGNED HARDWARE & EMPLOYEE CUSTODY',
            'report_sub_available'        => 'AVAILABLE STOCK POOL (UNASSIGNED)',
            'report_sub_valuation'        => 'FINANCIAL VALUATION & DEPRECIATION SCHEDULE',
            'report_sub_maintenance'      => 'MAINTENANCE, REPAIR & MISSING WATCHLIST',
            'report_sub_decommission'     => 'DECOMMISSIONED & RETIRED ASSETS',
            'report_sub_employees'        => 'CORPORATE EMPLOYEE & REPORTING MANAGER DIRECTORY',
            'report_sub_management'       => 'EXECUTIVE IT ASSET MANAGEMENT REPORT',
            'default_management_period'   => 'monthly',
            'email_sig_enabled'           => '1',
            'email_sig_closing'           => 'Should you have any questions, please let me know.',
            'email_sig_name'              => 'Ashraful Alam Shihab',
            'email_sig_title'             => 'Senior Desktop and Product Support Specialist',
            'email_sig_company'           => 'NOOR INC',
            'email_sig_company_color'     => '#cc0000',
            'email_sig_email'             => 'ashihab@noorstaffing.com',
            'email_sig_phone'             => '+8801982401992',
            'email_sig_extra'             => '',
        ];

        $ins = $pdo->prepare("INSERT IGNORE INTO system_settings (`key`, `value`) VALUES (?, ?)");
        foreach ($defaults as $k => $v) {
            $ins->execute([$k, $v]);
        }

        $activeTab = trim((string)($_GET['tab'] ?? 'branding'));
        if (!array_key_exists($activeTab, self::TABS)) {
            $activeTab = 'branding';
        }

        $settings      = $pdo->query("SELECT `key`, `value` FROM system_settings")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $baseCurrency  = self::getBaseCurrency();
        $currencyRates = self::getCurrencyRates();

        $apiKeys        = [];
        $apiLogs        = [];
        $apiLogsTotal   = 0;
        $apiLogsPage    = max(1, (int)($_GET['log_page'] ?? 1));
        $apiLogsPerPage = max(10, min(100, (int)($_GET['log_per_page'] ?? 20)));
        $apiRoles       = [];
        $apiScopes      = \App\Api\ApiKeyService::availableScopes();

        try {
            $apiRoles     = $pdo->query('SELECT id, name FROM roles ORDER BY id ASC')->fetchAll(\PDO::FETCH_ASSOC);
            $apiKeys      = \App\Api\ApiKeyService::listKeys($pdo);
            $apiLogsTotal = \App\Api\ApiKeyService::countLogs($pdo);
            $maxPages     = max(1, (int)ceil($apiLogsTotal / $apiLogsPerPage));
            if ($apiLogsPage > $maxPages) {
                $apiLogsPage = $maxPages;
            }
            $apiLogs = \App\Api\ApiKeyService::paginatedLogs($pdo, $apiLogsPage, $apiLogsPerPage);
        } catch (Throwable) {
        }

        self::view('settings/index', [
            'settings'       => $settings,
            'baseCurrency'   => $baseCurrency,
            'currencyRates'  => $currencyRates,
            'activeTab'      => $activeTab,
            'tabs'           => self::TABS,
            'backups'        => \App\Services\BackupService::listBackups(),
            'apiKeys'        => $apiKeys,
            'apiRoles'       => $apiRoles,
            'apiScopes'      => $apiScopes,
            'apiLogs'        => $apiLogs,
            'apiLogsTotal'   => $apiLogsTotal,
            'apiLogsPage'    => $apiLogsPage,
            'apiLogsPerPage' => $apiLogsPerPage,
        ], 'Settings: ' . self::TABS[$activeTab]['label']);
    }

    public static function save(): void
    {
        self::requireRoles(['Super Admin']);
        $pdo     = self::db();
        $section = trim((string)($_POST['section'] ?? 'all'));
        $tab     = trim((string)($_POST['return_tab'] ?? $section));
        $stmt    = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
        $uid     = self::userId();

        // Section 1: Branding, Organization ID Prefix & Theme
        if ($section === 'branding' || $section === 'all') {
            $rawPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string)($_POST['org_id_prefix'] ?? 'NSG'))) ?? '');
            $idPrefix  = $rawPrefix !== '' ? substr($rawPrefix, 0, 12) : 'NSG';
            $stmt->execute(['org_id_prefix', $idPrefix]);

            $stmt->execute(['app_show_logo', !empty($_POST['app_show_logo']) ? '1' : '0']);
            $logoH = max(20, min(140, (int)($_POST['app_logo_height'] ?? 38)));
            $logoW = max(50, min(320, (int)($_POST['app_logo_width'] ?? 170)));
            $stmt->execute(['app_logo_height', (string)$logoH]);
            $stmt->execute(['app_logo_width', (string)$logoW]);

            $brandingKeys = [
                'app_name',
                'sidebar_bg',
                'sidebar_text',
                'sidebar_active',
                'login_headline',
                'login_subtitle',
                'login_footer',
            ];
            foreach ($brandingKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }

            $currLogoStmt = $pdo->prepare("SELECT `value` FROM system_settings WHERE `key` = 'app_logo' LIMIT 1");
            $currLogoStmt->execute();
            $existingLogo = (string)$currLogoStmt->fetchColumn();

            $hasUploadAttempt = isset($_FILES['app_logo']) && ($_FILES['app_logo']['error'] !== UPLOAD_ERR_NO_FILE);
            $logoHandled      = false;

            if ($hasUploadAttempt) {
                $file = $_FILES['app_logo'];
                if ($file['error'] === UPLOAD_ERR_OK) {
                    $ext         = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowedExts = ['png', 'jpg', 'jpeg', 'svg', 'webp'];

                    if (in_array($ext, $allowedExts, true)) {
                        $uploadDir = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0775, true);
                        }

                        $filename = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                        $destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

                        if (move_uploaded_file($file['tmp_name'], $destPath)) {
                            if (!empty($existingLogo)) {
                                $oldFile = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($existingLogo, '/\\');
                                if (file_exists($oldFile) && is_file($oldFile)) {
                                    @unlink($oldFile);
                                }
                            }
                            $stmt->execute(['app_logo', 'uploads/' . $filename]);
                            flash('success', 'Logo uploaded and Branding settings saved.');
                            $logoHandled = true;
                        } else {
                            flash('danger', 'Failed to save uploaded file. Check permissions on public/uploads.');
                            $logoHandled = true;
                        }
                    } else {
                        flash('danger', 'Invalid file type. Allowed formats: PNG, JPG, JPEG, SVG, WebP.');
                        $logoHandled = true;
                    }
                } else {
                    flash('danger', 'File upload error code: ' . $file['error']);
                    $logoHandled = true;
                }
            }

            if (!$logoHandled && !empty($_POST['remove_logo'])) {
                if (!empty($existingLogo)) {
                    $oldFile = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($existingLogo, '/\\');
                    if (file_exists($oldFile) && is_file($oldFile)) {
                        @unlink($oldFile);
                    }
                }
                $stmt->execute(['app_logo', '']);
                flash('success', 'Logo removed and Branding settings updated.');
                $logoHandled = true;
            }

            if (!$logoHandled && $section === 'branding') {
                flash('success', 'Branding & Sidebar Theme settings saved.');
            }
        }

        // Section 1B: Date, Time & Timezone
        if ($section === 'datetime' || $section === 'all') {
            $tz = trim((string)($_POST['app_timezone'] ?? 'UTC'));
            if (!in_array($tz, timezone_identifiers_list(), true)) {
                $tz = 'UTC';
            }
            $dateFmt = trim((string)($_POST['app_date_format'] ?? 'Y-m-d'));
            $timeFmt = trim((string)($_POST['app_time_format'] ?? 'H:i:s'));

            $stmt->execute(['app_timezone', $tz]);
            $stmt->execute(['app_date_format', $dateFmt !== '' ? $dateFmt : 'Y-m-d']);
            $stmt->execute(['app_time_format', $timeFmt !== '' ? $timeFmt : 'H:i:s']);

            if ($section === 'datetime') {
                flash('success', "Date & Timezone settings saved ({$tz}).");
            }
        }

        // Section 2: Base Currency, Requisition/Expense Reporting Currency & Exchange Rates
        if ($section === 'currency' || $section === 'all') {
            $baseCurrency = strtoupper(preg_replace('/[^A-Za-z]/', '', trim((string)($_POST['base_currency'] ?? 'USD'))) ?? 'USD');
            if ($baseCurrency === '') {
                $baseCurrency = 'USD';
            }

            $codes   = $_POST['currency_codes'] ?? [];
            $rates   = $_POST['currency_rates'] ?? [];
            $rateMap = [$baseCurrency => 1.00];

            if (is_array($codes) && is_array($rates)) {
                foreach ($codes as $idx => $rawCode) {
                    $iso     = strtoupper(preg_replace('/[^A-Za-z]/', '', trim((string)$rawCode)) ?? '');
                    $rateVal = isset($rates[$idx]) && is_numeric($rates[$idx]) ? (float)$rates[$idx] : 0.0;

                    if ($iso !== '' && $iso !== $baseCurrency && $rateVal > 0) {
                        $rateMap[$iso] = $rateVal;
                    }
                }
            }

            $reqReportCurr = strtoupper(preg_replace('/[^A-Za-z]/', '', trim((string)($_POST['req_reporting_currency'] ?? ''))) ?? '');
            if ($reqReportCurr !== '' && !isset($rateMap[$reqReportCurr])) {
                $reqReportCurr = '';
            }

            $stmt->execute(['base_currency', $baseCurrency]);
            $stmt->execute(['req_reporting_currency', $reqReportCurr]);
            $stmt->execute(['currency_rates', json_encode($rateMap)]);
            $showMulti = !empty($_POST['show_multi_currency']) ? '1' : '0';
            $stmt->execute(['show_multi_currency', $showMulti]);

            if ($section === 'currency') {
                $activeHq = $reqReportCurr !== '' ? $reqReportCurr : $baseCurrency;
                flash('success', "Currency settings saved (System Base: {$baseCurrency}, Forms Reporting Currency: {$activeHq}).");
            }
        }

        // Section 3: IT Equipment Allocation Form Design & Email Template
        if ($section === 'allocation' || $section === 'all') {
            $stmt->execute(['allocation_show_logo', !empty($_POST['allocation_show_logo']) ? '1' : '0']);
            $allocKeys = [
                'allocation_heading_color',
                'allocation_label_bg',
                'allocation_logo_height',
                'allocation_logo_width',
                'allocation_default_issuer',
                'allocation_computing_categories',
                'allocation_footer_note',
                'allocation_form_declaration',
                'allocation_email_subject',
                'allocation_email_body',
                'allocation_signed_email_subject',
                'allocation_signed_email_body',
            ];
            foreach ($allocKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'allocation') {
                $tab = 'templates';
                flash('success', 'IT Equipment Allocation Form & Email Template saved.');
            }
        }

        if ($section === 'warranty_rules' || $section === 'all') {
            $stmt->execute(['warranty_include_laptop_adapter', !empty($_POST['warranty_include_laptop_adapter']) ? '1' : '0']);
            $wRuleKeys = [
                'warranty_laptop_months',
                'warranty_laptop_adapter_months',
                'warranty_monitor_months',
                'warranty_headphone_months',
                'warranty_keyboard_mouse_months',
                'warranty_default_other_months',
            ];
            foreach ($wRuleKeys as $k) {
                $val = max(1, min(120, (int)($_POST[$k] ?? 12)));
                $stmt->execute([$k, (string)$val]);
            }
            if ($section === 'warranty_rules') {
                $tab = 'templates';
                flash('success', 'Category warranty rules saved.');
            }
        }

        // Section 4: Offboarding IT Clearance Certificate Design
        if ($section === 'clearance' || $section === 'all') {
            $stmt->execute(['clearance_show_logo', !empty($_POST['clearance_show_logo']) ? '1' : '0']);
            $clearanceKeys = [
                'clearance_logo_height',
                'clearance_company_header',
                'clearance_cert_title',
                'clearance_accent_color',
                'clearance_table_header_bg',
                'clearance_statement',
                'clearance_left_sig_label',
                'clearance_right_sig_label',
                'clearance_footer_note',
            ];
            foreach ($clearanceKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'clearance') {
                $tab = 'templates';
                flash('success', 'Offboarding IT Clearance Certificate design saved.');
            }
        }

        // Section 4D: Asset Transfer Gate Pass / Movement Slip Design
        if ($section === 'gatepass' || $section === 'all') {
            $stmt->execute(['gatepass_show_logo', !empty($_POST['gatepass_show_logo']) ? '1' : '0']);
            $stmt->execute(['gatepass_show_qr', !empty($_POST['gatepass_show_qr']) ? '1' : '0']);
            $gpLogoH = max(24, min(140, (int)($_POST['gatepass_logo_height'] ?? 52)));
            $stmt->execute(['gatepass_logo_height', (string)$gpLogoH]);

            $gpPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim((string)($_POST['gatepass_ref_prefix'] ?? 'TRF'))) ?? 'TRF');
            $stmt->execute(['gatepass_ref_prefix', $gpPrefix !== '' ? substr($gpPrefix, 0, 10) : 'TRF']);

            $gatepassKeys = [
                'gatepass_company_header',
                'gatepass_title',
                'gatepass_accent_color',
                'gatepass_table_header_bg',
                'gatepass_statement',
                'gatepass_sig1_label',
                'gatepass_sig2_label',
                'gatepass_sig3_label',
                'gatepass_footer_note',
            ];
            foreach ($gatepassKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'gatepass') {
                $tab = 'templates';
                flash('success', 'Asset Transfer Gate Pass & Movement Slip template saved.');
            }
        }

        // Section 4E: Vendor Work Order Template & Default Presets
        if ($section === 'workorder' || $section === 'all') {
            $stmt->execute(['wo_show_logo', !empty($_POST['wo_show_logo']) ? '1' : '0']);
            $woLogoH = max(24, min(140, (int)($_POST['wo_logo_height'] ?? 68)));
            $stmt->execute(['wo_logo_height', (string)$woLogoH]);
            $woAlign = in_array($_POST['wo_logo_align'] ?? 'center', ['left', 'center', 'right'], true)
                ? (string)$_POST['wo_logo_align']
                : 'center';
            $stmt->execute(['wo_logo_align', $woAlign]);

            $woKeys = [
                'wo_accent_color',
                'wo_table_header_bg',
                'wo_default_sig_name',
                'wo_default_sig_title',
                'wo_default_sig_phone',
                'wo_default_sig_email',
                'wo_preset_priced_intro',
                'wo_preset_priced_terms',
                'wo_preset_unpriced_intro',
                'wo_preset_unpriced_terms',
                'wo_preset_service_intro',
                'wo_preset_service_terms',
                'wo_footer_note',
            ];
            foreach ($woKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'workorder') {
                $tab = 'templates';
                flash('success', 'Vendor Work Order template & default presets saved.');
            }
        }

        // Section 4F: Requisition & Expense Reimbursement Forms Styling
        if ($section === 'req_exp' || $section === 'all') {
            $stmt->execute(['req_exp_show_logo', !empty($_POST['req_exp_show_logo']) ? '1' : '0']);
            $reLogoH = max(24, min(120, (int)($_POST['req_exp_logo_height'] ?? 54)));
            $stmt->execute(['req_exp_logo_height', (string)$reLogoH]);

            $reKeys = [
                'req_exp_accent_color',
                'req_exp_section_bg',
                'req_exp_total_bg',
                'req_exp_req_title',
                'req_exp_exp_title',
                'req_exp_sig1_label',
                'req_exp_sig2_label',
                'req_exp_sig3_label',
                'req_exp_footer_note',
            ];
            foreach ($reKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'req_exp') {
                $tab = 'templates';
                flash('success', 'Requisition & Expense Reimbursement A4 form styling saved.');
            }
        }

        // Section 4G: Vendor Quote Comparison & Approval Sheet Styling
        if ($section === 'quote_prop' || $section === 'all') {
            $stmt->execute(['quote_prop_show_logo', !empty($_POST['quote_prop_show_logo']) ? '1' : '0']);
            $qpLogoH = max(24, min(120, (int)($_POST['quote_prop_logo_height'] ?? 52)));
            $stmt->execute(['quote_prop_logo_height', (string)$qpLogoH]);

            $qpKeys = [
                'quote_prop_accent_color',
                'quote_prop_group_bg',
                'quote_prop_title',
                'quote_prop_sig_left',
                'quote_prop_sig_right',
                'quote_prop_footer_note',
            ];
            foreach ($qpKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'quote_prop') {
                $tab = 'templates';
                flash('success', 'Vendor Quote Comparison & Approval Sheet styling saved.');
            }
        }

        // Section 5A: Label & Sticker Style Defaults
        if ($section === 'labels' || $section === 'all') {
            $allowedStyles = ['classic', 'hybrid', 'square_qr', 'industrial', 'minimal_logo', 'double_border', 'micro_qr_id', 'micro_qr_only'];
            $style = trim((string)($_POST['default_label_style'] ?? 'hybrid'));
            if (!in_array($style, $allowedStyles, true)) {
                $style = 'hybrid';
            }
            $labelMode = ($_POST['default_label_mode'] ?? 'thermal') === 'a4' ? 'a4' : 'thermal';
            $thermW    = max(15, min(210, (float)($_POST['default_thermal_width_mm'] ?? 60)));
            $thermH    = max(10, min(297, (float)($_POST['default_thermal_height_mm'] ?? 40)));
            $padLeft   = max(0, min(25, (float)($_POST['default_thermal_pad_left_mm'] ?? 3.0)));
            $padTop    = max(0, min(25, (float)($_POST['default_thermal_pad_top_mm'] ?? 2.5)));

            $stmt->execute(['default_label_style', $style]);
            $stmt->execute(['label_footer_text', trim((string)($_POST['label_footer_text'] ?? ''))]);
            $stmt->execute(['default_label_mode', $labelMode]);
            $stmt->execute(['default_thermal_width_mm', (string)$thermW]);
            $stmt->execute(['default_thermal_height_mm', (string)$thermH]);
            $stmt->execute(['default_thermal_pad_left_mm', (string)$padLeft]);
            $stmt->execute(['default_thermal_pad_top_mm', (string)$padTop]);

            if ($section === 'labels') {
                flash('success', "Label style & thermal roll defaults saved ({$thermW}×{$thermH}mm, Left: {$padLeft}mm, Top: {$padTop}mm).");
            }
        }

        // Section 5B: Exported PDF Reports Header, Title & Subtitles
        if ($section === 'reports_pdf' || $section === 'all') {
            $stmt->execute(['report_show_logo', !empty($_POST['report_show_logo']) ? '1' : '0']);
            $reportPdfKeys = [
                'report_logo_height',
                'report_header_title',
                'report_subtitle_prefix',
                'report_accent_color',
                'report_table_header_bg',
                'report_footer_note',
                'report_sub_register',
                'report_sub_custody',
                'report_sub_available',
                'report_sub_valuation',
                'report_sub_maintenance',
                'report_sub_decommission',
                'report_sub_employees',
                'report_sub_management',
            ];
            foreach ($reportPdfKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }

            $mgmtPeriod = trim((string)($_POST['default_management_period'] ?? 'monthly'));
            if (!in_array($mgmtPeriod, ['weekly', 'bimonthly', 'monthly', 'quarterly'], true)) {
                $mgmtPeriod = 'monthly';
            }
            $stmt->execute(['default_management_period', $mgmtPeriod]);

            if ($section === 'reports_pdf') {
                $tab = 'templates';
                flash('success', 'PDF Report Header, Titles & Subtitles saved.');
            }
        }

        // Section 6A: Outgoing SMTP Configuration
        if ($section === 'smtp' || $section === 'all') {
            $smtpKeys = [
                'smtp_host',
                'smtp_port',
                'smtp_encryption',
                'smtp_username',
                'smtp_password',
                'smtp_from_email',
                'smtp_from_name',
            ];
            foreach ($smtpKeys as $k) {
                $val = trim((string)($_POST[$k] ?? ''));
                if ($k === 'smtp_password' && $val === '') {
                    continue;
                }
                $stmt->execute([$k, $val]);
            }
            if ($section === 'smtp') {
                flash('success', 'Outgoing SMTP Mail configuration saved.');
            }
        }

        // Section 6B: Global Outgoing Email Signature
        if ($section === 'email_signature' || $section === 'all') {
            $stmt->execute(['email_sig_enabled', !empty($_POST['email_sig_enabled']) ? '1' : '0']);
            foreach (array_keys(\App\Services\EmailSignatureService::MODULES) as $modKey) {
                $stmt->execute(['email_sig_mod_' . $modKey, !empty($_POST['email_sig_mod_' . $modKey]) ? '1' : '0']);
            }
            $sigColor = trim((string)($_POST['email_sig_company_color'] ?? '#cc0000'));
            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $sigColor)) {
                $sigColor = '#cc0000';
            }
            $stmt->execute(['email_sig_company_color', $sigColor]);

            $sigKeys = [
                'email_sig_closing',
                'email_sig_name',
                'email_sig_title',
                'email_sig_company',
                'email_sig_email',
                'email_sig_phone',
                'email_sig_extra',
            ];
            foreach ($sigKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'email_signature') {
                $tab = 'smtp';
                flash('success', 'Global outgoing email signature saved.');
            }
        }

        // Section 7: Google & Microsoft OAuth Sign-In
        if ($section === 'sso' || $section === 'all') {
            $stmt->execute(['sso_google_enabled', ($_POST['sso_google_enabled'] ?? '0') === '1' ? '1' : '0']);
            $stmt->execute(['sso_google_client_id', trim((string)($_POST['sso_google_client_id'] ?? ''))]);
            $stmt->execute(['sso_google_client_secret', trim((string)($_POST['sso_google_client_secret'] ?? ''))]);
            $stmt->execute(['sso_microsoft_enabled', ($_POST['sso_microsoft_enabled'] ?? '0') === '1' ? '1' : '0']);
            $stmt->execute(['sso_ms_client_id', trim((string)($_POST['sso_ms_client_id'] ?? ''))]);
            $stmt->execute(['sso_ms_client_secret', trim((string)($_POST['sso_ms_client_secret'] ?? ''))]);
            $tenant = trim((string)($_POST['sso_ms_tenant_id'] ?? 'common'));
            $stmt->execute(['sso_ms_tenant_id', $tenant !== '' ? $tenant : 'common']);

            if ($section === 'sso') {
                flash('success', 'Google & Microsoft Sign-In settings saved.');
            }
        }

        // Section 7: System Backup
        if ($section === 'backup') {
            $freq = trim((string)($_POST['backup_schedule_freq'] ?? 'daily'));
            if (!in_array($freq, ['disabled', 'daily', 'weekly', 'monthly'], true)) {
                $freq = 'daily';
            }
            $hour      = max(0, min(23, (int)($_POST['backup_schedule_hour'] ?? 2)));
            $dow       = max(0, min(6, (int)($_POST['backup_schedule_dow'] ?? 0)));
            $dom       = max(1, min(28, (int)($_POST['backup_schedule_dom'] ?? 1)));
            $retention = max(0, min(3650, (int)($_POST['backup_retention_days'] ?? 30)));
            $incMedia  = isset($_POST['backup_include_uploads']) ? '1' : '0';

            $stmt->execute(['backup_schedule_freq', $freq]);
            $stmt->execute(['backup_schedule_hour', (string)$hour]);
            $stmt->execute(['backup_schedule_dow', (string)$dow]);
            $stmt->execute(['backup_schedule_dom', (string)$dom]);
            $stmt->execute(['backup_retention_days', (string)$retention]);
            $stmt->execute(['backup_include_uploads', $incMedia]);

            flash('success', 'Backup schedule and retention policy saved.');
        }

        if (function_exists('audit')) {
            audit('update_settings', 'system', 1, ['updated_by' => $uid, 'section' => $section]);
        }

        if (!array_key_exists($tab, self::TABS)) {
            $tab = 'branding';
        }

        $redirectParams = ['tab' => $tab];
        if ($tab === 'templates' && in_array($section, ['warranty_rules', 'reports_pdf', 'allocation', 'clearance', 'gatepass', 'workorder', 'req_exp', 'quote_prop'], true)) {
            $redirectParams['form'] = $section;
        }
        redirect(url('settings', $redirectParams));
    }

    public static function sendTestMail(): void
    {
        self::requireRoles(['Super Admin']);

        $to = trim($_POST['test_recipient'] ?? '');

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Please enter a valid recipient email address.');
            redirect(url('settings', ['tab' => 'smtp']));
            return;
        }

        $host     = trim((string)setting('smtp_host', 'smtp.gmail.com'));
        $port     = (int)setting('smtp_port', '587');
        $enc      = strtolower(trim((string)setting('smtp_encryption', 'tls')));
        $user     = trim((string)setting('smtp_username', ''));
        $pass     = trim((string)setting('smtp_password', ''));
        $from     = trim((string)setting('smtp_from_email', ''));
        $fromName = trim((string)setting('smtp_from_name', 'NSG Asset Management'));

        if (empty($host) || empty($user) || empty($pass)) {
            flash('danger', 'SMTP Host, Username, and Password must be saved first.');
            redirect(url('settings', ['tab' => 'smtp']));
            return;
        }

        if (empty($from)) {
            $from = $user;
        }

        try {
            $mail = new PHPMailer(true);
            $mail->CharSet  = 'UTF-8';
            $mail->isSMTP();
            $mail->Host     = $host;
            $mail->SMTPAuth = true;
            $mail->Username = $user;
            $mail->Password = $pass;
            $mail->Port     = $port;
            $mail->Timeout  = 15;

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
            $mail->addAddress($to);

            $mail->isHTML(false);
            $mail->Subject = 'Test Message - ' . setting('app_name', 'NSG IT Assets');
            $testBody      = "Hello,\n\n"
                . "This is a confirmed test message sent from the NSG IT Asset Management System.\n"
                . "Your outgoing SMTP mail configuration is fully functional!\n\n"
                . "Host: {$host}:{$port}\n"
                . "Timestamp: " . date('Y-m-d H:i:s') . " UTC";
            \App\Services\EmailSignatureService::applyToMailer($mail, $testBody);

            $mail->send();
            flash('success', "Test email sent successfully to {$to}! Check your inbox and spam folder.");
        } catch (Throwable $e) {
            flash('danger', 'SMTP Error: ' . $e->getMessage());
        }

        redirect(url('settings', ['tab' => 'smtp']));
    }

    public static function runBackupNow(): void
    {
        self::requireRoles(['Super Admin']);

        try {
            $includeUploads = setting('backup_include_uploads', '1') === '1';
            $result         = \App\Services\BackupService::createBackup($includeUploads);
            $retentionDays  = (int)setting('backup_retention_days', '30');
            $purged         = \App\Services\BackupService::purgeExpired($retentionDays);

            $pdo  = self::db();
            $stmt = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
            $stmt->execute([
                'backup_last_status',
                'Manual backup completed: ' . $result['filename'] . ' (' . $result['size_human'] . ', ' . $result['tables'] . ' tables, ' . $result['rows'] . ' rows) at ' . format_dt(gmdate('Y-m-d H:i:s')),
            ]);

            if (function_exists('audit')) {
                audit('create_backup', 'system', null, [
                    'filename' => $result['filename'],
                    'size'     => $result['size_human'],
                    'tables'   => $result['tables'],
                    'rows'     => $result['rows'],
                    'files'    => $result['files_included'],
                    'purged'   => $purged,
                ]);
            }

            $msg = "Backup created successfully: {$result['filename']} ({$result['size_human']}, {$result['tables']} tables, {$result['rows']} rows, {$result['files_included']} files).";
            if ($purged > 0) {
                $msg .= " Purged {$purged} expired archive(s).";
            }
            flash('success', $msg);
        } catch (Throwable $e) {
            flash('danger', 'Backup failed: ' . $e->getMessage());
        }

        redirect(url('settings', ['tab' => 'backup']));
    }

    public static function downloadBackup(): void
    {
        self::requireRoles(['Super Admin']);

        $filename = (string)($_GET['file'] ?? '');
        $path     = \App\Services\BackupService::resolveArchivePath($filename);

        if ($path === null) {
            flash('danger', 'Requested backup archive was not found.');
            redirect(url('settings', ['tab' => 'backup']));
            return;
        }

        if (function_exists('audit')) {
            audit('download_backup', 'system', null, ['filename' => basename($path)]);
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        readfile($path);
        exit;
    }

    public static function deleteBackup(): void
    {
        self::requireRoles(['Super Admin']);

        $filename = (string)($_POST['file'] ?? '');
        if (\App\Services\BackupService::deleteBackup($filename)) {
            if (function_exists('audit')) {
                audit('delete_backup', 'system', null, ['filename' => basename($filename)]);
            }
            flash('success', 'Backup archive deleted: ' . basename($filename));
        } else {
            flash('danger', 'Unable to delete backup archive.');
        }

        redirect(url('settings', ['tab' => 'backup']));
    }

    public static function createApiKey(): void
    {
        self::requireRoles(['Super Admin']);
        $pdo = self::db();

        $name       = trim((string)($_POST['name'] ?? ''));
        $roleId     = (int)($_POST['role_id'] ?? 0);
        $scopes     = is_array($_POST['scopes'] ?? null) ? $_POST['scopes'] : [];
        $rateLimit  = (int)($_POST['rate_limit_per_min'] ?? 120);
        $allowedIps = trim((string)($_POST['allowed_ips'] ?? ''));
        $expiresAt  = trim((string)($_POST['expires_at'] ?? ''));

        try {
            $created = \App\Api\ApiKeyService::createKey(
                $pdo,
                $name,
                $roleId,
                $scopes,
                $rateLimit,
                $allowedIps,
                $expiresAt,
                self::userId()
            );

            $_SESSION['new_api_plain_key'] = $created['plain_key'];
            $_SESSION['new_api_key_name']  = $name;

            if (function_exists('audit')) {
                audit('create_api_key', 'system', $created['id'], ['name' => $name, 'role_id' => $roleId]);
            }

            flash('success', "API key '{$name}' generated. Copy the secret token below now—it will not be shown again.");
        } catch (Throwable $e) {
            flash('danger', 'Failed to create API key: ' . $e->getMessage());
        }

        redirect(url('settings', ['tab' => 'api']));
    }

    public static function toggleApiKey(): void
    {
        self::requireRoles(['Super Admin']);
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            \App\Api\ApiKeyService::toggleKey(self::db(), $id);
            if (function_exists('audit')) {
                audit('toggle_api_key', 'system', $id, []);
            }
            flash('success', 'API key status updated.');
        }
        redirect(url('settings', ['tab' => 'api']));
    }

    public static function updateApiKey(): void
    {
        self::requireRoles(['Super Admin']);
        $id         = (int)($_POST['id'] ?? 0);
        $roleId     = (int)($_POST['role_id'] ?? 0);
        $scopes     = is_array($_POST['scopes'] ?? null) ? $_POST['scopes'] : [];
        $rateLimit  = (int)($_POST['rate_limit_per_min'] ?? 120);
        $allowedIps = trim((string)($_POST['allowed_ips'] ?? ''));

        if ($id > 0 && $roleId > 0) {
            \App\Api\ApiKeyService::updateKeyAccess(self::db(), $id, $roleId, $scopes, $rateLimit, $allowedIps);
            if (function_exists('audit')) {
                audit('update_api_key', 'system', $id, ['role_id' => $roleId, 'scopes' => $scopes]);
            }
            flash('success', 'API key RBAC role, scopes, and rate limit updated.');
        }
        redirect(url('settings', ['tab' => 'api']));
    }

    public static function deleteApiKey(): void
    {
        self::requireRoles(['Super Admin']);
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            \App\Api\ApiKeyService::deleteKey(self::db(), $id);
            if (function_exists('audit')) {
                audit('delete_api_key', 'system', $id, []);
            }
            flash('success', 'API key permanently deleted. Historical telemetry logs remain preserved for audit compliance.');
        }
        redirect(url('settings', ['tab' => 'api']));
    }

    public static function exportApiLogsCsv(): void
    {
        self::requireRoles(['Super Admin']);
        $rows = \App\Api\ApiKeyService::exportAllLogs(self::db());

        if (function_exists('audit')) {
            audit('export_api_logs_csv', 'system', null, ['rows' => count($rows)]);
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="api_telemetry_logs_' . date('Y-m-d_His') . '.csv"');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'Log ID',
            'Timestamp (UTC)',
            'API Key Name',
            'Key Prefix',
            'Key ID',
            'HTTP Method',
            'Endpoint',
            'Status Code',
            'Client IP',
            'Duration (ms)',
            'User Agent',
        ]);

        foreach ($rows as $r) {
            $keyLabel = !empty($r['key_name'])
                ? (string)$r['key_name']
                : (!empty($r['api_key_id']) ? 'Deleted Key (#' . (int)$r['api_key_id'] . ')' : 'Unauthenticated');

            fputcsv($out, [
                $r['id'],
                $r['created_at'],
                $keyLabel,
                $r['key_prefix'] ?? '',
                $r['api_key_id'] ?? '',
                $r['method'],
                $r['endpoint'],
                $r['status_code'],
                $r['ip_address'] ?? '',
                $r['duration_ms'] ?? 0,
                $r['user_agent'] ?? '',
            ]);
        }

        fclose($out);
        exit;
    }

    public static function clearApiLogs(): void
    {
        self::requireRoles(['Super Admin']);
        $days    = max(0, (int)($_POST['older_than_days'] ?? 0));
        $deleted = \App\Api\ApiKeyService::clearLogs(self::db(), $days);

        if (function_exists('audit')) {
            audit('clear_api_logs', 'system', null, ['older_than_days' => $days, 'deleted_rows' => $deleted]);
        }

        $msg = $days > 0
            ? "Pruned {$deleted} API telemetry log(s) older than {$days} day(s)."
            : "Cleared all {$deleted} API telemetry log(s).";
        flash('success', $msg);
        redirect(url('settings', ['tab' => 'api']));
    }

    public static function restoreBackup(): void
    {
        self::requireRoles(['Super Admin']);

        $restoreUploads = !empty($_POST['restore_uploads']);
        $archiveFile    = trim((string)($_POST['file'] ?? ''));

        try {
            if ($archiveFile !== '') {
                $path = \App\Services\BackupService::resolveArchivePath($archiveFile);
                if ($path === null) {
                    throw new \RuntimeException('Selected backup archive was not found.');
                }
                $res         = \App\Services\BackupService::restoreFromSource($path, basename($path), $restoreUploads);
                $sourceLabel = basename($path);
            } elseif (isset($_FILES['backup_file']) && ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = $_FILES['backup_file'];
                if (($up['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    throw new \RuntimeException('File upload failed with error code ' . (int)$up['error'] . '. Check PHP upload_max_filesize / post_max_size.');
                }
                $sourceLabel = basename((string)($up['name'] ?? 'upload.tar.gz'));
                $res         = \App\Services\BackupService::restoreFromSource((string)$up['tmp_name'], $sourceLabel, $restoreUploads);
            } else {
                throw new \RuntimeException('Please select a stored archive or upload a .tar.gz / .sql backup file.');
            }

            if (function_exists('audit')) {
                audit('restore_backup', 'system', null, [
                    'source'        => $sourceLabel,
                    'safety_backup' => $res['safety_backup'],
                    'statements'    => $res['statements_executed'],
                    'files'         => $res['files_restored'],
                ]);
            }

            flash(
                'success',
                "Database restored from {$sourceLabel} ({$res['statements_executed']} SQL statements executed, {$res['files_restored']} media files restored). Auto-safety backup saved as {$res['safety_backup']}."
            );
        } catch (Throwable $e) {
            flash('danger', 'Restore failed: ' . $e->getMessage());
        }

        redirect(url('settings', ['tab' => 'backup']));
    }
}
