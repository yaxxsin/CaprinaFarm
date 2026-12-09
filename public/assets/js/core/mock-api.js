// Mock backend untuk dev: meniru endpoint dan format respon di prd.md → Rancangan API.
// Aplikasi multi-halaman, jadi state mock disimpan di localStorage ('caprinaMockState') agar
// data yang ditulis di satu halaman masih ada di halaman berikutnya. Reset: localStorage.removeItem('caprinaMockState').
import * as fx from '../mock/data.js';
import { normalizeTag as normTag, addDays, daysBetween, alertKinds, ALERT_LABEL, toKg } from './format.js';

const ok = (data, message = 'OK') => ({ error_code: '200', status: 'success', message, data });
const fail = (code, message) => ({ error_code: String(code), status: 'error', message, data: [] });
const NO_ACCESS = 'Anda tidak punya akses untuk tindakan ini.';
const OTHER_FARM = 'Ternak ini terdaftar di peternakan lain.';
const KEY = 'caprinaMockState';
const store = globalThis.localStorage;

// ---------- state ----------

function seed() {
  // registered_at (tanggal masuk, hanya di mock) disebar setahun terakhir agar tren populasi dan survival rate bergerak.
  const animals = fx.animals.map((a) => ({ ...a, main_photo_id: null,
    registered_at: [addDays('2025-12-15', (a.id * 37) % 360), addDays(a.last_weighed_at, -20)].sort()[0] }));
  const weighings = animals.flatMap((a) => [
    { animal_id: a.id, at: a.registered_at, kg: Math.max(5, Number(a.last_weight_kg) - 3 - (a.id % 5)) },
    { animal_id: a.id, at: a.last_weighed_at, kg: Number(a.last_weight_kg) },
  ]);
  // Pakan setahun: 60 hari terakhir harian, sebelumnya satu catatan mingguan (×7) agar data mock tetap kecil.
  // Hijauan ±3,5 kg dan konsentrat ±0,5 kg per ekor per hari.
  const feedings = [];
  for (let d = 365; d >= 1; d -= d > 60 ? 7 : 1) {
    const mult = d > 60 ? 7 : 1;
    const day = addDays(new Date().toISOString(), -d);
    for (const b of fx.barns) {
      const heads = animals.filter((a) => a.barn_id === b.id && a.life_status === 'AKTIF').length;
      if (!heads) continue;
      const lines = [{ feed_type_id: 1, quantity: +(mult * heads * (3.3 + ((d + b.id) % 5) / 10)).toFixed(1), unit: 'KG' }, { feed_type_id: 2, quantity: +(mult * heads * 0.5).toFixed(1), unit: 'KG' }];
      feedings.push({ id: 2000 + feedings.length, barn_id: b.id, farm_id: b.farm_id, fed_at: `${day}T07:15:00Z`, heads_count: heads, note: null, by: 'Data awal',
        lines: lines.map((l) => ({ ...l, quantity_kg: l.quantity })) });
    }
  }
  const tags = animals.map((a) => ({ animal_id: a.id, tag_code: a.tag_code, installed_at: `${a.last_weighed_at}T08:00:00Z`, removed_at: null, remove_reason: null }));
  const events = animals.flatMap((a) => [
    { animal_id: a.id, type: 'REGISTRASI', title: 'Registrasi ternak', desc: `Eartag ${a.tag_code} dipasang`, at: '2026-06-01T08:00:00Z', by: 'Data awal' },
    { animal_id: a.id, type: 'TIMBANG', title: `Timbang ${String(a.last_weight_kg).replace('.', ',')} kg`, desc: 'Penimbangan rutin', at: `${a.last_weighed_at}T08:00:00Z`, by: 'Data awal' },
  ]);
  // Ternak yang tidak Sehat punya kasus terbuka; semua sudah divaksin PMK, sebagian juga obat cacing (contoh jatuh tempo).
  const cases = animals.filter((a) => a.health_status !== 'SEHAT').map((a, i) => ({
    id: 500 + i, animal_id: a.id, opened_at: '2026-12-01T09:00:00Z', initial_condition: a.health_status, symptom_tags: ['nafsu makan turun'],
    symptoms_note: '', diagnosis: null, action_taken: null, medicine: null, medicine_dose: null, case_status: 'TERBUKA', outcome: null, closed_at: null, examiner: 'Data awal', followups: [],
  }));
  const vaccinations = animals.flatMap((a) => {
    const pmk = `2026-${String(6 + (a.id % 4)).padStart(2, '0')}-${String((a.id % 28) + 1).padStart(2, '0')}`;
    const rows = [{ animal_id: a.id, vaccine_type_id: 1, vaccinated_at: pmk, next_due_date: addDays(pmk, 180), batch_no: 'PMK-2606', dose: 2, dose_unit: 'ml', route: 'IM' }];
    if (a.id % 4 === 0) { const d = `2026-09-${String((a.id % 20) + 1).padStart(2, '0')}`; rows.push({ animal_id: a.id, vaccine_type_id: 3, vaccinated_at: d, next_due_date: addDays(d, 90), batch_no: 'OC-0926', dose: 5, dose_unit: 'ml', route: 'ORAL' }); }
    return rows;
  });
  return { v: STATE_VERSION, animals, tags, events, cases, vaccinations, weighings, feedings, reports: [],
    users: fx.users.map((u) => ({ ...u, farm_ids: fx.user_farms.filter((x) => x.user_id === u.id).map((x) => x.farm_id) })), scans: [], photos: [], submissions: {}, passwords: {}, logins: {}, seq: 1000 };
}

// Naikkan saat bentuk state berubah: state lama di localStorage dibuang dan diisi ulang.
const STATE_VERSION = 5;
let S = (() => { try { const st = JSON.parse(store?.getItem(KEY)); return st?.v === STATE_VERSION ? st : seed(); } catch { return seed(); } })();
function save() {
  try { store?.setItem(KEY, JSON.stringify(S)); } catch {
    S.photos = S.photos.slice(-5); // shortcut: localStorage penuh oleh foto → simpan 5 foto terakhir saja (mock dev)
    try { store?.setItem(KEY, JSON.stringify(S)); } catch { /* biarkan di memori */ }
  }
}
export const resetMock = () => { S = seed(); save(); };
const nextId = () => ++S.seq;

// ---------- helper ----------

const roleOf = (u) => fx.roles.find((r) => r.id === u.role_id).code;
const farmIdsOf = (u) => (roleOf(u) === 'OWNER' ? fx.farms.map((f) => f.id) : u.farm_ids);
const passwordOf = (u) => S.passwords[u.id] ?? fx.MOCK_PASSWORD;
const barnName = (id) => fx.barns.find((b) => b.id === Number(id))?.name;
const animalById = (id) => S.animals.find((a) => a.id === Number(id) && !a.deleted_at);
const today = () => new Date().toISOString();

function publicUser(u) {
  const ids = farmIdsOf(u);
  return {
    id: u.id, full_name: u.full_name, email: u.email, phone: u.phone,
    role: roleOf(u), role_name: fx.roles.find((r) => r.id === u.role_id).name, must_change_password: u.must_change_password,
    farms: fx.farms.filter((f) => ids.includes(f.id)).map(({ id, code, name }) => ({ id, code, name })),
  };
}
const userFromToken = (t) => { const u = S.users.find((x) => t === `mock-token-${x.id}`); return u?.is_active ? u : null; };
function scopeFarms(u, farmId) {
  const ids = farmIdsOf(u);
  if (farmId === undefined || farmId === '') return ids;
  return ids.includes(Number(farmId)) ? [Number(farmId)] : null;
}
// Bentuk ternak untuk daftar/cache: ikut kode eartag lama agar scan tag lama tetap dikenali offline.
// Ikut juga kasus terbuka dan status vaksin per jenis, agar form Periksa/Vaksin tetap benar tanpa sinyal.
const openCase = (animalId) => S.cases.find((c) => c.animal_id === animalId && c.case_status === 'TERBUKA');
function vaccineStatus(animalId) {
  const by = {};
  for (const v of S.vaccinations.filter((x) => x.animal_id === animalId)) {
    if (!by[v.vaccine_type_id] || v.vaccinated_at > by[v.vaccine_type_id].last_at) by[v.vaccine_type_id] = { vaccine_type_id: v.vaccine_type_id, last_at: v.vaccinated_at, next_due_date: v.next_due_date };
  }
  return Object.values(by);
}
const listItem = (a) => {
  const c = openCase(a.id);
  return {
    ...a,
    previous_tags: S.tags.filter((t) => t.animal_id === a.id && t.removed_at).map((t) => t.tag_code),
    open_case: c ? { id: c.id, opened_at: c.opened_at, initial_condition: c.initial_condition, followups: c.followups.length } : null,
    vaccine_status: vaccineStatus(a.id),
  };
};
const farmOf = (id) => fx.farms.find((f) => f.id === id);
const activeIn = (farmIds) => S.animals.filter((a) => !a.deleted_at && a.life_status === 'AKTIF' && farmIds.includes(a.farm_id));
function alertsFor(farmIds) {
  const counts = { case: 0, vaccine: 0, weigh: 0 };
  for (const a of activeIn(farmIds)) for (const k of alertKinds(listItem(a), farmOf(a.farm_id), today())) counts[k]++;
  const text = { case: 'ekor punya kasus kesehatan yang belum ditutup.', vaccine: 'ekor jatuh tempo vaksin dalam 7 hari atau sudah lewat.', weigh: 'ekor melewati interval timbang peternakan.' };
  return Object.entries(counts).filter(([, n]) => n).map(([kind, n]) => ({ kind, count: n, severity: kind === 'case' ? 'danger' : 'warning', title: ALERT_LABEL[kind], text: `${n} ${text[kind]}` }));
}
const feedLine = (f) => {
  const total = f.lines.reduce((t, l) => t + l.quantity_kg, 0);
  return { ...f, barn_name: barnName(f.barn_id), total_kg: +total.toFixed(2), kg_per_head: +(total / f.heads_count).toFixed(2),
    lines: f.lines.map((l) => ({ ...l, name: fx.feed_types.find((t) => t.id === l.feed_type_id)?.name })) };
};
const monthsBack = (n) => Array.from({ length: n }, (_, i) => { const d = new Date(); d.setDate(1); d.setMonth(d.getMonth() - (n - 1 - i)); return d.toISOString().slice(0, 7); });
const monthEnd = (m) => { const d = new Date(`${m}-01T00:00:00Z`); d.setUTCMonth(d.getUTCMonth() + 1); d.setUTCDate(0); const e = d.toISOString().slice(0, 10); return e > today().slice(0, 10) ? today().slice(0, 10) : e; };
const aliveOn = (a, day) => a.registered_at <= day && !(a.life_status !== 'AKTIF' && a.life_status_date && a.life_status_date <= day);
const weightOn = (a, day) => S.weighings.filter((w) => w.animal_id === a.id && w.at <= day).sort((x, y) => y.at.localeCompare(x.at))[0]?.kg;
const avg = (xs) => (xs.length ? xs.reduce((t, x) => t + x, 0) / xs.length : 0);

// Semua angka Beranda dalam satu panggilan (prd.md → Beranda).
function summary(farmIds, period) {
  const all = S.animals.filter((a) => !a.deleted_at && farmIds.includes(a.farm_id));
  const active = all.filter((a) => a.life_status === 'AKTIF');
  const months = monthsBack(period);
  const start = addDays(`${months[0]}-01`, -1);
  const day = today().slice(0, 10);
  const startPop = all.filter((a) => aliveOn(a, start)).length;
  const entered = all.filter((a) => a.registered_at > start).length;
  const died = all.filter((a) => a.life_status === 'MATI' && a.life_status_date > start).length;
  const prevWeights = all.filter((a) => aliveOn(a, start)).map((a) => weightOn(a, start)).filter(Boolean);
  const count = (key, values) => Object.fromEntries(values.map((v) => [v, active.filter((a) => a[key] === v).length]));
  const ready = active.filter((a) => a.category === 'SIAP_JUAL');
  const barnIds = fx.barns.filter((b) => farmIds.includes(b.farm_id)).map((b) => b.id);
  const feedKg = (m) => S.feedings.filter((f) => barnIds.includes(f.barn_id) && f.fed_at.startsWith(m)).reduce((t, f) => t + f.lines.reduce((s, l) => s + l.quantity_kg, 0), 0);
  return {
    period, months,
    kpi: {
      population: active.length,
      survival_rate: startPop + entered ? +(((startPop + entered - died) / (startPop + entered)) * 100).toFixed(1) : null,
      avg_weight: +avg(active.map((a) => Number(a.last_weight_kg))).toFixed(1),
      avg_weight_prev: prevWeights.length ? +avg(prevWeights).toFixed(1) : null,
      ready_to_sell: ready.length,
      ready_unverified: ready.filter((a) => !a.last_weighed_at || daysBetween(a.last_weighed_at, day) > 7).length,
    },
    trend: months.map((m) => ({ month: m, population: all.filter((a) => aliveOn(a, monthEnd(m))).length })),
    health: count('health_status', ['SEHAT', 'MONITORING', 'PERAWATAN', 'KARANTINA']),
    categories: count('category', ['INDUKAN', 'BAKALAN', 'PEMBESARAN', 'PEJANTAN', 'SIAP_JUAL']),
    capacity: fx.farms.filter((f) => farmIds.includes(f.id)).map((f) => ({ farm_id: f.id, name: f.name, capacity: f.capacity, population: active.filter((a) => a.farm_id === f.id).length })),
    feed: months.map((m) => ({ month: m, kg_per_day: +(feedKg(m) / Number(monthEnd(m).slice(8, 10))).toFixed(1) })),
    alerts: alertsFor(farmIds),
    activities: S.events.filter((e) => farmIds.includes(e.farm_id ?? S.animals.find((a) => a.id === e.animal_id)?.farm_id))
      .sort((x, y) => y.at.localeCompare(x.at)).slice(0, 10)
      .map((e) => ({ ...e, tag_code: S.animals.find((a) => a.id === e.animal_id)?.tag_code || null })),
  };
}

const REPORT_TYPES = { POPULASI: 'Populasi', BOBOT: 'Pertumbuhan bobot', KESEHATAN: 'Kesehatan dan vaksinasi', PAKAN: 'Pakan' };
const CAT_ORDER = ['INDUKAN', 'BAKALAN', 'PEMBESARAN', 'PEJANTAN', 'SIAP_JUAL'];
const fmt1 = (n) => String(Math.round(n * 10) / 10).replace('.', ',');
const dayCount = (from, to) => daysBetween(from, to) + 1;

// Isi laporan sebagai tabel { headers, rows }. Server asli menyusun PDF/XLSX dari tabel yang sama.
function reportTable(type, farmIds, from, to) {
  const all = S.animals.filter((a) => !a.deleted_at && farmIds.includes(a.farm_id));
  const tag = (id) => S.animals.find((a) => a.id === id)?.tag_code || '—';
  const inRange = (d) => d && d.slice(0, 10) >= from && d.slice(0, 10) <= to;
  if (type === 'POPULASI') {
    const barns = fx.barns.filter((b) => farmIds.includes(b.farm_id));
    const rows = barns.map((b) => {
      const here = all.filter((a) => a.barn_id === b.id);
      const act = here.filter((a) => aliveOn(a, to)); // populasi per tanggal akhir periode
      return [fx.farms.find((x) => x.id === b.farm_id).name, b.name, ...CAT_ORDER.map((c) => act.filter((a) => a.category === c).length),
        act.filter((a) => a.sex === 'JANTAN').length, act.filter((a) => a.sex === 'BETINA').length, act.length,
        here.filter((a) => inRange(a.registered_at)).length, here.filter((a) => a.life_status !== 'AKTIF' && inRange(a.life_status_date)).length];
    }).filter((r) => r.slice(2).some((n) => n > 0));
    return { headers: ['Peternakan', 'Kandang', 'Indukan', 'Bakalan', 'Pembesaran', 'Pejantan', 'Siap jual', 'Jantan', 'Betina', 'Total per akhir periode', 'Masuk', 'Keluar'], rows };
  }
  if (type === 'BOBOT') {
    const rows = [];
    for (const a of all.filter((x) => x.life_status === 'AKTIF')) {
      const ws = S.weighings.filter((w) => w.animal_id === a.id && w.at.slice(0, 10) <= to).sort((x, y) => x.at.localeCompare(y.at));
      const start = ws.filter((w) => w.at.slice(0, 10) <= from).at(-1) || ws.find((w) => inRange(w.at));
      const end = ws.at(-1);
      if (!start || !end || end.at <= start.at || !inRange(end.at)) continue;
      const days = daysBetween(start.at, end.at);
      rows.push([a.tag_code, CAT_ORDER.includes(a.category) ? a.category.replace('_', ' ').toLowerCase() : a.category, fmt1(start.kg), fmt1(end.kg), fmt1(end.kg - start.kg), Math.round(((end.kg - start.kg) * 1000) / days)]);
    }
    return { headers: ['Eartag', 'Kategori', 'Bobot awal (kg)', 'Bobot terakhir (kg)', 'Perubahan (kg)', 'ADG (g/hari)'], rows };
  }
  if (type === 'KESEHATAN') {
    const ids = new Set(all.map((a) => a.id));
    const rows = [
      ...S.cases.filter((c) => ids.has(c.animal_id) && inRange(c.opened_at)).map((c) => [c.opened_at.slice(0, 10), 'Kasus', tag(c.animal_id), `Awal ${c.initial_condition.toLowerCase()} · ${c.followups.length} tindak lanjut`, c.case_status === 'TERBUKA' ? 'Terbuka' : `Selesai · ${(c.outcome || '').toLowerCase()}`]),
      ...S.vaccinations.filter((v) => ids.has(v.animal_id) && inRange(v.vaccinated_at)).map((v) => [v.vaccinated_at.slice(0, 10), 'Vaksin', tag(v.animal_id), `${fx.vaccine_types.find((t) => t.id === v.vaccine_type_id)?.name} · batch ${v.batch_no}`, `Berikutnya ${v.next_due_date}`]),
      ...all.filter((a) => a.life_status === 'AKTIF').flatMap((a) => vaccineStatus(a.id).filter((v) => v.next_due_date < to).map((v) => [v.next_due_date, 'Vaksin terlambat', a.tag_code, fx.vaccine_types.find((t) => t.id === v.vaccine_type_id)?.name, 'Belum divaksin'])),
    ].sort((x, y) => x[0].localeCompare(y[0]));
    return { headers: ['Tanggal', 'Jenis', 'Eartag', 'Keterangan', 'Status'], rows };
  }
  // PAKAN: per kandang per jenis pakan; kg/ekor/hari = Σ(kg ÷ jumlah ekor saat diberi) ÷ jumlah hari periode.
  const sums = new Map();
  for (const fd of S.feedings.filter((x) => farmIds.includes(x.farm_id) && inRange(x.fed_at))) {
    for (const l of fd.lines) {
      const k = `${fd.barn_id}|${l.feed_type_id}`;
      const cur = sums.get(k) || { barn: fd.barn_id, type: l.feed_type_id, kg: 0, perHead: 0 };
      cur.kg += l.quantity_kg; cur.perHead += l.quantity_kg / fd.heads_count;
      sums.set(k, cur);
    }
  }
  const days = dayCount(from, to);
  const rows = [...sums.values()].sort((a, b) => a.barn - b.barn || a.type - b.type)
    .map((x) => [barnName(x.barn), fx.feed_types.find((t) => t.id === x.type)?.name, fmt1(x.kg), String((x.perHead / days).toFixed(2)).replace('.', ',')]);
  return { headers: ['Kandang', 'Jenis pakan', 'Total (kg)', 'Rata-rata kg/ekor/hari'], rows };
}

// shortcut: mock membuat CSV (dibuka Excel) untuk XLSX dan HTML siap-cetak untuk PDF; server asli membuat file XLSX/PDF sungguhan.
function reportFile(r, table) {
  const title = `Laporan ${REPORT_TYPES[r.type]} · ${r.farm_name} · ${r.date_from} s/d ${r.date_to}`;
  if (r.format === 'XLSX') {
    const cell = (v) => (/[;"\n]/.test(String(v)) ? `"${String(v).replace(/"/g, '""')}"` : String(v));
    const csv = [[title], table.headers, ...table.rows].map((row) => row.map(cell).join(';')).join('\r\n');
    return `data:text/csv;charset=utf-8,${encodeURIComponent('\ufeff' + csv)}`;
  }
  const esc = (v) => String(v).replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
  const html = `<!DOCTYPE html><html lang="id"><meta charset="utf-8"><title>${esc(title)}</title><style>body{font:12px sans-serif;margin:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #ccc;padding:4px 6px;text-align:left}th{background:#eef3ee}</style>
<h2>${esc(title)}</h2><p>Dibuat ${r.created_at.slice(0, 10)} oleh ${esc(r.by)}</p><table><tr>${table.headers.map((h) => `<th>${esc(h)}</th>`).join('')}</tr>${table.rows.map((row) => `<tr>${row.map((v) => `<td>${esc(v)}</td>`).join('')}</tr>`).join('')}</table><script>print()</scr` + `ipt></html>`;
  return `data:text/html;charset=utf-8,${encodeURIComponent(html)}`;
}

const publicListUser = (x) => ({ ...publicUser(x), is_active: x.is_active, last_login_at: x.last_login_at || null });

const CONDITIONS = ['SEHAT', 'MONITORING', 'PERAWATAN', 'KARANTINA'];
const isFuture = (at) => String(at).slice(0, 10) > today().slice(0, 10);
const cap = (v) => v.charAt(0) + v.slice(1).toLowerCase();
const kg = (n) => String(Number(n).toFixed(1)).replace('.', ',');
const addEvent = (u, animal_id, type, title, desc, at = today(), farm_id = null) => S.events.push({ animal_id, farm_id, type, title, desc, at, by: u.full_name });

// ---------- penerapan transaksi /sync per entity_type: kembalikan { entity_id } atau { error } ----------

const appliers = {
  ANIMAL(u, p) {
    if (roleOf(u) === 'VET') return { error: NO_ACCESS };
    const tag = normTag(p.tag_code);
    if (!tag) return { error: 'ID eartag wajib diisi dari scan.' };
    if (S.tags.some((t) => t.tag_code === tag)) return { error: `ID eartag ${tag} sudah dipakai. Scan eartag lain.` };
    const kg = Number(p.initial_weight_kg);
    if (!(kg >= 0.1 && kg <= 150)) return { error: 'Bobot harus antara 0,1 dan 150 kg.' };
    const barn = fx.barns.find((b) => b.id === Number(p.barn_id));
    if (!barn || barn.farm_id !== Number(p.farm_id) || !farmIdsOf(u).includes(barn.farm_id)) return { error: NO_ACCESS };
    for (const k of ['breed_id', 'sex', 'birth_date', 'category', 'origin']) if (!p[k]) return { error: 'Data ternak belum lengkap.' };
    const id = nextId();
    const at = p.registered_at || today();
    S.animals.push({
      id, tag_code: tag, national_tag_no: p.national_tag_no || null, name: p.name || null, breed_id: Number(p.breed_id), sex: p.sex,
      birth_date: p.birth_date, birth_date_estimated: !!p.birth_date_estimated, category: p.category, farm_id: barn.farm_id, barn_id: barn.id,
      life_status: 'AKTIF', life_status_date: null, health_status: 'SEHAT', origin: p.origin, origin_note: p.origin_note || null,
      main_photo_id: null, last_weight_kg: kg.toFixed(1), last_weighed_at: at.slice(0, 10), deleted_at: null, registered_at: at.slice(0, 10),
    });
    S.weighings.push({ animal_id: id, at: at.slice(0, 10), kg });
    S.tags.push({ animal_id: id, tag_code: tag, installed_at: at, removed_at: null, remove_reason: null });
    addEvent(u, id, 'REGISTRASI', 'Registrasi ternak', `Eartag ${tag} · ${barn.name}`, at);
    addEvent(u, id, 'TIMBANG', `Timbang ${String(kg.toFixed(1)).replace('.', ',')} kg`, 'Bobot awal registrasi', at);
    return { entity_id: id };
  },

  MOVEMENT(u, p) {
    const a = animalById(p.animal_id);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return { error: NO_ACCESS };
    const at = p.moved_at || today();
    if (!String(p.reason || '').trim()) return { error: 'Alasan wajib diisi.' };
    if (p.movement_type === 'PINDAH_KANDANG') {
      if (a.life_status !== 'AKTIF') return { error: 'Ternak non-aktif tidak bisa dipindah.' };
      const to = fx.barns.find((b) => b.id === Number(p.to_barn_id));
      if (!to || to.farm_id !== a.farm_id) return { error: 'Kandang tujuan harus di peternakan yang sama.' };
      if (to.id === a.barn_id) return { error: 'Kandang tujuan sama dengan kandang sekarang.' };
      const from = a.barn_id;
      a.barn_id = to.id;
      addEvent(u, a.id, 'PINDAH_KANDANG', `Pindah ke ${to.name}`, `Dari ${barnName(from)} · ${p.reason}`, at);
    } else if (p.movement_type === 'UBAH_STATUS') {
      if (!['OWNER', 'FARM_MANAGER'].includes(roleOf(u))) return { error: NO_ACCESS };
      if (a.life_status !== 'AKTIF') return { error: 'Status ternak sudah bukan Aktif.' };
      if (!['TERJUAL', 'MATI', 'AFKIR'].includes(p.to_status)) return { error: 'Status tidak dikenal.' };
      a.life_status = p.to_status;
      a.life_status_date = at.slice(0, 10);
      const c = openCase(a.id);
      if (p.to_status === 'MATI' && c) Object.assign(c, { case_status: 'SELESAI', outcome: 'MATI', closed_at: at }); // DT-09: kasus terbuka ikut ditutup
      addEvent(u, a.id, 'UBAH_STATUS', `Status: ${p.to_status.charAt(0) + p.to_status.slice(1).toLowerCase()}`, p.reason, at);
    } else if (p.movement_type === 'BATAL_STATUS') {
      if (roleOf(u) !== 'OWNER') return { error: NO_ACCESS };
      if (a.life_status === 'AKTIF') return { error: 'Ternak sudah berstatus Aktif.' };
      a.life_status = 'AKTIF';
      a.life_status_date = null;
      addEvent(u, a.id, 'BATAL_STATUS', 'Status dibatalkan, kembali Aktif', p.reason, at);
    } else return { error: 'Jenis perpindahan tidak dikenal.' };
    return { entity_id: nextId() };
  },

  TAG(u, p) {
    if (roleOf(u) === 'VET') return { error: NO_ACCESS };
    const a = animalById(p.animal_id);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return { error: NO_ACCESS };
    const tag = normTag(p.new_tag_code);
    if (!tag) return { error: 'ID eartag baru wajib diisi dari scan.' };
    if (S.tags.some((t) => t.tag_code === tag)) return { error: `ID eartag ${tag} sudah dipakai. Scan eartag lain.` };
    if (!['HILANG', 'RUSAK', 'TIDAK_TERBACA'].includes(p.reason)) return { error: 'Alasan ganti eartag wajib dipilih.' };
    const at = p.replaced_at || today();
    const old = S.tags.find((t) => t.animal_id === a.id && !t.removed_at);
    if (old) Object.assign(old, { removed_at: at, remove_reason: p.reason });
    S.tags.push({ animal_id: a.id, tag_code: tag, installed_at: at, removed_at: null, remove_reason: null });
    a.tag_code = tag;
    addEvent(u, a.id, 'GANTI_EARTAG', `Ganti eartag ke ${tag}`, `${old?.tag_code || '—'} dicabut · ${p.reason.toLowerCase().replace('_', ' ')}`, at);
    return { entity_id: nextId() };
  },

  SCAN(u, p) {
    const a = p.animal_id ? animalById(p.animal_id) : null;
    S.scans.push({
      animal_id: a?.id ?? null, raw_code: p.raw_code, result: p.result || (a ? 'FOUND' : 'NOT_FOUND'), scanned_at: p.scanned_at || today(),
      user_name: u.full_name, farm_id: a?.farm_id ?? null, barn_id: a?.barn_id ?? null,
      latitude: p.latitude ?? null, longitude: p.longitude ?? null, accuracy_m: p.accuracy_m ?? null,
    });
    return { entity_id: nextId() };
  },

  WEIGHING(u, p) {
    const a = animalById(p.animal_id);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return { error: NO_ACCESS };
    if (a.life_status !== 'AKTIF') return { error: 'Ternak non-aktif tidak bisa ditimbang.' };
    const w = Number(p.weight_kg);
    if (!(w >= 0.1 && w <= 150)) return { error: 'Bobot harus antara 0,1 dan 150 kg.' };
    const at = p.weighed_at || today();
    if (isFuture(at)) return { error: 'Tanggal timbang tidak boleh di masa depan.' };
    const hasBcs = p.bcs !== null && p.bcs !== undefined && p.bcs !== '';
    if (hasBcs && !(Number(p.bcs) >= 1 && Number(p.bcs) <= 5 && Number.isInteger(Number(p.bcs) * 2))) return { error: 'BCS harus 1–5, kelipatan 0,5.' };
    // Timbangan susulan bertanggal lama tidak menimpa bobot terakhir.
    if (!a.last_weighed_at || at.slice(0, 10) >= a.last_weighed_at) { a.last_weight_kg = w.toFixed(1); a.last_weighed_at = at.slice(0, 10); }
    S.weighings.push({ animal_id: a.id, at: at.slice(0, 10), kg: w });
    addEvent(u, a.id, 'TIMBANG', `Timbang ${kg(w)} kg`, [hasBcs ? `BCS ${String(p.bcs).replace('.', ',')}` : '', p.note].filter(Boolean).join(' · '), at);
    return { entity_id: nextId() };
  },

  // Pemeriksaan (KS-01–KS-03). Server yang memutuskan: kasus terbuka → tindak lanjut; belum ada → kasus baru
  // (Sehat langsung selesai). mode CLOSE menutup kasus dengan Sembuh/Mati.
  HEALTH(u, p) {
    const a = animalById(p.animal_id);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return { error: NO_ACCESS };
    if (a.life_status !== 'AKTIF') return { error: 'Ternak non-aktif tidak bisa diperiksa.' };
    const limited = roleOf(u) === 'OPERATOR';
    const at = p.examined_at || today();
    if (isFuture(at)) return { error: 'Tanggal pemeriksaan tidak boleh di masa depan.' };
    const c = openCase(a.id);
    if (p.mode === 'CLOSE') {
      if (limited) return { error: NO_ACCESS };
      if (!c) return { error: 'Ternak ini tidak punya kasus terbuka.' };
      if (!['SEMBUH', 'MATI'].includes(p.outcome)) return { error: 'Pilih hasil: Sembuh atau Mati.' };
      Object.assign(c, { case_status: 'SELESAI', outcome: p.outcome, closed_at: at });
      addEvent(u, a.id, 'TUTUP_KASUS', `Kasus ditutup: ${cap(p.outcome)}`, p.note || '', at);
      if (p.outcome === 'SEMBUH') a.health_status = 'SEHAT';
      else {
        a.life_status = 'MATI';
        a.life_status_date = at.slice(0, 10);
        addEvent(u, a.id, 'UBAH_STATUS', 'Status: Mati', 'Dari penutupan kasus kesehatan', at);
      }
      return { entity_id: c.id };
    }
    if (!CONDITIONS.includes(p.condition)) return { error: 'Pilih kondisi ternak.' };
    if (limited && (!['SEHAT', 'MONITORING'].includes(p.condition) || p.diagnosis || p.medicine || p.medicine_dose)) {
      return { error: 'Petugas hanya bisa mencatat kondisi Sehat atau Monitoring, tanpa diagnosis atau obat.' };
    }
    const id = nextId();
    const detail = { action_taken: p.action_taken || null, medicine: p.medicine || null, medicine_dose: p.medicine_dose || null, examiner: u.full_name };
    const desc = [(p.symptom_tags || []).join(', '), p.symptoms_note, p.diagnosis && `Diagnosis: ${p.diagnosis}`, p.medicine && `Obat: ${p.medicine} ${p.medicine_dose || ''}`.trim(), p.action_taken].filter(Boolean).join(' · ');
    if (c) {
      c.followups.push({ id, followup_at: at, condition: p.condition, note: p.symptoms_note || null, ...detail });
      addEvent(u, a.id, 'PERIKSA', `Tindak lanjut: ${cap(p.condition)}`, desc, at);
    } else {
      const done = p.condition === 'SEHAT';
      S.cases.push({ id, animal_id: a.id, opened_at: at, initial_condition: p.condition, symptom_tags: p.symptom_tags || [], symptoms_note: p.symptoms_note || null,
        diagnosis: p.diagnosis || null, ...detail, case_status: done ? 'SELESAI' : 'TERBUKA', outcome: done ? 'SEMBUH' : null, closed_at: done ? at : null, followups: [] });
      addEvent(u, a.id, 'PERIKSA', `Periksa: ${cap(p.condition)}${done ? '' : ' · kasus dibuka'}`, desc, at);
    }
    a.health_status = p.condition;
    return { entity_id: id };
  },

  // Pakan per kandang (PK-01, PK-03): jumlah ekor diambil dari ternak aktif di kandang saat dicatat.
  FEEDING(u, p) {
    if (roleOf(u) === 'VET') return { error: NO_ACCESS };
    const barn = fx.barns.find((b) => b.id === Number(p.barn_id));
    if (!barn || !farmIdsOf(u).includes(barn.farm_id)) return { error: NO_ACCESS };
    const at = p.fed_at || today();
    if (isFuture(at)) return { error: 'Waktu pemberian tidak boleh di masa depan.' };
    const lines = Array.isArray(p.lines) ? p.lines : [];
    if (!lines.length) return { error: 'Isi minimal satu jenis pakan.' };
    if (new Set(lines.map((l) => Number(l.feed_type_id))).size !== lines.length) return { error: 'Jenis pakan yang sama tercatat dua kali.' };
    for (const l of lines) {
      if (!fx.feed_types.some((t) => t.id === Number(l.feed_type_id) && t.is_active)) return { error: 'Pilih jenis pakan.' };
      if (!(Number(l.quantity) > 0)) return { error: 'Jumlah pakan harus lebih dari 0.' };
      if (!['KG', 'GRAM', 'LITER'].includes(l.unit)) return { error: 'Satuan pakan tidak dikenal.' };
    }
    const heads = S.animals.filter((a) => a.barn_id === barn.id && a.life_status === 'AKTIF' && !a.deleted_at).length;
    if (!heads) return { error: `${barn.name} tidak berisi ternak aktif.` };
    const id = nextId();
    const rows = lines.map((l) => ({ feed_type_id: Number(l.feed_type_id), quantity: Number(l.quantity), unit: l.unit, quantity_kg: +toKg(l.quantity, l.unit).toFixed(3) }));
    S.feedings.push({ id, barn_id: barn.id, farm_id: barn.farm_id, fed_at: at, heads_count: heads, note: p.note || null, by: u.full_name, lines: rows });
    const total = rows.reduce((t, l) => t + l.quantity_kg, 0);
    addEvent(u, null, 'PAKAN', `Pakan ${barn.name}`, `${kg(total)} kg · ${heads} ekor`, at, barn.farm_id);
    return { entity_id: id };
  },

  // Vaksinasi satu ekor (KS-04). Tanggal berikutnya bawaan dari interval master jenis vaksin.
  VACCINATION(u, p) {
    const a = animalById(p.animal_id);
    if (!a || !farmIdsOf(u).includes(a.farm_id) || roleOf(u) === 'OPERATOR') return { error: NO_ACCESS };
    if (a.life_status !== 'AKTIF') return { error: 'Ternak non-aktif tidak bisa divaksin.' };
    const vt = fx.vaccine_types.find((v) => v.id === Number(p.vaccine_type_id) && v.is_active);
    if (!vt) return { error: 'Pilih jenis vaksin.' };
    const date = String(p.vaccinated_at || today()).slice(0, 10);
    if (isFuture(date)) return { error: 'Tanggal vaksin tidak boleh di masa depan.' };
    if (!String(p.batch_no || '').trim()) return { error: 'Nomor batch wajib diisi.' };
    if (!p.batch_expiry) return { error: 'Tanggal kedaluwarsa batch wajib diisi.' };
    if (p.batch_expiry < date) return { error: 'Batch vaksin sudah kedaluwarsa.' };
    const dose = Number(p.dose);
    if (!(dose > 0)) return { error: 'Dosis harus lebih dari 0.' };
    const next = p.next_due_date || addDays(date, vt.repeat_interval_days);
    if (next <= date) return { error: 'Tanggal vaksin berikutnya harus setelah tanggal vaksin.' };
    const id = nextId();
    S.vaccinations.push({ id, animal_id: a.id, vaccine_type_id: vt.id, vaccinated_at: date, next_due_date: next, batch_no: p.batch_no.trim(), batch_expiry: p.batch_expiry,
      dose, dose_unit: p.dose_unit || vt.dose_unit, route: p.route || vt.route, note: p.note || null, vaccinator: u.full_name });
    addEvent(u, a.id, 'VAKSIN', vt.name, `Batch ${p.batch_no.trim()} · ${dose} ${p.dose_unit || vt.dose_unit} ${p.route || vt.route} · berikutnya ${next}`, `${date}T12:00:00Z`);
    return { entity_id: id };
  },
};

const blobToDataUrl = async (blob) => {
  const bytes = new Uint8Array(await blob.arrayBuffer());
  let bin = '';
  for (let i = 0; i < bytes.length; i += 0x8000) bin += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
  return `data:${blob.type};base64,${btoa(bin)}`;
};

// ---------- rute ----------

const routes = [
  ['POST', /^\/auth\/login$/, (_, body) => {
    const email = String(body?.email || '').trim().toLowerCase();
    const st = S.logins[email] || { failed: 0, lockedUntil: 0 };
    if (st.lockedUntil > Date.now()) return fail(401, 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.');
    const u = S.users.find((x) => x.email === email);
    if (!u || body?.password !== passwordOf(u)) {
      st.failed++;
      if (st.failed >= 5) { st.failed = 0; st.lockedUntil = Date.now() + 5 * 60 * 1000; }
      S.logins[email] = st;
      return fail(401, 'Email atau kata sandi salah.');
    }
    if (!u.is_active) return fail(403, 'Akun Anda nonaktif. Hubungi pemilik peternakan.');
    delete S.logins[email];
    u.last_login_at = today();
    return ok({ token: `mock-token-${u.id}`, user: publicUser(u) }, 'Berhasil masuk.');
  }, { public: true }],

  ['POST', /^\/auth\/logout$/, () => ok([], 'Berhasil keluar.')],
  ['GET', /^\/auth\/me$/, ({ u }) => ok(publicUser(u))],

  ['POST', /^\/auth\/change-password$/, ({ u }, body) => {
    if (body?.current_password !== passwordOf(u)) return fail(400, 'Kata sandi lama salah.');
    const next = String(body?.new_password || '');
    if (next.length < 8) return fail(400, 'Kata sandi baru minimal 8 karakter.');
    if (next === body.current_password) return fail(400, 'Kata sandi baru harus berbeda dari yang lama.');
    S.passwords[u.id] = next;
    u.must_change_password = false;
    return ok(publicUser(u), 'Kata sandi diganti.');
  }],

  // Idempoten per client_ref_id: yang pernah DITERIMA dikembalikan apa adanya; yang DITOLAK diproses ulang.
  ['POST', /^\/sync$/, ({ u }, body) => {
    const items = Array.isArray(body?.items) ? body.items : [];
    if (!items.length || items.length > 50) return fail(400, 'Kirim 1 sampai 50 transaksi per permintaan.');
    const results = items.map(({ client_ref_id, entity_type, payload }) => {
      const prev = S.submissions[client_ref_id];
      if (prev?.status === 'DITERIMA') return prev;
      const fn = appliers[entity_type];
      const out = fn ? fn(u, payload || {}) : { error: `Jenis transaksi ${entity_type} belum didukung.` };
      const r = out.error
        ? { client_ref_id, status: 'DITOLAK', entity_id: null, message: out.error }
        : { client_ref_id, status: 'DITERIMA', entity_id: out.entity_id, message: 'Diterima.' };
      S.submissions[client_ref_id] = r;
      return r;
    });
    return ok({ results }, 'Sinkron selesai.');
  }, { write: true }],

  ['GET', /^\/master\/(farms|barns|breeds|vaccine-types|feed-types)$/, ({ u, m }) => {
    const ids = farmIdsOf(u);
    const barnPop = (b) => S.animals.filter((a) => a.barn_id === b.id && a.life_status === 'AKTIF' && !a.deleted_at).length;
    return ok({
      farms: fx.farms.filter((f) => ids.includes(f.id)),
      barns: fx.barns.filter((b) => ids.includes(b.farm_id)).map((b) => ({ ...b, population: barnPop(b) })),
      breeds: fx.breeds, 'vaccine-types': fx.vaccine_types, 'feed-types': fx.feed_types,
    }[m[1]]);
  }],

  ['GET', /^\/animals$/, ({ u, query }) => {
    const farmIds = scopeFarms(u, query.get('farm_id') ?? '');
    if (!farmIds) return fail(403, NO_ACCESS);
    const eq = (key, v) => !query.get(key) || String(v) === query.get(key);
    const q = (query.get('q') || '').trim().toLowerCase();
    const rows = S.animals.filter((a) =>
      !a.deleted_at && farmIds.includes(a.farm_id) &&
      eq('barn_id', a.barn_id) && eq('breed_id', a.breed_id) && eq('sex', a.sex) &&
      eq('category', a.category) && eq('health_status', a.health_status) && eq('life_status', a.life_status) &&
      (!query.get('alert') || alertKinds(listItem(a), farmOf(a.farm_id), today()).includes(query.get('alert'))) &&
      (!q || a.tag_code.toLowerCase().includes(q) || (a.name || '').toLowerCase().includes(q)))
      .sort((a, b) => b.id - a.id);
    const page = Math.max(1, Number(query.get('page')) || 1);
    const per_page = Math.min(100, Math.max(1, Number(query.get('per_page')) || 20));
    return ok({ items: rows.slice((page - 1) * per_page, page * per_page).map(listItem), page, per_page, total: rows.length });
  }],

  ['GET', /^\/dashboard\/summary$/, ({ u, query }) => {
    const farmIds = scopeFarms(u, query.get('farm_id') ?? '');
    if (!farmIds) return fail(403, NO_ACCESS);
    return ok(summary(farmIds, query.get('period') === '12' ? 12 : 6));
  }],

  ['GET', /^\/alerts$/, ({ u, query }) => {
    const farmIds = scopeFarms(u, query.get('farm_id') ?? '');
    return farmIds ? ok(alertsFor(farmIds)) : fail(403, NO_ACCESS);
  }],

  ['GET', /^\/feedings$/, ({ u, query }) => {
    const farmIds = scopeFarms(u, query.get('farm_id') ?? '');
    if (!farmIds) return fail(403, NO_ACCESS);
    const since = query.get('since') || '';
    const rows = S.feedings.filter((f) => farmIds.includes(f.farm_id) && (!query.get('barn_id') || String(f.barn_id) === query.get('barn_id')) && f.fed_at >= since)
      .sort((x, y) => y.fed_at.localeCompare(x.fed_at));
    const page = Math.max(1, Number(query.get('page')) || 1);
    const per_page = Math.min(100, Math.max(1, Number(query.get('per_page')) || 20));
    return ok({ items: rows.slice((page - 1) * per_page, page * per_page).map(feedLine), page, per_page, total: rows.length });
  }],

  ['GET', /^\/animals\/(\d+)$/, ({ u, m }) => {
    const a = animalById(m[1]);
    if (!a) return fail(404, 'Ternak tidak ditemukan.');
    if (!farmIdsOf(u).includes(a.farm_id)) return fail(403, OTHER_FARM);
    const due = vaccineStatus(a.id).sort((x, y) => x.next_due_date.localeCompare(y.next_due_date))[0];
    const next_vaccination = due ? { vaccine_type_id: due.vaccine_type_id, name: fx.vaccine_types.find((v) => v.id === due.vaccine_type_id)?.name, due_date: due.next_due_date } : null;
    return ok({ ...listItem(a), tags: S.tags.filter((t) => t.animal_id === a.id), next_vaccination });
  }],

  ['GET', /^\/animals\/(\d+)\/timeline$/, ({ u, m, query }) => {
    const a = animalById(m[1]);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return fail(403, NO_ACCESS);
    const type = query.get('type');
    return ok(S.events.filter((e) => e.animal_id === a.id && (!type || e.type === type)).sort((x, y) => y.at.localeCompare(x.at)));
  }],

  ['GET', /^\/animals\/(\d+)\/scans$/, ({ u, m }) => {
    const a = animalById(m[1]);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return fail(403, NO_ACCESS);
    return ok(S.scans.filter((s) => s.animal_id === a.id).sort((x, y) => y.scanned_at.localeCompare(x.scanned_at))
      .map((s) => ({ ...s, barn_name: barnName(s.barn_id) || null, farm_name: fx.farms.find((f) => f.id === s.farm_id)?.name || null })));
  }],

  // Dipakai hanya jika eartag tidak ada di data perangkat (SC-02/SC-05). Ikut mencatat scan_logs.
  ['GET', /^\/scan\/([^/]+)$/, ({ u, m }) => {
    const code = normTag(decodeURIComponent(m[1]));
    const t = S.tags.find((x) => x.tag_code === code);
    const a = t && animalById(t.animal_id);
    const allowed = a && farmIdsOf(u).includes(a.farm_id);
    appliers.SCAN(u, { animal_id: allowed ? a.id : null, raw_code: code, result: !a ? 'NOT_FOUND' : allowed ? 'FOUND' : 'OTHER_FARM' });
    if (!a) return fail(404, `Eartag ${code} belum terdaftar. Registrasi ternak dengan ID ini?`);
    if (!allowed) return fail(403, OTHER_FARM);
    return ok({ animal: listItem(a), replaced_by: t.removed_at ? a.tag_code : null, replaced_at: t.removed_at });
  }, { write: true }],

  ['POST', /^\/animals\/(\d+)\/photos$/, async ({ u, m }, body) => {
    const a = animalById(m[1]);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return fail(403, NO_ACCESS);
    const file = body?.get?.('photo');
    if (!file || !/^image\/(jpeg|webp|png)$/.test(file.type)) return fail(400, 'Foto harus berformat JPEG, WebP, atau PNG.');
    if (file.size > 5 * 1024 * 1024) return fail(400, 'Ukuran foto maksimal 5 MB.');
    const crid = body.get('client_ref_id');
    const prev = S.photos.find((p) => p.client_ref_id === crid);
    if (prev) return ok({ id: prev.id }, 'Foto sudah diterima.');
    const id = nextId();
    S.photos.push({ id, client_ref_id: crid, animal_id: a.id, photo_type: body.get('photo_type') || 'PROFIL', data_url: await blobToDataUrl(file), taken_at: body.get('taken_at') || today() });
    if ((body.get('photo_type') || 'PROFIL') === 'PROFIL') { a.main_photo_id = id; addEvent(u, a.id, 'FOTO', 'Foto profil diperbarui', ''); }
    return ok({ id }, 'Foto tersimpan.');
  }, { write: true }],

  // ---------- laporan ----------
  ['POST', /^\/reports$/, ({ u }, body) => {
    const role = roleOf(u);
    if (role === 'OPERATOR' || !REPORT_TYPES[body?.type] || (role === 'VET' && body.type !== 'KESEHATAN')) return fail(403, NO_ACCESS);
    const farmIds = scopeFarms(u, body.farm_id ?? '');
    if (!farmIds) return fail(403, NO_ACCESS);
    const { date_from: from, date_to: to } = body;
    if (!/^\d{4}-\d{2}-\d{2}$/.test(from || '') || !/^\d{4}-\d{2}-\d{2}$/.test(to || '') || from > to) return fail(422, 'Rentang tanggal tidak valid.');
    if (daysBetween(from, to) > 366) return fail(422, 'Rentang laporan maksimal 1 tahun.');
    if (!['PDF', 'XLSX'].includes(body.format)) return fail(422, 'Pilih format PDF atau Excel.');
    const table = reportTable(body.type, farmIds, from, to);
    if (!table.rows.length) return fail(422, 'Tidak ada data untuk periode ini.');
    const r = { id: nextId(), user_id: u.id, type: body.type, format: body.format, farm_name: body.farm_id ? fx.farms.find((x) => x.id === Number(body.farm_id)).name : 'Semua Peternakan',
      date_from: from, date_to: to, rows: table.rows.length, status: 'SELESAI', created_at: today(), by: u.full_name };
    S.reports.push({ ...r, farm_ids: farmIds });
    S.reports = S.reports.slice(-30); // shortcut: mock simpan 30 laporan terakhir; file dibuat ulang saat diunduh
    return ok({ ...r, title: REPORT_TYPES[r.type] }, 'Laporan selesai dibuat.');
  }],

  ['GET', /^\/reports$/, ({ u }) => ok(S.reports.filter((r) => r.user_id === u.id).sort((a, b) => b.id - a.id).slice(0, 10)
    .map(({ farm_ids, ...r }) => ({ ...r, title: REPORT_TYPES[r.type] })))],

  // Server asli: URL unduh bertanda tangan berumur pendek (seperti foto).
  ['GET', /^\/reports\/(\d+)\/download$/, ({ u, m }) => {
    const r = S.reports.find((x) => x.id === Number(m[1]) && x.user_id === u.id);
    if (!r) return fail(404, 'Laporan tidak ditemukan.');
    const ext = r.format === 'XLSX' ? 'csv' : 'html';
    return ok({ url: reportFile(r, reportTable(r.type, r.farm_ids, r.date_from, r.date_to)), filename: `caprina-${r.type.toLowerCase()}-${r.date_from}-${r.date_to}.${ext}` });
  }],

  // ---------- pengguna (UF-16, hanya Owner) ----------
  ['GET', /^\/users$/, ({ u }) => (roleOf(u) === 'OWNER' ? ok(S.users.map(publicListUser)) : fail(403, NO_ACCESS))],

  ['POST', /^\/users$/, ({ u }, body) => {
    if (roleOf(u) !== 'OWNER') return fail(403, NO_ACCESS);
    const full_name = String(body?.full_name || '').trim();
    const email = String(body?.email || '').trim().toLowerCase();
    if (!full_name) return fail(422, 'Nama wajib diisi.');
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) return fail(422, 'Format email tidak valid.');
    if (S.users.some((x) => x.email === email)) return fail(422, 'Email sudah dipakai akun lain.');
    const role = fx.roles.find((r) => r.code === body.role);
    if (!role) return fail(422, 'Pilih peran.');
    const farm_ids = role.code === 'OWNER' ? [] : [...new Set((body.farm_ids || []).map(Number))].filter((id) => fx.farms.some((x) => x.id === id));
    if (role.code !== 'OWNER' && !farm_ids.length) return fail(422, 'Pilih minimal satu peternakan.');
    const id = nextId();
    const temp = `Cp${Math.random().toString(36).slice(2, 8)}${id % 10}`;
    const nu = { id, role_id: role.id, full_name, email, phone: String(body.phone || '').trim() || null, must_change_password: true, is_active: true, farm_ids };
    S.users.push(nu);
    S.passwords[id] = temp;
    return ok({ user: publicListUser(nu), temporary_password: temp }, 'Pengguna ditambahkan.');
  }],

  ['PATCH', /^\/users\/(\d+)$/, ({ u, m }, body) => {
    if (roleOf(u) !== 'OWNER') return fail(403, NO_ACCESS);
    const t = S.users.find((x) => x.id === Number(m[1]));
    if (!t) return fail(404, 'Pengguna tidak ditemukan.');
    if (t.id === u.id && (body.is_active === false || (body.role && body.role !== 'OWNER'))) return fail(422, 'Anda tidak bisa menonaktifkan atau menurunkan peran akun sendiri.');
    const role = body.role ? fx.roles.find((r) => r.code === body.role) : fx.roles.find((r) => r.id === t.role_id);
    if (!role) return fail(422, 'Pilih peran.');
    const farm_ids = body.farm_ids ? [...new Set(body.farm_ids.map(Number))].filter((id) => fx.farms.some((x) => x.id === id)) : t.farm_ids;
    if (role.code !== 'OWNER' && !farm_ids.length) return fail(422, 'Pilih minimal satu peternakan.');
    if (body.full_name !== undefined && !String(body.full_name).trim()) return fail(422, 'Nama wajib diisi.');
    Object.assign(t, { role_id: role.id, farm_ids: role.code === 'OWNER' ? [] : farm_ids,
      ...(body.full_name !== undefined ? { full_name: String(body.full_name).trim() } : {}),
      ...(body.phone !== undefined ? { phone: String(body.phone).trim() || null } : {}),
      ...(typeof body.is_active === 'boolean' ? { is_active: body.is_active } : {}) });
    return ok(publicListUser(t), 'Pengguna diperbarui.');
  }],

  ['GET', /^\/photos\/(\d+)\/url$/, ({ u, m }) => {
    const p = S.photos.find((x) => x.id === Number(m[1]));
    const a = p && animalById(p.animal_id);
    if (!a || !farmIdsOf(u).includes(a.farm_id)) return fail(404, 'Foto tidak ditemukan.');
    return ok({ url: p.data_url, expires_at: new Date(Date.now() + 15 * 60000).toISOString() });
  }],
];

export async function handle(method, path, body, token, { delay = 120 } = {}) {
  if (delay) await new Promise((r) => setTimeout(r, delay)); // meniru jeda jaringan agar status memuat terlihat
  const url = new URL(path, 'http://mock');
  for (const [m, re, fn, opt] of routes) {
    const match = m === method && url.pathname.match(re);
    if (!match) continue;
    let res;
    if (opt?.public) res = fn({}, body);
    else {
      const u = userFromToken(token);
      if (!u) return fail(401, 'Sesi Anda berakhir. Silakan masuk lagi. Data yang belum terkirim tetap aman.');
      res = await fn({ u, m: match, query: url.searchParams }, body);
    }
    if (method !== 'GET' || opt?.write) save();
    return res;
  }
  return fail(404, `Mock belum menyediakan ${method} ${url.pathname}.`);
}
