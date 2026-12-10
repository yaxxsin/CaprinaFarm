<?php

namespace App\Services;

use App\Libraries\ApiError;
use CodeIgniter\Database\BaseConnection;

/** Kelola pengguna (UF-16, hanya Owner). */
class Users
{
    private BaseConnection $db;
    private Auth $auth;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db   = $db ?? db_connect();
        $this->auth = new Auth($this->db);
    }

    public function list(): array
    {
        $rows = $this->db->query('SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.id')->getResultArray();

        return array_map($this->listUser(...), $rows);
    }

    /** @return array{user: array, temporary_password: string} sandi sementara hanya dikembalikan sekali, tidak disimpan polos */
    public function create(array $owner, array $in): array
    {
        $name  = trim((string) ($in['full_name'] ?? ''));
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        if ($name === '') {
            throw new ApiError(422, 'Nama wajib diisi.');
        }
        if (! preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $email)) {
            throw new ApiError(422, 'Format email tidak valid.');
        }
        if ($this->db->query('SELECT 1 FROM users WHERE email = ?', [$email])->getRow()) {
            throw new ApiError(422, 'Email sudah dipakai akun lain.');
        }
        [$roleId, $role] = $this->role($in['role'] ?? null);
        $farmIds         = $role === 'OWNER' ? [] : $this->farmIds($in['farm_ids'] ?? []);
        if ($role !== 'OWNER' && ! $farmIds) {
            throw new ApiError(422, 'Pilih minimal satu peternakan.');
        }

        $temp = 'Cp' . substr(bin2hex(random_bytes(5)), 0, 8);
        $this->db->transException(true)->transStart();
        $id = (int) $this->db->query('INSERT INTO users (role_id, full_name, email, phone, password_hash, must_change_password, created_by) VALUES (?, ?, ?, ?, ?, true, ?) RETURNING id',
            [$roleId, $name, $email, trim((string) ($in['phone'] ?? '')) ?: null, password_hash($temp, PASSWORD_DEFAULT), $owner['id']])->getRow()->id;
        $this->setFarms($id, $farmIds);
        $user = $this->listUser($this->auth->row($id));
        Activity::log((int) $owner['id'], 'CREATE', 'USER', $id, null, $user);
        $this->db->transComplete();

        return ['user' => $user, 'temporary_password' => $temp];
    }

    public function update(array $owner, int $id, array $in): array
    {
        $t = $this->auth->row($id) ?? throw new ApiError(404, 'Pengguna tidak ditemukan.');
        if ($id === (int) $owner['id'] && (($in['is_active'] ?? null) === false || (isset($in['role']) && $in['role'] !== 'OWNER'))) {
            throw new ApiError(422, 'Anda tidak bisa menonaktifkan atau menurunkan peran akun sendiri.');
        }
        [$roleId, $role] = $this->role($in['role'] ?? $t['role']);
        $farmIds         = isset($in['farm_ids']) ? $this->farmIds($in['farm_ids']) : $this->currentFarmIds($id);
        if ($role !== 'OWNER' && ! $farmIds) {
            throw new ApiError(422, 'Pilih minimal satu peternakan.');
        }
        if (array_key_exists('full_name', $in) && trim((string) $in['full_name']) === '') {
            throw new ApiError(422, 'Nama wajib diisi.');
        }

        $before = $this->listUser($t);
        $active = is_bool($in['is_active'] ?? null) ? $in['is_active'] : Auth::bool($t['is_active']);
        $this->db->transException(true)->transStart();
        $this->db->query('UPDATE users SET role_id = ?, full_name = ?, phone = ?, is_active = ?, updated_at = now(), updated_by = ? WHERE id = ?', [
            $roleId,
            array_key_exists('full_name', $in) ? trim((string) $in['full_name']) : $t['full_name'],
            array_key_exists('phone', $in) ? (trim((string) $in['phone']) ?: null) : $t['phone'],
            $active, $owner['id'], $id,
        ]);
        $this->setFarms($id, $role === 'OWNER' ? [] : $farmIds);
        if (! $active) {
            $this->db->query('UPDATE user_tokens SET revoked_at = now() WHERE user_id = ? AND revoked_at IS NULL', [$id]); // nonaktif = langsung keluar
        }
        $after = $this->listUser($this->auth->row($id));
        Activity::log((int) $owner['id'], $before['is_active'] !== $active ? 'STATUS_CHANGE' : 'UPDATE', 'USER', $id, $before, $after);
        $this->db->transComplete();

        return $after;
    }

    private function listUser(array $u): array
    {
        return $this->auth->publicUser($u) + ['is_active' => Auth::bool($u['is_active']), 'last_login_at' => $u['last_login_at']];
    }

    /** @return array{0: int, 1: string} */
    private function role(mixed $code): array
    {
        $r = is_string($code) ? $this->db->query('SELECT id, code FROM roles WHERE code = ?', [$code])->getRow() : null;

        return $r ? [(int) $r->id, $r->code] : throw new ApiError(422, 'Pilih peran.');
    }

    /** Hanya id peternakan yang ada; duplikat dibuang. */
    private function farmIds(mixed $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : []))));

        return $ids ? array_map('intval', array_column($this->db->query('SELECT id FROM farms WHERE id IN ? ORDER BY id', [$ids])->getResultArray(), 'id')) : [];
    }

    private function currentFarmIds(int $userId): array
    {
        return array_map('intval', array_column($this->db->query('SELECT farm_id FROM user_farms WHERE user_id = ?', [$userId])->getResultArray(), 'farm_id'));
    }

    private function setFarms(int $userId, array $farmIds): void
    {
        $this->db->query('DELETE FROM user_farms WHERE user_id = ?', [$userId]);
        foreach ($farmIds as $f) {
            $this->db->query('INSERT INTO user_farms (user_id, farm_id) VALUES (?, ?)', [$userId, $f]);
        }
    }
}
