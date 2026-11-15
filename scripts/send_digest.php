<?php

declare(strict_types=1);

/**
 * Scheduled Daily Alert Digest CLI Runner
 *
 * Queries NotificationService::getActiveAlerts() (30-day warranty expiry,
 * offboarded staff holding devices, and 90-day overdue floor audits) and emails
 * a summary to all active Super Admins & IT Administrators via PHPMailer.
 *
 * Usage:
 *   php scripts/send_digest.php                         # Send digest to all active admins
 *   php scripts/send_digest.php --dry-run               # Preview digest output without sending email
 *   php scripts/send_digest.php --to=it@yourdomain.com  # Send digest to a single recipient
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Database;
use App\Services\NotificationService;
use PHPMailer\PHPMailer\PHPMailer;

$dryRun      = in_array('--dry-run', $argv, true);
$toOverride  = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--to=')) {
        $toOverride = trim(substr($arg, 5));
    }
}

$alerts = NotificationService::getActiveAlerts();
$count  = count($alerts);

if ($count === 0) {
    echo "[" . date('Y-m-d H:i:s') . "] No pending alerts found. Skipping digest email.\n";
    exit(0);
}

$appName = (string)setting('app_name', 'NSG IT Asset Management');
$appUrl  = rtrim((string)($_ENV['APP_URL'] ?? ''), '/');
$dateStr = date('Y-m-d');

// Build plain-text and HTML digest bodies
$textLines = ["{$appName} — Daily Actionable Alert Digest ({$dateStr})", str_repeat('=', 60), ""];
$htmlRows  = '';

foreach ($alerts as $a) {
    $cat   = (string)($a['category'] ?? 'System');
    $title = (string)($a['title'] ?? '');
    $msg   = (string)($a['message'] ?? '');
    $type  = (string)($a['type'] ?? 'info');

    $badgeColor = match ($type) {
        'danger'  => '#dc2626',
        'warning' => '#d97706',
        default   => '#0284c7',
    };

    $textLines[] = "[{$cat}] {$title} — {$msg}";

    $htmlRows .= sprintf(
        '<tr>
            <td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;white-space:nowrap;">
                <span style="display:inline-block;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:bold;color:#fff;background:%s;">%s</span>
            </td>
            <td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;font-weight:600;color:#0f172a;">%s</td>
            <td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;color:#334155;">%s</td>
        </tr>',
        $badgeColor,
        htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($title, ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($msg, ENT_QUOTES, 'UTF-8')
    );
}

if ($appUrl !== '') {
    $textLines[] = "";
    $textLines[] = "Open Dashboard: {$appUrl}/?page=dashboard";
}

$dashboardButton = $appUrl !== ''
    ? '<p style="margin-top:20px;"><a href="' . htmlspecialchars($appUrl . '/?page=dashboard', ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;padding:10px 18px;background:#0284c7;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;">Open IT Asset Dashboard</a></p>'
    : '';

$htmlBody = '
<div style="font-family:Segoe UI,Arial,sans-serif;max-width:720px;margin:0 auto;color:#1e293b;">
    <h2 style="margin-bottom:4px;color:#0f172a;">' . htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') . ' — Daily Alert Digest</h2>
    <p style="margin-top:0;color:#64748b;font-size:14px;">Date: ' . htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8') . ' &bull; ' . $count . ' actionable item(s) requiring attention</p>
    <table style="width:100%;border-collapse:collapse;border:1px solid #e2e8f0;font-size:13px;">
        <thead>
            <tr style="background:#f8fafc;text-align:left;">
                <th style="padding:10px 12px;border-bottom:1px solid #cbd5e1;">Category</th>
                <th style="padding:10px 12px;border-bottom:1px solid #cbd5e1;">Alert</th>
                <th style="padding:10px 12px;border-bottom:1px solid #cbd5e1;">Details</th>
            </tr>
        </thead>
        <tbody>' . $htmlRows . '</tbody>
    </table>
    ' . $dashboardButton . '
</div>';

if ($dryRun) {
    echo "=== DRY RUN: Alert Digest Preview ({$count} alerts) ===\n";
    echo implode("\n", $textLines) . "\n";
    exit(0);
}

// Resolve recipient emails
$pdo = Database::pdo();
if ($toOverride !== null && filter_var($toOverride, FILTER_VALIDATE_EMAIL)) {
    $recipients = [['email' => $toOverride, 'name' => 'IT Administrator']];
} else {
    $rStmt = $pdo->query("
        SELECT u.email, u.name
        FROM users u
        JOIN roles r ON r.id = u.role_id
        WHERE u.is_active = 1
          AND r.name IN ('Super Admin', 'IT Administrator')
          AND u.email IS NOT NULL
          AND u.email <> ''
    ");
    $recipients = $rStmt->fetchAll(PDO::FETCH_ASSOC);
}

if (empty($recipients)) {
    fwrite(STDERR, "No active administrator recipients found.\n");
    exit(1);
}

$smtpHost = trim((string)setting('smtp_host', ''));
if ($smtpHost === '') {
    fwrite(STDERR, "SMTP host is not configured in Site Settings. Aborting digest dispatch.\n");
    exit(1);
}

try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = $smtpHost;
    $mail->Port       = (int)setting('smtp_port', '587');
    $smtpUser         = trim((string)setting('smtp_username', ''));
    $smtpPass         = (string)setting('smtp_password', '');
    $smtpEnc          = strtolower(trim((string)setting('smtp_encryption', 'tls')));

    if ($smtpUser !== '') {
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUser;
        $mail->Password = $smtpPass;
    }

    if ($smtpEnc === 'ssl') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } elseif ($smtpEnc === 'tls') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    }

    $fromEmail = trim((string)setting('smtp_from_email', $smtpUser ?: 'noreply@localhost'));
    $fromName  = trim((string)setting('smtp_from_name', $appName));
    $mail->setFrom($fromEmail, $fromName);

    foreach ($recipients as $rcpt) {
        $mail->addAddress($rcpt['email'], (string)($rcpt['name'] ?? ''));
    }

    $mail->isHTML(true);
    $mail->Subject = "[{$appName}] Daily IT Asset Alert Digest ({$count} Pending)";
    $mail->Body    = $htmlBody;
    $mail->AltBody = implode("\n", $textLines);

    $mail->send();

    // Record audit entry
    $auditStmt = $pdo->prepare('
        INSERT INTO audit_logs (user_id, action, entity, entity_id, metadata, ip_address)
        VALUES (NULL, ?, ?, NULL, ?, ?)
    ');
    $auditStmt->execute([
        'send_alert_digest',
        'system',
        json_encode(['alert_count' => $count, 'recipient_count' => count($recipients)], JSON_UNESCAPED_SLASHES),
        '127.0.0.1',
    ]);

    echo "[" . date('Y-m-d H:i:s') . "] Sent alert digest ({$count} alerts) to " . count($recipients) . " admin(s).\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Failed to send alert digest: " . $e->getMessage() . "\n");
    exit(1);
}
