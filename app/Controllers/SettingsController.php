<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailerException;

final class SettingsController
{
    public static function index(): void
    {
        Auth::requireRole(['Super Admin']);
        $pdo = Database::pdo();

        // Self-provision system_settings table if needed
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS system_settings (
                `key` VARCHAR(100) PRIMARY KEY,
                `value` TEXT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        $defaults = [
            'app_name' => 'NSG IT Assets',
            'app_logo' => '',
            'sidebar_bg' => '#1e293b',
            'sidebar_text' => '#e2e8f0',
            'sidebar_active' => '#0284c7',
            'smtp_host' => 'smtp.gmail.com',
            'smtp_port' => '587',
            'smtp_encryption' => 'tls',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_from_email' => 'it-alerts@noorstaffing.com',
            'smtp_from_name' => 'NSG Asset Desk',
            'login_headline' => 'Enterprise Asset Intelligence',
            'login_subtitle' => 'Secure lifecycle tracking, hardware custody, and audit compliance for Noor Staffing Group.',
            'login_footer'   => 'Authorized Personnel Only. All activities are monitored and audited.',
        ];

        $ins = $pdo->prepare("INSERT IGNORE INTO system_settings (`key`, `value`) VALUES (?, ?)");
        foreach ($defaults as $k => $v) {
            $ins->execute([$k, $v]);
        }

        $settings = $pdo->query("SELECT `key`, `value` FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

        \App\Router::layout('System & Appearance Settings', function () use ($settings) { ?>
            <div class="row g-4">
                <div class="col-lg-7">
                    <form method="post" action="<?= url('settings-save') ?>" enctype="multipart/form-data">
                        <?= csrf_field() ?>

                        <!-- Branding & Theme -->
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
                                        $logoVal = $settings['app_logo'] ?? '';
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

                        <!-- Outgoing SMTP Configuration -->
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
                                        <input class="form-control" type="password" name="smtp_password" value="<?= e($settings['smtp_password'] ?? '') ?>" placeholder="16 character app password">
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
<?php });
    }

    public static function save(): void
    {
        Auth::requireRole(['Super Admin']);
        $pdo = Database::pdo();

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
        ];

        $stmt = $pdo->prepare("INSERT INTO system_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");

        foreach ($keys as $k) {
            $stmt->execute([$k, trim((string)($_POST[$k] ?? ''))]);
        }

        // Fetch current logo path to handle cleanup if replaced or deleted
        $currLogoStmt = $pdo->prepare("SELECT `value` FROM system_settings WHERE `key` = 'app_logo' LIMIT 1");
        $currLogoStmt->execute();
        $existingLogo = (string)$currLogoStmt->fetchColumn();

        $hasUploadAttempt = isset($_FILES['app_logo']) && ($_FILES['app_logo']['error'] !== UPLOAD_ERR_NO_FILE);
        $logoHandled = false;

        // Handle Logo Upload
        if ($hasUploadAttempt) {
            $file = $_FILES['app_logo'];

            if ($file['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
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

        // Handle Logo Removal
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
            flash('success', 'System settings updated successfully.');
        }

        $uid = (int)(Auth::user()['id'] ?? 0);
        if (function_exists('audit')) {
            audit('update_settings', 'system', 1, ['updated_by' => $uid]);
        }

        redirect(url('settings'));
    }

    public static function sendTestMail(): void
    {
        Auth::requireRole(['Super Admin']);

        $to = trim($_POST['test_recipient'] ?? '');

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Please enter a valid recipient email address.');
            redirect(url('settings'));
            return;
        }

        $host = trim((string)setting('smtp_host', 'smtp.gmail.com'));
        $port = (int)setting('smtp_port', '587');
        $enc  = strtolower(trim((string)setting('smtp_encryption', 'tls')));
        $user = trim((string)setting('smtp_username', ''));
        $pass = trim((string)setting('smtp_password', ''));
        $from = trim((string)setting('smtp_from_email', ''));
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

            // Server settings
            $mail->isSMTP();
            $mail->Host       = $host;
            $mail->SMTPAuth   = true;
            $mail->Username   = $user;
            $mail->Password   = $pass;
            $mail->Port       = $port;
            $mail->Timeout    = 15;

            // Encryption selection
            if ($enc === 'ssl' || $port === 465) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($enc === 'tls' || $port === 587) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPAutoTLS = false;
            }

            // Localhost / XAMPP SSL certificate verification bypass
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ],
            ];

            // Sender & Recipient
            $mail->setFrom($from, $fromName);
            $mail->addAddress($to);

            // Email Body
            $mail->isHTML(false);
            $mail->Subject = 'Test Message — ' . setting('app_name', 'NSG IT Assets');
            $mail->Body    = "Hello,\r\n\r\n"
                . "This is a confirmed test message sent from the NSG IT Asset Management System.\r\n"
                . "Your outgoing SMTP mail configuration is fully functional!\r\n\r\n"
                . "Host: {$host}:{$port}\r\n"
                . "Timestamp: " . date('Y-m-d H:i:s') . " UTC\r\n";

            $mail->send();
            flash('success', "Test email sent successfully to {$to}! Check your inbox and spam folder.");
        } catch (\Throwable $e) {
            flash('danger', 'SMTP Error: ' . $e->getMessage());
        }

        redirect(url('settings'));
    }
}
