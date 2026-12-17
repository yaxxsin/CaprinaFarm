<?php

namespace App\Controllers\Api\V1;

use App\Libraries\ApiError;
use App\Libraries\Pg;
use App\Services\Animals;
use App\Services\Auth;
use CodeIgniter\HTTP\ResponseInterface;

/** /animals, /scan, /master (UF-03, UF-12). */
class AnimalsController extends ApiController
{
    private const MASTER = [
        'breeds'        => "SELECT to_jsonb(x) AS j FROM breeds x ORDER BY x.name = 'Lainnya', id",
        'vaccine-types' => 'SELECT to_jsonb(x) AS j FROM vaccine_types x ORDER BY id',
        'feed-types'    => 'SELECT to_jsonb(x) AS j FROM feed_types x ORDER BY id',
    ];

    public function index(): ResponseInterface
    {
        return $this->run(fn () => (new Animals())->list(Auth::user(), $this->request->getGet() ?? []));
    }

    public function show(int $id): ResponseInterface
    {
        return $this->run(static fn () => (new Animals())->detail(Auth::user(), $id));
    }

    public function update(int $id): ResponseInterface
    {
        return $this->run(fn () => (new Animals())->update(Auth::requireRole('OWNER', 'FARM_MANAGER'), $id, $this->body()), 'Data ternak diperbarui.');
    }

    public function timeline(int $id): ResponseInterface
    {
        return $this->run(fn () => (new Animals())->timeline(Auth::user(), $id, $this->request->getGet('type')));
    }

    public function scans(int $id): ResponseInterface
    {
        return $this->run(static fn () => (new Animals())->scans(Auth::user(), $id));
    }

    public function scan(string $code): ResponseInterface
    {
        return $this->run(static fn () => (new Animals())->scan(Auth::user(), rawurldecode($code)));
    }

    /** Peternakan dan kandang hanya yang boleh diakses; kandang ikut jumlah ternak aktif. */
    public function master(string $kind): ResponseInterface
    {
        return $this->run(static function () use ($kind) {
            $ids = Pg::ids((new Auth())->farmIds(Auth::user()));

            return match ($kind) {
                'farms' => Pg::rows('SELECT to_jsonb(f) AS j FROM farms f WHERE f.id = ANY(?::bigint[]) ORDER BY f.id', [$ids]),
                'barns' => Pg::rows("SELECT to_jsonb(b) || jsonb_build_object('population',
                        (SELECT count(*) FROM animals a WHERE a.barn_id = b.id AND a.life_status = 'AKTIF' AND a.deleted_at IS NULL)) AS j
                    FROM barns b WHERE b.farm_id = ANY(?::bigint[]) ORDER BY b.id", [$ids]),
                default => isset(self::MASTER[$kind]) ? Pg::rows(self::MASTER[$kind]) : throw new ApiError(404, 'Endpoint tidak ditemukan.'),
            };
        });
    }
}
