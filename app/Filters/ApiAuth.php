<?php

namespace App\Filters;

use App\Libraries\ApiResponse;
use App\Services\Auth;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Token Bearer wajib untuk semua /api/v1 kecuali health, login, dan reset tes (Config/Filters.php). */
class ApiAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        Auth::setUser(null);
        $token = preg_match('/^Bearer\s+([0-9a-f]{64})$/i', $request->getHeaderLine('Authorization'), $m) ? strtolower($m[1]) : null;
        $user  = $token ? (new Auth())->userFromToken($token) : null;
        if (! $user) {
            return ApiResponse::fail(401, Auth::SESSION_ENDED);
        }
        Auth::setUser($user);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
