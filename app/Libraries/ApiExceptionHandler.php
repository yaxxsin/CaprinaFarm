<?php

namespace App\Libraries;

use CodeIgniter\Debug\ExceptionHandler;
use CodeIgniter\Debug\ExceptionHandlerInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Exceptions;
use Throwable;

/**
 * Error tak tertangani di /api/* tetap berformat standar dan tidak membocorkan detail (path, trace, SQL).
 * Halaman web tetap memakai handler bawaan CodeIgniter (kelasnya final, jadi dibungkus).
 */
class ApiExceptionHandler implements ExceptionHandlerInterface
{
    public function __construct(private readonly Exceptions $config)
    {
    }

    public function handle(Throwable $exception, RequestInterface $request, ResponseInterface $response, int $statusCode, int $exitCode): void
    {
        if (! $request instanceof IncomingRequest || ! str_starts_with(ltrim($request->getPath(), '/'), 'api/')) {
            (new ExceptionHandler($this->config))->handle($exception, $request, $response, $statusCode, $exitCode);

            return;
        }

        $code    = $statusCode === 404 ? 404 : 500;
        $message = $code === 404 ? 'Endpoint tidak ditemukan.' : 'Terjadi kesalahan di server. Coba lagi beberapa saat.';
        $response->setStatusCode($code)->setJSON(ApiResponse::body($code, 'error', $message, []))->send();

        if (ENVIRONMENT !== 'testing') {
            exit($exitCode); // @codeCoverageIgnore
        }
    }
}
