<?php

namespace App\Controllers\Api\V1;

use App\Services\Auth;
use App\Services\Sync;
use CodeIgniter\HTTP\ResponseInterface;

/** POST /sync: semua transaksi tulis dari antrian perangkat (UF-13). */
class SyncController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(fn () => (new Sync())->run(Auth::user(), $this->body()), 'Sinkron selesai.');
    }
}
