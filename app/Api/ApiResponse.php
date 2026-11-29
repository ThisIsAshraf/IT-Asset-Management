<?php

declare(strict_types=1);

namespace App\Api;

final class ApiResponse
{
    private static string $requestId = '';

    /** @var array<string, string> */
    private static array $extraHeaders = [];

    public static function initRequestId(): string
    {
        if (self::$requestId === '') {
            $incoming        = trim((string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
            self::$requestId = ($incoming !== '' && preg_match('/^[A-Za-z0-9._-]{8,64}$/', $incoming))
                ? $incoming
                : ('req_' . bin2hex(random_bytes(12)));
        }
        return self::$requestId;
    }

    public static function setHeader(string $name, string $value): void
    {
        self::$extraHeaders[$name] = $value;
    }

    public static function sendCorsHeaders(): void
    {
        $reqId = self::initRequestId();
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept, X-API-Key, X-Request-Id');
        header('Access-Control-Expose-Headers: X-Request-Id, X-RateLimit-Limit, X-RateLimit-Remaining, Retry-After');
        header('Access-Control-Max-Age: 86400');
        header('X-Request-Id: ' . $reqId);

        foreach (self::$extraHeaders as $k => $v) {
            header("{$k}: {$v}");
        }
    }

    /**
     * @param mixed $data
     * @param array<string, mixed> $meta
     */
    public static function success($data, int $status = 200, array $meta = []): never
    {
        self::sendCorsHeaders();
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $payload = [
            'success'    => true,
            'request_id' => self::initRequestId(),
            'timestamp'  => gmdate('c'),
            'data'       => $data,
        ];
        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * @param array<string, mixed> $details
     */
    public static function error(string $message, int $status = 400, string $code = 'BAD_REQUEST', array $details = []): never
    {
        self::sendCorsHeaders();
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        $error = [
            'code'    => $code,
            'message' => $message,
        ];
        if (!empty($details)) {
            $error['details'] = $details;
        }

        echo json_encode([
            'success'    => false,
            'request_id' => self::initRequestId(),
            'timestamp'  => gmdate('c'),
            'error'      => $error,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
