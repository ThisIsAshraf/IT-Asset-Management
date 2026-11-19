<?php

declare(strict_types=1);

namespace App\Api;

final class ApiResponse
{
    public static function sendCorsHeaders(): void
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept, X-API-Key');
        header('Access-Control-Max-Age: 86400');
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
            'success'   => true,
            'timestamp' => gmdate('c'),
            'data'      => $data,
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
            'success'   => false,
            'timestamp' => gmdate('c'),
            'error'     => $error,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
