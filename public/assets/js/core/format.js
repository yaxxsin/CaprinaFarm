// Format angka, tanggal, dan hitungan yang dilakukan sistem (umur, perubahan bobot, ADG).
const DAY = 86400000;

export const formatNum = (n, digits = 0) =>
  Number(n).toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits });

// '2026-12-08' atau Date → '08 Des 2026'
export const formatDate = (d) =>
  new Date(typeof d === 'string' && d.length === 10 ? d + 'T00:00:00' : d)
    .toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
    .replace('.', '');

const toDay = (d) => {
  const x = new Date(typeof d === 'string' && d.length === 10 ? d + 'T00:00:00' : d);
  return Date.UTC(x.getFullYear(), x.getMonth(), x.getDate());
};
export const daysBetween = (from, to) => Math.round((toDay(to) - toDay(from)) / DAY);

// Umur dari tanggal lahir → '2 th 1 bln' / '10 bln' / '12 hr'
export function ageLabel(birthDate, today = new Date()) {
  const b = new Date(birthDate + 'T00:00:00');
  const t = new Date(today);
  let months = (t.getFullYear() - b.getFullYear()) * 12 + (t.getMonth() - b.getMonth());
  if (t.getDate() < b.getDate()) months--;
  if (months < 1) return `${Math.max(0, daysBetween(birthDate, t))} hr`;
  const y = Math.floor(months / 12), m = months % 12;
  return y ? `${y} th${m ? ` ${m} bln` : ''}` : `${m} bln`;
}

// Pertambahan bobot harian (g/hari); null jika tanggal sama atau tidak urut.
export function adg(prevKg, prevDate, kg, date) {
  const days = daysBetween(prevDate, date);
  return days > 0 ? Math.round(((kg - prevKg) * 1000) / days) : null;
}

// Perubahan bobot dalam persen terhadap bobot sebelumnya (dipakai untuk konfirmasi > 20%).
export const weightChangePct = (prevKg, kg) => (prevKg > 0 ? ((kg - prevKg) / prevKg) * 100 : 0);

// Label UI untuk enum ERD (SIAP_JUAL → Siap jual).
export const enumLabel = (v) => (v ? v.charAt(0) + v.slice(1).toLowerCase().replace(/_/g, ' ') : '—');

// Warna badge untuk health_status.
export const healthKind = (s) => ({ SEHAT: 'success', MONITORING: 'warning', PERAWATAN: 'danger', KARANTINA: 'info' }[s] || '');

// Kode dari eartag/ketikan → bentuk baku: awalan CAPRINA: dibuang, tanpa spasi, huruf kapital (SC-02).
export const normalizeTag = (v) => String(v ?? '').trim().toUpperCase().replace(/^CAPRINA:/, '').replace(/\s+/g, '');

// Cari ternak di data perangkat dari kode eartag aktif atau eartag lama (DT-10).
export function findByTag(code, animals) {
  const animal = animals.find((a) => a.tag_code === code);
  if (animal) return { animal, replaced: false };
  const old = animals.find((a) => (a.previous_tags || []).includes(code));
  return old ? { animal: old, replaced: true } : null;
}

// '2026-12-09' + n hari → 'YYYY-MM-DD' (tanggal kalender, tanpa geser zona waktu).
export function addDays(date, n) {
  const x = new Date(`${String(date).slice(0, 10)}T00:00:00Z`);
  x.setUTCDate(x.getUTCDate() + n);
  return x.toISOString().slice(0, 10);
}

// "+1,8 kg sejak 08 Nov 2026 · 60 g/hari" (PB-02); '' jika belum ada pembanding.
export function weightDeltaText(prevKg, prevDate, kg, date) {
  if (!prevDate || !(Number(prevKg) > 0) || !(Number(kg) > 0)) return '';
  const diff = Number(kg) - Number(prevKg);
  const g = adg(Number(prevKg), prevDate, Number(kg), date);
  return `${diff >= 0 ? '+' : '−'}${formatNum(Math.abs(diff), 1)} kg sejak ${formatDate(prevDate)}${g === null ? '' : ` · ${g < 0 ? "−" : ""}${formatNum(Math.abs(g))} g/hari`}`;
}

// Status vaksin per jenis ({ vaccine_type_id, last_at, next_due_date }) yang jatuh tempo ≤ `days` hari lagi atau sudah lewat.
export const dueVaccines = (status, today, days = 7) =>
  (status || []).filter((s) => s.next_due_date && s.next_due_date <= addDays(today, days)).sort((a, b) => a.next_due_date.localeCompare(b.next_due_date));

// Vaksin jenis yang sama sudah diberikan ≤ `days` hari sebelum `date` (KS-04) → tanggal terakhirnya, atau null.
export function recentVaccine(status, typeId, date, days = 14) {
  const s = (status || []).find((x) => x.vaccine_type_id === Number(typeId));
  return s && daysBetween(s.last_at, date) >= 0 && daysBetween(s.last_at, date) <= days ? s.last_at : null;
}

// Peringatan dini per ternak aktif (UF-14): kasus terbuka, vaksin jatuh tempo ≤ 7 hari, lewat interval timbang farm.
// Dipakai server (mock) untuk /alerts dan filter ?alert=, dan oleh daftar ternak saat tanpa sinyal.
export const ALERT_LABEL = { case: 'Kasus kesehatan terbuka', vaccine: 'Vaksin jatuh tempo ≤ 7 hari', weigh: 'Perlu ditimbang' };
export function alertKinds(a, farm, today) {
  if (a.life_status !== 'AKTIF') return [];
  const kinds = [];
  if (a.open_case) kinds.push('case');
  if (dueVaccines(a.vaccine_status, today).length) kinds.push('vaccine');
  if (!a.last_weighed_at || daysBetween(a.last_weighed_at, today) > (farm?.weighing_interval_days ?? 30)) kinds.push('weigh');
  return kinds;
}

// Satuan pakan → kg (ERD feeding_lines.quantity_kg; LITER dianggap 1 kg).
export const toKg = (qty, unit) => Number(qty) / (unit === 'GRAM' ? 1000 : 1);
