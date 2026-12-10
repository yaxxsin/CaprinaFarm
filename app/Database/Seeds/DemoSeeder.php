<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Data contoh dev/tes (6 akun, 3 peternakan, 60 ternak deterministik). Angka di tes kontrak tests/js bergantung pada data ini.
 * Jangan dijalankan di production: kata sandinya ada di tests/_support (tidak ikut image production).
 * Jalankan di DB kosong: php spark migrate:refresh -n App && php spark db:seed DemoSeeder
 */
class DemoSeeder extends Seeder
{
    private const OWNER = 1;
    private const VET   = 4;

    /** Kata sandi semua akun contoh; dipakai juga oleh tes PHPUnit dan tests/js/_client.mjs. */
    public static function password(): string
    {
        $file = ROOTPATH . 'tests/_support/demo-password.txt';
        if (! is_file($file)) {
            throw new RuntimeException('tests/_support/demo-password.txt tidak ada (DemoSeeder hanya untuk dev/tes).');
        }

        return trim((string) file_get_contents($file));
    }

    public function run(): void
    {
        $this->call('MasterSeeder');
        $this->db->transStart();
        $this->organization();
        $this->db->table('vaccine_types')->insertBatch([
            ['name' => 'Vaksin PMK (contoh)', 'target_disease' => 'Penyakit Mulut dan Kuku', 'default_dose' => 2, 'dose_unit' => 'ml', 'route' => 'IM', 'repeat_interval_days' => 180],
            ['name' => 'Vaksin Antraks (contoh)', 'target_disease' => 'Antraks', 'default_dose' => 1, 'dose_unit' => 'ml', 'route' => 'SC', 'repeat_interval_days' => 365],
            ['name' => 'Obat cacing (contoh)', 'target_disease' => 'Cacingan', 'default_dose' => 5, 'dose_unit' => 'ml', 'route' => 'ORAL', 'repeat_interval_days' => 90],
        ]);
        $animals = $this->animals();
        $this->healthAndVaccines($animals);
        $this->feedings($animals);
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new RuntimeException('DemoSeeder gagal; transaksi dibatalkan.');
        }
    }

    private function organization(): void
    {
        $hash = password_hash(self::password(), PASSWORD_DEFAULT);

        $users = [
            [1, 'Hendra Wijaya', 'owner@caprina.test', '081200000001', false, true],
            [2, 'Sri Rahayu', 'manager@caprina.test', '081200000002', false, true],
            [3, 'Dedi Saputra', 'petugas@caprina.test', '081200000003', false, true],
            [4, 'drh. Rina Putri', 'dokter@caprina.test', '081200000004', false, true],
            [3, 'Agus Nonaktif', 'nonaktif@caprina.test', '081200000005', false, false],
            [3, 'Budi Baru', 'baru@caprina.test', '081200000006', true, true],
        ];
        $this->db->table('users')->insertBatch(array_map(static fn ($u) => [
            'role_id' => $u[0], 'full_name' => $u[1], 'email' => $u[2], 'phone' => $u[3], 'password_hash' => $hash, 'must_change_password' => $u[4], 'is_active' => $u[5],
        ], $users));
        $this->expectIds('users', count($users));

        $this->db->table('farms')->insertBatch([
            ['code' => 'CAP-A01', 'name' => 'Peternakan Lembang', 'province' => 'Jawa Barat', 'city' => 'Bandung Barat', 'capacity' => 120, 'weighing_interval_days' => 30, 'manager_user_id' => 2, 'created_by' => self::OWNER],
            ['code' => 'CAP-B01', 'name' => 'Peternakan Bogor', 'province' => 'Jawa Barat', 'city' => 'Bogor', 'capacity' => 90, 'weighing_interval_days' => 30, 'manager_user_id' => null, 'created_by' => self::OWNER],
            ['code' => 'CAP-C01', 'name' => 'Peternakan Semarang', 'province' => 'Jawa Tengah', 'city' => 'Ungaran', 'capacity' => 80, 'weighing_interval_days' => 21, 'manager_user_id' => null, 'created_by' => self::OWNER],
        ]);
        $this->expectIds('farms', 3);
        $this->db->table('user_farms')->insertBatch(array_map(static fn ($p) => ['user_id' => $p[0], 'farm_id' => $p[1]], [[2, 1], [3, 1], [4, 1], [4, 2], [5, 1], [6, 1]]));

        $barns = [[1, 'Kandang A-01', 'INDUKAN', 40], [1, 'Kandang A-02', 'PEMBESARAN', 40], [1, 'Kandang A-03', 'KARANTINA', 10], [2, 'Kandang B-01', 'INDUKAN', 40],
            [2, 'Kandang B-02', 'PEMBESARAN', 40], [3, 'Kandang C-01', 'PEMBESARAN', 40], [3, 'Kandang C-02', 'PEJANTAN', 20]];
        $this->db->table('barns')->insertBatch(array_map(static fn ($b) => ['farm_id' => $b[0], 'name' => $b[1], 'barn_type' => $b[2], 'capacity' => $b[3], 'created_by' => self::OWNER], $barns));
        $this->expectIds('barns', count($barns));
    }

    /** 60 ekor deterministik + tanggal masuk, tag, dua penimbangan, dan perubahan status. */
    private function animals(): array
    {
        $barnsOf = [1 => [1, 2], 2 => [4, 5], 3 => [6, 7]]; // kandang non-karantina per farm, urut id
        $cats    = ['INDUKAN', 'BAKALAN', 'PEMBESARAN', 'PEJANTAN', 'SIAP_JUAL'];
        $names   = ['Melati', 'Bima', 'Sekar', 'Jaka', 'Mawar', 'Arjuna', 'Sari', 'Raja', '', ''];
        $rows    = [];
        for ($k = 0; $k < 60; $k++) {
            $i      = $k + 1;
            $farm   = $k % 3 + 1;
            $health = $i % 17 === 0 ? 'PERAWATAN' : ($i % 11 === 0 ? 'MONITORING' : ($i % 23 === 0 ? 'KARANTINA' : 'SEHAT'));
            $life   = $i === 58 ? 'TERJUAL' : ($i === 59 ? 'MATI' : 'AKTIF');
            $last   = sprintf('2026-%02d-%02d', $i % 4 ? 12 : 10, $i % 8 + 1);
            $kg     = round(22 + ($i * 7) % 35 + ($i % 10) / 10, 1);
            $rows[] = [
                'tag_code' => sprintf('CAP-%06d', $i), 'name' => $names[$k % 10] ?: null, 'breed_id' => $k % 4 + 1, 'sex' => $i % 2 ? 'BETINA' : 'JANTAN',
                'birth_date' => sprintf('%d-%02d-%02d', 2023 + $k % 3, $k % 12 + 1, $k % 27 + 1), 'birth_date_estimated' => $i % 5 === 0,
                'category' => $cats[$k % 5], 'farm_id' => $farm, 'barn_id' => $health === 'KARANTINA' && $farm === 1 ? 3 : $barnsOf[$farm][$k % 2],
                'life_status' => $life, 'life_status_date' => $life === 'AKTIF' ? null : '2026-11-12', 'health_status' => $health,
                'origin' => $i % 4 ? 'INTERNAL' : 'BELI', 'last_weight_kg' => $kg, 'last_weighed_at' => $last,
                // tanggal masuk: tersebar setahun terakhir, minimal 20 hari sebelum timbang terakhir
                'created_at' => min(self::addDays('2025-12-15', ($i * 37) % 360), self::addDays($last, -20)) . 'T08:00:00Z', 'created_by' => self::OWNER,
            ];
        }
        $this->db->table('animals')->insertBatch($rows);
        $this->expectIds('animals', 60);

        $tags = $weighings = $moves = [];
        foreach ($rows as $k => $a) {
            $id          = $k + 1;
            $tags[]      = ['animal_id' => $id, 'tag_code' => $a['tag_code'], 'installed_at' => $a['created_at'], 'created_by' => self::OWNER];
            $weighings[] = ['animal_id' => $id, 'weighed_at' => $a['created_at'], 'weight_kg' => max(5, $a['last_weight_kg'] - 3 - $id % 5), 'is_initial' => true, 'note' => 'Bobot awal registrasi', 'created_at' => $a['created_at'], 'created_by' => self::OWNER];
            $weighings[] = ['animal_id' => $id, 'weighed_at' => $a['last_weighed_at'] . 'T08:00:00Z', 'weight_kg' => $a['last_weight_kg'], 'is_initial' => false, 'note' => 'Penimbangan rutin', 'created_at' => $a['last_weighed_at'] . 'T08:00:00Z', 'created_by' => self::OWNER];
            if ($a['life_status'] !== 'AKTIF') {
                $moves[] = ['animal_id' => $id, 'movement_type' => 'UBAH_STATUS', 'from_status' => 'AKTIF', 'to_status' => $a['life_status'], 'moved_at' => $a['life_status_date'] . 'T08:00:00Z', 'reason' => 'Data awal', 'created_by' => self::OWNER];
            }
        }
        $this->db->table('animal_tags')->insertBatch($tags);
        $this->db->table('weighings')->insertBatch($weighings);
        $this->db->table('animal_movements')->insertBatch($moves);

        return $rows;
    }

    /** Ternak tidak Sehat punya kasus terbuka; semua divaksin PMK, kelipatan 4 juga obat cacing. */
    private function healthAndVaccines(array $animals): void
    {
        $cases = $vacc = [];
        foreach ($animals as $k => $a) {
            $id = $k + 1;
            if ($a['health_status'] !== 'SEHAT') {
                $cases[] = ['animal_id' => $id, 'opened_at' => '2026-12-01T09:00:00Z', 'initial_condition' => $a['health_status'], 'symptom_tags' => '{"nafsu makan turun"}', 'examiner_user_id' => self::VET, 'created_by' => self::VET];
            }
            $pmk    = sprintf('2026-%02d-%02d', 6 + $id % 4, $id % 28 + 1);
            $vacc[] = $this->vaccination($id, 1, $pmk, 180, 'PMK-2606', 2, 'IM');
            if ($id % 4 === 0) {
                $vacc[] = $this->vaccination($id, 3, sprintf('2026-09-%02d', $id % 20 + 1), 90, 'OC-0926', 5, 'ORAL');
            }
        }
        $this->db->table('health_records')->insertBatch($cases);
        $this->db->table('vaccinations')->insertBatch($vacc);
    }

    private function vaccination(int $animal, int $type, string $date, int $repeat, string $batch, float $dose, string $route): array
    {
        return ['animal_id' => $animal, 'vaccine_type_id' => $type, 'vaccinated_at' => $date, 'next_due_date' => self::addDays($date, $repeat), 'batch_no' => $batch,
            'batch_expiry' => self::addDays($date, 365), 'dose' => $dose, 'dose_unit' => 'ml', 'route' => $route, 'vaccinator_user_id' => self::VET, 'created_by' => self::VET];
    }

    /** Pakan setahun ke belakang dari hari ini: 60 hari terakhir harian, sebelumnya mingguan (×7). */
    private function feedings(array $animals): void
    {
        $heads = [];
        foreach ($animals as $a) {
            if ($a['life_status'] === 'AKTIF') {
                $heads[$a['barn_id']] = ($heads[$a['barn_id']] ?? 0) + 1;
            }
        }
        ksort($heads);
        $feedings = $lines = [];
        for ($d = 365; $d >= 1; $d -= $d > 60 ? 7 : 1) {
            $mult = $d > 60 ? 7 : 1;
            $day  = self::addDays(gmdate('Y-m-d'), -$d);
            foreach ($heads as $barn => $n) {
                $feedings[] = ['barn_id' => $barn, 'fed_at' => "{$day}T07:15:00Z", 'heads_count' => $n, 'created_at' => "{$day}T07:15:00Z", 'created_by' => 3];
                $lines[]    = [round($mult * $n * (3.3 + (($d + $barn) % 5) / 10), 1), round($mult * $n * 0.5, 1)];
            }
        }
        $this->db->table('feedings')->insertBatch($feedings, null, 500);
        $first = (int) $this->db->query('SELECT min(id) AS id FROM feedings')->getRow()->id;
        $rows  = [];
        foreach ($lines as $idx => [$hijauan, $konsentrat]) {
            $rows[] = ['feeding_id' => $first + $idx, 'feed_type_id' => 1, 'quantity' => $hijauan, 'unit' => 'KG', 'quantity_kg' => $hijauan];
            $rows[] = ['feeding_id' => $first + $idx, 'feed_type_id' => 2, 'quantity' => $konsentrat, 'unit' => 'KG', 'quantity_kg' => $konsentrat];
        }
        $this->db->table('feeding_lines')->insertBatch($rows, null, 1000);
    }

    private static function addDays(string $date, int $n): string
    {
        return gmdate('Y-m-d', strtotime(substr($date, 0, 10) . " {$n} days UTC"));
    }

    /** Tes kontrak memakai id tetap (ternak 1–60, dll.): DB harus kosong saat seeder dijalankan. */
    private function expectIds(string $table, int $n): void
    {
        $r = $this->db->query("SELECT min(id) AS lo, max(id) AS hi, count(*) AS c FROM {$table}")->getRow();
        if ((int) $r->lo !== 1 || (int) $r->hi !== $n || (int) $r->c !== $n) {
            throw new RuntimeException("DemoSeeder: id {$table} harus 1–{$n}. Jalankan di DB kosong (migrate:refresh).");
        }
    }
}
