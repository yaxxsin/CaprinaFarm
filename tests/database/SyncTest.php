<?php

namespace Tests\Database;

use App\Services\Auth;
use App\Services\Sync;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/** /sync: satu transaksi per item, gagal di tengah = tidak ada data setengah jadi, kirim ulang tidak ganda. */
final class SyncTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';
    protected $seed      = \App\Database\Seeds\DemoSeeder::class;

    private function send(array ...$items): array
    {
        return (new Sync())->run((new Auth())->row(3), ['device_id' => 'tes', 'items' => $items])['results'];
    }

    private function rows(string $table): int
    {
        return (int) $this->db->query("SELECT count(*) AS n FROM {$table}")->getRow()->n;
    }

    public function testGagalDiTabelKeduaMembatalkanSemuaTulisan(): void
    {
        [$feedings, $logs] = [$this->rows('feedings'), $this->rows('activity_logs')];
        // 0,001 kg lolos cek aplikasi (> 0) tapi jadi 0,00 di feeding_lines.quantity numeric(10,2) → CHECK gagal
        // SETELAH baris feedings ditulis.
        $r = $this->send(['client_ref_id' => '00000000-0000-4000-8000-000000000001', 'entity_type' => 'FEEDING',
            'payload' => ['barn_id' => 1, 'lines' => [['feed_type_id' => 1, 'quantity' => 0.001, 'unit' => 'KG']]]])[0];
        $this->assertSame('DITOLAK', $r['status']);
        $this->assertStringContainsString('tidak valid', $r['message']);
        $this->assertSame($feedings, $this->rows('feedings'));
        $this->assertSame($logs, $this->rows('activity_logs'));
        $this->seeInDatabase('offline_submissions', ['client_ref_id' => $r['client_ref_id'], 'status' => 'DITOLAK']);
    }

    public function testKirimUlangTidakGandaDanYangDitolakBisaDiperbaiki(): void
    {
        $weigh = static fn ($kg) => ['client_ref_id' => '00000000-0000-4000-8000-000000000002', 'entity_type' => 'WEIGHING', 'payload' => ['animal_id' => 1, 'weight_kg' => $kg]];
        $before = $this->rows('weighings');

        $this->assertSame('DITOLAK', $this->send($weigh(0))[0]['status']);
        [$a, $b] = $this->send($weigh(40), $weigh(99)); // perbaikan + duplikat dalam satu kiriman
        $this->assertSame('DITERIMA', $a['status']);
        $this->assertSame($a, $b);
        $this->assertSame($before + 1, $this->rows('weighings'));
        $this->seeInDatabase('animals', ['id' => 1, 'last_weight_kg' => '40.00']);
        $this->seeInDatabase('offline_submissions', ['client_ref_id' => $a['client_ref_id'], 'status' => 'DITERIMA', 'error_message' => null]);

        $bad = $this->send(['client_ref_id' => 'w-1', 'entity_type' => 'WEIGHING', 'payload' => []])[0];
        $this->assertSame(['DITOLAK', 'client_ref_id harus UUID.'], [$bad['status'], $bad['message']]);
    }

    public function testRegistrasiMenulisSemuaTabelSekaligus(): void
    {
        $r = $this->send(['client_ref_id' => '00000000-0000-4000-8000-000000000003', 'entity_type' => 'ANIMAL', 'payload' => [
            'tag_code' => 'caprina:baru-01', 'initial_weight_kg' => 12.5, 'breed_id' => 1, 'sex' => 'BETINA', 'birth_date' => '2026-10-01',
            'category' => 'BAKALAN', 'farm_id' => 1, 'barn_id' => 2, 'origin' => 'INTERNAL', 'registered_at' => '2026-12-01T07:00:00Z',
        ]])[0];
        $this->assertSame('DITERIMA', $r['status']);
        $id = $r['entity_id'];
        $this->seeInDatabase('animals', ['id' => $id, 'tag_code' => 'BARU-01', 'last_weighed_at' => '2026-12-01', 'client_ref_id' => $r['client_ref_id']]);
        $this->seeInDatabase('animal_tags', ['animal_id' => $id, 'tag_code' => 'BARU-01', 'removed_at' => null]);
        $this->seeInDatabase('weighings', ['animal_id' => $id, 'is_initial' => true, 'weight_kg' => '12.50']);
        $this->seeInDatabase('activity_logs', ['entity_type' => 'ANIMAL', 'entity_id' => $id, 'action' => 'CREATE']);
    }
}
