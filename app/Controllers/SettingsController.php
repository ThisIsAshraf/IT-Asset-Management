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
 * and outgoing SMTP mail dispatch.
 */
final class SettingsController extends BaseController
{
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
            'app_name'                    => 'NSG IT Assets',
            'app_logo'                    => '',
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
            'currency_rates'              => json_encode(self::DEFAULT_RATES),
            'allocation_heading_color'    => '#365F91',
            'allocation_label_bg'         => '#E7E6E6',
            'allocation_logo_height'      => '56',
            'allocation_logo_width'       => '190',
            'allocation_default_issuer'   => '',
            'allocation_footer_note'      => '',
            'allocation_form_declaration' => \App\AllocationFormService::DEFAULT_DECLARATION,
            'allocation_email_subject'    => \App\AllocationFormService::DEFAULT_EMAIL_SUBJECT,
            'allocation_email_body'       => \App\AllocationFormService::DEFAULT_EMAIL_BODY,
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
                <div class="col-lg-7">
                    <form method="post" action="<?= url('settings-save') ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>

                        <!-- 1. Branding & Theme -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3">
                                <h6 class="mb-0 fw-bold">Branding & Sidebar Theme</h6>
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
                                    <div class="d-flex align-items-center gap-3">
                                        <?php
                                        $logoVal      = $settings['app_logo'] ?? '';
                                        $logoDiskPath = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim($logoVal, '/\\');
                                        if (!empty($logoVal) && file_exists($logoDiskPath)):
                                        ?>
                                            <div class="p-2 border rounded bg-light">
                                                <img src="/nsg_asset/public/<?= e(ltrim($logoVal, '/')) ?>" alt="Logo" style="max-height: 48px; max-width: 160px; object-fit: contain;">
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
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Sidebar Background</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_bg" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_bg'] ?? '#1e293b') ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Text & Icon Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_text" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_text'] ?? '#e2e8f0') ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Active Link Highlight</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="sidebar_active" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>">
                                            <input type="text" class="form-control font-monospace" value="<?= e($settings['sidebar_active'] ?? '#0284c7') ?>" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Base Currency & Multi-Currency Conversion Rate Manager -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">Base Currency & Exchange Rates</h6>
                                    <small class="text-secondary">Select your primary accounting Base Currency and define rates relative to <strong>1 <span class="base-curr-label"><?= e($baseCurrency) ?></span></strong>.</small>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <label class="small fw-semibold text-nowrap mb-0" for="baseCurrencySelect">Base Currency:</label>
                                    <select class="form-select form-select-sm font-monospace fw-bold" name="base_currency" id="baseCurrencySelect" onchange="handleBaseCurrencyChange(this.value)" style="width: 100px;">
                                        <?php foreach (array_keys($currencyRates) as $iso): ?>
                                            <option value="<?= e($iso) ?>" <?= $iso === $baseCurrency ? 'selected' : '' ?>><?= e($iso) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" onclick="addCurrencyRow()">
                                        <i class="bi bi-plus-lg me-1"></i> Add Currency
                                    </button>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 35%;">Currency Code (ISO)</th>
                                                <th style="width: 50%;">Exchange Rate (1 <span class="base-curr-label"><?= e($baseCurrency) ?></span> = ?)</th>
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
                                                            <span class="badge text-bg-primary">Base Currency</span>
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

                        <!-- 3. IT Equipment Allocation Form Design, Signatory & Email Templates -->
                        <div class="card shadow-sm mb-4" id="allocationTemplateSection">
                            <div class="card-header bg-white py-3">
                                <h6 class="mb-0 fw-bold">IT Equipment Allocation Form Design & Email Template</h6>
                                <small class="text-secondary">Customize PDF colors, logo dimensions, default "Assigned By" signatory, declaration text, and outgoing email.</small>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">PDF Title & Section Heading Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="allocation_heading_color" value="<?= e($settings['allocation_heading_color'] ?? '#365F91') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['allocation_heading_color'] ?? '#365F91')) ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Table Label Cell Background Color</label>
                                        <div class="input-group">
                                            <input type="color" class="form-control form-control-color" name="allocation_label_bg" value="<?= e($settings['allocation_label_bg'] ?? '#E7E6E6') ?>" oninput="this.nextElementSibling.value = this.value.toUpperCase()">
                                            <input type="text" class="form-control font-monospace" value="<?= e(strtoupper($settings['allocation_label_bg'] ?? '#E7E6E6')) ?>" readonly>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-3">
                                        <label class="form-label fw-semibold">PDF Logo Height (px)</label>
                                        <input type="number" min="24" max="140" class="form-control" name="allocation_logo_height" value="<?= e($settings['allocation_logo_height'] ?? '56') ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-semibold">PDF Logo Width (px)</label>
                                        <input type="number" min="60" max="320" class="form-control" name="allocation_logo_width" value="<?= e($settings['allocation_logo_width'] ?? '190') ?>" required>
                                    </div>
                                    <div class="col-md-6">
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
                            </div>
                        </div>

                        <!-- 4. Outgoing SMTP Configuration -->
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white py-3">
                                <h6 class="mb-0 fw-bold">Outgoing SMTP Mail Configuration</h6>
                            </div>
                            <div class="card-body">
                                <div class="row g-3 mb-3">
                                    <div class="col-md-8">
                                        <label class="form-label fw-semibold">SMTP Host</label>
                                        <input class="form-control font-monospace" name="smtp_host" value="<?= e($settings['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Port</label>
                                        <input class="form-control font-monospace" type="number" name="smtp_port" value="<?= e($settings['smtp_port'] ?? '587') ?>" placeholder="587" required>
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Username</label>
                                        <input class="form-control" name="smtp_username" value="<?= e($settings['smtp_username'] ?? '') ?>" placeholder="user@gmail.com">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">SMTP Password / App Password</label>
                                        <input class="form-control" type="password" name="smtp_password" value="" placeholder="Leave blank to keep existing password">
                                    </div>
                                </div>
                                <div class="row g-3 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">Encryption</label>
                                        <select class="form-select" name="smtp_encryption">
                                            <option value="tls" <?= ($settings['smtp_encryption'] ?? '') === 'tls' ? 'selected' : '' ?>>TLS (Port 587)</option>
                                            <option value="ssl" <?= ($settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                                            <option value="none" <?= ($settings['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None (Port 25)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">From Email Address</label>
                                        <input class="form-control" type="email" name="smtp_from_email" value="<?= e($settings['smtp_from_email'] ?? '') ?>" placeholder="alerts@noorstaffing.com" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold">From Display Name</label>
                                        <input class="form-control" name="smtp_from_name" value="<?= e($settings['smtp_from_name'] ?? '') ?>" placeholder="NSG Asset Management">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button class="btn btn-primary px-4">Save All Settings</button>
                    </form>
                </div>

                <!-- Live SMTP Dispatch Test -->
                <div class="col-lg-5">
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
                            actionCell.innerHTML = '<span class="badge text-bg-primary">Base Currency</span>';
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
        $pdo = self::db();

        $keys = [
            'app_name',
            'sidebar_bg',
            'sidebar_text',
            'sidebar_active',
            'smtp_host',
            'smtp_port',
            'smtp_encryption',
            'smtp_username',
            'smtp_password',
            'smtp_from_email',
            'smtp_from_name',
            'login_headline',
            'login_subtitle',
            'login_footer',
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

        $stmt = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");

        foreach ($keys as $k) {
            $val = trim((string)($_POST[$k] ?? ''));
            if ($k === 'smtp_password' && $val === '') {
                continue;
            }
            $stmt->execute([$k, $val]);
        }

        // Process Base Currency & Dynamic Exchange Rates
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

        // Logo upload / removal handling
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
                        flash('success', 'Logo uploaded and settings saved successfully.');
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
            flash('success', 'Logo removed and settings updated.');
            $logoHandled = true;
        }

        if (!$logoHandled) {
            flash('success', "System settings updated (Base Currency: {$baseCurrency}).");
        }

        $uid = self::userId();
        if (function_exists('audit')) {
            audit('update_settings', 'system', 1, ['updated_by' => $uid, 'base_currency' => $baseCurrency]);
        }

        redirect(url('settings'));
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
            $mail->Subject = 'Test Message — ' . setting('app_name', 'NSG IT Assets');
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
