<?php

namespace App\Libraries;

use RuntimeException;

/** URL file berumur pendek tanpa token (bisa dipakai di <img> dan <a download>), ditandatangani HMAC dengan CAPRINA_FILE_KEY. */
class SignedUrl
{
    public const TTL = 900; // 15 menit

    /** @return array{url: string, expires_at: string} */
    public static function make(string $path, string $what): array
    {
        $exp = time() + self::TTL;

        return ['url' => "{$path}?exp={$exp}&sig=" . self::sign($what, $exp), 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $exp)];
    }

    public static function verify(string $what, int $exp, string $sig): void
    {
        if ($exp < time() || ! hash_equals(self::sign($what, $exp), $sig)) {
            throw new ApiError(403, 'Tautan sudah kedaluwarsa. Muat ulang halaman.');
        }
    }

    private static function sign(string $what, int $exp): string
    {
        $key = (string) env('CAPRINA_FILE_KEY');
        if (strlen($key) < 32) {
            throw new RuntimeException('CAPRINA_FILE_KEY belum diatur (minimal 32 karakter).');
        }

        return hash_hmac('sha256', "{$what}:{$exp}", $key);
    }
}
