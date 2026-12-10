<?php

namespace App\Controllers\Api\V1;

use App\Services\Auth;
use CodeIgniter\HTTP\ResponseInterface;

/** /auth/* (UF-01). */
class AuthController extends ApiController
{
    public function login(): ResponseInterface
    {
        return $this->run(function () {
            $in = $this->body();

            return (new Auth())->login((string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), (string) $this->request->getUserAgent(), $this->request->getIPAddress());
        }, 'Berhasil masuk.');
    }

    public function logout(): ResponseInterface
    {
        return $this->run(static fn () => (new Auth())->logout(Auth::user()) ?? [], 'Berhasil keluar.');
    }

    public function me(): ResponseInterface
    {
        return $this->run(static fn () => (new Auth())->publicUser(Auth::user()));
    }

    public function changePassword(): ResponseInterface
    {
        return $this->run(function () {
            $in = $this->body();

            return (new Auth())->changePassword(Auth::user(), (string) ($in['current_password'] ?? ''), (string) ($in['new_password'] ?? ''));
        }, 'Kata sandi diganti.');
    }
}
