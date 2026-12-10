<?php

namespace Tests\Database;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/** Skema erd.md + DemoSeeder di PostgreSQL sungguhan (DB caprina_test). */
final class SchemaTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = true;
    protected $namespace   = 'App';
    protected $seed        = \App\Database\Seeds\DemoSeeder::class;
    protected $seedOnce    = true;

    public function testDemoSeederMengisiDataContoh(): void
    {
        $this->assertSame(24, (int) $this->db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name <> 'migrations'")->getRow()->n);
        $this->seeNumRecords(60, 'animals', []);
        $this->seeNumRecords(58, 'animals', ['life_status' => 'AKTIF']);
        $this->seeNumRecords(60, 'weighings', ['is_initial' => true]);
        $this->seeNumRecords(60, 'animal_tags', ['removed_at' => null]);
        // eartag citext: pencarian tidak peka huruf besar-kecil
        $this->assertSame(7, (int) $this->db->query("SELECT id FROM animals WHERE tag_code = 'cap-000007'")->getRow()->id);
    }

    /** @dataProvider aturanDitolak */
    public function testConstraintErdMenolakDataSalah(string $sql): void
    {
        $this->db->transException(true)->transBegin(); // tanpa transException, error di dalam transaksi tidak dilempar
        try {
            $this->expectException(DatabaseException::class);
            $this->db->query($sql);
        } finally {
            $this->db->transRollback();
            $this->db->resetTransStatus(); // mode strict CI4: status gagal terbawa ke tes berikutnya
        }
    }

    public static function aturanDitolak(): array
    {
        return [
            'bobot > 150 kg'          => ["INSERT INTO weighings (animal_id, weighed_at, weight_kg, created_by) VALUES (1, now(), 151, 1)"],
            'BCS bukan kelipatan 0,5' => ["INSERT INTO weighings (animal_id, weighed_at, weight_kg, bcs, created_by) VALUES (1, now(), 30, 3.2, 1)"],
            'dua bobot awal'          => ["INSERT INTO weighings (animal_id, weighed_at, weight_kg, is_initial, created_by) VALUES (1, now(), 30, true, 1)"],
            'dua kasus terbuka'       => ["INSERT INTO health_records (animal_id, opened_at, initial_condition, examiner_user_id, created_by) VALUES (11, now(), 'MONITORING', 4, 4)"],
            'kasus selesai tanpa hasil' => ["INSERT INTO health_records (animal_id, opened_at, initial_condition, case_status, closed_at, examiner_user_id, created_by) VALUES (1, now(), 'SEHAT', 'SELESAI', now(), 4, 4)"],
            'dua tag aktif'           => ["INSERT INTO animal_tags (animal_id, tag_code, installed_at, created_by) VALUES (1, 'CAP-999999', now(), 1)"],
            'eartag dipakai ulang'    => ["INSERT INTO animal_tags (animal_id, tag_code, installed_at, removed_at, remove_reason, created_by) VALUES (2, 'cap-000001', now(), now(), 'RUSAK', 1)"],
            'induk = diri sendiri'    => ['UPDATE animals SET dam_id = id WHERE id = 1'],
            'kode farm salah format'  => ["INSERT INTO farms (code, name, capacity, created_by) VALUES ('CAP-1', 'X', 10, 1)"],
            'kandang kembar di farm'  => ["INSERT INTO barns (farm_id, name, barn_type, capacity, created_by) VALUES (1, 'Kandang A-01', 'INDUKAN', 10, 1)"],
            'pakan individual > 1 ekor' => ["INSERT INTO feedings (barn_id, animal_id, fed_at, heads_count, created_by) VALUES (1, 1, now(), 5, 3)"],
            'vaksin lewat kedaluwarsa' => ["INSERT INTO vaccinations (animal_id, vaccine_type_id, vaccinated_at, batch_no, batch_expiry, dose, dose_unit, route, vaccinator_user_id, created_by) VALUES (1, 1, '2026-12-01', 'B', '2026-11-01', 2, 'ml', 'IM', 4, 4)"],
            'sync ditolak tanpa alasan' => ["INSERT INTO offline_submissions (client_ref_id, user_id, entity_type, status, payload_hash) VALUES (gen_random_uuid(), 3, 'WEIGHING', 'DITOLAK', 'h')"],
        ];
    }
}
