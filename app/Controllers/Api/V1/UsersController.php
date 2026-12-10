<?php

namespace App\Controllers\Api\V1;

use App\Services\Auth;
use App\Services\Users;
use CodeIgniter\HTTP\ResponseInterface;

/** /users (UF-16): hanya Owner. */
class UsersController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->run(static fn () => Auth::requireRole('OWNER') ? (new Users())->list() : []);
    }

    public function create(): ResponseInterface
    {
        return $this->run(fn () => (new Users())->create(Auth::requireRole('OWNER'), $this->body()), 'Pengguna ditambahkan.');
    }

    public function update(int $id): ResponseInterface
    {
        return $this->run(fn () => (new Users())->update(Auth::requireRole('OWNER'), $id, $this->body()), 'Pengguna diperbarui.');
    }
}
