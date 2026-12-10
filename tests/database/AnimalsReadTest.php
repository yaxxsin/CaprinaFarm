<?php

namespace Tests\Database;

use App\Libraries\ApiError;
use App\Services\Animals;
use App\Services\Auth;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/** Endpoint baca B3 di atas DemoSeeder (tes kontrak baru menyentuhnya setelah /sync ada di B4). */
final class AnimalsReadTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = \App\Database\Seeds\DemoSeeder::class;
    protected $seedOnce    = true;

    private function user(int $id): array
    {
        return (new Auth())->row($id);
    }

    public function testDaftarTipeDataDanFilter(): void
    {
        $r = (new Animals())->list($this->user(3), ['per_page' => '5']);
        $this->assertSame(20, $r['total']); // petugas: hanya farm 1
        $this->assertSame(58, $r['items'][0]['id']);
        $this->assertIsInt($r['items'][0]['farm_id']);
        $this->assertIsBool($r['items'][0]['birth_date_estimated']);
        $this->assertSame([], $r['items'][0]['previous_tags']);

        // ?alert=case = ternak aktif dengan kasus terbuka (ternak 59 mati tidak dihitung)
        $owner = $this->user(1);
        $cases = (new Animals())->list($owner, ['alert' => 'case', 'per_page' => '100'])['items'];
        $this->assertNotEmpty($cases);
        foreach ($cases as $a) {
            $this->assertSame('AKTIF', $a['life_status']);
            $this->assertNotNull($a['open_case']);
        }
        $this->assertSame(1, (new Animals())->list($owner, ['q' => 'cap-000004'])['total']);
        $this->assertSame(0, (new Animals())->list($owner, ['q' => '%'])['total']); // wildcard di-escape
    }

    public function testDetailTimelineDanAkses(): void
    {
        $vet = $this->user(4);
        $d   = (new Animals())->detail($vet, 11);
        $this->assertSame('MONITORING', $d['open_case']['initial_condition']);
        $this->assertSame('CAP-000011', $d['tags'][0]['tag_code']);
        $this->assertSame(1, $d['next_vaccination']['vaccine_type_id']);

        $types = array_column((new Animals())->timeline($this->user(1), 58, null), 'type');
        sort($types);
        $this->assertSame(['REGISTRASI', 'TIMBANG', 'TIMBANG', 'UBAH_STATUS', 'VAKSIN'], $types);
        $tl = (new Animals())->timeline($this->user(1), 4, 'VAKSIN');
        $this->assertCount(2, $tl); // PMK + obat cacing
        $this->assertSame('drh. Rina Putri', $tl[0]['by']);

        $this->assertApiError(403, static fn () => (new Animals())->detail($vet, 3)); // farm 3, dokter hanya farm 1–2
        $this->assertApiError(404, static fn () => (new Animals())->detail($vet, 999));
        $this->assertApiError(403, static fn () => (new Animals())->timeline($vet, 999, null));
    }

    public function testScanMencatatLogDanMembedakanHasil(): void
    {
        $op = $this->user(3);
        $this->assertSame(1, (new Animals())->scan($op, ' caprina:cap-000001 ')['animal']['id']);
        $this->assertApiError(403, static fn () => (new Animals())->scan($op, 'CAP-000002'));
        $this->assertApiError(404, static fn () => (new Animals())->scan($op, 'TIDAK-ADA'));
        $this->assertSame(['FOUND', 'NOT_FOUND', 'OTHER_FARM'], array_column($this->db->query('SELECT result FROM scan_logs ORDER BY result')->getResultArray(), 'result'));
        $this->assertSame('Dedi Saputra', (new Animals())->scans($op, 1)[0]['user_name']);
    }

    private function assertApiError(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Harusnya ApiError {$status}");
        } catch (ApiError $e) {
            $this->assertSame($status, $e->status, $e->getMessage());
        }
    }
}
