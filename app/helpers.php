<?php

use App\Database;

function db(): PDO
{
    return Database::pdo();
}
function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function url(string $page = 'dashboard', array $params = []): string
{
    return APP_URL . '/?' . http_build_query(['page' => $page] + $params);
}
function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}
function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }

    if (isset($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }

    return null;
}
function get_flash(): ?array
{
    $f = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return $f;
}
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}
function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['_csrf'] ?? '', $_POST['_csrf'] ?? '')) {
        http_response_code(419);
        exit('Invalid CSRF token');
    }
}
function audit(string $action, string $entity, ?int $entityId = null, array $meta = []): void
{
    try {
        $s = db()->prepare('INSERT INTO audit_logs(user_id,action,entity,entity_id,metadata,ip_address,created_at) VALUES(?,?,?,?,?,?,NOW())');
        $s->execute([$_SESSION['user']['id'] ?? null, $action, $entity, $entityId, json_encode($meta), $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {
    }
}

function status_badge(string $status): string
{
    $map = ['available' => 'success', 'assigned' => 'primary', 'maintenance' => 'warning', 'retired' => 'secondary', 'missing' => 'danger'];
    return '<span class="badge text-bg-' . ($map[$status] ?? 'secondary') . '">' . e(ucfirst($status)) . '</span>';
}

function view(string $viewPath, array $data = []): void
{
    extract($data);
    $viewFile = ROOT_PATH . '/app/Views/' . str_replace('.', '/', $viewPath) . '.php';

    if (!file_exists($viewFile)) {
        throw new \RuntimeException("View file not found: {$viewFile}");
    }

    require $viewFile;
}

function setting(string $key, ?string $default = null): ?string
{
    static $settingsCache = null;
    if ($settingsCache === null) {
        try {
            $pdo = \App\Database::pdo();
            $rows = $pdo->query("SELECT `key`, `value` FROM system_settings")->fetchAll(\PDO::FETCH_KEY_PAIR);
            $settingsCache = $rows ?: [];
        } catch (\Throwable $e) {
            $settingsCache = [];
        }
    }

    // Check DB first; if non-empty, return it
    if (!empty($settingsCache[$key])) {
        return $settingsCache[$key];
    }

    // Fall back to .env variables for mail & core keys
    $envMap = [
        'smtp_host'       => 'MAIL_HOST',
        'smtp_port'       => 'MAIL_PORT',
        'smtp_username'   => 'MAIL_USERNAME',
        'smtp_password'   => 'MAIL_PASSWORD',
        'smtp_encryption' => 'MAIL_ENCRYPTION',
        'smtp_from_email' => 'MAIL_FROM_ADDRESS',
        'smtp_from_name'  => 'MAIL_FROM_NAME',
        'app_name'        => 'APP_NAME',
    ];

    if (isset($envMap[$key]) && !empty($_ENV[$envMap[$key]])) {
        return $_ENV[$envMap[$key]];
    }

    return $settingsCache[$key] ?? $default;
}

function app_timezone(): string
{
    $tz = trim((string)setting('app_timezone', 'UTC'));
    if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) {
        return $tz;
    }
    return 'UTC';
}

function tz_label(): string
{
    try {
        $dt = new \DateTimeImmutable('now', new \DateTimeZone(app_timezone()));
        return $dt->format('T');
    } catch (\Throwable $e) {
        return 'UTC';
    }
}

/**
 * Convert a stored UTC timestamp/date into the configured admin timezone and format.
 */
function format_dt(?string $value, bool $includeTime = true): string
{
    if ($value === null || trim($value) === '') {
        return '—';
    }

    $raw        = trim($value);
    $dateFormat = trim((string)setting('app_date_format', 'Y-m-d')) ?: 'Y-m-d';
    $timeFormat = trim((string)setting('app_time_format', 'H:i:s')) ?: 'H:i:s';
    $targetTz   = new \DateTimeZone(app_timezone());

    try {
        // Pure date strings (YYYY-MM-DD) do not carry a clock hour to shift across timezones
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            $dt = new \DateTimeImmutable($raw . ' 00:00:00', $targetTz);
            return $dt->format($dateFormat);
        }

        $dt = new \DateTimeImmutable($raw, new \DateTimeZone('UTC'));
        $dt = $dt->setTimezone($targetTz);

        return $includeTime
            ? $dt->format($dateFormat . ' ' . $timeFormat)
            : $dt->format($dateFormat);
    } catch (\Throwable $e) {
        return $raw;
    }
}

/**
 * Password sign-in toggle (Google-only deployments set AUTH_PASSWORD_LOGIN_ENABLED=false in .env).
 */
function password_login_enabled(): bool
{
    $raw = $_ENV['AUTH_PASSWORD_LOGIN_ENABLED'] ?? null;
    if ($raw === null || (is_string($raw) && trim($raw) === '')) {
        $envVal = getenv('AUTH_PASSWORD_LOGIN_ENABLED');
        $raw    = ($envVal !== false) ? $envVal : null;
    }

    if ($raw === null) {
        return true;
    }
    if (is_bool($raw)) {
        return $raw;
    }

    $v = strtolower(trim((string)$raw));
    if ($v === '') {
        return true;
    }

    return !in_array($v, ['false', '0', 'off', 'no'], true);
}

/**
 * Restrict Google SSO to the organization's Workspace domains (SSO_ALLOWED_DOMAINS, comma-separated).
 * Empty list = no domain restriction. Requires a Google Workspace hosted-domain (hd) claim.
 */
function sso_domain_allowed(string $email, string $hd = ''): bool
{
    $raw = trim((string)($_ENV['SSO_ALLOWED_DOMAINS'] ?? getenv('SSO_ALLOWED_DOMAINS') ?: ''));
    if ($raw === '') {
        return true;
    }
    $allowed = array_filter(array_map(fn($d) => strtolower(trim($d)), explode(',', $raw)));
    $domain  = strtolower(substr(strrchr($email, '@') ?: '', 1));
    if ($domain === '' || !in_array($domain, $allowed, true)) {
        return false;
    }
    return $hd !== '' && in_array(strtolower($hd), $allowed, true);
}
