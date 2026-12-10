<?php

namespace Tests\Database;

use App\Libraries\ApiError;
use App\Services\Auth;
use App\Services\Farms;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/** Kelola peternakan & kandang: hak akses per peran dan larangan menonaktifkan tempat yang masih berisi ternak. */
final class FarmsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';
    protected $seed      = \App\Database\Seeds\DemoSeeder::class;

    private function code(callable $fn): int
    {
        try {
            $fn();
        } catch (ApiError $e) {
            return $e->status;
        }

        return 200;
    }

    public function testHakAksesPerPeran(): void
    {
        $farms   = new Farms();
        $auth    = new Auth();
        $manager = $auth->row(2); // ditugaskan di farm 1
        $this->assertSame([1], array_column($farms->list($manager), 'id'));
        $this->assertCount(3, $farms->list($auth->row(1)));
        $this->assertSame(403, $this->code(static fn () => $farms->list($auth->row(3))));

        $this->assertSame(200, $this->code(static fn () => $farms->createBarn($manager, ['farm_id' => 1, 'name' => 'Kandang A-09', 'barn_type' => 'ANAK', 'capacity' => 10])));
        $this->assertSame(403, $this->code(static fn () => $farms->createBarn($manager, ['farm_id' => 2, 'name' => 'Kandang B-09', 'barn_type' => 'ANAK', 'capacity' => 10])));
        $this->assertSame(404, $this->code(static fn () => $farms->createBarn($manager, ['farm_id' => 999, 'name' => 'X', 'barn_type' => 'ANAK', 'capacity' => 10])));
    }

    public function testNonaktifHanyaJikaTanpaTernakAktif(): void
    {
        $farms = new Farms();
        $owner = (new Auth())->row(1);
        $this->assertSame(422, $this->code(static fn () => $farms->updateBarn($owner, 1, ['status' => 'NONAKTIF'])));
        $this->assertSame(422, $this->code(static fn () => $farms->updateFarm($owner, 1, ['status' => 'NONAKTIF'])));
        $empty = $farms->createBarn($owner, ['farm_id' => 1, 'name' => 'Kandang kosong', 'barn_type' => 'ANAK', 'capacity' => 5]);
        $this->assertSame('NONAKTIF', $farms->updateBarn($owner, $empty['id'], ['status' => 'NONAKTIF'])['status']);
        $this->seeInDatabase('activity_logs', ['action' => 'STATUS_CHANGE', 'entity_type' => 'BARN', 'entity_id' => $empty['id']]);
    }

    public function testHapusHanyaPeternakanTanpaRiwayat(): void
    {
        $farms = new Farms();
        $owner = (new Auth())->row(1);
        $this->assertSame(422, $this->code(static fn () => $farms->deleteFarm($owner, 1))); // berisi ternak
        $this->seeInDatabase('farms', ['id' => 1]);

        $f = $farms->createFarm($owner, ['code' => 'CAP-Z09', 'name' => 'Salah input', 'capacity' => 10]);
        $farms->createBarn($owner, ['farm_id' => $f['id'], 'name' => 'Kandang Z', 'barn_type' => 'ANAK', 'capacity' => 5]);
        $this->db->query('INSERT INTO user_farms (user_id, farm_id) VALUES (3, ?)', [$f['id']]);
        $farms->deleteFarm($owner, $f['id']);
        $this->dontSeeInDatabase('farms', ['id' => $f['id']]);
        $this->dontSeeInDatabase('barns', ['farm_id' => $f['id']]);
        $this->dontSeeInDatabase('user_farms', ['farm_id' => $f['id']]);
        $this->seeInDatabase('activity_logs', ['action' => 'DELETE', 'entity_type' => 'FARM', 'entity_id' => $f['id']]);
        $this->assertSame(404, $this->code(static fn () => $farms->deleteFarm($owner, $f['id'])));
    }

    public function testTambahPeternakanDanValidasi(): void
    {
        $farms = new Farms();
        $owner = (new Auth())->row(1);
        $f     = $farms->createFarm($owner, ['code' => 'cap-d01', 'name' => 'Peternakan Uji', 'capacity' => 50]);
        $this->assertSame(['CAP-D01', 30, 'AKTIF'], [$f['code'], $f['weighing_interval_days'], $f['status']]);
        $this->assertSame(422, $this->code(static fn () => $farms->createFarm($owner, ['code' => 'CAP-D01', 'name' => 'Dobel', 'capacity' => 50])));
        $this->assertSame(422, $this->code(static fn () => $farms->createFarm($owner, ['code' => 'D01', 'name' => 'Salah', 'capacity' => 50])));
        $this->assertSame(422, $this->code(static fn () => $farms->createBarn($owner, ['farm_id' => $f['id'], 'name' => 'Kandang', 'barn_type' => 'GUDANG', 'capacity' => 5])));
    }
}
