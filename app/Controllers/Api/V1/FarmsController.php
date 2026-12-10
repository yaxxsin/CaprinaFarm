<?php

namespace App\Controllers\Api\V1;

use App\Services\Auth;
use App\Services\Farms;
use CodeIgniter\HTTP\ResponseInterface;

/** /farms, /barns: kelola peternakan (Owner) dan kandang (Owner, Farm Manager di farm-nya). */
class FarmsController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(static fn () => (new Farms())->list(Auth::requireRole('OWNER', 'FARM_MANAGER')));
    }

    public function create(): ResponseInterface
    {
        return $this->run(fn () => (new Farms())->createFarm(Auth::requireRole('OWNER'), $this->body()), 'Peternakan ditambahkan.');
    }

    public function update(int $id): ResponseInterface
    {
        return $this->run(fn () => (new Farms())->updateFarm(Auth::requireRole('OWNER'), $id, $this->body()), 'Peternakan diperbarui.');
    }

    public function delete(int $id): ResponseInterface
    {
        return $this->run(static fn () => (new Farms())->deleteFarm(Auth::requireRole('OWNER'), $id) ?? [], 'Peternakan dihapus.');
    }

    public function createBarn(): ResponseInterface
    {
        return $this->run(fn () => (new Farms())->createBarn(Auth::requireRole('OWNER', 'FARM_MANAGER'), $this->body()), 'Kandang ditambahkan.');
    }

    public function updateBarn(int $id): ResponseInterface
    {
        return $this->run(fn () => (new Farms())->updateBarn(Auth::requireRole('OWNER', 'FARM_MANAGER'), $id, $this->body()), 'Kandang diperbarui.');
    }
}
