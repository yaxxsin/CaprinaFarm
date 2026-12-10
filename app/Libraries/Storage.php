<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Penyimpanan file foto dan laporan, kunci = object_key di database.
 * STORAGE_DRIVER=local (bawaan, writable/uploads) atau s3 (bucket privat, S3_ENDPOINT/S3_REGION/S3_BUCKET/S3_KEY/S3_SECRET).
 * S3 memakai URL path-style ({endpoint}/{bucket}/{key}) agar cocok dengan penyedia S3-compatible lokal.
 */
class Storage
{
    public static function put(string $key, string $body, string $mime): void
    {
        if (self::s3()) {
            self::request('PUT', $key, $body, $mime);

            return;
        }
        $path = self::path($key);
        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0770, true) && ! is_dir(dirname($path))) {
            throw new RuntimeException('Folder penyimpanan tidak bisa dibuat.');
        }
        if (file_put_contents($path, $body) === false) {
            throw new RuntimeException('File tidak bisa disimpan.');
        }
    }

    /** Isi file, atau null jika tidak ada. */
    public static function get(string $key): ?string
    {
        if (self::s3()) {
            return self::request('GET', $key);
        }

        return is_file(self::path($key)) ? (string) file_get_contents(self::path($key)) : null;
    }

    public static function delete(string $key): void
    {
        self::s3() ? self::request('DELETE', $key) : @unlink(self::path($key));
    }

    private static function s3(): bool
    {
        return env('STORAGE_DRIVER') === 's3';
    }

    private static function path(string $key): string
    {
        if (! preg_match('#^[a-z]+/[0-9a-f]{32}\.[a-z]+$#', $key)) { // kunci selalu dibuat server; tolak apa pun yang bisa keluar folder
            throw new RuntimeException('object_key tidak valid.');
        }

        return WRITEPATH . 'uploads/' . $key;
    }

    /** GET mengembalikan isi (null jika 404); PUT/DELETE mengembalikan null. */
    private static function request(string $method, string $key, string $body = '', string $mime = ''): ?string
    {
        self::path($key); // validasi bentuk kunci
        $url     = rtrim((string) env('S3_ENDPOINT'), '/') . '/' . env('S3_BUCKET') . '/' . $key;
        $headers = ['x-amz-content-sha256' => hash('sha256', $body), 'x-amz-date' => gmdate('Ymd\THis\Z')] + ($mime ? ['content-type' => $mime] : []);
        $headers['authorization'] = self::sign($method, $url, $headers, (string) env('S3_REGION'), 's3', (string) env('S3_KEY'), (string) env('S3_SECRET'));

        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => array_map(static fn ($k, $v) => "{$k}: {$v}", array_keys($headers), $headers)]
            + ($method === 'PUT' ? [CURLOPT_POSTFIELDS => $body] : []));
        $res    = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($res === false || ($status >= 300 && ! ($status === 404 && $method !== 'PUT'))) {
            // jangan masukkan isi respon ke pesan: bisa memuat detail bucket
            throw new RuntimeException("S3 {$method} gagal (HTTP {$status}).");
        }

        return $method === 'GET' && $status === 200 ? $res : null;
    }

    /**
     * Header Authorization AWS Signature V4. Header yang ditandatangani = semua $headers + host.
     * shortcut: query string tidak dinormalisasi (kita tidak pernah memakainya untuk S3), tambahkan jika suatu saat perlu presigned URL.
     */
    public static function sign(string $method, string $url, array $headers, string $region, string $service, string $key, string $secret): string
    {
        $u       = parse_url($url);
        $headers = array_change_key_case($headers + ['host' => $u['host'] . (isset($u['port']) ? ":{$u['port']}" : '')]);
        ksort($headers);
        $date   = $headers['x-amz-date'];
        $scope  = substr($date, 0, 8) . "/{$region}/{$service}/aws4_request";
        $signed = implode(';', array_keys($headers));
        $path   = implode('/', array_map('rawurlencode', explode('/', $u['path'] ?? '/')));
        $canon  = implode("\n", [$method, $path, $u['query'] ?? '',
            implode('', array_map(static fn ($k, $v) => "{$k}:" . trim((string) $v) . "\n", array_keys($headers), $headers)),
            $signed, $headers['x-amz-content-sha256'] ?? hash('sha256', '')]);
        $k = 'AWS4' . $secret;
        foreach ([substr($date, 0, 8), $region, $service, 'aws4_request'] as $part) {
            $k = hash_hmac('sha256', $part, $k, true);
        }
        $sig = hash_hmac('sha256', "AWS4-HMAC-SHA256\n{$date}\n{$scope}\n" . hash('sha256', $canon), $k);

        return "AWS4-HMAC-SHA256 Credential={$key}/{$scope}, SignedHeaders={$signed}, Signature={$sig}";
    }
}
