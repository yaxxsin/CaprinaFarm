<?php

namespace App\Controllers\Api\V1;

use App\Libraries\ApiError;
use App\Libraries\ApiResponse;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;
use JsonException;

/** Dasar controller API: tipis, logika di app/Services. */
abstract class ApiController extends Controller
{
    /** @var IncomingRequest */
    protected $request;

    /** Jalankan aksi; ApiError jadi respon error standar (tanpa masuk log error server). */
    protected function run(callable $fn, string $message = 'OK'): ResponseInterface
    {
        try {
            return ApiResponse::ok($fn(), $message);
        } catch (ApiError $e) {
            return ApiResponse::fail($e->status, $e->getMessage());
        }
    }

    protected function body(): array
    {
        $raw = (string) $this->request->getBody();
        if ($raw === '') {
            return [];
        }
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiError(400, 'Format data tidak valid.');
        }

        return is_array($data) ? $data : throw new ApiError(400, 'Format data tidak valid.');
    }
}
