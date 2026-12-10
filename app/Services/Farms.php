<?php

namespace App\Services;

use App\Libraries\ApiError;
use App\Libraries\Pg;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Kelola peternakan dan kandang (prd.md → peran). Owner: semua peternakan, tambah/ubah peternakan dan kandang.
 * Farm Manager: hanya kandang di peternakan yang ditugaskan. Dinonaktifkan, bukan dihapus: riwayat tetap utuh.
 */
class Farms
{
    public const BARN_TYPES = ['INDUKAN', 'PEMBESARAN', 'KARANTINA', 'ANAK', 'PEJANTAN'];
    private const ACTIVE_IN  = "SELECT count(*) FROM animals a WHERE a.%s = %s.id AND a.life_status = 'AKTIF' AND a.deleted_at IS NULL";

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** Peternakan (termasuk nonaktif) beserta kandang dan jumlah ternak aktif. */
    public function list(array $u): array
    {
        $all = $u['role'] === 'OWNER';
        $ids = $all ? '{}' : Pg::ids($this->managedFarmIds($u));

        return Pg::rows('SELECT to_jsonb(f) || jsonb_build_object(\'population\', (' . sprintf(self::ACTIVE_IN, 'farm_id', 'f') . "),
            'barns', COALESCE((SELECT jsonb_agg(to_jsonb(b) || jsonb_build_object('population', (" . sprintf(self::ACTIVE_IN, 'barn_id', 'b') . ')) ORDER BY b.id)
                FROM barns b WHERE b.farm_id = f.id), \'[]\'::jsonb)) AS j
            FROM farms f WHERE ? OR f.id = ANY(?::bigint[]) ORDER BY f.id', [$all, $ids]);
    }

    public function createFarm(array $u, array $in): array
    {
        $v = $this->farmInput($in);
        if ($this->db->query('SELECT 1 FROM farms WHERE code = ?', [$v['code']])->getRow()) {
            throw new ApiError(422, "Kode {$v['code']} sudah dipakai peternakan lain.");
        }
        $this->db->transException(true)->transStart();
        $id = (int) $this->db->query('INSERT INTO farms (code, name, province, city, address, capacity, weighing_interval_days, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id',
            [$v['code'], $v['name'], $v['province'], $v['city'], $v['address'], $v['capacity'], $v['weighing_interval_days'], $u['id']])->getRow()->id;
        Activity::log((int) $u['id'], 'CREATE', 'FARM', $id, null, $v, $id);
        $this->db->transComplete();

        return $this->farm($id);
    }

    public function updateFarm(array $u, int $id, array $in): array
    {
        $before = $this->farm($id);
        $v      = $this->farmInput($in + $before); // field yang tidak dikirim tetap
        if ($v['code'] !== $before['code'] && $this->db->query('SELECT 1 FROM farms WHERE code = ? AND id <> ?', [$v['code'], $id])->getRow()) {
            throw new ApiError(422, "Kode {$v['code']} sudah dipakai peternakan lain.");
        }
        $status = $this->status($in['status'] ?? $before['status'], $before['status'], $before['population'], 'Peternakan');
        $this->db->transException(true)->transStart();
        $this->db->query('UPDATE farms SET code = ?, name = ?, province = ?, city = ?, address = ?, capacity = ?, weighing_interval_days = ?, status = ?, updated_at = now(), updated_by = ? WHERE id = ?',
            [$v['code'], $v['name'], $v['province'], $v['city'], $v['address'], $v['capacity'], $v['weighing_interval_days'], $status, $u['id'], $id]);
        $after = $this->farm($id);
        Activity::log((int) $u['id'], $status !== $before['status'] ? 'STATUS_CHANGE' : 'UPDATE', 'FARM', $id, $before, $after, $id);
        $this->db->transComplete();

        return $after;
    }

    /**
     * Hapus permanen hanya untuk peternakan yang belum punya riwayat (salah input). Yang pernah berisi ternak,
     * pakan, scan, vaksinasi, atau laporan ditolak oleh foreign key → disarankan nonaktifkan agar riwayat tetap utuh.
     * Kandang dan akses pengguna ke peternakan ini ikut terhapus; log aktivitasnya tetap ada tanpa farm_id.
     */
    public function deleteFarm(array $u, int $id): void
    {
        $before = $this->farm($id);
        $keep   = 'Peternakan ini sudah punya riwayat (ternak, pakan, scan, atau laporan) sehingga tidak bisa dihapus. Nonaktifkan saja.';
        if ($this->db->query('SELECT 1 FROM animals WHERE farm_id = ? LIMIT 1', [$id])->getRow()) {
            throw new ApiError(422, $keep);
        }
        try {
            $this->db->transException(true)->transStart();
            $this->db->query('UPDATE activity_logs SET farm_id = NULL WHERE farm_id = ?', [$id]);
            $this->db->query('DELETE FROM user_farms WHERE farm_id = ?', [$id]);
            $this->db->query('DELETE FROM barns WHERE farm_id = ?', [$id]);
            $this->db->query('DELETE FROM farms WHERE id = ?', [$id]);
            Activity::log((int) $u['id'], 'DELETE', 'FARM', $id, $before);
            $this->db->transComplete();
        } catch (DatabaseException $e) {
            if (! str_contains($e->getMessage(), 'foreign key')) {
                throw $e;
            }

            throw new ApiError(422, $keep);
        }
    }

    public function createBarn(array $u, array $in): array
    {
        $farmId = (int) ($in['farm_id'] ?? 0);
        $this->requireBarnAccess($u, $farmId);
        $v = $this->barnInput($in, $farmId);
        $this->db->transException(true)->transStart();
        $id = (int) $this->db->query('INSERT INTO barns (farm_id, name, barn_type, capacity, pic_name, created_by) VALUES (?, ?, ?, ?, ?, ?) RETURNING id',
            [$farmId, $v['name'], $v['barn_type'], $v['capacity'], $v['pic_name'], $u['id']])->getRow()->id;
        Activity::log((int) $u['id'], 'CREATE', 'BARN', $id, null, $v, $farmId);
        $this->db->transComplete();

        return $this->barn($id);
    }

    public function updateBarn(array $u, int $id, array $in): array
    {
        $before = $this->barn($id);
        $this->requireBarnAccess($u, $before['farm_id']);
        $v      = $this->barnInput($in + $before, $before['farm_id'], $id);
        $status = $this->status($in['status'] ?? $before['status'], $before['status'], $before['population'], 'Kandang');
        $this->db->transException(true)->transStart();
        $this->db->query('UPDATE barns SET name = ?, barn_type = ?, capacity = ?, pic_name = ?, status = ?, updated_at = now(), updated_by = ? WHERE id = ?',
            [$v['name'], $v['barn_type'], $v['capacity'], $v['pic_name'], $status, $u['id'], $id]);
        $after = $this->barn($id);
        Activity::log((int) $u['id'], $status !== $before['status'] ? 'STATUS_CHANGE' : 'UPDATE', 'BARN', $id, $before, $after, $before['farm_id']);
        $this->db->transComplete();

        return $after;
    }

    private function farm(int $id): array
    {
        return Pg::row('SELECT to_jsonb(f) || jsonb_build_object(\'population\', (' . sprintf(self::ACTIVE_IN, 'farm_id', 'f') . ')) AS j FROM farms f WHERE f.id = ?', [$id])
            ?? throw new ApiError(404, 'Peternakan tidak ditemukan.');
    }

    private function barn(int $id): array
    {
        return Pg::row('SELECT to_jsonb(b) || jsonb_build_object(\'population\', (' . sprintf(self::ACTIVE_IN, 'barn_id', 'b') . ')) AS j FROM barns b WHERE b.id = ?', [$id])
            ?? throw new ApiError(404, 'Kandang tidak ditemukan.');
    }

    /** Owner: semua peternakan; Farm Manager: yang ditugaskan (termasuk nonaktif); peran lain tidak boleh. */
    private function managedFarmIds(array $u): array
    {
        return match ($u['role']) {
            'OWNER'        => array_map('intval', array_column($this->db->query('SELECT id FROM farms')->getResultArray(), 'id')),
            'FARM_MANAGER' => array_map('intval', array_column($this->db->query('SELECT farm_id FROM user_farms WHERE user_id = ?', [$u['id']])->getResultArray(), 'farm_id')),
            default        => throw new ApiError(403, ApiError::NO_ACCESS),
        };
    }

    private function requireBarnAccess(array $u, int $farmId): void
    {
        if (! $farmId) {
            throw new ApiError(422, 'Pilih peternakan.');
        }
        if (! in_array($farmId, $this->managedFarmIds($u), true)) {
            throw $this->db->query('SELECT 1 FROM farms WHERE id = ?', [$farmId])->getRow()
                ? new ApiError(403, ApiError::NO_ACCESS) : new ApiError(404, 'Peternakan tidak ditemukan.');
        }
    }

    /** Nonaktif hanya jika tidak ada ternak aktif di dalamnya, agar ternak tidak "hilang" dari daftar. */
    private function status(mixed $to, string $from, int $population, string $what): string
    {
        if (! in_array($to, ['AKTIF', 'NONAKTIF'], true)) {
            throw new ApiError(422, 'Status tidak valid.');
        }
        if ($to === 'NONAKTIF' && $from === 'AKTIF' && $population > 0) {
            throw new ApiError(422, "{$what} masih berisi {$population} ternak aktif. Pindahkan ternaknya dulu.");
        }

        return $to;
    }

    private function farmInput(array $in): array
    {
        $v = [
            'code'                   => strtoupper(trim((string) ($in['code'] ?? ''))),
            'name'                   => trim((string) ($in['name'] ?? '')),
            'province'               => trim((string) ($in['province'] ?? '')) ?: null,
            'city'                   => trim((string) ($in['city'] ?? '')) ?: null,
            'address'                => trim((string) ($in['address'] ?? '')) ?: null,
            'capacity'               => $this->positiveInt($in['capacity'] ?? null, 'Kapasitas'),
            'weighing_interval_days' => $this->positiveInt($in['weighing_interval_days'] ?? 30, 'Interval timbang'),
        ];
        if (! preg_match('/^CAP-[A-Z]\d{2}$/', $v['code'])) {
            throw new ApiError(422, 'Kode peternakan harus berformat CAP-A01 (huruf kapital lalu 2 angka).');
        }
        if ($v['name'] === '') {
            throw new ApiError(422, 'Nama peternakan wajib diisi.');
        }

        return $v;
    }

    private function barnInput(array $in, int $farmId, int $exceptId = 0): array
    {
        $v = [
            'name'      => trim((string) ($in['name'] ?? '')),
            'barn_type' => (string) ($in['barn_type'] ?? ''),
            'capacity'  => $this->positiveInt($in['capacity'] ?? null, 'Kapasitas'),
            'pic_name'  => trim((string) ($in['pic_name'] ?? '')) ?: null,
        ];
        if ($v['name'] === '') {
            throw new ApiError(422, 'Nama kandang wajib diisi.');
        }
        if (! in_array($v['barn_type'], self::BARN_TYPES, true)) {
            throw new ApiError(422, 'Pilih jenis kandang.');
        }
        if ($this->db->query('SELECT 1 FROM barns WHERE farm_id = ? AND lower(name) = lower(?) AND id <> ?', [$farmId, $v['name'], $exceptId])->getRow()) {
            throw new ApiError(422, "Kandang {$v['name']} sudah ada di peternakan ini.");
        }

        return $v;
    }

    private function positiveInt(mixed $v, string $label): int
    {
        if (filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 32767]]) === false) {
            throw new ApiError(422, "{$label} harus angka bulat lebih dari 0.");
        }

        return (int) $v;
    }
}
