<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** erd.md §4 Pakan dan §5 Sistem: feed_types, feedings, feeding_lines, scan_logs, offline_submissions, activity_logs, report_exports. */
class CreateFeedingSystem extends Migration
{
    public function up(): void
    {
        $audit = 'created_at timestamptz NOT NULL DEFAULT now(), created_by bigint NOT NULL REFERENCES users(id), updated_at timestamptz, updated_by bigint REFERENCES users(id)';
        $units = "('KG','GRAM','LITER')";

        $this->db->query("CREATE TABLE feed_types (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            name text NOT NULL UNIQUE,
            category text NOT NULL CHECK (category IN ('HIJAUAN','KONSENTRAT','SILASE','MINERAL')),
            default_unit text NOT NULL CHECK (default_unit IN {$units}),
            is_active boolean NOT NULL DEFAULT true,
            created_at timestamptz NOT NULL DEFAULT now(), created_by bigint REFERENCES users(id), updated_at timestamptz, updated_by bigint REFERENCES users(id)
        )");

        $this->db->query("CREATE TABLE feedings (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
            barn_id bigint NOT NULL REFERENCES barns(id),
            animal_id bigint REFERENCES animals(id),
            fed_at timestamptz NOT NULL,
            heads_count int NOT NULL CHECK (heads_count > 0),
            note text,
            {$audit},
            CHECK (animal_id IS NULL OR heads_count = 1)
        )");
        $this->db->query('CREATE INDEX ix_feedings_barn_date ON feedings (barn_id, fed_at DESC)');

        // quantity_kg 3 desimal: 1 gram = 0,001 kg
        $this->db->query("CREATE TABLE feeding_lines (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            feeding_id bigint NOT NULL REFERENCES feedings(id) ON DELETE CASCADE,
            feed_type_id bigint NOT NULL REFERENCES feed_types(id),
            quantity numeric(10,2) NOT NULL CHECK (quantity > 0),
            unit text NOT NULL CHECK (unit IN {$units}),
            quantity_kg numeric(10,3) NOT NULL CHECK (quantity_kg > 0),
            UNIQUE (feeding_id, feed_type_id)
        )");

        $this->db->query("CREATE TABLE scan_logs (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid UNIQUE,
            animal_id bigint REFERENCES animals(id),
            raw_code citext NOT NULL,
            result text NOT NULL CHECK (result IN ('FOUND','NOT_FOUND','OTHER_FARM')),
            scanned_at timestamptz NOT NULL,
            user_id bigint NOT NULL REFERENCES users(id),
            farm_id bigint REFERENCES farms(id),
            barn_id bigint REFERENCES barns(id),
            latitude numeric(9,6),
            longitude numeric(9,6),
            accuracy_m numeric(8,2),
            device_id text,
            CHECK ((result = 'NOT_FOUND') = (animal_id IS NULL))
        )");
        $this->db->query('CREATE INDEX ix_scans_animal ON scan_logs (animal_id, scanned_at DESC)');

        $this->db->query("CREATE TABLE offline_submissions (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            client_ref_id uuid NOT NULL UNIQUE,
            user_id bigint NOT NULL REFERENCES users(id),
            device_id text,
            entity_type text NOT NULL CHECK (entity_type IN ('ANIMAL','WEIGHING','HEALTH','VACCINATION','FEEDING','MOVEMENT','TAG','PHOTO','SCAN')),
            entity_id bigint,
            status text NOT NULL CHECK (status IN ('DITERIMA','DITOLAK')),
            error_message text,
            payload_hash text NOT NULL,
            received_at timestamptz NOT NULL DEFAULT now(),
            CHECK (status = 'DITERIMA' OR error_message IS NOT NULL)
        )");

        $this->db->query("CREATE TABLE activity_logs (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            user_id bigint REFERENCES users(id),
            farm_id bigint REFERENCES farms(id),
            action text NOT NULL CHECK (action IN ('CREATE','UPDATE','DELETE','STATUS_CHANGE','LOGIN','EXPORT')),
            entity_type text NOT NULL,
            entity_id bigint,
            before_data jsonb,
            after_data jsonb,
            ip_address inet,
            user_agent text,
            created_at timestamptz NOT NULL DEFAULT now()
        )");
        $this->db->query('CREATE INDEX ix_activity_user ON activity_logs (user_id, created_at DESC)');
        $this->db->query('CREATE INDEX ix_activity_entity ON activity_logs (entity_type, entity_id)');

        $this->db->query("CREATE TABLE report_exports (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            user_id bigint NOT NULL REFERENCES users(id),
            report_type text NOT NULL CHECK (report_type IN ('POPULASI','PERTUMBUHAN','KESEHATAN','PAKAN','KARTU_TERNAK')),
            farm_id bigint REFERENCES farms(id),
            date_from date NOT NULL,
            date_to date NOT NULL,
            format text NOT NULL CHECK (format IN ('PDF','XLSX')),
            status text NOT NULL DEFAULT 'PROSES' CHECK (status IN ('PROSES','SELESAI','GAGAL')),
            object_key text,
            finished_at timestamptz,
            created_at timestamptz NOT NULL DEFAULT now(),
            CHECK (date_from <= date_to)
        )");
        $this->db->query('CREATE INDEX ix_reports_user ON report_exports (user_id, created_at DESC)');
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS report_exports, activity_logs, offline_submissions, scan_logs, feeding_lines, feedings, feed_types CASCADE');
    }
}
