<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Ras Cross Dorper untuk database yang sudah berisi master data; instalasi baru mendapatkannya dari MasterSeeder. */
class AddBreedCrossDorper extends Migration
{
    public function up(): void
    {
        $this->db->query("INSERT INTO breeds (name) SELECT 'Cross Dorper'
            WHERE EXISTS (SELECT 1 FROM breeds) AND NOT EXISTS (SELECT 1 FROM breeds WHERE name = 'Cross Dorper')");
    }

    public function down(): void
    {
        $this->db->query("DELETE FROM breeds WHERE name = 'Cross Dorper' AND NOT EXISTS (SELECT 1 FROM animals a WHERE a.breed_id = breeds.id)");
    }
}
