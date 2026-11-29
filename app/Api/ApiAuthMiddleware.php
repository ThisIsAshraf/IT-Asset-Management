<?php

declare(strict_types=1);

namespace App\Api;

use App\Database;
use PDO;
use Throwable;

final class ApiAuthMiddleware
{
    /** @var array<string, mixed>|null */
    private static ?array $currentKey = null;

    private static float $startTime = 0.0;

    public static function beginRequest(): void
    {
        self::$startTime = microtime(true);
        ApiResponse::initRequestId();
    }

    /**
     * Authenticate Bearer / X-API-Key header, verify RBAC role & scope, check IP & rate limit.
     *
     * @param array<int, string> $allowedRoles Empty = any active role allowed
     * @return array<string, mixed> Authenticated API key record
     */
    public static function authorize(string $requiredScope = '', array $allowedRoles = []): array
    {
        $rawToken = self::extractToken();
        if ($rawToken === '') {
            self::logAndAbort(null, 'Missing API token. Provide Authorization: Bearer <token> or X-API-Key header.', 401, 'UNAUTHORIZED');
        }

        $pdo  = Database::pdo();
        $hash = hash('sha256', $rawToken);

        $stmt = $pdo->prepare('
            SELECT k.*, r.name AS role_name
            FROM api_keys k
            JOIN roles r ON r.id = k.role_id
            WHERE k.key_hash = ?
            LIMIT 1
        ');
        $stmt->execute([$hash]);
        $keyRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$keyRow) {
            self::logAndAbort(null, 'Invalid API key.', 401, 'INVALID_TOKEN');
        }

        $keyId = (int)$keyRow['id'];

        if ((int)$keyRow['is_active'] !== 1) {
            self::logAndAbort($keyId, 'This API key has been revoked or disabled.', 403, 'KEY_REVOKED');
        }

        if (!empty($keyRow['expires_at']) && strtotime((string)$keyRow['expires_at']) < time()) {
            self::logAndAbort($keyId, 'This API key has expired.', 403, 'KEY_EXPIRED');
        }

        $clientIp = self::clientIp();

        if (!empty($keyRow['allowed_ips'])) {
            $allowedList = array_filter(array_map('trim', explode(',', (string)$keyRow['allowed_ips'])));
            if (!empty($allowedList) && !in_array($clientIp, $allowedList, true)) {
                self::logAndAbort($keyId, "Client IP {$clientIp} is not in this key's allowlist.", 403, 'IP_FORBIDDEN');
            }
        }

        // Per-minute sliding window rate limit + standard headers
        $rateLimit = max(10, (int)($keyRow['rate_limit_per_min'] ?? 120));
        $rateStmt  = $pdo->prepare('
            SELECT COUNT(*) FROM api_request_logs
            WHERE api_key_id = ? AND created_at >= (NOW() - INTERVAL 1 MINUTE)
        ');
        $rateStmt->execute([$keyId]);
        $usedInWindow = (int)$rateStmt->fetchColumn();
        $remaining    = max(0, $rateLimit - $usedInWindow - 1);

        ApiResponse::setHeader('X-RateLimit-Limit', (string)$rateLimit);
        ApiResponse::setHeader('X-RateLimit-Remaining', (string)$remaining);

        if ($usedInWindow >= $rateLimit) {
            ApiResponse::setHeader('Retry-After', '60');
            self::logAndAbort($keyId, "Rate limit exceeded ({$rateLimit} requests/minute).", 429, 'RATE_LIMITED');
        }

        // RBAC Role Check
        $roleName = (string)$keyRow['role_name'];
        if (!empty($allowedRoles) && !in_array($roleName, $allowedRoles, true)) {
            self::logAndAbort($keyId, "RBAC Role '{$roleName}' is not permitted to access this endpoint.", 403, 'ROLE_FORBIDDEN');
        }

        // RBAC Granular Scope Check
        $scopes = json_decode((string)($keyRow['scopes'] ?? '[]'), true);
        if (!is_array($scopes)) {
            $scopes = [];
        }
        $keyRow['parsed_scopes'] = $scopes;

        if ($requiredScope !== '' && $roleName !== 'Super Admin' && !in_array($requiredScope, $scopes, true)) {
            self::logAndAbort($keyId, "Missing required API scope: {$requiredScope}.", 403, 'INSUFFICIENT_SCOPE');
        }

        $pdo->prepare('UPDATE api_keys SET last_used_at = NOW(), last_used_ip = ?, request_count = request_count + 1 WHERE id = ?')
            ->execute([$clientIp, $keyId]);

        self::$currentKey = $keyRow;
        return $keyRow;
    }

    public static function recordSuccess(int $statusCode = 200): void
    {
        $keyId = self::$currentKey ? (int)self::$currentKey['id'] : null;
        self::writeLog($keyId, $statusCode);
    }

    private static function logAndAbort(?int $keyId, string $message, int $status, string $code): never
    {
        self::writeLog($keyId, $status);
        ApiResponse::error($message, $status, $code);
    }

    private static function writeLog(?int $keyId, int $statusCode): void
    {
        try {
            $pdo        = Database::pdo();
            $method     = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $endpoint   = substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 250);
            $ip         = self::clientIp();
            $ua         = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
            $durationMs = self::$startTime > 0 ? (int)round((microtime(true) - self::$startTime) * 1000) : 0;

            $stmt = $pdo->prepare('
                INSERT INTO api_request_logs (api_key_id, method, endpoint, status_code, ip_address, user_agent, duration_ms)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([$keyId, $method, $endpoint, $statusCode, $ip, $ua, $durationMs]);
        } catch (Throwable) {
            // Never block API response if telemetry write fails
        }
    }

    private static function extractToken(): string
    {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($authHeader === '' && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            foreach ($headers as $k => $v) {
                if (strtolower((string)$k) === 'authorization') {
                    $authHeader = (string)$v;
                    break;
                }
            }
        }

        if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $authHeader, $m)) {
            return trim($m[1]);
        }

        if (!empty($_SERVER['HTTP_X_API_KEY'])) {
            return trim((string)$_SERVER['HTTP_X_API_KEY']);
        }

        return '';
    }

    private static function clientIp(): string
    {
        return substr(trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')), 0, 45);
    }
}
