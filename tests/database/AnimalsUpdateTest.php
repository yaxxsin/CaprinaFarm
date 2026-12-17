<?php

namespace Tests\Database;

use App\Libraries\ApiError;
use App\Services\Animals;
use App\Services\Auth;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/** Ubah data ternak (PATCH /animals/{id}): peran, akses per peternakan, validasi, dan aturan silsilah. */
final class AnimalsUpdateTest extends CIUnitTestCase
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

    private function animalIn(int $farmId, string $sex = 'BETINA'): int
    {
        return (int) $this->db->query('SELECT id FROM animals WHERE farm_id = ? AND sex = ? ORDER BY id LIMIT 1', [$farmId, $sex])->getRow()->id;
    }

    public function testUbahDataDanLog(): void
    {
        $owner = (new Auth())->row(1);
        $id    = $this->animalIn(1);
        $a     = (new Animals())->update($owner, $id, ['name' => '  Melati ', 'category' => 'SIAP_JUAL', 'birth_date' => '2024-01-15', 'birth_date_estimated' => true, 'national_tag_no' => 'NAS-001']);
        $this->assertSame('Melati', $a['name']);
        $this->assertSame('SIAP_JUAL', $a['category']);
        $this->assertSame('2024-01-15', $a['birth_date']);
        $this->assertTrue($a['birth_date_estimated']);
        $this->seeInDatabase('activity_logs', ['action' => 'UPDATE', 'entity_type' => 'ANIMAL', 'entity_id' => $id]);

        // field yang tidak dikirim tetap
        $this->assertSame('Melati', (new Animals())->update($owner, $id, ['category' => 'INDUKAN'])['name']);
    }

    public function testPeranDanAkses(): void
    {
        $auth    = new Auth();
        $animals = new Animals();
        $manager = $auth->row(2); // ditugaskan di farm 1
        $this->assertSame(200, $this->code(fn () => $animals->update($manager, $this->animalIn(1), ['name' => 'Oke'])));
        $this->assertSame(403, $this->code(fn () => $animals->update($manager, $this->animalIn(2), ['name' => 'Bukan farmnya'])));
        $this->assertSame(404, $this->code(static fn () => $animals->update($manager, 999999, ['name' => 'X'])));
    }

    public function testValidasi(): void
    {
        $owner   = (new Auth())->row(1);
        $animals = new Animals();
        $id      = $this->animalIn(1);
        $animals->update($owner, $this->animalIn(2), ['national_tag_no' => 'NAS-777']);
        $this->assertSame(422, $this->code(static fn () => $animals->update($owner, $id, ['national_tag_no' => 'NAS-777'])));
        $this->assertSame(422, $this->code(static fn () => $animals->update($owner, $id, ['birth_date' => gmdate('Y-m-d', strtotime('+2 day'))])));
        $this->assertSame(422, $this->code(static fn () => $animals->update($owner, $id, ['birth_date' => '2024-02-30'])));
        $this->assertSame(422, $this->code(static fn () => $animals->update($owner, $id, ['sex' => 'X'])));
        $this->assertSame(422, $this->code(static fn () => $animals->update($owner, $id, ['breed_id' => 999])));
    }

    public function testKelaminTerkunciJikaSudahJadiInduk(): void
    {
        $owner = (new Auth())->row(1);
        $dam   = $this->animalIn(1);
        $kid   = $this->animalIn(1, 'JANTAN');
        $this->db->query('UPDATE animals SET dam_id = ? WHERE id = ?', [$dam, $kid]);
        $this->assertSame(422, $this->code(static fn () => (new Animals())->update($owner, $dam, ['sex' => 'JANTAN'])));
        $this->assertSame('JANTAN', (new Animals())->update($owner, $kid, ['sex' => 'JANTAN'])['sex']);
    }
}
