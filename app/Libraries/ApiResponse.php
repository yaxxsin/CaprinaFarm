<?php

namespace App\Libraries;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Format respon standar /api/v1 (agent.md §5): { error_code, status, message, data }.
 * Pesan error ditulis untuk petugas (bahasa Indonesia, bisa ditindaklanjuti).
 */
class ApiResponse
{
    public static function ok(mixed $data = [], string $message = 'OK', int $code = 200): ResponseInterface
    {
        return self::make($code, 'success', $message, $data);
    }

    public static function fail(int $code, string $message, mixed $data = []): ResponseInterface
    {
        return self::make($code, 'error', $message, $data);
    }

    public static function body(int $code, string $status, string $message, mixed $data): array
    {
        return ['error_code' => (string) $code, 'status' => $status, 'message' => $message, 'data' => $data];
    }

    private static function make(int $code, string $status, string $message, mixed $data): ResponseInterface
    {
        return service('response')->setStatusCode($code)->setJSON(self::body($code, $status, $message, $data));
    }
}
