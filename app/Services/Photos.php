<?php

namespace App\Services;

use App\Libraries\ApiError;
use App\Libraries\SignedUrl;
use App\Libraries\Storage;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Foto ternak (DT-07). Foto tidak pernah ditimpa, hanya ditambah; idempoten per client_ref_id.
 * shortcut: file disimpan di disk lokal writable/uploads (dev/satu server), pindah ke bucket S3 lewat StorageService di B6.
 */
class Photos
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/png' => 'png'];

    public function upload(array $u, int $animalId, ?UploadedFile $file, array $in): array
    {
        (new Animals())->accessible($u, $animalId, false);
        $crid = trim((string) ($in['client_ref_id'] ?? ''));
        if ($crid !== '' && ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $crid)) {
            throw new ApiError(400, 'client_ref_id harus UUID.');
        }
        $db = db_connect();
        if ($crid !== '' && ($prev = $db->query('SELECT id FROM animal_photos WHERE client_ref_id = ?', [$crid])->getRow())) {
            return ['id' => (int) $prev->id, 'message' => 'Foto sudah diterima.'];
        }
        // Jenis file dibaca dari isinya, bukan dari nama/tipe kiriman klien.
        $mime = $file?->isValid() ? (new \finfo(FILEINFO_MIME_TYPE))->file($file->getTempName()) : null;
        if (! isset(self::TYPES[$mime])) {
            throw new ApiError(400, 'Foto harus berformat JPEG, WebP, atau PNG.');
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            throw new ApiError(400, 'Ukuran foto maksimal 5 MB.');
        }
        $type = (string) ($in['photo_type'] ?? 'PROFIL') ?: 'PROFIL';
        if (! in_array($type, ['PROFIL', 'KESEHATAN', 'KEMATIAN', 'LAINNYA'], true)) {
            throw new ApiError(400, 'Jenis foto tidak dikenal.');
        }
        $takenAt = strtotime((string) ($in['taken_at'] ?? '')) ?: time();

        $key = 'photos/' . bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        $size = $file->getSize();
        Storage::put($key, (string) file_get_contents($file->getTempName()), $mime);

        try {
            $db->transException(true)->transStart();
            $row = $db->query('INSERT INTO animal_photos (client_ref_id, animal_id, photo_type, object_key, mime_type, size_bytes, taken_at, created_by)
                VALUES (COALESCE(?::uuid, gen_random_uuid()), ?, ?, ?, ?, ?, to_timestamp(?), ?) ON CONFLICT (client_ref_id) DO NOTHING RETURNING id',
                [$crid ?: null, $animalId, $type, $key, $mime, $size, $takenAt, $u['id']])->getRow();
            if (! $row) { // kiriman kembar yang datang bersamaan
                $db->transComplete();
                Storage::delete($key);

                return ['id' => (int) $db->query('SELECT id FROM animal_photos WHERE client_ref_id = ?', [$crid])->getRow()->id, 'message' => 'Foto sudah diterima.'];
            }
            if ($type === 'PROFIL') {
                $db->query('UPDATE animals SET main_photo_id = ?, updated_at = now(), updated_by = ? WHERE id = ?', [$row->id, $u['id'], $animalId]);
            }
            Activity::log((int) $u['id'], 'CREATE', 'PHOTO', (int) $row->id, null, ['animal_id' => $animalId, 'photo_type' => $type]);
            $db->transComplete();
        } catch (\Throwable $e) {
            Storage::delete($key); // jangan tinggalkan file yatim jika data gagal disimpan

            throw $e;
        }

        return ['id' => (int) $row->id, 'message' => 'Foto tersimpan.'];
    }

    /** URL bertanda tangan berumur pendek; bisa dipakai langsung di <img> tanpa header Authorization. */
    public function url(array $u, int $id): array
    {
        $p = db_connect()->query('SELECT p.id, a.farm_id FROM animal_photos p JOIN animals a ON a.id = p.animal_id AND a.deleted_at IS NULL
            WHERE p.id = ? AND p.deleted_at IS NULL', [$id])->getRowArray();
        if (! $p || ! in_array((int) $p['farm_id'], (new Auth())->farmIds($u), true)) {
            throw new ApiError(404, 'Foto tidak ditemukan.');
        }
        return SignedUrl::make("/api/v1/photos/{$id}/file", "photo:{$id}");
    }

    /** @return array{body: string, mime: string} */
    public function file(int $id, int $exp, string $sig): array
    {
        SignedUrl::verify("photo:{$id}", $exp, $sig);
        $p    = db_connect()->query('SELECT object_key, mime_type FROM animal_photos WHERE id = ? AND deleted_at IS NULL', [$id])->getRowArray();
        $body = $p ? Storage::get($p['object_key']) : null;
        if ($body === null) {
            throw new ApiError(404, 'Foto tidak ditemukan.');
        }

        return ['body' => $body, 'mime' => $p['mime_type']];
    }
}
