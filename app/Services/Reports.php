<?php

namespace App\Services;

use App\Libraries\ApiError;
use App\Libraries\Pg;
use App\Libraries\SignedUrl;
use App\Libraries\Storage;

/**
 * Laporan (UF-15).
 * shortcut: XLSX = CSV (dibuka Excel), PDF = HTML siap cetak; ganti ke PhpSpreadsheet/dompdf setelah disetujui (plan-backend.md, keputusan terbuka).
 * shortcut: file di writable/uploads/reports (satu server); pindah ke bucket S3 di B6.
 */
class Reports
{
    // API memakai BOBOT (layar), database memakai PERTUMBUHAN (erd.md).
    private const TYPES = ['POPULASI' => ['POPULASI', 'Populasi'], 'BOBOT' => ['PERTUMBUHAN', 'Pertumbuhan bobot'],
        'KESEHATAN' => ['KESEHATAN', 'Kesehatan dan vaksinasi'], 'PAKAN' => ['PAKAN', 'Pakan']];
    private const CATEGORIES = ['INDUKAN', 'BAKALAN', 'PEMBESARAN', 'PEJANTAN', 'SIAP_JUAL'];

    public function create(array $u, array $in): array
    {
        $type = (string) ($in['type'] ?? '');
        if ($u['role'] === 'OPERATOR' || ! isset(self::TYPES[$type]) || ($u['role'] === 'VET' && $type !== 'KESEHATAN')) {
            throw new ApiError(403, ApiError::NO_ACCESS);
        }
        $farmId  = ($in['farm_id'] ?? '') === '' ? null : (int) $in['farm_id'];
        $farmIds = (new Auth())->scope($u, $farmId ?? '');
        [$from, $to] = [(string) ($in['date_from'] ?? ''), (string) ($in['date_to'] ?? '')];
        if (! self::isDate($from) || ! self::isDate($to) || $from > $to) {
            throw new ApiError(422, 'Rentang tanggal tidak valid.');
        }
        if ((strtotime("{$to} UTC") - strtotime("{$from} UTC")) / 86400 > 366) {
            throw new ApiError(422, 'Rentang laporan maksimal 1 tahun.');
        }
        $format = (string) ($in['format'] ?? '');
        if (! in_array($format, ['PDF', 'XLSX'], true)) {
            throw new ApiError(422, 'Pilih format PDF atau Excel.');
        }
        $table = $this->table($type, $farmIds, $from, $to);
        if (! $table['rows']) {
            throw new ApiError(422, 'Tidak ada data untuk periode ini.');
        }

        $farmName = $farmId ? db_connect()->query('SELECT name FROM farms WHERE id = ?', [$farmId])->getRow()->name : 'Semua Peternakan';
        $title    = 'Laporan ' . self::TYPES[$type][1] . " · {$farmName} · {$from} s/d {$to}";
        $key      = 'reports/' . bin2hex(random_bytes(16)) . ($format === 'XLSX' ? '.csv' : '.html');
        Storage::put($key, $format === 'XLSX' ? self::csv($title, $table) : self::html($title, $table, $u['full_name']), $format === 'XLSX' ? 'text/csv' : 'text/html');

        try {
            $id = (int) db_connect()->query("INSERT INTO report_exports (user_id, report_type, farm_id, date_from, date_to, format, status, object_key, finished_at)
                VALUES (?, ?, ?, ?, ?, ?, 'SELESAI', ?, now()) RETURNING id", [$u['id'], self::TYPES[$type][0], $farmId, $from, $to, $format, $key])->getRow()->id;
        } catch (\Throwable $e) {
            Storage::delete($key);

            throw $e;
        }
        Activity::log((int) $u['id'], 'EXPORT', 'REPORT', $id, null, ['type' => $type, 'farm_id' => $farmId, 'date_from' => $from, 'date_to' => $to, 'format' => $format], $farmId);

        return $this->list($u, $id)[0] + ['rows' => count($table['rows'])];
    }

    /** 10 laporan terakhir milik pengguna (atau satu laporan jika $id diisi). */
    public function list(array $u, ?int $id = null): array
    {
        $api = "CASE r.report_type WHEN 'PERTUMBUHAN' THEN 'BOBOT' ELSE r.report_type END";
        $rows = Pg::rows("SELECT jsonb_build_object('id', r.id, 'user_id', r.user_id, 'type', {$api}, 'format', r.format,
                'farm_name', COALESCE(f.name, 'Semua Peternakan'), 'date_from', r.date_from, 'date_to', r.date_to, 'status', r.status,
                'created_at', r.created_at, 'by', u.full_name) AS j
            FROM report_exports r JOIN users u ON u.id = r.user_id LEFT JOIN farms f ON f.id = r.farm_id
            WHERE r.user_id = ? AND (?::bigint IS NULL OR r.id = ?) ORDER BY r.id DESC LIMIT 10", [$u['id'], $id, $id]);

        return array_map(static fn ($r) => $r + ['title' => self::TYPES[$r['type']][1]], $rows);
    }

    /** Hanya pemilik laporan; laporan orang lain = 404 agar id tidak bisa ditebak. */
    public function download(array $u, int $id): array
    {
        $r = $this->list($u, $id)[0] ?? throw new ApiError(404, 'Laporan tidak ditemukan.');
        $ext = $r['format'] === 'XLSX' ? 'csv' : 'html';

        return ['url' => SignedUrl::make("/api/v1/reports/{$id}/file", "report:{$id}")['url'],
            'filename' => 'caprina-' . strtolower($r['type']) . "-{$r['date_from']}-{$r['date_to']}.{$ext}"];
    }

    /** @return array{body: string, mime: string, filename: string} */
    public function file(int $id, int $exp, string $sig): array
    {
        SignedUrl::verify("report:{$id}", $exp, $sig);
        $r    = db_connect()->query('SELECT object_key, format, report_type, date_from, date_to FROM report_exports WHERE id = ?', [$id])->getRow();
        $body = $r?->object_key ? Storage::get($r->object_key) : null;
        if ($body === null) {
            throw new ApiError(404, 'Laporan tidak ditemukan.');
        }
        $csv = $r->format === 'XLSX';

        return ['body' => $body, 'mime' => $csv ? 'text/csv; charset=utf-8' : 'text/html; charset=utf-8',
            'filename' => 'caprina-' . strtolower($r->report_type === 'PERTUMBUHAN' ? 'BOBOT' : $r->report_type) . "-{$r->date_from}-{$r->date_to}." . ($csv ? 'csv' : 'html')];
    }

    // ---------- isi laporan ----------

    /** @return array{headers: list<string>, rows: list<list<int|string>>} */
    public function table(string $type, array $farmIds, string $from, string $to): array
    {
        return match ($type) {
            'POPULASI'  => $this->population($farmIds, $from, $to),
            'BOBOT'     => $this->growth($farmIds, $from, $to),
            'KESEHATAN' => $this->health($farmIds, $from, $to),
            default     => $this->feed($farmIds, $from, $to),
        };
    }

    private function population(array $farmIds, string $from, string $to): array
    {
        $alive = Dashboard::alive('?::date');
        $cats  = implode(', ', array_map(static fn ($c) => "count(base.id) FILTER (WHERE {$alive} AND base.category = '{$c}') AS \"{$c}\"", self::CATEGORIES));
        $binds = [Pg::ids($farmIds)];
        foreach (self::CATEGORIES as $_) {
            array_push($binds, $to, $to);
        }
        array_push($binds, $to, $to, $to, $to, $to, $to, $from, $to, $from, $to, Pg::ids($farmIds));
        $rows = db_connect()->query(Dashboard::BASE . "SELECT f.name AS farm, b.name AS barn, {$cats},
                count(base.id) FILTER (WHERE {$alive} AND base.sex = 'JANTAN') AS jantan, count(base.id) FILTER (WHERE {$alive} AND base.sex = 'BETINA') AS betina,
                count(base.id) FILTER (WHERE {$alive}) AS total,
                count(base.id) FILTER (WHERE base.reg BETWEEN ?::date AND ?::date) AS masuk,
                count(base.id) FILTER (WHERE base.life_status <> 'AKTIF' AND base.life_status_date BETWEEN ?::date AND ?::date) AS keluar
            FROM barns b JOIN farms f ON f.id = b.farm_id LEFT JOIN base ON base.barn_id = b.id
            WHERE b.farm_id = ANY(?::bigint[]) GROUP BY b.id, f.name, b.name ORDER BY b.id", $binds)->getResultArray();
        $rows = array_map(static fn ($r) => array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, array_values($r)), $rows);

        return ['headers' => ['Peternakan', 'Kandang', 'Indukan', 'Bakalan', 'Pembesaran', 'Pejantan', 'Siap jual', 'Jantan', 'Betina', 'Total per akhir periode', 'Masuk', 'Keluar'],
            'rows' => array_values(array_filter($rows, static fn ($r) => array_sum(array_slice($r, 2)) > 0))];
    }

    /** Bobot awal = timbang terakhir ≤ awal periode (atau yang pertama di periode), akhir = timbang terakhir ≤ akhir periode. */
    private function growth(array $farmIds, string $from, string $to): array
    {
        $ws = db_connect()->query("SELECT a.id, a.tag_code, a.category, (w.weighed_at AT TIME ZONE 'UTC')::date::text AS d, w.weight_kg::float8 AS kg
            FROM animals a JOIN weighings w ON w.animal_id = a.id AND w.deleted_at IS NULL
            WHERE a.deleted_at IS NULL AND a.life_status = 'AKTIF' AND a.farm_id = ANY(?::bigint[]) AND (w.weighed_at AT TIME ZONE 'UTC')::date <= ?::date
            ORDER BY a.id, w.weighed_at, w.id", [Pg::ids($farmIds), $to])->getResultArray();
        $by = [];
        foreach ($ws as $w) {
            $by[$w['id']][] = $w;
        }
        $rows = [];
        foreach ($by as $list) {
            $before = array_values(array_filter($list, static fn ($w) => $w['d'] <= $from));
            $start  = end($before) ?: (array_values(array_filter($list, static fn ($w) => $w['d'] >= $from))[0] ?? null);
            $end    = end($list);
            if (! $start || $end['d'] <= $start['d'] || $end['d'] < $from) {
                continue;
            }
            $days   = (strtotime("{$end['d']} UTC") - strtotime("{$start['d']} UTC")) / 86400;
            $diff   = $end['kg'] - $start['kg'];
            $rows[] = [$end['tag_code'], strtolower(str_replace('_', ' ', $end['category'])), self::fmt1($start['kg']), self::fmt1($end['kg']), self::fmt1($diff), (int) round($diff * 1000 / $days)];
        }

        return ['headers' => ['Eartag', 'Kategori', 'Bobot awal (kg)', 'Bobot terakhir (kg)', 'Perubahan (kg)', 'ADG (g/hari)'], 'rows' => $rows];
    }

    private function health(array $farmIds, string $from, string $to): array
    {
        $ids  = Pg::ids($farmIds);
        $rows = db_connect()->query("SELECT d, kind, tag, info, status FROM (
                SELECT (h.opened_at AT TIME ZONE 'UTC')::date AS d, 1 AS ord, h.id, 'Kasus' AS kind, a.tag_code::text AS tag,
                    'Awal ' || lower(h.initial_condition) || ' · ' || (SELECT count(*) FROM health_followups x WHERE x.health_record_id = h.id) || ' tindak lanjut' AS info,
                    CASE h.case_status WHEN 'TERBUKA' THEN 'Terbuka' ELSE 'Selesai · ' || lower(COALESCE(h.outcome, '')) END AS status
                FROM health_records h JOIN animals a ON a.id = h.animal_id
                WHERE a.deleted_at IS NULL AND a.farm_id = ANY(?::bigint[]) AND (h.opened_at AT TIME ZONE 'UTC')::date BETWEEN ?::date AND ?::date
                UNION ALL SELECT v.vaccinated_at, 2, v.id, 'Vaksin', a.tag_code::text, vt.name || ' · batch ' || v.batch_no, 'Berikutnya ' || COALESCE(v.next_due_date::text, '—')
                FROM vaccinations v JOIN animals a ON a.id = v.animal_id JOIN vaccine_types vt ON vt.id = v.vaccine_type_id
                WHERE a.deleted_at IS NULL AND a.farm_id = ANY(?::bigint[]) AND v.vaccinated_at BETWEEN ?::date AND ?::date
                UNION ALL SELECT l.next_due_date, 3, a.id, 'Vaksin terlambat', a.tag_code::text, vt.name, 'Belum divaksin'
                FROM animals a CROSS JOIN LATERAL (SELECT DISTINCT ON (vaccine_type_id) vaccine_type_id, next_due_date FROM vaccinations
                    WHERE animal_id = a.id ORDER BY vaccine_type_id, vaccinated_at DESC, id DESC) l JOIN vaccine_types vt ON vt.id = l.vaccine_type_id
                WHERE a.deleted_at IS NULL AND a.life_status = 'AKTIF' AND a.farm_id = ANY(?::bigint[]) AND l.next_due_date < ?::date
            ) x ORDER BY d, ord, id", [$ids, $from, $to, $ids, $from, $to, $ids, $to])->getResultArray();

        return ['headers' => ['Tanggal', 'Jenis', 'Eartag', 'Keterangan', 'Status'], 'rows' => array_map('array_values', $rows)];
    }

    /** Per kandang per jenis pakan; kg/ekor/hari = Σ(kg ÷ jumlah ekor saat diberi) ÷ jumlah hari periode. */
    private function feed(array $farmIds, string $from, string $to): array
    {
        $days = (strtotime("{$to} UTC") - strtotime("{$from} UTC")) / 86400 + 1;
        $rows = db_connect()->query("SELECT b.name AS barn, ft.name AS type, sum(l.quantity_kg)::float8 AS kg, sum(l.quantity_kg / f.heads_count)::float8 AS per_head
            FROM feedings f JOIN barns b ON b.id = f.barn_id JOIN feeding_lines l ON l.feeding_id = f.id JOIN feed_types ft ON ft.id = l.feed_type_id
            WHERE b.farm_id = ANY(?::bigint[]) AND (f.fed_at AT TIME ZONE 'UTC')::date BETWEEN ?::date AND ?::date
            GROUP BY b.id, b.name, ft.id, ft.name ORDER BY b.id, ft.id", [Pg::ids($farmIds), $from, $to])->getResultArray();

        return ['headers' => ['Kandang', 'Jenis pakan', 'Total (kg)', 'Rata-rata kg/ekor/hari'],
            'rows' => array_map(static fn ($r) => [$r['barn'], $r['type'], self::fmt1((float) $r['kg']), number_format($r['per_head'] / $days, 2, ',', '')], $rows)];
    }

    // ---------- file ----------

    private static function csv(string $title, array $t): string
    {
        $cell = static fn ($v) => preg_match('/[;"\n]/', (string) $v) ? '"' . str_replace('"', '""', (string) $v) . '"' : (string) $v;
        // Cegah formula injection saat dibuka di Excel (sel yang diawali = + - @).
        $safe = static fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'{$v}" : $v;
        $lines = array_map(static fn ($row) => implode(';', array_map(static fn ($v) => $cell($safe($v)), $row)), [[$title], $t['headers'], ...$t['rows']]);

        return "\u{FEFF}" . implode("\r\n", $lines);
    }

    private static function html(string $title, array $t, string $by): string
    {
        $e    = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $head = implode('', array_map(static fn ($h) => "<th>{$e($h)}</th>", $t['headers']));
        $body = implode('', array_map(static fn ($r) => '<tr>' . implode('', array_map(static fn ($v) => "<td>{$e($v)}</td>", $r)) . '</tr>', $t['rows']));

        return "<!DOCTYPE html><html lang=\"id\"><meta charset=\"utf-8\"><title>{$e($title)}</title><style>body{font:12px sans-serif;margin:24px}table{border-collapse:collapse;width:100%}"
            . "th,td{border:1px solid #ccc;padding:4px 6px;text-align:left}th{background:#eef3ee}</style><h2>{$e($title)}</h2><p>Dibuat " . gmdate('Y-m-d') . " oleh {$e($by)}</p>"
            . "<table><tr>{$head}</tr>{$body}</table><script>print()</script></html>";
    }

    private static function fmt1(float $n): string
    {
        return str_replace('.', ',', (string) round($n, 1));
    }

    private static function isDate(string $d): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
    }
}
