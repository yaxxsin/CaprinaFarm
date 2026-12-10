<?php

namespace App\Services;

use App\Libraries\Pg;

/**
 * Beranda (S03), peringatan dini, dan riwayat pakan.
 * Tanggal masuk ternak = tanggal penimbangan awal (is_initial), plan-backend.md 2.4.
 */
class Dashboard
{
    /** Ternak (belum dihapus) di peternakan terpilih + tanggal masuk `reg`. Bind: daftar farm. */
    public const BASE = "WITH base AS (SELECT a.*, COALESCE(
            (SELECT (w.weighed_at AT TIME ZONE 'UTC')::date FROM weighings w WHERE w.animal_id = a.id AND w.is_initial),
            (a.created_at AT TIME ZONE 'UTC')::date) AS reg
        FROM animals a WHERE a.deleted_at IS NULL AND a.farm_id = ANY(?::bigint[]))";

    private const HEALTH     = ['SEHAT', 'MONITORING', 'PERAWATAN', 'KARANTINA'];
    private const CATEGORIES = ['INDUKAN', 'BAKALAN', 'PEMBESARAN', 'PEJANTAN', 'SIAP_JUAL'];
    private const ALERT_TEXT = [
        'case'    => ['Kasus kesehatan terbuka', 'ekor punya kasus kesehatan yang belum ditutup.', 'danger'],
        'vaccine' => ['Vaksin jatuh tempo ≤ 7 hari', 'ekor jatuh tempo vaksin dalam 7 hari atau sudah lewat.', 'warning'],
        'weigh'   => ['Perlu ditimbang', 'ekor melewati interval timbang peternakan.', 'warning'],
    ];

    /** Masih hidup di peternakan pada tanggal `$d`. */
    public static function alive(string $d): string
    {
        return "(reg <= {$d} AND NOT COALESCE(life_status <> 'AKTIF' AND life_status_date <= {$d}, false))";
    }

    public function summary(array $farmIds, int $period): array
    {
        $db     = db_connect();
        $ids    = Pg::ids($farmIds);
        $today  = gmdate('Y-m-d');
        $months = [];
        for ($i = $period - 1; $i >= 0; $i--) {
            $months[] = gmdate('Y-m', strtotime(gmdate('Y-m-01') . " -{$i} months UTC"));
        }
        $monthEnd = static fn ($m) => min(gmdate('Y-m-t', strtotime("{$m}-01 UTC")), $today);
        $start    = gmdate('Y-m-d', strtotime("{$months[0]}-01 -1 day UTC"));

        $k = $db->query(self::BASE . "SELECT
                count(*) FILTER (WHERE life_status = 'AKTIF') AS pop,
                count(*) FILTER (WHERE " . self::alive('?::date') . ") AS start_pop,
                count(*) FILTER (WHERE reg > ?::date) AS entered,
                count(*) FILTER (WHERE life_status = 'MATI' AND life_status_date > ?::date) AS died,
                avg(COALESCE(last_weight_kg, 0)) FILTER (WHERE life_status = 'AKTIF') AS avg_w,
                count(*) FILTER (WHERE life_status = 'AKTIF' AND category = 'SIAP_JUAL') AS ready,
                count(*) FILTER (WHERE life_status = 'AKTIF' AND category = 'SIAP_JUAL' AND (last_weighed_at IS NULL OR current_date - last_weighed_at > 7)) AS unverified
            FROM base", [$ids, $start, $start, $start, $start])->getRow();
        $prev = $db->query(self::BASE . "SELECT avg(x.kg) AS w FROM base CROSS JOIN LATERAL (SELECT w.weight_kg AS kg FROM weighings w
                WHERE w.animal_id = base.id AND w.deleted_at IS NULL AND (w.weighed_at AT TIME ZONE 'UTC')::date <= ?::date ORDER BY w.weighed_at DESC LIMIT 1) x
            WHERE " . self::alive('?::date'), [$ids, $start, $start, $start])->getRow()->w;

        $ends  = array_map($monthEnd, $months);
        $trend = array_column($db->query(self::BASE . 'SELECT m.d::text AS d, count(base.id) FILTER (WHERE ' . self::alive('m.d') . ') AS n
            FROM unnest(?::date[]) m(d) LEFT JOIN base ON true GROUP BY m.d', [$ids, '{' . implode(',', $ends) . '}'])->getResultArray(), 'n', 'd');
        $group = static fn ($col, $keys) => array_map('intval', array_replace(array_fill_keys($keys, 0), array_column($db->query(
            "SELECT {$col} AS k, count(*) AS n FROM animals WHERE deleted_at IS NULL AND life_status = 'AKTIF' AND farm_id = ANY(?::bigint[]) GROUP BY {$col}", [$ids])->getResultArray(), 'n', 'k')));
        $feed = array_column($db->query("SELECT to_char(f.fed_at AT TIME ZONE 'UTC', 'YYYY-MM') AS m, sum(l.quantity_kg) AS kg FROM feedings f
            JOIN barns b ON b.id = f.barn_id JOIN feeding_lines l ON l.feeding_id = f.id
            WHERE b.farm_id = ANY(?::bigint[]) AND f.fed_at >= ?::date GROUP BY 1", [$ids, "{$months[0]}-01"])->getResultArray(), 'kg', 'm');
        $total = (int) $k->start_pop + (int) $k->entered;

        return [
            'period' => $period, 'months' => $months,
            'kpi'    => [
                'population'      => (int) $k->pop,
                'survival_rate'   => $total ? round(($total - (int) $k->died) / $total * 100, 1) : null,
                'avg_weight'      => round((float) $k->avg_w, 1),
                'avg_weight_prev' => $prev === null ? null : round((float) $prev, 1),
                'ready_to_sell'   => (int) $k->ready,
                'ready_unverified' => (int) $k->unverified,
            ],
            'trend'      => array_map(static fn ($m, $e) => ['month' => $m, 'population' => (int) ($trend[$e] ?? 0)], $months, $ends),
            'health'     => $group('health_status', self::HEALTH),
            'categories' => $group('category', self::CATEGORIES),
            'capacity'   => array_map(static fn ($f) => ['farm_id' => (int) $f['farm_id'], 'name' => $f['name'], 'capacity' => (int) $f['capacity'], 'population' => (int) $f['population']],
                $db->query("SELECT f.id AS farm_id, f.name, f.capacity, (SELECT count(*) FROM animals a WHERE a.farm_id = f.id AND a.deleted_at IS NULL AND a.life_status = 'AKTIF') AS population
                    FROM farms f WHERE f.id = ANY(?::bigint[]) ORDER BY f.id", [$ids])->getResultArray()),
            // kg per hari = total bulan ÷ jumlah hari bulan itu (bulan berjalan: sampai hari ini)
            'feed'       => array_map(static fn ($m, $e) => ['month' => $m, 'kg_per_day' => round((float) ($feed[$m] ?? 0) / (int) substr($e, 8, 2), 1)], $months, $ends),
            'alerts'     => $this->alerts($farmIds),
            'activities' => $this->activities($ids),
        ];
    }

    /** Peringatan dini: hanya jenis yang ada ternaknya, urutan kasus → vaksin → timbang. */
    public function alerts(array $farmIds): array
    {
        $cols = implode(', ', array_map(static fn ($k, $sql) => "count(*) FILTER (WHERE {$sql}) AS {$k}", array_keys(Animals::ALERTS), Animals::ALERTS));
        $n    = db_connect()->query("SELECT {$cols} FROM animals a WHERE a.deleted_at IS NULL AND a.life_status = 'AKTIF' AND a.farm_id = ANY(?::bigint[])", [Pg::ids($farmIds)])->getRowArray();
        $out  = [];
        foreach (self::ALERT_TEXT as $kind => [$title, $text, $severity]) {
            if ((int) $n[$kind] > 0) {
                $out[] = ['kind' => $kind, 'count' => (int) $n[$kind], 'severity' => $severity, 'title' => $title, 'text' => "{$n[$kind]} {$text}"];
            }
        }

        return $out;
    }

    /** 10 aktivitas terbaru: riwayat ternak + pemberian pakan. shortcut: menyusun seluruh riwayat peternakan lalu mengambil 10; buat tabel ringkas jika ternak > ±20 ribu. */
    private function activities(string $ids): array
    {
        return Pg::rows('SELECT ' . Animals::EVENT_JSON . " || jsonb_build_object('farm_id', farm_id, 'tag_code', tag_code) AS j FROM (
                SELECT e.*, NULL::bigint AS farm_id, a.tag_code::text AS tag_code FROM " . Animals::EVENTS . " e
                    JOIN animals a ON a.id = e.animal_id WHERE a.deleted_at IS NULL AND a.farm_id = ANY(?::bigint[])
                UNION ALL SELECT NULL, 'PAKAN', 'Pakan ' || b.name,
                    replace(to_char((SELECT sum(l.quantity_kg) FROM feeding_lines l WHERE l.feeding_id = f.id), 'FM999990.0'), '.', ',') || ' kg · ' || f.heads_count || ' ekor',
                    f.fed_at, f.created_by, b.farm_id, NULL
                    FROM feedings f JOIN barns b ON b.id = f.barn_id WHERE b.farm_id = ANY(?::bigint[])
            ) x ORDER BY at DESC LIMIT 10", [$ids, $ids]);
    }

    public function feedings(array $farmIds, array $q): array
    {
        $where = ['b.farm_id = ANY(?::bigint[])'];
        $binds = [Pg::ids($farmIds)];
        if (($q['barn_id'] ?? '') !== '') {
            $where[] = 'f.barn_id = ?';
            $binds[] = (int) $q['barn_id'];
        }
        if (($q['since'] ?? '') !== '' && strtotime((string) $q['since']) !== false) {
            $where[] = 'f.fed_at >= ?';
            $binds[] = gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $q['since']));
        }
        $page    = max(1, (int) ($q['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($q['per_page'] ?? 20) ?: 20));
        $whereSql = implode(' AND ', $where);

        return [
            'items' => Pg::rows("SELECT to_jsonb(f) || jsonb_build_object('farm_id', b.farm_id, 'barn_name', b.name, 'by', (SELECT full_name FROM users WHERE id = f.created_by),
                    'total_kg', round(t.kg, 2), 'kg_per_head', round(t.kg / f.heads_count, 2), 'lines', t.lines) AS j
                FROM feedings f JOIN barns b ON b.id = f.barn_id
                CROSS JOIN LATERAL (SELECT sum(l.quantity_kg) AS kg, jsonb_agg(to_jsonb(l) || jsonb_build_object('name', ft.name) ORDER BY l.id) AS lines
                    FROM feeding_lines l JOIN feed_types ft ON ft.id = l.feed_type_id WHERE l.feeding_id = f.id) t
                WHERE {$whereSql} ORDER BY f.fed_at DESC, f.id DESC LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage), $binds),
            'page' => $page, 'per_page' => $perPage,
            'total' => (int) db_connect()->query("SELECT count(*) AS n FROM feedings f JOIN barns b ON b.id = f.barn_id WHERE {$whereSql}", $binds)->getRow()->n,
        ];
    }
}
