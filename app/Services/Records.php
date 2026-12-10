<?php

namespace App\Services;

use App\Libraries\ApiError;
use CodeIgniter\Database\BaseConnection;

/**
 * Transaksi tulis per entity_type /sync (erd.md → Aturan integritas lintas tabel). Pesan penolakan
 * ditampilkan apa adanya di antrian sinkron. Penolakan = ApiError (status DITOLAK); dipanggil di dalam transaksi Sync::item().
 */
class Records
{
    private const NO_ACCESS  = ApiError::NO_ACCESS;
    private const CONDITIONS = ['SEHAT', 'MONITORING', 'PERAWATAN', 'KARANTINA'];

    private BaseConnection $db;
    private array $farmIds;

    public function __construct(private readonly array $u, private readonly string $crid)
    {
        $this->db      = db_connect();
        $this->farmIds = (new Auth($this->db))->farmIds($u);
    }

    // ---------- ternak ----------

    public function animal(array $p): int
    {
        if ($this->u['role'] === 'VET') {
            $this->reject(self::NO_ACCESS);
        }
        $tag = $this->tagCode($p['tag_code'] ?? null, 'ID eartag wajib diisi dari scan.');
        $kg  = $this->weight($p['initial_weight_kg'] ?? null);
        $barn = $this->db->query('SELECT id, farm_id FROM barns WHERE id = ?', [(int) ($p['barn_id'] ?? 0)])->getRow();
        if (! $barn || (int) $barn->farm_id !== (int) ($p['farm_id'] ?? 0) || ! in_array((int) $barn->farm_id, $this->farmIds, true)) {
            $this->reject(self::NO_ACCESS);
        }
        foreach (['breed_id', 'sex', 'birth_date', 'category', 'origin'] as $k) {
            if (empty($p[$k])) {
                $this->reject('Data ternak belum lengkap.');
            }
        }
        $national = trim((string) ($p['national_tag_no'] ?? '')) ?: null;
        if ($national && $this->db->query('SELECT 1 FROM animals WHERE national_tag_no = ?', [$national])->getRow()) {
            $this->reject('Nomor eartag pemerintah sudah dipakai ternak lain.');
        }
        [$at, $day] = $this->at($p['registered_at'] ?? null, 'Tanggal registrasi tidak boleh di masa depan.');

        $id = (int) $this->db->query('INSERT INTO animals (client_ref_id, tag_code, national_tag_no, name, breed_id, sex, birth_date, birth_date_estimated, category,
                farm_id, barn_id, origin, origin_note, last_weight_kg, last_weighed_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id', [
            $this->crid, $tag, $national, trim((string) ($p['name'] ?? '')) ?: null, (int) $p['breed_id'], $p['sex'], $this->day($p['birth_date']), ! empty($p['birth_date_estimated']),
            $p['category'], (int) $barn->farm_id, (int) $barn->id, $p['origin'], trim((string) ($p['origin_note'] ?? '')) ?: null, $kg, $day, $this->u['id'],
        ])->getRow()->id;
        $this->db->query('INSERT INTO animal_tags (animal_id, tag_code, installed_at, created_by) VALUES (?, ?, ?, ?)', [$id, $tag, $at, $this->u['id']]);
        // Bobot awal = penimbangan pertama; tanggalnya = tanggal masuk ternak (plan-backend.md 2.4).
        $this->db->query("INSERT INTO weighings (animal_id, weighed_at, weight_kg, is_initial, note, created_by) VALUES (?, ?, ?, true, 'Bobot awal registrasi', ?)", [$id, $at, $kg, $this->u['id']]);
        $this->log('CREATE', 'ANIMAL', $id, $p, (int) $barn->farm_id);

        return $id;
    }

    public function movement(array $p): int
    {
        $a = $this->animalRow($p['animal_id'] ?? null);
        $reason = trim((string) ($p['reason'] ?? ''));
        if ($reason === '') {
            $this->reject('Alasan wajib diisi.');
        }
        [$at, $day] = $this->at($p['moved_at'] ?? null, 'Tanggal tidak boleh di masa depan.');
        $type = (string) ($p['movement_type'] ?? '');
        $move = static fn (array $cols) => $cols + ['from_barn_id' => null, 'to_barn_id' => null, 'from_status' => null, 'to_status' => null];

        if ($type === 'PINDAH_KANDANG') {
            if ($a->life_status !== 'AKTIF') {
                $this->reject('Ternak non-aktif tidak bisa dipindah.');
            }
            $to = $this->db->query('SELECT id, farm_id FROM barns WHERE id = ?', [(int) ($p['to_barn_id'] ?? 0)])->getRow();
            if (! $to || (int) $to->farm_id !== $a->farm_id) {
                $this->reject('Kandang tujuan harus di peternakan yang sama.');
            }
            if ((int) $to->id === $a->barn_id) {
                $this->reject('Kandang tujuan sama dengan kandang sekarang.');
            }
            $this->db->query('UPDATE animals SET barn_id = ?, updated_at = now(), updated_by = ? WHERE id = ?', [$to->id, $this->u['id'], $a->id]);
            $cols = $move(['from_barn_id' => $a->barn_id, 'to_barn_id' => $to->id]);
        } elseif ($type === 'UBAH_STATUS') {
            if (! in_array($this->u['role'], ['OWNER', 'FARM_MANAGER'], true)) {
                $this->reject(self::NO_ACCESS);
            }
            if ($a->life_status !== 'AKTIF') {
                $this->reject('Status ternak sudah bukan Aktif.');
            }
            $to = (string) ($p['to_status'] ?? '');
            if (! in_array($to, ['TERJUAL', 'MATI', 'AFKIR'], true)) {
                $this->reject('Status tidak dikenal.');
            }
            $this->db->query('UPDATE animals SET life_status = ?, life_status_date = ?, updated_at = now(), updated_by = ? WHERE id = ?', [$to, $day, $this->u['id'], $a->id]);
            if ($to === 'MATI') { // DT-09: kasus terbuka ikut ditutup
                $this->db->query("UPDATE health_records SET case_status = 'SELESAI', outcome = 'MATI', closed_at = ?, updated_at = now(), updated_by = ?
                    WHERE animal_id = ? AND case_status = 'TERBUKA'", [$at, $this->u['id'], $a->id]);
            }
            $cols = $move(['from_status' => 'AKTIF', 'to_status' => $to]);
        } elseif ($type === 'BATAL_STATUS') {
            if ($this->u['role'] !== 'OWNER') {
                $this->reject(self::NO_ACCESS);
            }
            if ($a->life_status === 'AKTIF') {
                $this->reject('Ternak sudah berstatus Aktif.');
            }
            $this->db->query("UPDATE animals SET life_status = 'AKTIF', life_status_date = NULL, updated_at = now(), updated_by = ? WHERE id = ?", [$this->u['id'], $a->id]);
            $cols = $move(['from_status' => $a->life_status, 'to_status' => 'AKTIF']);
        } else {
            $this->reject('Jenis perpindahan tidak dikenal.');
        }

        $id = $this->insertMovement($a->id, $type, $cols, $at, $reason);
        $this->log($type === 'PINDAH_KANDANG' ? 'UPDATE' : 'STATUS_CHANGE', 'ANIMAL', $a->id, $p, $a->farm_id);

        return $id;
    }

    public function tag(array $p): int
    {
        if ($this->u['role'] === 'VET') {
            $this->reject(self::NO_ACCESS);
        }
        $a   = $this->animalRow($p['animal_id'] ?? null);
        $tag = $this->tagCode($p['new_tag_code'] ?? null, 'ID eartag baru wajib diisi dari scan.');
        if (! in_array($p['reason'] ?? null, ['HILANG', 'RUSAK', 'TIDAK_TERBACA'], true)) {
            $this->reject('Alasan ganti eartag wajib dipilih.');
        }
        [$at] = $this->at($p['replaced_at'] ?? null, 'Tanggal tidak boleh di masa depan.');
        // Tag lama dicabut dulu: indeks unik "satu tag aktif per ternak".
        $this->db->query('UPDATE animal_tags SET removed_at = ?, remove_reason = ?, updated_at = now(), updated_by = ? WHERE animal_id = ? AND removed_at IS NULL',
            [$at, $p['reason'], $this->u['id'], $a->id]);
        $id = (int) $this->db->query('INSERT INTO animal_tags (animal_id, tag_code, installed_at, created_by) VALUES (?, ?, ?, ?) RETURNING id', [$a->id, $tag, $at, $this->u['id']])->getRow()->id;
        $this->db->query('UPDATE animals SET tag_code = ?, updated_at = now(), updated_by = ? WHERE id = ?', [$tag, $this->u['id'], $a->id]);
        $this->log('UPDATE', 'TAG', $id, $p, $a->farm_id);

        return $id;
    }

    /** Scan offline: perangkat hanya kenal ternak peternakannya sendiri, jadi hasilnya FOUND atau NOT_FOUND. */
    public function scan(array $p): int
    {
        $code = self::normTag($p['raw_code'] ?? null);
        if ($code === '') {
            $this->reject('Kode scan kosong.');
        }
        [$at] = $this->at($p['scanned_at'] ?? null, 'Waktu scan tidak boleh di masa depan.');
        $a   = $this->db->query('SELECT id, farm_id, barn_id FROM animals WHERE id = ? AND deleted_at IS NULL', [(int) ($p['animal_id'] ?? 0)])->getRow();
        $a   = $a && in_array((int) $a->farm_id, $this->farmIds, true) ? $a : null;
        $num = static fn ($v, $max) => is_numeric($v) && abs((float) $v) <= $max ? (float) $v : null;

        return (int) $this->db->query('INSERT INTO scan_logs (client_ref_id, animal_id, raw_code, result, scanned_at, user_id, farm_id, barn_id, latitude, longitude, accuracy_m)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id', [
            $this->crid, $a?->id, mb_substr($code, 0, 100), $a ? 'FOUND' : 'NOT_FOUND', $at, $this->u['id'], $a?->farm_id, $a?->barn_id,
            $num($p['latitude'] ?? null, 90), $num($p['longitude'] ?? null, 180), $num($p['accuracy_m'] ?? null, 999999),
        ])->getRow()->id;
    }

    // ---------- catatan ----------

    public function weighing(array $p): int
    {
        $a = $this->animalRow($p['animal_id'] ?? null);
        if ($a->life_status !== 'AKTIF') {
            $this->reject('Ternak non-aktif tidak bisa ditimbang.');
        }
        $w = $this->weight($p['weight_kg'] ?? null);
        [$at, $day] = $this->at($p['weighed_at'] ?? null, 'Tanggal timbang tidak boleh di masa depan.');
        $bcs = ($p['bcs'] ?? '') === '' ? null : $p['bcs'];
        if ($bcs !== null && ! (is_numeric($bcs) && $bcs >= 1 && $bcs <= 5 && fmod((float) $bcs * 2, 1) === 0.0)) {
            $this->reject('BCS harus 1–5, kelipatan 0,5.');
        }
        $id = (int) $this->db->query('INSERT INTO weighings (client_ref_id, animal_id, weighed_at, weight_kg, bcs, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id',
            [$this->crid, $a->id, $at, $w, $bcs === null ? null : (float) $bcs, trim((string) ($p['note'] ?? '')) ?: null, $this->u['id']])->getRow()->id;
        // Timbangan susulan bertanggal lama tidak menimpa bobot terakhir.
        $this->db->query('UPDATE animals SET last_weight_kg = ?, last_weighed_at = ?, updated_at = now(), updated_by = ? WHERE id = ? AND (last_weighed_at IS NULL OR last_weighed_at <= ?)',
            [$w, $day, $this->u['id'], $a->id, $day]);
        $this->log('CREATE', 'WEIGHING', $id, $p, $a->farm_id);

        return $id;
    }

    /** Server yang memutuskan: kasus terbuka → tindak lanjut; belum ada → kasus baru (Sehat langsung selesai). mode CLOSE menutup kasus. */
    public function health(array $p): int
    {
        $a = $this->animalRow($p['animal_id'] ?? null);
        if ($a->life_status !== 'AKTIF') {
            $this->reject('Ternak non-aktif tidak bisa diperiksa.');
        }
        $limited = $this->u['role'] === 'OPERATOR';
        [$at, $day] = $this->at($p['examined_at'] ?? null, 'Tanggal pemeriksaan tidak boleh di masa depan.');
        $case = $this->db->query("SELECT id FROM health_records WHERE animal_id = ? AND case_status = 'TERBUKA'", [$a->id])->getRow();
        $text = static fn ($k) => trim((string) ($p[$k] ?? '')) ?: null;

        if (($p['mode'] ?? 'EXAM') === 'CLOSE') {
            if ($limited) {
                $this->reject(self::NO_ACCESS);
            }
            if (! $case) {
                $this->reject('Ternak ini tidak punya kasus terbuka.');
            }
            if (! in_array($p['outcome'] ?? null, ['SEMBUH', 'MATI'], true)) {
                $this->reject('Pilih hasil: Sembuh atau Mati.');
            }
            $this->db->query("UPDATE health_records SET case_status = 'SELESAI', outcome = ?, closed_at = ?, updated_at = now(), updated_by = ? WHERE id = ?",
                [$p['outcome'], $at, $this->u['id'], $case->id]);
            if ($p['outcome'] === 'SEMBUH') {
                $this->db->query("UPDATE animals SET health_status = 'SEHAT', updated_at = now(), updated_by = ? WHERE id = ?", [$this->u['id'], $a->id]);
            } else {
                $this->db->query("UPDATE animals SET life_status = 'MATI', life_status_date = ?, updated_at = now(), updated_by = ? WHERE id = ?", [$day, $this->u['id'], $a->id]);
                $this->insertMovement($a->id, 'UBAH_STATUS', ['from_barn_id' => null, 'to_barn_id' => null, 'from_status' => 'AKTIF', 'to_status' => 'MATI'], $at, 'Dari penutupan kasus kesehatan');
            }
            $this->log($p['outcome'] === 'MATI' ? 'STATUS_CHANGE' : 'UPDATE', 'HEALTH', (int) $case->id, $p, $a->farm_id);

            return (int) $case->id;
        }

        $cond = $p['condition'] ?? null;
        if (! in_array($cond, self::CONDITIONS, true)) {
            $this->reject('Pilih kondisi ternak.');
        }
        if ($limited && (! in_array($cond, ['SEHAT', 'MONITORING'], true) || $text('diagnosis') || $text('medicine') || $text('medicine_dose'))) {
            $this->reject('Petugas hanya bisa mencatat kondisi Sehat atau Monitoring, tanpa diagnosis atau obat.');
        }
        if ($case) {
            $id = (int) $this->db->query('INSERT INTO health_followups (client_ref_id, health_record_id, followup_at, condition, action_taken, medicine, medicine_dose, note, examiner_user_id, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id', [$this->crid, $case->id, $at, $cond, $text('action_taken'), $text('medicine'), $text('medicine_dose'),
                $text('symptoms_note'), $this->u['id'], $this->u['id']])->getRow()->id;
        } else {
            $done = $cond === 'SEHAT';
            $tags = array_values(array_filter(is_array($p['symptom_tags'] ?? null) ? $p['symptom_tags'] : [], 'is_string'));
            $id   = (int) $this->db->query('INSERT INTO health_records (client_ref_id, animal_id, opened_at, initial_condition, symptom_tags, symptoms_note, diagnosis,
                    action_taken, medicine, medicine_dose, case_status, outcome, closed_at, examiner_user_id, created_by)
                VALUES (?, ?, ?, ?, ARRAY(SELECT jsonb_array_elements_text(?::jsonb)), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id', [
                $this->crid, $a->id, $at, $cond, json_encode($tags), $text('symptoms_note'), $text('diagnosis'), $text('action_taken'), $text('medicine'), $text('medicine_dose'),
                $done ? 'SELESAI' : 'TERBUKA', $done ? 'SEMBUH' : null, $done ? $at : null, $this->u['id'], $this->u['id'],
            ])->getRow()->id;
        }
        $this->db->query('UPDATE animals SET health_status = ?, updated_at = now(), updated_by = ? WHERE id = ?', [$cond, $this->u['id'], $a->id]);
        $this->log('CREATE', 'HEALTH', $id, $p, $a->farm_id);

        return $id;
    }

    public function vaccination(array $p): int
    {
        $a = $this->animalRow($p['animal_id'] ?? null);
        if ($this->u['role'] === 'OPERATOR') {
            $this->reject(self::NO_ACCESS);
        }
        if ($a->life_status !== 'AKTIF') {
            $this->reject('Ternak non-aktif tidak bisa divaksin.');
        }
        $vt = $this->db->query('SELECT id, dose_unit, route, repeat_interval_days FROM vaccine_types WHERE id = ? AND is_active', [(int) ($p['vaccine_type_id'] ?? 0)])->getRow();
        if (! $vt) {
            $this->reject('Pilih jenis vaksin.');
        }
        [, $date] = $this->at(substr((string) ($p['vaccinated_at'] ?? ''), 0, 10) ?: null, 'Tanggal vaksin tidak boleh di masa depan.');
        $batch = trim((string) ($p['batch_no'] ?? ''));
        if ($batch === '') {
            $this->reject('Nomor batch wajib diisi.');
        }
        if (empty($p['batch_expiry'])) {
            $this->reject('Tanggal kedaluwarsa batch wajib diisi.');
        }
        $expiry = $this->day($p['batch_expiry']);
        if ($expiry < $date) {
            $this->reject('Batch vaksin sudah kedaluwarsa.');
        }
        $dose = $p['dose'] ?? null;
        if (! is_numeric($dose) || $dose <= 0) {
            $this->reject('Dosis harus lebih dari 0.');
        }
        $next = ! empty($p['next_due_date']) ? $this->day($p['next_due_date'])
            : ($vt->repeat_interval_days ? gmdate('Y-m-d', strtotime("{$date} +{$vt->repeat_interval_days} days UTC")) : null);
        if ($next !== null && $next <= $date) {
            $this->reject('Tanggal vaksin berikutnya harus setelah tanggal vaksin.');
        }
        $id = (int) $this->db->query('INSERT INTO vaccinations (client_ref_id, animal_id, vaccine_type_id, vaccinated_at, batch_no, batch_expiry, dose, dose_unit, route,
                next_due_date, vaccinator_user_id, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id', [
            $this->crid, $a->id, $vt->id, $date, $batch, $expiry, (float) $dose, ($p['dose_unit'] ?? '') ?: $vt->dose_unit, ($p['route'] ?? '') ?: $vt->route,
            $next, $this->u['id'], trim((string) ($p['note'] ?? '')) ?: null, $this->u['id'],
        ])->getRow()->id;
        $this->log('CREATE', 'VACCINATION', $id, $p, $a->farm_id);

        return $id;
    }

    /** Pakan per kandang (PK-01, PK-03): jumlah ekor diambil dari ternak aktif di kandang saat dicatat. */
    public function feeding(array $p): int
    {
        if ($this->u['role'] === 'VET') {
            $this->reject(self::NO_ACCESS);
        }
        $barn = $this->db->query('SELECT id, farm_id, name FROM barns WHERE id = ?', [(int) ($p['barn_id'] ?? 0)])->getRow();
        if (! $barn || ! in_array((int) $barn->farm_id, $this->farmIds, true)) {
            $this->reject(self::NO_ACCESS);
        }
        [$at] = $this->at($p['fed_at'] ?? null, 'Waktu pemberian tidak boleh di masa depan.');
        $lines = is_array($p['lines'] ?? null) ? array_values(array_filter($p['lines'], 'is_array')) : [];
        if (! $lines) {
            $this->reject('Isi minimal satu jenis pakan.');
        }
        $typeIds = array_map(static fn ($l) => (int) ($l['feed_type_id'] ?? 0), $lines);
        if (count(array_unique($typeIds)) !== count($lines)) {
            $this->reject('Jenis pakan yang sama tercatat dua kali.');
        }
        foreach ($lines as $i => $l) {
            if (! $this->db->query('SELECT 1 FROM feed_types WHERE id = ? AND is_active', [$typeIds[$i]])->getRow()) {
                $this->reject('Pilih jenis pakan.');
            }
            if (! is_numeric($l['quantity'] ?? null) || $l['quantity'] <= 0) {
                $this->reject('Jumlah pakan harus lebih dari 0.');
            }
            if (! in_array($l['unit'] ?? null, ['KG', 'GRAM', 'LITER'], true)) {
                $this->reject('Satuan pakan tidak dikenal.');
            }
        }
        $heads = (int) $this->db->query("SELECT count(*) AS n FROM animals WHERE barn_id = ? AND life_status = 'AKTIF' AND deleted_at IS NULL", [$barn->id])->getRow()->n;
        if ($heads === 0) {
            $this->reject("{$barn->name} tidak berisi ternak aktif.");
        }
        $id = (int) $this->db->query('INSERT INTO feedings (client_ref_id, barn_id, fed_at, heads_count, note, created_by) VALUES (?, ?, ?, ?, ?, ?) RETURNING id',
            [$this->crid, $barn->id, $at, $heads, trim((string) ($p['note'] ?? '')) ?: null, $this->u['id']])->getRow()->id;
        foreach ($lines as $i => $l) {
            // format.js toKg: GRAM ÷ 1000, LITER dianggap 1 kg
            $this->db->query('INSERT INTO feeding_lines (feeding_id, feed_type_id, quantity, unit, quantity_kg) VALUES (?, ?, ?, ?, ?)',
                [$id, $typeIds[$i], (float) $l['quantity'], $l['unit'], round($l['quantity'] / ($l['unit'] === 'GRAM' ? 1000 : 1), 3)]);
        }
        $this->log('CREATE', 'FEEDING', $id, $p, (int) $barn->farm_id);

        return $id;
    }

    // ---------- bantuan ----------

    public static function normTag(mixed $v): string
    {
        return preg_replace('/\s+/', '', preg_replace('/^CAPRINA:/', '', strtoupper(trim((string) $v))));
    }

    /** @return never */
    private function reject(string $message): void
    {
        throw new ApiError(422, $message);
    }

    private function animalRow(mixed $id): object
    {
        $a = $this->db->query('SELECT id, farm_id, barn_id, life_status FROM animals WHERE id = ? AND deleted_at IS NULL', [(int) $id])->getRow();
        if (! $a || ! in_array((int) $a->farm_id, $this->farmIds, true)) {
            $this->reject(self::NO_ACCESS);
        }
        foreach (['id', 'farm_id', 'barn_id'] as $k) {
            $a->{$k} = (int) $a->{$k};
        }

        return $a;
    }

    /** Eartag baru: dinormalkan dan belum pernah dipakai (termasuk tag yang sudah dicopot). */
    private function tagCode(mixed $raw, string $empty): string
    {
        $tag = self::normTag($raw);
        if ($tag === '') {
            $this->reject($empty);
        }
        if ($this->db->query('SELECT 1 FROM animal_tags WHERE tag_code = ?', [$tag])->getRow()) {
            $this->reject("ID eartag {$tag} sudah dipakai. Scan eartag lain.");
        }

        return $tag;
    }

    private function weight(mixed $v): float
    {
        if (! is_numeric($v) || $v < 0.1 || $v > 150) {
            $this->reject('Bobot harus antara 0,1 dan 150 kg.');
        }

        return round((float) $v, 2);
    }

    /** Waktu dari perangkat (ISO atau YYYY-MM-DD) → [timestamp UTC, tanggal UTC]; kosong = sekarang. */
    private function at(mixed $v, string $futureMessage): array
    {
        $ts = ($v === null || $v === '') ? time() : strtotime((string) $v . (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? ' UTC' : ''));
        if ($ts === false) {
            $this->reject('Format tanggal tidak valid.');
        }
        if (gmdate('Y-m-d', $ts) > gmdate('Y-m-d')) {
            $this->reject($futureMessage);
        }

        return [gmdate('Y-m-d\TH:i:s\Z', $ts), gmdate('Y-m-d', $ts)];
    }

    private function day(mixed $v): string
    {
        $d = \DateTime::createFromFormat('!Y-m-d', substr((string) $v, 0, 10), new \DateTimeZone('UTC'));
        if (! $d || $d->format('Y-m-d') !== substr((string) $v, 0, 10)) {
            $this->reject('Format tanggal tidak valid.');
        }

        return $d->format('Y-m-d');
    }

    private function insertMovement(int $animalId, string $type, array $c, string $at, string $reason): int
    {
        return (int) $this->db->query('INSERT INTO animal_movements (client_ref_id, animal_id, movement_type, from_barn_id, to_barn_id, from_status, to_status, moved_at, reason, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id',
            [$this->crid, $animalId, $type, $c['from_barn_id'], $c['to_barn_id'], $c['from_status'], $c['to_status'], $at, $reason, $this->u['id']])->getRow()->id;
    }

    private function log(string $action, string $entity, int $id, array $payload, int $farmId): void
    {
        Activity::log((int) $this->u['id'], $action, $entity, $id, null, $payload, $farmId);
    }
}
