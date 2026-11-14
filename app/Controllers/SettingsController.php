<?php

declare(strict_types=1);

namespace App\Controllers;

use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * SettingsController
 *
 * Manages global system configuration, white-label branding, login screen customization,
 * selectable base currency & dynamic exchange rates, Allocation Form styling/templates,
 * Offboarding Clearance Certificate customization, and outgoing SMTP mail dispatch.
 */
final class SettingsController extends BaseController
{
    public const DEFAULT_CLEARANCE_STATEMENT = 'This document certifies that the aforementioned employee has surrendered all assigned corporate IT equipment, mobile devices, computing hardware, and accessories listed below. The equipment has been physically verified and logged into company inventory.';

    private const DEFAULT_RATES = [
        'USD' => 1.00,
        'BDT' => 120.00,
        'INR' => 86.50,
    ];

    public static function getBaseCurrency(): string
    {
        $base = strtoupper(trim((string)setting('base_currency', 'USD')));
        return $base !== '' ? $base : 'USD';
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
            'app_name'                     => 'NSG IT Assets',
            'app_logo'                     => '',
            'sidebar_bg'                   => '#1e293b',
            'sidebar_text'                 => '#e2e8f0',
            'sidebar_active'               => '#0284c7',
            'smtp_host'                    => 'smtp.gmail.com',
            'smtp_port'                    => '587',
            'smtp_encryption'              => 'tls',
            'smtp_username'                => '',
            'smtp_password'                => '',
            'smtp_from_email'              => 'it-alerts@noorstaffing.com',
            'smtp_from_name'               => 'NSG Asset Desk',
            'login_headline'               => 'Enterprise Asset Intelligence',
            'login_subtitle'               => 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.',
            'login_footer'                 => 'Authorized Personnel Only. All activities are monitored and audited.',
            'base_currency'                => 'USD',
            'currency_rates'               => json_encode(self::DEFAULT_RATES),
            'allocation_heading_color'     => '#365F91',
            'allocation_label_bg'          => '#E7E6E6',
            'allocation_logo_height'       => '56',
            'allocation_logo_width'        => '190',
            'allocation_default_issuer'    => '',
            'allocation_footer_note'       => '',
            'allocation_form_declaration'  => \App\AllocationFormService::DEFAULT_DECLARATION,
            'allocation_email_subject'     => \App\AllocationFormService::DEFAULT_EMAIL_SUBJECT,
            'allocation_email_body'        => \App\AllocationFormService::DEFAULT_EMAIL_BODY,
            'clearance_show_logo'          => '1',
            'clearance_logo_height'        => '56',
            'clearance_company_header'     => 'NOOR STAFFING GROUP',
            'clearance_cert_title'         => 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE',
            'clearance_accent_color'       => '#1e293b',
            'clearance_table_header_bg'    => '#f1f5f9',
            'clearance_statement'          => self::DEFAULT_CLEARANCE_STATEMENT,
            'clearance_left_sig_label'     => 'IT Administrator Signature',
            'clearance_right_sig_label'    => 'Employee Signature',
            'clearance_footer_note'        => 'This certificate confirms full hardware clearance upon separation or role transition.',
            'app_timezone'                 => 'Asia/Dhaka',
            'app_date_format'              => 'Y-m-d',
            'app_time_format'              => 'h:i:s A',
            'default_label_style'          => 'hybrid',
            'label_footer_text'            => 'Property of Noor Staffing Group',
            'sso_google_enabled'           => '1',
            'sso_google_client_id'         => '',
            'sso_google_client_secret'     => '',
            'sso_microsoft_enabled'        => '1',
            'sso_ms_client_id'             => '',
            'sso_ms_client_secret'         => '',
            'sso_ms_tenant_id'             => 'common',
        ];

        $ins = $pdo->prepare("INSERT IGNORE INTO system_settings (`key`, `value`) VALUES (?, ?)");
        foreach ($defaults as $k => $v) {
            $ins->execute([$k, $v]);
        }

        $settings      = $pdo->query("SELECT `key`, `value` FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
        $baseCurrency  = self::getBaseCurrency();
        $currencyRates = self::getCurrencyRates();

        \App\Router::layout('System & Appearance Settings', function () use ($settings, $baseCurrency, $currencyRates) { ?>
            <div class="row g-4">
                <div class="col-12 col-lg-7">

                    <!-- 1. Branding & Theme -->
                    <form method="post" action="<?= url('settings-save') ?>" enctype="multipart/form-data" id="brandingSection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="branding">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <h6 class="mb-0 fw-bold">Branding &amp; Sidebar Theme</h6>
                                <button type="submit" class="btn btn-sm btn-primary px-3">
                                    <i class="bi bi-check2 me-1"></i> Save Branding
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Application Title</label>
                                    <input class="form-control" name="app_name" value="<?= e($settings['app_name'] ?? 'NSG IT Assets') ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Login Page Headline</label>
                                    <input class="form-control" name="login_headline" value="<?= e($settings['login_headline'] ?? 'Enterprise Asset Intelligence') ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Login Page Subtitle / Description</label>
                                    <textarea class="form-control" name="login_subtitle" rows="2"><?= e($settings['login_subtitle'] ?? 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.') ?></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Login Security Footer Note</label>
                                    <input class="form-control" name="login_footer" value="<?= e($settings['login_footer'] ?? 'Authorized Personnel Only. All activities are monitored and audited.') ?>">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Current Logo</label>
                                    <div class="d-flex flex-wrap align-items-center gap-3">
                                        <?php
                                        $logoVal      = $settings['app_logo'] ?? '';
                                        $logoDiskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($logoVal, '/\\');
                                        if (!empty($logoVal) && file_exists($logoDiskPath)):
                                        ?>
                                            <div class="p-2 border rounded bg-light">
                                                <img src="<?= e(ltrim($logoVal, '/')) ?>" alt="Logo" style="max-height: 48px; max-width: 160px; object-fit: contain;">
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="remove_logo" id="rmLogo" value="1">
                                                <label class="form-check-label text-danger" for="rmLogo">Remove logo</label>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-secondary small">No logo uploaded. Defaulting to system icon.</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Upload New Logo (PNG, SVG, JPG, WebP)</label>
                                    <input class="form-control" type="file" name="app_logo" accept="image/*">
                                </div>

                                <div class="row g-3 pt-2">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label fw-semibold">Sidebar Background</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_bg" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['sidebar_bg'] ?? '#1e293b')) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label fw-semibold">Text &amp; Icon Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_text" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['sidebar_text'] ?? '#e2e8f0')) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label fw-semibold">Active Link Highlight</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_active" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['sidebar_active'] ?? '#0284c7')) ?>" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-3 pt-3 border-top text-end">
                                    <button type="submit" class="btn btn-primary px-4">Save Branding &amp; Theme</button>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- 1B. Date, Time & Timezone Configuration -->
                    <form method="post" action="<?= url('settings-save') ?>" id="datetimeSection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="datetime">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">Date, Time &amp; Timezone</h6>
                                    <small class="text-secondary">Configure the display timezone and date/time formatting used across logs, reports, and certificates.</small>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary px-3">
                                    <i class="bi bi-check2 me-1"></i> Save Date &amp; Timezone
                                </button>
                            </div>
                            <div class="card-body">
                                <?php
                                $curTz       = $settings['app_timezone'] ?? 'UTC';
                                $curDateFmt  = $settings['app_date_format'] ?? 'Y-m-d';
                                $curTimeFmt  = $settings['app_time_format'] ?? 'H:i:s';
                                $commonZones = [
                                    'UTC'                 => 'UTC (Coordinated Universal Time)',
                                    'Asia/Dhaka'          => 'Asia/Dhaka (Bangladesh, UTC+06:00)',
                                    'America/New_York'    => 'America/New_York (Eastern Time)',
                                    'America/Chicago'     => 'America/Chicago (Central Time)',
                                    'America/Los_Angeles' => 'America/Los_Angeles (Pacific Time)',
                                    'Asia/Manila'         => 'Asia/Manila (Philippines, UTC+08:00)',
                                    'Asia/Kolkata'        => 'Asia/Kolkata (India, UTC+05:30)',
                                    'Asia/Dubai'          => 'Asia/Dubai (UAE, UTC+04:00)',
                                    'Europe/London'       => 'Europe/London (UK)',
                                    'Europe/Berlin'       => 'Europe/Berlin (Central Europe)',
                                    'Asia/Singapore'      => 'Asia/Singapore (UTC+08:00)',
                                    'Australia/Sydney'    => 'Australia/Sydney',
                                ];
                                ?>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">System Timezone</label>
                                    <select class="form-select" name="app_timezone">
                                        <optgroup label="Common Regional Timezones">
                                            <?php foreach ($commonZones as $tzId => $tzDesc): ?>
                                                <option value="<?= e($tzId) ?>" <?= $curTz === $tzId ? 'selected' : '' ?>><?= e($tzDesc) ?></option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                        <optgroup label="All IANA Timezones">
                                            <?php foreach (timezone_identifiers_list() as $tzId): ?>
                                                <?php if (!isset($commonZones[$tzId])): ?>
                                                    <option value="<?= e($tzId) ?>" <?= $curTz === $tzId ? 'selected' : '' ?>><?= e($tzId) ?></option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    </select>
                                </div>

                                <div class="row g-3 mb-2">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Date Format</label>
                                        <select class="form-select" name="app_date_format">
                                            <option value="Y-m-d" <?= $curDateFmt === 'Y-m-d' ? 'selected' : '' ?>>YYYY-MM-DD (e.g. <?= date('Y-m-d') ?>)</option>
                                            <option value="d M Y" <?= $curDateFmt === 'd M Y' ? 'selected' : '' ?>>DD Mon YYYY (e.g. <?= date('d M Y') ?>)</option>
                                            <option value="M d, Y" <?= $curDateFmt === 'M d, Y' ? 'selected' : '' ?>>Mon DD, YYYY (e.g. <?= date('M d, Y') ?>)</option>
                                            <option value="d/m/Y" <?= $curDateFmt === 'd/m/Y' ? 'selected' : '' ?>>DD/MM/YYYY (e.g. <?= date('d/m/Y') ?>)</option>
                                            <option value="m/d/Y" <?= $curDateFmt === 'm/d/Y' ? 'selected' : '' ?>>MM/DD/YYYY (e.g. <?= date('m/d/Y') ?>)</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Time Format</label>
                                        <select class="form-select" name="app_time_format">
                                            <option value="H:i:s" <?= $curTimeFmt === 'H:i:s' ? 'selected' : '' ?>>24-Hour with Seconds (<?= date('H:i:s') ?>)</option>
                                            <option value="H:i" <?= $curTimeFmt === 'H:i' ? 'selected' : '' ?>>24-Hour Short (<?= date('H:i') ?>)</option>
                                            <option value="h:i:s A" <?= $curTimeFmt === 'h:i:s A' ? 'selected' : '' ?>>12-Hour AM/PM with Seconds (<?= date('h:i:s A') ?>)</option>
                                            <option value="h:i A" <?= $curTimeFmt === 'h:i A' ? 'selected' : '' ?>>12-Hour AM/PM Short (<?= date('h:i A') ?>)</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="alert alert-light border small mb-0 mt-3">
                                    <i class="bi bi-clock me-1 text-primary"></i>
                                    <strong>Current Active Preview:</strong> <?= e(format_dt(gmdate('Y-m-d H:i:s'))) ?> (<?= e(app_timezone()) ?>)
                                </div>
                            </div>
                        </div>
                    </form>



                    <!-- 2. Base Currency & Multi-Currency Conversion Rate Manager -->
                    <form method="post" action="<?= url('settings-save') ?>" id="currencySection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="currency">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">Base Currency &amp; Exchange Rates</h6>
                                    <small class="text-secondary">Select your primary accounting Base Currency and define rates relative to <strong>1 <span class="base-curr-label"><?= e($baseCurrency) ?></span></strong>.</small>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <label class="small fw-semibold text-nowrap mb-0" for="baseCurrencySelect">Base:</label>
                                    <select class="form-select form-select-sm font-monospace fw-bold" name="base_currency" id="baseCurrencySelect" onchange="handleBaseCurrencyChange(this.value)" style="width: 92px;">
                                        <?php foreach (array_keys($currencyRates) as $iso): ?>
                                            <option value="<?= e($iso) ?>" <?= $iso === $baseCurrency ? 'selected' : '' ?>><?= e($iso) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="addCurrencyRow()">
                                        <i class="bi bi-plus-lg me-1"></i> Add
                                    </button>
                                    <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                                        <i class="bi bi-check2 me-1"></i> Save Rates
                                    </button>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 30%;">Code (ISO)</th>
                                                <th style="width: 55%;">Rate (1 <span class="base-curr-label"><?= e($baseCurrency) ?></span> = ?)</th>
                                                <th style="width: 15%;" class="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="currencyTableBody">
                                            <?php foreach ($currencyRates as $isoCode => $rateVal): ?>
                                                <?php $isBase = ($isoCode === $baseCurrency); ?>
                                                <tr data-iso="<?= e($isoCode) ?>">
                                                    <td>
                                                        <input type="text"
                                                            class="form-control form-control-sm font-monospace text-uppercase currency-code-input <?= $isBase ? 'fw-bold bg-light' : '' ?>"
                                                            name="currency_codes[]"
                                                            value="<?= e($isoCode) ?>"
                                                            maxlength="5"
                                                            placeholder="e.g. BDT"
                                                            oninput="syncBaseCurrencyOptions()"
                                                            <?= $isBase ? 'readonly' : 'required' ?>>
                                                    </td>
                                                    <td>
                                                        <div class="input-group input-group-sm">
                                                            <span class="input-group-text">1 <span class="base-curr-label mx-1"><?= e($baseCurrency) ?></span> =</span>
                                                            <input type="number"
                                                                step="0.0001"
                                                                min="0.0001"
                                                                class="form-control currency-rate-input <?= $isBase ? 'bg-light' : '' ?>"
                                                                name="currency_rates[]"
                                                                value="<?= $isBase ? '1.00' : e((string)$rateVal) ?>"
                                                                <?= $isBase ? 'readonly' : 'required' ?>>
                                                            <?php if ($isBase): ?>
                                                                <span class="input-group-text base-tag">Base</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td class="text-end action-cell">
                                                        <?php if ($isBase): ?>
                                                            <span class="badge text-bg-primary">Base</span>
                                                        <?php else: ?>
                                                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- 3. IT Equipment Allocation Form Design, Signatory & Email Templates -->
                    <form method="post" action="<?= url('settings-save') ?>" id="allocationTemplateSection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="allocation">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">IT Equipment Allocation Form Design &amp; Email Template</h6>
                                    <small class="text-secondary">Customize PDF colors, logo dimensions, default "Assigned By" signatory, declaration text, and outgoing email.</small>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary px-3">
                                    <i class="bi bi-check2 me-1"></i> Save Allocation Template
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">PDF Title &amp; Section Heading Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="allocation_heading_color" value="<?= e($settings['allocation_heading_color'] ?? '#365F91') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['allocation_heading_color'] ?? '#365F91')) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Table Label Cell Background Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="allocation_label_bg" value="<?= e($settings['allocation_label_bg'] ?? '#E7E6E6') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['allocation_label_bg'] ?? '#E7E6E6')) ?>" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-6 col-md-3">
                                        <label class="form-label fw-semibold">Logo Height (px)</label>
                                        <input type="number" min="24" max="140" class="form-control" name="allocation_logo_height" value="<?= e($settings['allocation_logo_height'] ?? '56') ?>" required>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label fw-semibold">Logo Width (px)</label>
                                        <input type="number" min="60" max="320" class="form-control" name="allocation_logo_width" value="<?= e($settings['allocation_logo_width'] ?? '190') ?>" required>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Default "Assigned By" Signatory</label>
                                        <input class="form-control" name="allocation_default_issuer" value="<?= e($settings['allocation_default_issuer'] ?? '') ?>" placeholder="Leave blank for manual signature, or enter name">
                                        <div class="form-text">Auto-fills the "Assigned By" signature line (can also be edited per form).</div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Form Declaration Text</label>
                                    <textarea class="form-control" name="allocation_form_declaration" rows="4"><?= e($settings['allocation_form_declaration'] ?? \App\AllocationFormService::DEFAULT_DECLARATION) ?></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Optional PDF Footer Note</label>
                                    <input class="form-control" name="allocation_footer_note" value="<?= e($settings['allocation_footer_note'] ?? '') ?>" placeholder="e.g. Noor Staffing Group — Internal IT Asset Control Document">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Email Subject</label>
                                    <input class="form-control" name="allocation_email_subject" value="<?= e($settings['allocation_email_subject'] ?? \App\AllocationFormService::DEFAULT_EMAIL_SUBJECT) ?>">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label fw-semibold">Email Body</label>
                                    <textarea class="form-control font-monospace small" name="allocation_email_body" rows="5"><?= e($settings['allocation_email_body'] ?? \App\AllocationFormService::DEFAULT_EMAIL_BODY) ?></textarea>
                                    <div class="form-text">Available placeholders: <code>{{employee_name}}</code>, <code>{{asset_summary}}</code>, <code>{{sign_url}}</code>, <code>{{date}}</code>, <code>{{company_name}}</code></div>
                                </div>

                                <div class="mt-3 pt-3 border-top text-end">
                                    <button type="submit" class="btn btn-primary px-4">Save Allocation Template</button>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- 4. Offboarding IT Clearance Certificate Customization -->
                    <form method="post" action="<?= url('settings-save') ?>" id="clearanceTemplateSection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="clearance">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">Offboarding IT Clearance Certificate Design</h6>
                                    <small class="text-secondary">Customize company logo display, certificate title, colors, legal statement, and signature labels.</small>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary px-3">
                                    <i class="bi bi-check2 me-1"></i> Save Certificate Design
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 mb-3 align-items-center">
                                    <div class="col-12 col-md-6">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" id="clearanceShowLogo" name="clearance_show_logo" value="1" <?= ($settings['clearance_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>>
                                            <label class="form-check-label fw-semibold" for="clearanceShowLogo">Display Company Logo on Certificate</label>
                                        </div>
                                        <div class="form-text">Uses the uploaded logo from Branding &amp; Theme above.</div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Certificate Logo Height (px)</label>
                                        <input type="number" min="24" max="140" class="form-control" name="clearance_logo_height" value="<?= e($settings['clearance_logo_height'] ?? '56') ?>" required>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Organization Header Name</label>
                                        <input class="form-control" name="clearance_company_header" value="<?= e($settings['clearance_company_header'] ?? 'NOOR STAFFING GROUP') ?>" required>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Certificate Subtitle / Document Title</label>
                                        <input class="form-control" name="clearance_cert_title" value="<?= e($settings['clearance_cert_title'] ?? 'IT ASSET CLEARANCE & HANDOVER CERTIFICATE') ?>" required>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Border &amp; Primary Heading Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="clearance_accent_color" value="<?= e($settings['clearance_accent_color'] ?? '#1e293b') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['clearance_accent_color'] ?? '#1e293b')) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Table Header Background Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="clearance_table_header_bg" value="<?= e($settings['clearance_table_header_bg'] ?? '#f1f5f9') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['clearance_table_header_bg'] ?? '#f1f5f9')) ?>" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Certification &amp; Handover Statement</label>
                                    <textarea class="form-control" name="clearance_statement" rows="3" required><?= e($settings['clearance_statement'] ?? self::DEFAULT_CLEARANCE_STATEMENT) ?></textarea>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Left Signatory Label</label>
                                        <input class="form-control" name="clearance_left_sig_label" value="<?= e($settings['clearance_left_sig_label'] ?? 'IT Administrator Signature') ?>" required>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Right Signatory Label</label>
                                        <input class="form-control" name="clearance_right_sig_label" value="<?= e($settings['clearance_right_sig_label'] ?? 'Employee Signature') ?>" required>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label fw-semibold">Optional Certificate Footer Note</label>
                                    <input class="form-control" name="clearance_footer_note" value="<?= e($settings['clearance_footer_note'] ?? '') ?>" placeholder="e.g. Official HR & IT Offboarding Record">
                                </div>

                                <div class="mt-3 pt-3 border-top text-end">
                                    <button type="submit" class="btn btn-primary px-4">Save Certificate Design</button>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- 4B. Default Asset & Product Label Style -->
                    <form method="post" action="<?= url('settings-save') ?>" id="labelStyleSection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="labels">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">Label &amp; Sticker Style Defaults</h6>
                                    <small class="text-secondary">Choose the default sticker template used when printing asset tags or custom product labels.</small>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary px-3">
                                    <i class="bi bi-check2 me-1"></i> Save Label Style
                                </button>
                            </div>
                            <div class="card-body">
                                <?php $curStyle = $settings['default_label_style'] ?? 'hybrid'; ?>
                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Default Sticker Template</label>
                                        <select class="form-select" name="default_label_style">
                                            <option value="classic" <?= $curStyle === 'classic' ? 'selected' : '' ?>>1. Classic Enterprise Header (Tag + Barcode + QR)</option>
                                            <option value="hybrid" <?= $curStyle === 'hybrid' ? 'selected' : '' ?>>2. Dual Hybrid Tag (Bold Header + Left QR + Bottom Barcode)</option>
                                            <option value="square_qr" <?= $curStyle === 'square_qr' ? 'selected' : '' ?>>3. Square QR Property Tag (Centered QR + Property Of)</option>
                                            <option value="industrial" <?= $curStyle === 'industrial' ? 'selected' : '' ?>>4. Industrial High-Contrast (Black Banner + Barcode + Do Not Remove)</option>
                                            <option value="minimal_logo" <?= $curStyle === 'minimal_logo' ? 'selected' : '' ?>>5. Minimal Logo + QR (Company Logo Left + QR Right)</option>
                                            <option value="double_border" <?= $curStyle === 'double_border' ? 'selected' : '' ?>>6. Double-Border Spec Card (Framed Item / Date / Division + QR)</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">Default Footer / Warning Text</label>
                                        <input class="form-control" name="label_footer_text" value="<?= e($settings['label_footer_text'] ?? 'Property of Noor Staffing Group') ?>" placeholder="e.g. Property of NSG — Do not remove">
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 border-top">
                                    <span class="small text-secondary">Need to print stickers for non-asset products, cables, or boxes?</span>
                                    <a href="<?= url('custom-labels') ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-upc-scan me-1"></i> Open Custom Product Label Studio
                                    </a>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- 5. Outgoing SMTP Configuration -->
                    <form method="post" action="<?= url('settings-save') ?>" id="smtpSection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="smtp">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <h6 class="mb-0 fw-bold">Outgoing SMTP Mail Configuration</h6>
                                <button type="submit" class="btn btn-sm btn-primary px-3">
                                    <i class="bi bi-check2 me-1"></i> Save SMTP
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-8">
                                        <label class="form-label fw-semibold">SMTP Host</label>
                                        <input class="form-control font-monospace" name="smtp_host" value="<?= e($settings['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com" required>
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label fw-semibold">Port</label>
                                        <input class="form-control font-monospace" type="number" name="smtp_port" value="<?= e($settings['smtp_port'] ?? '587') ?>" placeholder="587" required>
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">SMTP Username</label>
                                        <input class="form-control" name="smtp_username" value="<?= e($settings['smtp_username'] ?? '') ?>" placeholder="user@gmail.com">
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label fw-semibold">SMTP Password / App Password</label>
                                        <input class="form-control" type="password" name="smtp_password" value="" placeholder="Leave blank to keep existing password">
                                    </div>
                                </div>
                                <div class="row g-3 mb-2">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label fw-semibold">Encryption</label>
                                        <select class="form-select" name="smtp_encryption">
                                            <option value="tls" <?= ($settings['smtp_encryption'] ?? '') === 'tls' ? 'selected' : '' ?>>TLS (Port 587)</option>
                                            <option value="ssl" <?= ($settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                                            <option value="none" <?= ($settings['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None (Port 25)</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label fw-semibold">From Email Address</label>
                                        <input class="form-control" type="email" name="smtp_from_email" value="<?= e($settings['smtp_from_email'] ?? '') ?>" placeholder="alerts@noorstaffing.com" required>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label fw-semibold">From Display Name</label>
                                        <input class="form-control" name="smtp_from_name" value="<?= e($settings['smtp_from_name'] ?? '') ?>" placeholder="NSG Asset Management">
                                    </div>
                                </div>

                                <div class="mt-3 pt-3 border-top text-end">
                                    <button type="submit" class="btn btn-primary px-4">Save SMTP Configuration</button>
                                </div>
                            </div>
                        </div>
                    </form>
                    <!-- 6. Google & Microsoft OAuth Sign-In -->
                    <form method="post" action="<?= url('settings-save') ?>" id="ssoSection">
                        <?= csrf_field() ?>
                        <input type="hidden" name="section" value="sso">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">Google &amp; Microsoft Account Sign-In</h6>
                                    <small class="text-secondary">Allow pre-approved users (personal or Workspace/M365 emails) to sign in with Google or Microsoft.</small>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary px-3">
                                    <i class="bi bi-check2 me-1"></i> Save SSO Settings
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info small mb-4">
                                    <i class="bi bi-info-circle me-1"></i>
                                    <strong>Admin Allowlist Enforced:</strong> Even when enabled, only email addresses explicitly registered and marked <strong>Active</strong> by a Super Admin under <a href="<?= url('users') ?>" class="fw-bold">Users &amp; Roles</a> can log in.
                                </div>

                                <!-- Google OAuth -->
                                <div class="border rounded p-3 mb-3 bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-bold"><i class="bi bi-google text-danger me-1"></i> Sign in with Google (Personal Gmail &amp; Workspace)</span>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="sso_google_enabled" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="swSsoGoogle" name="sso_google_enabled" value="1" <?= ($settings['sso_google_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-semibold" for="swSsoGoogle">Enabled</label>
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-12 col-md-6">
                                            <label class="form-label small mb-1">Google Client ID</label>
                                            <input class="form-control form-control-sm font-monospace" name="sso_google_client_id" value="<?= e($settings['sso_google_client_id'] ?? '') ?>" placeholder="xxxx.apps.googleusercontent.com">
                                        </div>
                                        <div class="col-12 col-md-6">
                                            <label class="form-label small mb-1">Google Client Secret</label>
                                            <input type="password" class="form-control form-control-sm font-monospace" name="sso_google_client_secret" value="<?= e($settings['sso_google_client_secret'] ?? '') ?>" placeholder="GOCSPX-...">
                                        </div>
                                    </div>
                                    <div class="small text-secondary">
                                        Authorized Redirect URI: <code class="user-select-all"><?= e(\App\OAuthService::getRedirectUri('google')) ?></code>
                                    </div>
                                </div>

                                <!-- Microsoft OAuth -->
                                <div class="border rounded p-3 bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-bold"><i class="bi bi-microsoft text-primary me-1"></i> Sign in with Microsoft (Personal Outlook/Hotmail &amp; M365)</span>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="sso_microsoft_enabled" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="swSsoMs" name="sso_microsoft_enabled" value="1" <?= ($settings['sso_microsoft_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                                            <label class="form-check-label small fw-semibold" for="swSsoMs">Enabled</label>
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-12 col-md-4">
                                            <label class="form-label small mb-1">Application (Client) ID</label>
                                            <input class="form-control form-control-sm font-monospace" name="sso_ms_client_id" value="<?= e($settings['sso_ms_client_id'] ?? '') ?>" placeholder="00000000-0000-...">
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <label class="form-label small mb-1">Client Secret Value</label>
                                            <input type="password" class="form-control form-control-sm font-monospace" name="sso_ms_client_secret" value="<?= e($settings['sso_ms_client_secret'] ?? '') ?>" placeholder="Secret value">
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <label class="form-label small mb-1">Tenant Mode</label>
                                            <input class="form-control form-control-sm font-monospace" name="sso_ms_tenant_id" value="<?= e($settings['sso_ms_tenant_id'] ?? 'common') ?>" placeholder="common">
                                        </div>
                                    </div>
                                    <div class="small text-secondary">
                                        Use <code>common</code> for both personal Outlook/Hotmail and M365 accounts. Redirect URI: <code class="user-select-all"><?= e(\App\OAuthService::getRedirectUri('microsoft')) ?></code>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Right Column: Quick Jump & Live SMTP Dispatch Test -->
                <div class="col-12 col-lg-5">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white py-3">
                            <h6 class="mb-0 fw-bold">Quick Section Jump</h6>
                        </div>
                        <div class="list-group list-group-flush small">
                            <a href="#datetimeSection" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-clock me-2 text-primary"></i> Date, Time &amp; Timezone</span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </a>
                            <a href="#brandingSection" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-palette me-2 text-primary"></i> Branding &amp; Sidebar Theme</span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </a>
                            <a href="#currencySection" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-currency-exchange me-2 text-success"></i> Base Currency &amp; Exchange Rates</span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </a>
                            <a href="#allocationTemplateSection" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-file-earmark-check me-2 text-info"></i> IT Equipment Allocation Form</span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </a>
                            <a href="#clearanceTemplateSection" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-award me-2 text-warning"></i> Offboarding Clearance Certificate</span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </a>
                            <a href="#smtpSection" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-envelope-at me-2 text-danger"></i> Outgoing SMTP Mail Server</span>
                                <i class="bi bi-chevron-right text-secondary"></i>
                            </a>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-3">
                            <h6 class="mb-0 fw-bold">Send Live Test Email</h6>
                        </div>
                        <div class="card-body">
                            <p class="small text-secondary">
                                Tests connection and delivers an email directly to your inbox using PHPMailer.
                            </p>
                            <form method="post" action="<?= url('settings-test-smtp') ?>">
                                <?= csrf_field() ?>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Recipient Email for Testing</label>
                                    <input class="form-control" type="email" name="test_recipient" placeholder="you@domain.com" required>
                                </div>
                                <button type="submit" class="btn btn-outline-primary w-100">
                                    <i class="bi bi-send me-1"></i> Send Real Test Email
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                function addCurrencyRow() {
                    const base = document.getElementById('baseCurrencySelect').value || 'USD';
                    const tbody = document.getElementById('currencyTableBody');
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>
                            <input type="text" class="form-control form-control-sm font-monospace text-uppercase currency-code-input" name="currency_codes[]" maxlength="5" placeholder="e.g. EUR, AED" oninput="syncBaseCurrencyOptions()" required>
                        </td>
                        <td>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">1 <span class="base-curr-label mx-1">${base}</span> =</span>
                                <input type="number" step="0.0001" min="0.0001" class="form-control currency-rate-input" name="currency_rates[]" placeholder="0.00" required>
                            </div>
                        </td>
                        <td class="text-end action-cell">
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    `;
                    tbody.appendChild(tr);
                }

                function removeCurrencyRow(btn) {
                    btn.closest('tr').remove();
                    syncBaseCurrencyOptions();
                }

                function syncBaseCurrencyOptions() {
                    const select = document.getElementById('baseCurrencySelect');
                    const currentBase = select.value;
                    const codes = [];

                    document.querySelectorAll('.currency-code-input').forEach(inp => {
                        const val = inp.value.trim().toUpperCase().replace(/[^A-Z]/g, '');
                        if (val && !codes.includes(val)) {
                            codes.push(val);
                        }
                    });

                    select.innerHTML = '';
                    codes.forEach(code => {
                        const opt = document.createElement('option');
                        opt.value = code;
                        opt.textContent = code;
                        if (code === currentBase) opt.selected = true;
                        select.appendChild(opt);
                    });
                }

                function handleBaseCurrencyChange(newBase) {
                    document.querySelectorAll('.base-curr-label').forEach(el => {
                        el.textContent = newBase;
                    });

                    document.querySelectorAll('#currencyTableBody tr').forEach(tr => {
                        const codeInput = tr.querySelector('.currency-code-input');
                        const rateInput = tr.querySelector('.currency-rate-input');
                        const actionCell = tr.querySelector('.action-cell');
                        const existingTag = tr.querySelector('.base-tag');
                        const code = codeInput.value.trim().toUpperCase();

                        if (code === newBase) {
                            codeInput.readOnly = true;
                            codeInput.classList.add('fw-bold', 'bg-light');
                            rateInput.value = '1.00';
                            rateInput.readOnly = true;
                            rateInput.classList.add('bg-light');
                            if (!existingTag) {
                                const span = document.createElement('span');
                                span.className = 'input-group-text base-tag';
                                span.textContent = 'Base';
                                rateInput.parentElement.appendChild(span);
                            }
                            actionCell.innerHTML = '<span class="badge text-bg-primary">Base</span>';
                        } else {
                            codeInput.readOnly = false;
                            codeInput.classList.remove('fw-bold', 'bg-light');
                            rateInput.readOnly = false;
                            rateInput.classList.remove('bg-light');
                            if (existingTag) existingTag.remove();
                            actionCell.innerHTML = `
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCurrencyRow(this)" title="Remove Currency">
                                    <i class="bi bi-trash"></i>
                                </button>
                            `;
                        }
                    });
                }
            </script>
<?php });
    }

    public static function save(): void
    {
        self::requireRoles(['Super Admin']);
        $pdo     = self::db();
        $section = trim((string)($_POST['section'] ?? 'all'));
        $stmt    = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
        $uid     = self::userId();

        // Section 1: Branding & Theme
        if ($section === 'branding' || $section === 'all') {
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

        // Section 2: Base Currency & Exchange Rates
        if ($section === 'currency' || $section === 'all') {
            $baseCurrency = strtoupper(preg_replace('/[^A-Za-z]/', '', trim((string)($_POST['base_currency'] ?? 'USD'))));
            if ($baseCurrency === '') {
                $baseCurrency = 'USD';
            }

            $codes   = $_POST['currency_codes'] ?? [];
            $rates   = $_POST['currency_rates'] ?? [];
            $rateMap = [$baseCurrency => 1.00];

            if (is_array($codes) && is_array($rates)) {
                foreach ($codes as $idx => $rawCode) {
                    $iso     = strtoupper(preg_replace('/[^A-Za-z]/', '', trim((string)$rawCode)));
                    $rateVal = isset($rates[$idx]) && is_numeric($rates[$idx]) ? (float)$rates[$idx] : 0.0;

                    if ($iso !== '' && $iso !== $baseCurrency && $rateVal > 0) {
                        $rateMap[$iso] = $rateVal;
                    }
                }
            }

            $stmt->execute(['base_currency', $baseCurrency]);
            $stmt->execute(['currency_rates', json_encode($rateMap)]);

            if ($section === 'currency') {
                flash('success', "Currency settings saved (Base Currency: {$baseCurrency}).");
            }
        }

        // Section 3: IT Equipment Allocation Form Design & Email Template
        if ($section === 'allocation' || $section === 'all') {
            $allocKeys = [
                'allocation_heading_color',
                'allocation_label_bg',
                'allocation_logo_height',
                'allocation_logo_width',
                'allocation_default_issuer',
                'allocation_footer_note',
                'allocation_form_declaration',
                'allocation_email_subject',
                'allocation_email_body',
            ];
            foreach ($allocKeys as $k) {
                $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
            if ($section === 'allocation') {
                flash('success', 'IT Equipment Allocation Form & Email Template saved.');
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
                flash('success', 'Offboarding IT Clearance Certificate design saved.');
            }
        }

        // Section 4B: Label & Sticker Style Defaults
        if ($section === 'labels' || $section === 'all') {
            $allowedStyles = ['classic', 'hybrid', 'square_qr', 'industrial', 'minimal_logo', 'double_border'];
            $style = trim((string)($_POST['default_label_style'] ?? 'hybrid'));
            if (!in_array($style, $allowedStyles, true)) {
                $style = 'hybrid';
            }
            $stmt->execute(['default_label_style', $style]);
            $stmt->execute(['label_footer_text', trim((string)($_POST['label_footer_text'] ?? ''))]);

            if ($section === 'labels') {
                flash('success', 'Default label & sticker style saved.');
            }
        }

        // Section 5: Outgoing SMTP Configuration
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

        // Section 6: Google & Microsoft OAuth Sign-In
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

        if (function_exists('audit')) {
            audit('update_settings', 'system', 1, ['updated_by' => $uid, 'section' => $section]);
        }

        $anchorMap = [
            'branding'   => '#brandingSection',
            'currency'   => '#currencySection',
            'allocation' => '#allocationTemplateSection',
            'clearance'  => '#clearanceTemplateSection',
            'smtp'       => '#smtpSection',
        ];
        redirect(url('settings') . ($anchorMap[$section] ?? ''));
    }

    public static function sendTestMail(): void
    {
        self::requireRoles(['Super Admin']);

        $to = trim($_POST['test_recipient'] ?? '');

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Please enter a valid recipient email address.');
            redirect(url('settings'));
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
            redirect(url('settings'));
            return;
        }

        if (empty($from)) {
            $from = $user;
        }

        try {
            $mail = new PHPMailer(true);
            $mail->CharSet = 'UTF-8';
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
            $mail->Body    = "Hello,\r\n\r\n"
                . "This is a confirmed test message sent from the NSG IT Asset Management System.\r\n"
                . "Your outgoing SMTP mail configuration is fully functional!\r\n\r\n"
                . "Host: {$host}:{$port}\r\n"
                . "Timestamp: " . date('Y-m-d H:i:s') . " UTC\r\n";

            $mail->send();
            flash('success', "Test email sent successfully to {$to}! Check your inbox and spam folder.");
        } catch (Throwable $e) {
            flash('danger', 'SMTP Error: ' . $e->getMessage());
        }

        redirect(url('settings'));
    }
}
