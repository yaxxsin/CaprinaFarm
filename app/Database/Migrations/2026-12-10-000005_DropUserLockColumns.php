<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Kunci login pindah ke cache per email + IP (Auth::login), jadi kolom kunci per akun tidak dipakai lagi. */
class DropUserLockColumns extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE users DROP COLUMN failed_login_count, DROP COLUMN locked_until');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE users ADD COLUMN failed_login_count smallint NOT NULL DEFAULT 0, ADD COLUMN locked_until timestamptz');
    }
}
