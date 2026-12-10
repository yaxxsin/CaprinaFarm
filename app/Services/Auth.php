<?php

namespace App\Services;

use App\Libraries\ApiError;
use CodeIgniter\Database\BaseConnection;

/**
 * Login, token Bearer, ganti sandi, dan bentuk data pengguna untuk frontend.
 * Token: 32 byte acak; yang disimpan hanya SHA-256-nya. Berlaku 30 hari sejak terakhir dipakai.
 */
class Auth
{
    public const SESSION_ENDED = 'Sesi Anda berakhir. Silakan masuk lagi. Data yang belum terkirim tetap aman.';
    private const TTL          = '30 days';
    private const MAX_FAILS    = 5;
    private const LOCK_SECONDS = 300;

    /** Pengguna yang sedang login (diisi filter ApiAuth; satu request = satu proses PHP). */
    private static ?array $current = null;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public static function user(): array
    {
        return self::$current ?? throw new ApiError(401, self::SESSION_ENDED);
    }

    public static function setUser(?array $user): void
    {
        self::$current = $user;
    }

    public static function requireRole(string ...$roles): array
    {
        $u = self::user();
        if (! in_array($u['role'], $roles, true)) {
            throw new ApiError(403, ApiError::NO_ACCESS);
        }

        return $u;
    }

    /** @return array{token: string, user: array} */
    public function login(string $email, string $password, ?string $device, string $ip): array
    {
        // Kunci per email + IP, bukan per akun: orang lain tidak bisa mengunci akun Anda dari perangkatnya,
        // dan email yang tidak terdaftar dikunci dengan cara yang sama sehingga pesan tidak membocorkan email mana yang ada.
        // shortcut: cache file per container app; pindah ke Redis/DB jika app dijalankan lebih dari satu container.
        $key  = 'login_' . sha1(strtolower(trim($email)) . '|' . $ip);
        $fail = cache($key) ?? ['n' => 0, 'until' => 0];
        if ($fail['until'] > time()) {
            throw new ApiError(429, 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.');
        }
        $u = $this->db->query('SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?', [trim($email)])->getRowArray();
        // email tidak terdaftar tetap membayar biaya hash agar waktu respon tidak membocorkan email mana yang ada
        if (! password_verify($password, $u['password_hash'] ?? password_hash($password, PASSWORD_DEFAULT)) || ! $u) {
            // 5 gagal berturut-turut → kunci 5 menit, hitungan mulai lagi dari 0
            $fail = ++$fail['n'] >= self::MAX_FAILS ? ['n' => 0, 'until' => time() + self::LOCK_SECONDS] : $fail;
            cache()->save($key, $fail, self::LOCK_SECONDS);

            throw new ApiError(401, 'Email atau kata sandi salah.');
        }
        cache()->delete($key);
        if (! self::bool($u['is_active'])) {
            throw new ApiError(403, 'Akun Anda nonaktif. Hubungi pemilik peternakan.');
        }

        $token = bin2hex(random_bytes(32));
        $this->db->transException(true)->transStart();
        $this->db->query('UPDATE users SET last_login_at = now() WHERE id = ?', [$u['id']]);
        $this->db->query("INSERT INTO user_tokens (user_id, token_hash, device_name, expires_at) VALUES (?, ?, ?, now() + interval '" . self::TTL . "')",
            [$u['id'], hash('sha256', $token), $device ? mb_substr($device, 0, 200) : null]);
        Activity::log((int) $u['id'], 'LOGIN', 'USER', (int) $u['id']);
        $this->db->transComplete();

        return ['token' => $token, 'user' => $this->publicUser($u)];
    }

    /** Pengguna aktif pemilik token, sekaligus memperpanjang masa berlaku. Null jika token salah/kedaluwarsa/dicabut. */
    public function userFromToken(string $token): ?array
    {
        $u = $this->db->query("UPDATE user_tokens t SET last_used_at = now(), expires_at = now() + interval '" . self::TTL . "'
            FROM users u JOIN roles r ON r.id = u.role_id
            WHERE t.token_hash = ? AND t.revoked_at IS NULL AND t.expires_at > now() AND u.id = t.user_id AND u.is_active
            RETURNING u.*, r.code AS role, t.id AS token_id", [hash('sha256', $token)])->getRowArray();

        return $u ?: null;
    }

    public function logout(array $u): void
    {
        $this->db->query('UPDATE user_tokens SET revoked_at = now() WHERE id = ?', [$u['token_id']]);
    }

    /** Sandi lama salah → 400. Token perangkat lain dicabut; token yang sedang dipakai tetap berlaku. */
    public function changePassword(array $u, string $current, string $next): array
    {
        if (! password_verify($current, $u['password_hash'])) {
            throw new ApiError(400, 'Kata sandi lama salah.');
        }
        if (mb_strlen($next) < 8) {
            throw new ApiError(400, 'Kata sandi baru minimal 8 karakter.');
        }
        if ($next === $current) {
            throw new ApiError(400, 'Kata sandi baru harus berbeda dari yang lama.');
        }
        $this->db->transException(true)->transStart();
        $this->db->query('UPDATE users SET password_hash = ?, must_change_password = false, updated_at = now(), updated_by = id WHERE id = ?', [password_hash($next, PASSWORD_DEFAULT), $u['id']]);
        $this->db->query('UPDATE user_tokens SET revoked_at = now() WHERE user_id = ? AND id <> ? AND revoked_at IS NULL', [$u['id'], $u['token_id']]);
        Activity::log((int) $u['id'], 'UPDATE', 'USER', (int) $u['id'], null, ['password_changed' => true]);
        $this->db->transComplete();

        return $this->publicUser($this->row((int) $u['id']));
    }

    /** Owner: semua peternakan aktif; peran lain: dari user_farms. */
    public function farmIds(array $u): array
    {
        $sql = $u['role'] === 'OWNER'
            ? "SELECT id FROM farms WHERE status = 'AKTIF' ORDER BY id"
            : "SELECT f.id FROM user_farms uf JOIN farms f ON f.id = uf.farm_id WHERE uf.user_id = ? AND f.status = 'AKTIF' ORDER BY f.id";

        return array_map('intval', array_column($this->db->query($sql, [$u['id']])->getResultArray(), 'id'));
    }

    /** farm_id kosong → semua peternakan pengguna; farm_id lain → 403. */
    public function scope(array $u, mixed $farmId): array
    {
        $ids = $this->farmIds($u);
        if ($farmId === null || $farmId === '') {
            return $ids;
        }

        return in_array((int) $farmId, $ids, true) ? [(int) $farmId] : throw new ApiError(403, ApiError::NO_ACCESS);
    }

    public function row(int $id): ?array
    {
        return $this->db->query('SELECT u.*, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id])->getRowArray();
    }

    public function publicUser(array $u): array
    {
        $ids   = $this->farmIds($u);
        $farms = $ids ? $this->db->query('SELECT id, code, name FROM farms WHERE id IN ? ORDER BY id', [$ids])->getResultArray() : [];

        return [
            'id' => (int) $u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'phone' => $u['phone'],
            'role' => $u['role'], 'role_name' => $this->db->query('SELECT name FROM roles WHERE code = ?', [$u['role']])->getRow()->name,
            'must_change_password' => self::bool($u['must_change_password']),
            'farms' => array_map(static fn ($f) => ['id' => (int) $f['id'], 'code' => $f['code'], 'name' => $f['name']], $farms),
        ];
    }

    /** Driver Postgre CI4 mengembalikan boolean sebagai 't'/'f'. */
    public static function bool(mixed $v): bool
    {
        return $v === true || $v === 't';
    }
}
