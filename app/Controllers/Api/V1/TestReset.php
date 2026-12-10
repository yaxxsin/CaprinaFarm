<?php

namespace App\Controllers\Api\V1;

use App\Libraries\ApiResponse;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

/**
 * POST /api/v1/_test/reset — hanya terdaftar saat CI_ENVIRONMENT=testing (Routes.php), memakai DB grup 'tests'.
 * Mengosongkan skema lalu mengisi data contoh DemoSeeder, agar angka tes kontrak (tests/js) tetap.
 */
class TestReset extends Controller
{
    public function index(): ResponseInterface
    {
        if (ENVIRONMENT !== 'testing') {
            return ApiResponse::fail(404, 'Endpoint tidak ditemukan.');
        }

        $migrations = service('migrations');
        $migrations->setNamespace(null)->regress(0);
        $migrations->latest();
        if (class_exists(\App\Database\Seeds\DemoSeeder::class)) { // DemoSeeder dibuat di Fase B1
            Database::seeder()->call('DemoSeeder');
        }

        cache()->clean(); // kunci login (Auth::login) ikut dihapus agar tiap file tes mulai bersih

        return ApiResponse::ok([], 'DB tes direset.');
    }
}
