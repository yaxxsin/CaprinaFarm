<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Data master yang dibutuhkan production: peran, ras, jenis pakan.
 * Jenis vaksin sengaja TIDAK diisi di sini: jadwal vaksin bawaan disusun bersama dokter hewan (prd.md → Keputusan terbuka).
 */
class MasterSeeder extends Seeder
{
    public function run(): void
    {
        $this->db->table('roles')->insertBatch([
            ['id' => 1, 'code' => 'OWNER', 'name' => 'Owner'],
            ['id' => 2, 'code' => 'FARM_MANAGER', 'name' => 'Farm Manager'],
            ['id' => 3, 'code' => 'OPERATOR', 'name' => 'Petugas Kandang'],
            ['id' => 4, 'code' => 'VET', 'name' => 'Dokter Hewan'],
        ]);
        $this->db->table('breeds')->insertBatch(array_map(static fn ($n) => ['name' => $n], ['Etawa', 'Boer', 'Jawarandu', 'Kacang', 'Cross Dorper', 'Lainnya']));
        $this->db->table('feed_types')->insertBatch([
            ['name' => 'Hijauan segar', 'category' => 'HIJAUAN', 'default_unit' => 'KG'],
            ['name' => 'Konsentrat', 'category' => 'KONSENTRAT', 'default_unit' => 'KG'],
            ['name' => 'Silase', 'category' => 'SILASE', 'default_unit' => 'KG'],
            ['name' => 'Mineral blok', 'category' => 'MINERAL', 'default_unit' => 'GRAM'],
        ]);
    }
}
