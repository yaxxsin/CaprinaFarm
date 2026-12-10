<?php

namespace App\Controllers\Api\V1;

use App\Libraries\ApiError;
use App\Libraries\ApiResponse;
use App\Services\Auth;
use App\Services\Photos;
use CodeIgniter\HTTP\ResponseInterface;

/** Foto ternak: unggah multipart, URL bertanda tangan, dan file (tanpa token, dicek lewat tanda tangan). */
class PhotosController extends ApiController
{
    public function create(int $animalId): ResponseInterface
    {
        try {
            $r = (new Photos())->upload(Auth::user(), $animalId, $this->request->getFile('photo'), $this->request->getPost() ?? []);

            return ApiResponse::ok(['id' => $r['id']], $r['message']);
        } catch (ApiError $e) {
            return ApiResponse::fail($e->status, $e->getMessage());
        }
    }

    public function url(int $id): ResponseInterface
    {
        return $this->run(static fn () => (new Photos())->url(Auth::user(), $id));
    }

    public function file(int $id): ResponseInterface
    {
        try {
            $f = (new Photos())->file($id, (int) $this->request->getGet('exp'), (string) $this->request->getGet('sig'));
        } catch (ApiError $e) {
            return ApiResponse::fail($e->status, $e->getMessage());
        }

        return $this->response->setHeader('Content-Type', $f['mime'])->setHeader('Cache-Control', 'private, max-age=900')
            ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($f['body']);
    }
}
