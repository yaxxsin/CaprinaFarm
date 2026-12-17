<?php

namespace App\Services;

use App\Libraries\ApiError;
use App\Libraries\Pg;

/** Baca ternak (UF-03, UF-12). */
class Animals
{
    public const OTHER_FARM = 'Ternak ini terdaftar di peternakan lain.';

    /** Ternak `a` → bentuk daftar: kolom ternak + tag lama + kasus terbuka + status vaksin terakhir per jenis. */
    public const ITEM = "to_jsonb(a) || jsonb_build_object(
        'last_weight_kg', to_char(a.last_weight_kg, 'FM9990.09'), -- teks '44.5', bentuk yang dibaca frontend
        'previous_tags', COALESCE((SELECT jsonb_agg(t.tag_code::text ORDER BY t.removed_at) FROM animal_tags t WHERE t.animal_id = a.id AND t.removed_at IS NOT NULL), '[]'),
        'open_case', (SELECT jsonb_build_object('id', h.id, 'opened_at', h.opened_at, 'initial_condition', h.initial_condition,
            'followups', (SELECT count(*) FROM health_followups f WHERE f.health_record_id = h.id)) FROM health_records h WHERE h.animal_id = a.id AND h.case_status = 'TERBUKA'),
        'vaccine_status', COALESCE((SELECT jsonb_agg(jsonb_build_object('vaccine_type_id', v.vaccine_type_id, 'last_at', v.vaccinated_at, 'next_due_date', v.next_due_date) ORDER BY v.vaccine_type_id)
            FROM (" . self::LAST_VACCINES . ') v), \'[]\'))';

    private const LAST_VACCINES = 'SELECT DISTINCT ON (vaccine_type_id) vaccine_type_id, vaccinated_at, next_due_date FROM vaccinations WHERE animal_id = a.id ORDER BY vaccine_type_id, vaccinated_at DESC, id DESC';

    /** Peringatan dini per ternak aktif (format.js alertKinds): kasus terbuka, vaksin ≤ 7 hari, lewat interval timbang. */
    public const ALERTS = [
        'case'    => "EXISTS (SELECT 1 FROM health_records h WHERE h.animal_id = a.id AND h.case_status = 'TERBUKA')",
        'vaccine' => 'EXISTS (SELECT 1 FROM (' . self::LAST_VACCINES . ') v WHERE v.next_due_date <= current_date + 7)',
        'weigh'   => '(a.last_weighed_at IS NULL OR current_date - a.last_weighed_at > (SELECT weighing_interval_days FROM farms f WHERE f.id = a.farm_id))',
    ];

    public function list(array $u, array $q): array
    {
        $farmIds = (new Auth())->scope($u, $q['farm_id'] ?? '');
        $where   = ['a.deleted_at IS NULL', 'a.farm_id = ANY(?::bigint[])'];
        $binds   = [Pg::ids($farmIds)];
        foreach (['barn_id', 'breed_id'] as $k) {
            if (($q[$k] ?? '') !== '') {
                $where[] = "a.{$k} = ?";
                $binds[] = (int) $q[$k];
            }
        }
        foreach (['sex', 'category', 'health_status', 'life_status'] as $k) {
            if (($q[$k] ?? '') !== '') {
                $where[] = "a.{$k} = ?";
                $binds[] = (string) $q[$k];
            }
        }
        if (($q['alert'] ?? '') !== '') {
            $where[] = "a.life_status = 'AKTIF' AND " . (self::ALERTS[$q['alert']] ?? 'false');
        }
        $search = strtolower(trim((string) ($q['q'] ?? '')));
        if ($search !== '') {
            $like    = '%' . addcslashes($search, '%_\\') . '%';
            $where[] = '(a.tag_code ILIKE ? OR a.name ILIKE ?)';
            array_push($binds, $like, $like);
        }
        $page    = max(1, (int) ($q['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($q['per_page'] ?? 20) ?: 20));
        $sqlWhere = implode(' AND ', $where);
        $total    = (int) db_connect()->query("SELECT count(*) AS n FROM animals a WHERE {$sqlWhere}", $binds)->getRow()->n;
        $items    = Pg::rows('SELECT ' . self::ITEM . " AS j FROM animals a WHERE {$sqlWhere} ORDER BY a.id DESC LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage), $binds);

        return ['items' => $items, 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    public function detail(array $u, int $id): array
    {
        $this->accessible($u, $id, true);
        $a = Pg::row('SELECT ' . self::ITEM . " || jsonb_build_object(
            'tags', (SELECT jsonb_agg(to_jsonb(t) ORDER BY t.installed_at, t.id) FROM animal_tags t WHERE t.animal_id = a.id),
            'next_vaccination', (SELECT jsonb_build_object('vaccine_type_id', v.vaccine_type_id, 'name', vt.name, 'due_date', v.next_due_date)
                FROM (" . self::LAST_VACCINES . ') v JOIN vaccine_types vt ON vt.id = v.vaccine_type_id WHERE v.next_due_date IS NOT NULL ORDER BY v.next_due_date LIMIT 1)
            ) AS j FROM animals a WHERE a.id = ?', [$id]);

        return $a;
    }

    /** Kolom JSON satu event riwayat. */
    public const EVENT_JSON = "jsonb_build_object('animal_id', animal_id, 'type', type, 'title', title, 'desc', COALESCE(descr, ''), 'at', at,
        'by', (SELECT full_name FROM users WHERE id = by_id))";

    /** Riwayat ternak disusun dari tabel catatan (plan-backend.md 2.4), tanpa tabel event terpisah. */
    public const EVENTS = "(
            SELECT w.animal_id, 'REGISTRASI' AS type, 'Registrasi ternak' AS title,
                'Eartag ' || (SELECT t.tag_code FROM animal_tags t WHERE t.animal_id = w.animal_id ORDER BY t.installed_at, t.id LIMIT 1) AS descr, w.weighed_at AS at, w.created_by AS by_id
                FROM weighings w WHERE w.is_initial AND w.deleted_at IS NULL
            UNION ALL SELECT animal_id, 'TIMBANG', 'Timbang ' || replace(to_char(weight_kg, 'FM9990.0'), '.', ',') || ' kg',
                concat_ws(' · ', 'BCS ' || replace(bcs::text, '.', ','), NULLIF(note, '')), weighed_at, created_by FROM weighings WHERE deleted_at IS NULL
            UNION ALL SELECT animal_id, movement_type,
                CASE movement_type WHEN 'PINDAH_KANDANG' THEN 'Pindah ke ' || (SELECT name FROM barns WHERE id = to_barn_id)
                    WHEN 'UBAH_STATUS' THEN 'Status: ' || initcap(to_status) ELSE 'Status dibatalkan, kembali Aktif' END,
                CASE WHEN movement_type = 'PINDAH_KANDANG' THEN concat_ws(' · ', 'Dari ' || (SELECT name FROM barns WHERE id = from_barn_id), reason) ELSE reason END,
                moved_at, created_by FROM animal_movements
            UNION ALL SELECT t.animal_id, 'GANTI_EARTAG', 'Ganti eartag ke ' || COALESCE(n.tag_code::text, '—'),
                t.tag_code || ' dicabut · ' || lower(replace(t.remove_reason, '_', ' ')), t.removed_at, COALESCE(t.updated_by, t.created_by)
                FROM animal_tags t LEFT JOIN LATERAL (SELECT n.tag_code FROM animal_tags n WHERE n.animal_id = t.animal_id AND n.id <> t.id AND n.installed_at >= t.removed_at
                    ORDER BY n.installed_at, n.id LIMIT 1) n ON true WHERE t.removed_at IS NOT NULL
            UNION ALL SELECT animal_id, 'PERIKSA', 'Periksa: ' || initcap(initial_condition) || CASE WHEN case_status = 'TERBUKA' OR closed_at > opened_at THEN ' · kasus dibuka' ELSE '' END,
                concat_ws(' · ', NULLIF(array_to_string(symptom_tags, ', '), ''), NULLIF(symptoms_note, ''), 'Diagnosis: ' || diagnosis,
                    'Obat: ' || trim(medicine || ' ' || COALESCE(medicine_dose, '')), NULLIF(action_taken, '')), opened_at, examiner_user_id FROM health_records
            UNION ALL SELECT animal_id, 'TUTUP_KASUS', 'Kasus ditutup: ' || initcap(outcome), '', closed_at, COALESCE(updated_by, examiner_user_id)
                FROM health_records WHERE case_status = 'SELESAI' AND closed_at > opened_at
            UNION ALL SELECT h.animal_id, 'PERIKSA', 'Tindak lanjut: ' || initcap(f.condition),
                concat_ws(' · ', NULLIF(f.note, ''), 'Obat: ' || trim(f.medicine || ' ' || COALESCE(f.medicine_dose, '')), NULLIF(f.action_taken, '')), f.followup_at, f.examiner_user_id
                FROM health_followups f JOIN health_records h ON h.id = f.health_record_id
            UNION ALL SELECT v.animal_id, 'VAKSIN', vt.name,
                'Batch ' || v.batch_no || ' · ' || (v.dose::float8)::text || ' ' || v.dose_unit || ' ' || v.route || COALESCE(' · berikutnya ' || v.next_due_date, ''),
                (v.vaccinated_at + time '12:00') AT TIME ZONE 'UTC', v.vaccinator_user_id FROM vaccinations v JOIN vaccine_types vt ON vt.id = v.vaccine_type_id
            UNION ALL SELECT animal_id, 'FOTO', 'Foto profil diperbarui', '', created_at, created_by FROM animal_photos WHERE photo_type = 'PROFIL' AND deleted_at IS NULL
        )";

    public function timeline(array $u, int $id, ?string $type): array
    {
        $this->accessible($u, $id, false);

        return Pg::rows('SELECT ' . self::EVENT_JSON . ' AS j FROM ' . self::EVENTS . ' e WHERE animal_id = ? AND (?::text IS NULL OR type = ?) ORDER BY at DESC',
            [$id, $type ?: null, $type ?: null]);
    }

    /** Tab Tracking. shortcut: 200 scan terakhir saja, tambah paginasi jika tab ini dipakai untuk analisis panjang. */
    public function scans(array $u, int $id): array
    {
        $this->accessible($u, $id, false);

        return Pg::rows("SELECT to_jsonb(s) || jsonb_build_object('user_name', u.full_name, 'barn_name', b.name, 'farm_name', f.name) AS j
            FROM scan_logs s JOIN users u ON u.id = s.user_id LEFT JOIN barns b ON b.id = s.barn_id LEFT JOIN farms f ON f.id = s.farm_id
            WHERE s.animal_id = ? ORDER BY s.scanned_at DESC LIMIT 200", [$id]);
    }

    /** Scan online (SC-02/SC-05): cari eartag aktif atau lama, selalu catat scan_logs. */
    public function scan(array $u, string $raw): array
    {
        $code = preg_replace('/\s+/', '', preg_replace('/^CAPRINA:/', '', strtoupper(trim($raw))));
        $t    = $code === '' ? null : db_connect()->query('SELECT t.animal_id, to_jsonb(t.removed_at) AS removed_at, a.farm_id, a.barn_id FROM animal_tags t
            JOIN animals a ON a.id = t.animal_id AND a.deleted_at IS NULL WHERE t.tag_code = ?', [$code])->getRowArray();
        $allowed = $t && in_array((int) $t['farm_id'], (new Auth())->farmIds($u), true);
        db_connect()->query('INSERT INTO scan_logs (animal_id, raw_code, result, scanned_at, user_id, farm_id, barn_id) VALUES (?, ?, ?, now(), ?, ?, ?)', [
            $t['animal_id'] ?? null, mb_substr($code, 0, 100), ! $t ? 'NOT_FOUND' : ($allowed ? 'FOUND' : 'OTHER_FARM'), $u['id'], $t['farm_id'] ?? null, $allowed ? $t['barn_id'] : null,
        ]);
        if (! $t) {
            throw new ApiError(404, "Eartag {$code} belum terdaftar. Registrasi ternak dengan ID ini?");
        }
        if (! $allowed) {
            throw new ApiError(403, self::OTHER_FARM);
        }
        $animal = Pg::row('SELECT ' . self::ITEM . ' AS j FROM animals a WHERE a.id = ?', [$t['animal_id']]);

        return ['animal' => $animal, 'replaced_by' => $t['removed_at'] ? $animal['tag_code'] : null, 'replaced_at' => $t['removed_at'] ? json_decode($t['removed_at']) : null];
    }

    /**
     * Ternak ada dan boleh diakses. Detail membedakan 404/403 (pesan "peternakan lain");
     * timeline/scans selalu 403 agar tidak membocorkan id mana yang ada.
     */
    /**
     * Koreksi data identitas (prd.md: Owner/Farm Manager). Eartag, kandang, dan status punya alur sendiri (ganti eartag,
     * pindah kandang, ubah status) agar riwayatnya tercatat; di sini hanya field registrasi. Field yang tidak dikirim tetap.
     */
    public function update(array $u, int $id, array $in): array
    {
        $this->accessible($u, $id, true);
        $db  = db_connect();
        $cur = $db->query('SELECT name, national_tag_no, breed_id, sex, birth_date, birth_date_estimated, category, origin, origin_note, farm_id FROM animals WHERE id = ?', [$id])->getRowArray();
        $v   = array_intersect_key($in, $cur) + $cur;
        $txt = static fn ($x) => trim((string) $x) ?: null;
        $v['name']            = $txt($v['name']);
        $v['national_tag_no'] = $txt($v['national_tag_no']);
        $v['origin_note']     = $txt($v['origin_note']);

        if (! $db->query('SELECT 1 FROM breeds WHERE id = ?', [(int) $v['breed_id']])->getRow()) {
            throw new ApiError(422, 'Pilih ras.');
        }
        foreach (['sex' => ['JANTAN', 'BETINA'], 'category' => ['INDUKAN', 'BAKALAN', 'PEMBESARAN', 'PEJANTAN', 'SIAP_JUAL'], 'origin' => ['INTERNAL', 'BELI', 'HIBAH', 'LAINNYA']] as $k => $ok) {
            if (! in_array($v[$k], $ok, true)) {
                throw new ApiError(422, 'Data ternak belum lengkap.');
            }
        }
        $day = substr((string) $v['birth_date'], 0, 10);
        $d   = \DateTime::createFromFormat('!Y-m-d', $day);
        if (! $d || $d->format('Y-m-d') !== $day || $day > gmdate('Y-m-d')) { // tanpa cek format, 2024-02-30 jadi 1 Maret
            throw new ApiError(422, 'Tanggal lahir tidak valid atau di masa depan.');
        }
        $v['birth_date'] = $day;
        if ($v['national_tag_no'] && $db->query('SELECT 1 FROM animals WHERE national_tag_no = ? AND id <> ?', [$v['national_tag_no'], $id])->getRow()) {
            throw new ApiError(422, 'Nomor eartag pemerintah sudah dipakai ternak lain.');
        }
        // silsilah: ayah harus jantan, ibu betina (DT-06)
        if ($v['sex'] !== $cur['sex'] && $db->query('SELECT 1 FROM animals WHERE ' . ($cur['sex'] === 'JANTAN' ? 'sire_id' : 'dam_id') . ' = ? LIMIT 1', [$id])->getRow()) {
            throw new ApiError(422, 'Kelamin tidak bisa diubah: ternak ini tercatat sebagai ' . ($cur['sex'] === 'JANTAN' ? 'ayah' : 'ibu') . ' ternak lain.');
        }

        $db->transException(true)->transStart();
        $db->query('UPDATE animals SET name = ?, national_tag_no = ?, breed_id = ?, sex = ?, birth_date = ?, birth_date_estimated = ?, category = ?, origin = ?, origin_note = ?,
            updated_at = now(), updated_by = ? WHERE id = ?', [$v['name'], $v['national_tag_no'], (int) $v['breed_id'], $v['sex'], $v['birth_date'],
            filter_var($v['birth_date_estimated'], FILTER_VALIDATE_BOOL), $v['category'], $v['origin'], $v['origin_note'], $u['id'], $id]);
        $after = $this->detail($u, $id);
        Activity::log((int) $u['id'], 'UPDATE', 'ANIMAL', $id, $cur, array_intersect_key($after, $cur), (int) $cur['farm_id']);
        $db->transComplete();

        return $after;
    }

    public function accessible(array $u, int $id, bool $distinguish): array
    {
        $a = db_connect()->query('SELECT id, farm_id, barn_id, life_status FROM animals WHERE id = ? AND deleted_at IS NULL', [$id])->getRowArray();
        if ($a && in_array((int) $a['farm_id'], (new Auth())->farmIds($u), true)) {
            return $a;
        }
        if (! $distinguish) {
            throw new ApiError(403, ApiError::NO_ACCESS);
        }

        throw $a ? new ApiError(403, self::OTHER_FARM) : new ApiError(404, 'Ternak tidak ditemukan.');
    }
}
