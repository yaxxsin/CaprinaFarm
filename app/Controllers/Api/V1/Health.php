<?php

namespace App\Controllers\Api\V1;

use App\Libraries\ApiResponse;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/** GET /api/v1/health — dipakai healthcheck Docker dan cek deploy (prd.md → CI/CD). */
class Health extends Controller
{
    public function index(): ResponseInterface
    {
        try {
            db_connect()->query('SELECT 1');
        } catch (Throwable $e) {
            log_message('error', 'Health: database tidak bisa dihubungi: {msg}', ['msg' => $e->getMessage()]);

            return ApiResponse::fail(503, 'Database tidak bisa dihubungi.');
        }

        return ApiResponse::ok(['database' => 'ok', 'time' => gmdate('c')]);
    }
}
