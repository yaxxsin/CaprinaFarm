<?php

namespace App\Controllers\Api\V1;

use App\Libraries\ApiError;
use App\Libraries\ApiResponse;
use App\Services\Auth;
use App\Services\Dashboard;
use App\Services\Reports;
use CodeIgniter\HTTP\ResponseInterface;

/** Beranda, peringatan, riwayat pakan, dan laporan (UF-09, UF-14, UF-15). */
class DashboardController extends ApiController
{
    private function farms(): array
    {
        return (new Auth())->scope(Auth::user(), $this->request->getGet('farm_id') ?? '');
    }

    public function summary(): ResponseInterface
    {
        return $this->run(fn () => (new Dashboard())->summary($this->farms(), $this->request->getGet('period') === '12' ? 12 : 6));
    }

    public function alerts(): ResponseInterface
    {
        return $this->run(fn () => (new Dashboard())->alerts($this->farms()));
    }

    public function feedings(): ResponseInterface
    {
        return $this->run(fn () => (new Dashboard())->feedings($this->farms(), $this->request->getGet() ?? []));
    }

    public function createReport(): ResponseInterface
    {
        return $this->run(fn () => (new Reports())->create(Auth::user(), $this->body()), 'Laporan selesai dibuat.');
    }

    public function reports(): ResponseInterface
    {
        return $this->run(static fn () => (new Reports())->list(Auth::user()));
    }

    public function download(int $id): ResponseInterface
    {
        return $this->run(static fn () => (new Reports())->download(Auth::user(), $id));
    }

    /** File laporan lewat URL bertanda tangan (tanpa token, untuk <a download>). */
    public function reportFile(int $id): ResponseInterface
    {
        try {
            $f = (new Reports())->file($id, (int) $this->request->getGet('exp'), (string) $this->request->getGet('sig'));
        } catch (ApiError $e) {
            return ApiResponse::fail($e->status, $e->getMessage());
        }

        return $this->response->setHeader('Content-Type', $f['mime'])->setHeader('Content-Disposition', "attachment; filename=\"{$f['filename']}\"")
            ->setHeader('X-Content-Type-Options', 'nosniff')->setHeader('Cache-Control', 'private, no-store')->setBody($f['body']);
    }
}
