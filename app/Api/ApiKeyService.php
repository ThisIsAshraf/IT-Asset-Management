<?php

declare(strict_types=1);

namespace App\Api;

use PDO;
use RuntimeException;

final class ApiKeyService
{
    /**
     * Available granular RBAC permission scopes for API keys.
     *
     * @return array<string, string>
     */
    public static function availableScopes(): array
    {
        return [
            'assets:read'       => 'Read Assets, Categories & Specifications',
            'assets:write'      => 'Create & Update Assets',
            'assignments:read'  => 'Read Custody & Assignment Records',
            'assignments:write' => 'Assign & Return Assets',
            'employees:read'    => 'Read Employee, Branch & Department Directory',
            'employees:write'   => 'Create & Update Employees',
            'procurement:read'  => 'Read Purchase Orders, Quote Comparisons, Work Orders, Requisitions & Expenses',
            'procurement:write' => 'Create Purchase Orders, Work Orders, Requisitions & Expense Claims',
            'reports:read'      => 'Read Executive Dashboard KPIs & Valuation Summaries',
        ];
    }

    /**
     * Default scopes granted automatically based on RBAC Role Name.
     *
     * @return array<int, string>
     */
    public static function defaultScopesForRole(string $roleName): array
    {
        $normalized = strtolower(trim($roleName));
        if ($normalized === 'super admin' || $normalized === 'it administrator') {
            return array_keys(self::availableScopes());
        }
        return ['assets:read', 'assignments:read', 'employees:read', 'procurement:read', 'reports:read'];
    }

    /**
     * Generate a new API key, store only its SHA-256 hash, and return the plaintext secret once.
     *
     * @param array<int, string> $scopes
     * @return array{id: int, plain_key: string, prefix: string}
     */
    public static function createKey(
        PDO $pdo,
        string $name,
        int $roleId,
        array $scopes,
        int $rateLimitPerMin = 120,
        ?string $allowedIps = null,
        ?string $expiresAt = null,
        ?int $createdBy = null
    ): array {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new RuntimeException('API key name is required.');
        }

        $roleStmt = $pdo->prepare('SELECT id, name FROM roles WHERE id = ? LIMIT 1');
        $roleStmt->execute([$roleId]);
        $roleRow = $roleStmt->fetch(PDO::FETCH_ASSOC);
        if (!$roleRow) {
            throw new RuntimeException('Selected RBAC role does not exist.');
        }

        $validScopes = array_keys(self::availableScopes());
        $filtered    = array_values(array_intersect($validScopes, array_unique($scopes)));
        if (empty($filtered)) {
            $filtered = self::defaultScopesForRole((string)$roleRow['name']);
        }

        $rawSecret = 'nsg_live_' . bin2hex(random_bytes(24));
        $prefix    = substr($rawSecret, 0, 16) . '...';
        $hash      = hash('sha256', $rawSecret);

        $rate = max(10, min(10000, $rateLimitPerMin));
        $ips  = trim((string)$allowedIps) !== '' ? trim((string)$allowedIps) : null;
        $exp  = trim((string)$expiresAt) !== '' ? date('Y-m-d 23:59:59', strtotime((string)$expiresAt)) : null;

        $ins = $pdo->prepare('
            INSERT INTO api_keys (name, key_prefix, key_hash, role_id, scopes, rate_limit_per_min, allowed_ips, is_active, expires_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
        ');
        $ins->execute([
            $cleanName,
            $prefix,
            $hash,
            $roleId,
            json_encode($filtered),
            $rate,
            $ips,
            $exp,
            $createdBy,
        ]);

        return [
            'id'        => (int)$pdo->lastInsertId(),
            'plain_key' => $rawSecret,
            'prefix'    => $prefix,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listKeys(PDO $pdo): array
    {
        return $pdo->query('
            SELECT k.*, r.name AS role_name, u.name AS creator_name
            FROM api_keys k
            JOIN roles r ON r.id = k.role_id
            LEFT JOIN users u ON u.id = k.created_by
            ORDER BY k.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function countLogs(PDO $pdo): int
    {
        return (int)$pdo->query('SELECT COUNT(*) FROM api_request_logs')->fetchColumn();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function paginatedLogs(PDO $pdo, int $page = 1, int $perPage = 20): array
    {
        $safePage    = max(1, $page);
        $safePerPage = max(5, min(200, $perPage));
        $offset      = ($safePage - 1) * $safePerPage;

        $stmt = $pdo->prepare('
            SELECT l.*, k.name AS key_name, k.key_prefix
            FROM api_request_logs l
            LEFT JOIN api_keys k ON k.id = l.api_key_id
            ORDER BY l.id DESC
            LIMIT ? OFFSET ?
        ');
        $stmt->bindValue(1, $safePerPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recentLogs(PDO $pdo, int $limit = 40): array
    {
        return self::paginatedLogs($pdo, 1, $limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function exportAllLogs(PDO $pdo): array
    {
        return $pdo->query('
            SELECT l.id, l.api_key_id, k.name AS key_name, k.key_prefix,
                   l.method, l.endpoint, l.status_code, l.ip_address,
                   l.duration_ms, l.user_agent, l.created_at
            FROM api_request_logs l
            LEFT JOIN api_keys k ON k.id = l.api_key_id
            ORDER BY l.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function clearLogs(PDO $pdo, int $olderThanDays = 0): int
    {
        if ($olderThanDays > 0) {
            $stmt = $pdo->prepare('DELETE FROM api_request_logs WHERE created_at < (NOW() - INTERVAL ? DAY)');
            $stmt->bindValue(1, $olderThanDays, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->rowCount();
        }

        $count = self::countLogs($pdo);
        $pdo->exec('TRUNCATE TABLE api_request_logs');
        return $count;
    }

    public static function toggleKey(PDO $pdo, int $id): void
    {
        $pdo->prepare('UPDATE api_keys SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
    }

    public static function updateKeyAccess(PDO $pdo, int $id, int $roleId, array $scopes, int $rateLimit, ?string $allowedIps): void
    {
        $validScopes = array_keys(self::availableScopes());
        $filtered    = array_values(array_intersect($validScopes, array_unique($scopes)));
        $rate        = max(10, min(10000, $rateLimit));
        $ips         = trim((string)$allowedIps) !== '' ? trim((string)$allowedIps) : null;

        $stmt = $pdo->prepare('
            UPDATE api_keys
            SET role_id = ?, scopes = ?, rate_limit_per_min = ?, allowed_ips = ?
            WHERE id = ?
        ');
        $stmt->execute([$roleId, json_encode($filtered), $rate, $ips, $id]);
    }

    public static function deleteKey(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM api_keys WHERE id = ?')->execute([$id]);
    }
}
