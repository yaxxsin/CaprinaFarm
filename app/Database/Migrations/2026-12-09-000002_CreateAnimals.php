<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** erd.md §2 Ternak dan identitas: breeds, animals, animal_tags, animal_movements (animal_photos di migration 3). */
class CreateAnimals extends Migration
{
    public function up(): void
    {
        $audit = 'created_at timestamptz NOT NULL DEFAULT now(), created_by bigint NOT NULL REFERENCES users(id), updated_at timestamptz, updated_by bigint REFERENCES users(id)';

        $this->db->query('CREATE TABLE breeds (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            name text NOT NULL UNIQUE,
            is_active boolean NOT NULL DEFAULT true,
            created_at timestamptz NOT NULL DEFAULT now(), created_by bigint REFERENCES users(id), updated_at timestamptz, updated_by bigint REFERENCES users(id)
        )');

        $this->db->query("CREATE TABLE animals (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            tag_code citext NOT NULL UNIQUE,
            national_tag_no text,
            name text,
            breed_id bigint NOT NULL REFERENCES breeds(id),
            sex text NOT NULL CHECK (sex IN ('JANTAN','BETINA')),
            birth_date date,
            birth_date_estimated boolean NOT NULL DEFAULT false,
            category text NOT NULL CHECK (category IN ('INDUKAN','BAKALAN','PEMBESARAN','PEJANTAN','SIAP_JUAL')),
            farm_id bigint NOT NULL REFERENCES farms(id),
            barn_id bigint NOT NULL REFERENCES barns(id),
            life_status text NOT NULL DEFAULT 'AKTIF' CHECK (life_status IN ('AKTIF','TERJUAL','MATI','AFKIR')),
            life_status_date date,
            health_status text NOT NULL DEFAULT 'SEHAT' CHECK (health_status IN ('SEHAT','MONITORING','PERAWATAN','KARANTINA')),
            sire_id bigint REFERENCES animals(id),
            dam_id bigint REFERENCES animals(id),
            sire_external text,
            dam_external text,
            origin text NOT NULL DEFAULT 'INTERNAL' CHECK (origin IN ('INTERNAL','BELI','HIBAH','LAINNYA')),
            origin_note text,
            main_photo_id bigint,
            last_weight_kg numeric(6,2),
            last_weighed_at date,
            {$audit},
            deleted_at timestamptz,
            CHECK (sire_id IS NULL OR sire_id <> id),
            CHECK (dam_id IS NULL OR dam_id <> id)
        )");
        $this->db->query('CREATE UNIQUE INDEX ux_animals_national_tag ON animals (national_tag_no) WHERE national_tag_no IS NOT NULL');
        $this->db->query('CREATE INDEX ix_animals_farm_status ON animals (farm_id, life_status, barn_id)');
        $this->db->query("CREATE INDEX ix_animals_farm_health ON animals (farm_id, health_status) WHERE life_status = 'AKTIF'");
        $this->db->query('CREATE INDEX ix_animals_name_trgm ON animals USING gin (name gin_trgm_ops)');
        $this->db->query('CREATE INDEX ix_animals_sire ON animals (sire_id)');
        $this->db->query('CREATE INDEX ix_animals_dam ON animals (dam_id)');

        $this->db->query("CREATE TABLE animal_tags (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            animal_id bigint NOT NULL REFERENCES animals(id),
            tag_code citext NOT NULL UNIQUE,
            symbology text NOT NULL DEFAULT 'QR' CHECK (symbology IN ('QR','CODE128')),
            installed_at timestamptz NOT NULL,
            removed_at timestamptz,
            remove_reason text CHECK (remove_reason IN ('HILANG','RUSAK','TIDAK_TERBACA')),
            {$audit},
            CHECK (removed_at IS NULL OR remove_reason IS NOT NULL)
        )");
        $this->db->query('CREATE UNIQUE INDEX ux_animal_tags_active ON animal_tags (animal_id) WHERE removed_at IS NULL');

        $this->db->query("CREATE TABLE animal_movements (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            animal_id bigint NOT NULL REFERENCES animals(id),
            movement_type text NOT NULL CHECK (movement_type IN ('PINDAH_KANDANG','UBAH_STATUS','BATAL_STATUS')),
            from_barn_id bigint REFERENCES barns(id),
            to_barn_id bigint REFERENCES barns(id),
            from_status text CHECK (from_status IN ('AKTIF','TERJUAL','MATI','AFKIR')),
            to_status text CHECK (to_status IN ('AKTIF','TERJUAL','MATI','AFKIR')),
            moved_at timestamptz NOT NULL,
            reason text,
            {$audit},
            CHECK (movement_type <> 'PINDAH_KANDANG' OR to_barn_id IS NOT NULL),
            CHECK (movement_type = 'PINDAH_KANDANG' OR to_status IS NOT NULL)
        )");
        $this->db->query('CREATE INDEX ix_movements_animal ON animal_movements (animal_id, moved_at DESC)');
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS animal_movements, animal_tags, animals, breeds CASCADE');
    }
}
