<?php

namespace App\Libraries;

/**
 * Bentuk respon dibuat di Postgres (to_jsonb / jsonb_build_object) agar tipe angka, boolean, dan tanggal
 * sesuai yang diharapkan frontend tanpa konversi di PHP (driver Postgre CI4 mengembalikan semuanya sebagai string).
 */
class Pg
{
    /** Kolom `j` (jsonb) dari setiap baris → array PHP. */
    public static function rows(string $sql, array $binds = []): array
    {
        return array_map(static fn ($r) => json_decode($r['j'], true), db_connect()->query($sql, $binds)->getResultArray());
    }

    public static function row(string $sql, array $binds = []): ?array
    {
        return self::rows($sql, $binds)[0] ?? null;
    }

    /** Daftar id → literal array Postgres untuk `= ANY(?::bigint[])` (aman untuk daftar kosong, tidak seperti IN ()). */
    public static function ids(array $ids): string
    {
        return '{' . implode(',', array_map('intval', $ids)) . '}';
    }
}
