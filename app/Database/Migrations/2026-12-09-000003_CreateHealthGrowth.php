<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * erd.md §3 Kesehatan dan pertumbuhan: weighings, health_records, health_followups, vaccine_types,
 * vaccination_sessions, vaccinations; plus animal_photos (§2) karena mengacu health_records.
 */
class CreateHealthGrowth extends Migration
{
    public function up(): void
    {
        $audit  = 'created_at timestamptz NOT NULL DEFAULT now(), created_by bigint NOT NULL REFERENCES users(id), updated_at timestamptz, updated_by bigint REFERENCES users(id)';
        $cond   = "('SEHAT','MONITORING','PERAWATAN','KARANTINA')";
        $routes = "('SC','IM','ORAL','LAINNYA')";

        $this->db->query("CREATE TABLE weighings (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            animal_id bigint NOT NULL REFERENCES animals(id),
            weighed_at timestamptz NOT NULL,
            weight_kg numeric(6,2) NOT NULL CHECK (weight_kg > 0 AND weight_kg <= 150),
            bcs numeric(2,1) CHECK (bcs BETWEEN 1 AND 5 AND bcs * 2 = trunc(bcs * 2)),
            is_initial boolean NOT NULL DEFAULT false,
            note text,
            {$audit},
            deleted_at timestamptz
        )");
        $this->db->query('CREATE INDEX ix_weighings_animal_date ON weighings (animal_id, weighed_at DESC)');
        $this->db->query('CREATE UNIQUE INDEX ux_weighings_initial ON weighings (animal_id) WHERE is_initial');

        $this->db->query("CREATE TABLE health_records (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            animal_id bigint NOT NULL REFERENCES animals(id),
            opened_at timestamptz NOT NULL,
            initial_condition text NOT NULL CHECK (initial_condition IN {$cond}),
            symptom_tags text[] NOT NULL DEFAULT '{}',
            symptoms_note text,
            diagnosis text,
            action_taken text,
            medicine text,
            medicine_dose text,
            case_status text NOT NULL DEFAULT 'TERBUKA' CHECK (case_status IN ('TERBUKA','SELESAI')),
            outcome text CHECK (outcome IN ('SEMBUH','MATI')),
            closed_at timestamptz,
            examiner_user_id bigint NOT NULL REFERENCES users(id),
            {$audit},
            CHECK ((case_status = 'SELESAI') = (outcome IS NOT NULL AND closed_at IS NOT NULL))
        )");
        $this->db->query("CREATE UNIQUE INDEX ux_health_open_case ON health_records (animal_id) WHERE case_status = 'TERBUKA'");
        $this->db->query('CREATE INDEX ix_health_status_opened ON health_records (case_status, opened_at)');

        $this->db->query("CREATE TABLE health_followups (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            health_record_id bigint NOT NULL REFERENCES health_records(id),
            followup_at timestamptz NOT NULL,
            condition text NOT NULL CHECK (condition IN {$cond}),
            action_taken text,
            medicine text,
            medicine_dose text,
            note text,
            examiner_user_id bigint NOT NULL REFERENCES users(id),
            {$audit}
        )");
        $this->db->query('CREATE INDEX ix_followups_record ON health_followups (health_record_id, followup_at)');

        $this->db->query("CREATE TABLE vaccine_types (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            name text NOT NULL UNIQUE,
            target_disease text,
            default_dose numeric(8,2) CHECK (default_dose > 0),
            dose_unit text NOT NULL DEFAULT 'ml',
            route text NOT NULL CHECK (route IN {$routes}),
            repeat_interval_days int CHECK (repeat_interval_days > 0),
            is_active boolean NOT NULL DEFAULT true,
            created_at timestamptz NOT NULL DEFAULT now(), created_by bigint REFERENCES users(id), updated_at timestamptz, updated_by bigint REFERENCES users(id)
        )");

        $this->db->query("CREATE TABLE vaccination_sessions (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            farm_id bigint NOT NULL REFERENCES farms(id),
            vaccine_type_id bigint NOT NULL REFERENCES vaccine_types(id),
            batch_no text NOT NULL,
            session_at timestamptz NOT NULL,
            {$audit}
        )");

        $this->db->query("CREATE TABLE vaccinations (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            animal_id bigint NOT NULL REFERENCES animals(id),
            vaccine_type_id bigint NOT NULL REFERENCES vaccine_types(id),
            session_id bigint REFERENCES vaccination_sessions(id),
            vaccinated_at date NOT NULL,
            batch_no text NOT NULL,
            batch_expiry date NOT NULL,
            dose numeric(8,2) NOT NULL CHECK (dose > 0),
            dose_unit text NOT NULL,
            route text NOT NULL CHECK (route IN {$routes}),
            next_due_date date,
            vaccinator_user_id bigint NOT NULL REFERENCES users(id),
            note text,
            {$audit},
            CHECK (batch_expiry >= vaccinated_at),
            CHECK (next_due_date IS NULL OR next_due_date > vaccinated_at)
        )");
        $this->db->query('CREATE INDEX ix_vaccinations_due ON vaccinations (next_due_date)');
        $this->db->query('CREATE INDEX ix_vaccinations_animal ON vaccinations (animal_id, vaccinated_at DESC)');

        $this->db->query("CREATE TABLE animal_photos (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            animal_id bigint NOT NULL REFERENCES animals(id),
            health_record_id bigint REFERENCES health_records(id),
            photo_type text NOT NULL CHECK (photo_type IN ('PROFIL','KESEHATAN','KEMATIAN','LAINNYA')),
            object_key text NOT NULL UNIQUE,
            thumbnail_key text,
            mime_type text NOT NULL,
            size_bytes int NOT NULL CHECK (size_bytes > 0),
            taken_at timestamptz,
            {$audit},
            deleted_at timestamptz
        )");
        $this->db->query('CREATE INDEX ix_photos_animal ON animal_photos (animal_id)');
        // animals ↔ animal_photos saling mengacu (erd.md → Contoh DDL)
        $this->db->query('ALTER TABLE animals ADD CONSTRAINT fk_animals_main_photo FOREIGN KEY (main_photo_id) REFERENCES animal_photos(id)');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE animals DROP CONSTRAINT IF EXISTS fk_animals_main_photo');
        $this->db->query('DROP TABLE IF EXISTS animal_photos, vaccinations, vaccination_sessions, vaccine_types, health_followups, health_records, weighings CASCADE');
    }
}
