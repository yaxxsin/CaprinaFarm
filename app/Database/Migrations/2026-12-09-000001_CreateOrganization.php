<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * erd.md §1 Organisasi dan akses: roles, users, user_tokens, farms, user_farms, barns.
 * SQL langsung karena Forge tidak mendukung identity, citext, dan indeks parsial.
 */
class CreateOrganization extends Migration
{
    public function up(): void
    {
        $audit = 'created_at timestamptz NOT NULL DEFAULT now(), created_by bigint REFERENCES users(id), updated_at timestamptz, updated_by bigint REFERENCES users(id)';

        $this->db->query('CREATE EXTENSION IF NOT EXISTS citext');
        $this->db->query('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        $this->db->query("CREATE TABLE roles (
            id smallint PRIMARY KEY,
            code text NOT NULL UNIQUE CHECK (code IN ('OWNER','FARM_MANAGER','OPERATOR','VET')),
            name text NOT NULL
        )");

        $this->db->query('CREATE TABLE users (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            role_id smallint NOT NULL REFERENCES roles(id),
            full_name text NOT NULL,
            email citext NOT NULL UNIQUE,
            phone text,
            password_hash text NOT NULL,
            must_change_password boolean NOT NULL DEFAULT true,
            is_active boolean NOT NULL DEFAULT true,
            failed_login_count smallint NOT NULL DEFAULT 0,
            locked_until timestamptz,
            last_login_at timestamptz,
            created_at timestamptz NOT NULL DEFAULT now(),
            created_by bigint,
            updated_at timestamptz,
            updated_by bigint
        )');
        $this->db->query('ALTER TABLE users ADD FOREIGN KEY (created_by) REFERENCES users(id), ADD FOREIGN KEY (updated_by) REFERENCES users(id)');

        $this->db->query('CREATE TABLE user_tokens (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            user_id bigint NOT NULL REFERENCES users(id),
            token_hash text NOT NULL UNIQUE,
            device_name text,
            expires_at timestamptz NOT NULL,
            revoked_at timestamptz,
            last_used_at timestamptz,
            created_at timestamptz NOT NULL DEFAULT now()
        )');
        $this->db->query('CREATE INDEX ix_user_tokens_user ON user_tokens (user_id) WHERE revoked_at IS NULL');

        $this->db->query("CREATE TABLE farms (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            code text NOT NULL UNIQUE CHECK (code ~ '^CAP-[A-Z][0-9]{2}$'),
            name text NOT NULL,
            province text,
            city text,
            address text,
            capacity int NOT NULL CHECK (capacity > 0),
            weighing_interval_days smallint NOT NULL DEFAULT 30 CHECK (weighing_interval_days > 0),
            manager_user_id bigint REFERENCES users(id),
            status text NOT NULL DEFAULT 'AKTIF' CHECK (status IN ('AKTIF','NONAKTIF')),
            {$audit}
        )");

        $this->db->query('CREATE TABLE user_farms (
            user_id bigint NOT NULL REFERENCES users(id),
            farm_id bigint NOT NULL REFERENCES farms(id),
            PRIMARY KEY (user_id, farm_id)
        )');

        $this->db->query("CREATE TABLE barns (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            farm_id bigint NOT NULL REFERENCES farms(id),
            name text NOT NULL,
            barn_type text NOT NULL CHECK (barn_type IN ('INDUKAN','PEMBESARAN','KARANTINA','ANAK','PEJANTAN')),
            capacity int NOT NULL CHECK (capacity > 0),
            pic_name text,
            status text NOT NULL DEFAULT 'AKTIF' CHECK (status IN ('AKTIF','NONAKTIF')),
            {$audit},
            UNIQUE (farm_id, name)
        )");
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS barns, user_farms, farms, user_tokens, users, roles CASCADE');
    }
}
