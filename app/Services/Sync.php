<?php

namespace App\Services;

use App\Libraries\ApiError;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * POST /sync (UF-13): satu transaksi database per item, idempoten per client_ref_id (offline_submissions).
 * Yang pernah DITERIMA dikembalikan apa adanya; yang DITOLAK diproses ulang (data sudah diperbaiki pengguna).
 */
class Sync
{
    private const TYPES = ['ANIMAL' => 'animal', 'WEIGHING' => 'weighing', 'HEALTH' => 'health', 'VACCINATION' => 'vaccination',
        'FEEDING' => 'feeding', 'MOVEMENT' => 'movement', 'TAG' => 'tag', 'SCAN' => 'scan'];

    public function run(array $u, array $body): array
    {
        $items = is_array($body['items'] ?? null) ? array_values($body['items']) : [];
        if (! $items || count($items) > 50) {
            throw new ApiError(400, 'Kirim 1 sampai 50 transaksi per permintaan.');
        }
        $device = isset($body['device_id']) ? mb_substr((string) $body['device_id'], 0, 100) : null;

        return ['results' => array_map(fn ($it) => $this->item($u, is_array($it) ? $it : [], $device), $items)];
    }

    private function item(array $u, array $it, ?string $device): array
    {
        $crid    = (string) ($it['client_ref_id'] ?? '');
        $type    = (string) ($it['entity_type'] ?? '');
        $payload = is_array($it['payload'] ?? null) ? $it['payload'] : [];
        // Tidak dicatat: kolomnya uuid dan entity_type ber-CHECK. Frontend selalu memakai crypto.randomUUID().
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $crid)) {
            return $this->result($crid, 'DITOLAK', null, 'client_ref_id harus UUID.');
        }
        if (! isset(self::TYPES[$type])) {
            return $this->result($crid, 'DITOLAK', null, "Jenis transaksi {$type} belum didukung.");
        }

        $db = db_connect();

        try {
            if ($prev = $this->begin($db, $crid)) {
                return $prev;
            }

            try {
                $entityId = (new Records($u, $crid))->{self::TYPES[$type]}($payload);
                [$status, $message] = ['DITERIMA', null];
            } catch (ApiError $e) {
                [$entityId, $status, $message] = [null, 'DITOLAK', $e->getMessage()];
            } catch (DatabaseException $e) {
                // Constraint database (enum, FK, unik, format tanggal) = data kiriman salah, bukan error server.
                if (! preg_match('/violates|invalid input|out of range/i', $e->getMessage())) {
                    throw $e;
                }
                log_message('info', 'Sync ditolak constraint: {m}', ['m' => $e->getMessage()]);
                [$entityId, $status, $message] = [null, 'DITOLAK', 'Data tidak lengkap atau tidak valid. Periksa isian lalu kirim ulang.'];
            }
            if ($status === 'DITOLAK') {
                // Buang tulisan setengah jadi. CI4 sudah me-rollback sendiri jika penyebabnya query gagal.
                if ($db->transDepth > 0) {
                    $db->transRollback();
                }
                if ($prev = $this->begin($db, $crid)) {
                    return $prev;
                }
            }
            $db->query("INSERT INTO offline_submissions (client_ref_id, user_id, device_id, entity_type, entity_id, status, error_message, payload_hash)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (client_ref_id) DO UPDATE SET user_id = EXCLUDED.user_id, device_id = EXCLUDED.device_id,
                entity_id = EXCLUDED.entity_id, status = EXCLUDED.status, error_message = EXCLUDED.error_message, payload_hash = EXCLUDED.payload_hash, received_at = now()",
                [$crid, $u['id'], $device, $type, $entityId, $status, $message, hash('sha256', json_encode($payload))]);
            $db->transCommit();
        } catch (\Throwable $e) {
            if ($db->transDepth > 0) {
                $db->transRollback(); // error server: item ini tidak tercatat, klien mengirim ulang nanti (aman karena idempoten)
            }

            throw $e;
        }

        return $this->result($crid, $status, $entityId, $message ?? 'Diterima.');
    }

    /** Mulai transaksi + kunci per client_ref_id; kembalikan hasil lama jika sudah DITERIMA (transaksi ditutup). */
    private function begin($db, string $crid): ?array
    {
        // Mode strict CI4 menyimpan status gagal item sebelumnya; tanpa reset, transaksi berikutnya ikut batal.
        $db->resetTransStatus()->transException(true)->transBegin();
        // Kiriman kembar yang datang bersamaan menunggu di sini, lalu melihat hasil yang pertama.
        $db->query('SELECT pg_advisory_xact_lock(hashtext(?))', [$crid]);
        $prev = $db->query('SELECT entity_id FROM offline_submissions WHERE client_ref_id = ? AND status = ?', [$crid, 'DITERIMA'])->getRow();
        if (! $prev) {
            return null;
        }
        $db->transCommit();

        return $this->result($crid, 'DITERIMA', (int) $prev->entity_id, 'Diterima.');
    }

    private function result(string $crid, string $status, ?int $entityId, string $message): array
    {
        return ['client_ref_id' => $crid, 'status' => $status, 'entity_id' => $entityId, 'message' => $message];
    }
}
