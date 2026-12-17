// Antrian offline (UF-13) dan data offline (UF-01 langkah 5).
// Semua simpan → enqueue() → IndexedDB 'queue' → POST /sync. Status hanya di perangkat:
// MENUNGGU → MENGIRIM → TERKIRIM | GAGAL | (kembali MENUNGGU jika jaringan putus); GAGAL → MENUNGGU | DIBATALKAN.
import * as db from './db.js';
import { api } from './api.js';
import * as auth from './auth.js';

export const S = { WAIT: 'MENUNGGU', SENDING: 'MENGIRIM', SENT: 'TERKIRIM', FAILED: 'GAGAL', CANCELLED: 'DIBATALKAN' };
export const STATUS_KIND = { MENUNGGU: 'warning', MENGIRIM: 'info', TERKIRIM: 'success', GAGAL: 'danger', DIBATALKAN: '' };
export const SAVED_OFFLINE_MSG = 'Tersimpan di HP. Data akan dikirim otomatis saat ada sinyal.';
const BATCH = 50;
const RETRY_MS = 30000;
const KEEP_DAYS = 30; // shortcut: riwayat Terkirim/Dibatalkan dihapus setelah 30 hari; ubah jika perlu audit di perangkat.

// ---------- fungsi murni (dites di tests/js) ----------

// entry: { entity_type: 'WEIGHING', payload: {...}, label: 'Timbang CAP-000123 · 42,5 kg' }
// Foto: { entity_type: 'PHOTO', file: Blob, payload: { animal_id | parent_ref, photo_type, taken_at }, label }
export function newItem(entry, userId, now = new Date(), uuid = crypto.randomUUID()) {
  return {
    client_ref_id: uuid, // dibuat sekali, tidak pernah diganti saat kirim ulang
    user_id: userId,
    entity_type: entry.entity_type,
    payload: { ...entry.payload, client_ref_id: uuid },
    label: entry.label,
    file: entry.file ?? null,
    status: S.WAIT,
    error: null,
    entity_id: null,
    attempts: 0,
    created_at: now.toISOString(),
    updated_at: now.toISOString(),
  };
}

// result dari server: { client_ref_id, status: 'DITERIMA' | 'DITOLAK', entity_id, message }
export function applyResult(item, result, now = new Date()) {
  const accepted = result.status === 'DITERIMA';
  return {
    ...item,
    status: accepted ? S.SENT : S.FAILED,
    entity_id: accepted ? result.entity_id : null,
    error: accepted ? null : result.message,
    attempts: item.attempts + 1,
    updated_at: now.toISOString(),
  };
}

// Jumlah yang belum sampai server (untuk badge header dan blokir logout).
export const unsentCount = (items) => items.filter((i) => [S.WAIT, S.SENDING, S.FAILED].includes(i.status)).length;

export const isExpired = (item, now = new Date()) =>
  [S.SENT, S.CANCELLED].includes(item.status) && now - new Date(item.updated_at) > KEEP_DAYS * 86400000;

// ---------- antrian ----------

const notify = () => dispatchEvent(new CustomEvent('caprina:queue'));

export function deviceId() {
  let id = localStorage.getItem('caprinaDevice');
  if (!id) localStorage.setItem('caprinaDevice', (id = crypto.randomUUID()));
  return id;
}

const myItems = async () => (await db.getAll('queue')).filter((i) => i.user_id === auth.user()?.id);
export const listQueue = async () => (await myItems()).sort((a, b) => b.created_at.localeCompare(a.created_at));
export const unsent = async () => unsentCount(await myItems());

export async function enqueue(entry) {
  const item = newItem(entry, auth.user().id);
  await db.put('queue', item);
  notify();
  syncNow();
  return item;
}

async function update(id, changes) {
  const item = await db.get('queue', id);
  if (item) await db.put('queue', { ...item, ...changes, updated_at: new Date().toISOString() });
  notify();
}
export const retry = (id) => update(id, { status: S.WAIT, error: null }).then(syncNow);
// Membuang data induk ikut membuang fotonya yang belum terkirim.
export async function discard(id) {
  for (const p of await db.getAll('queue')) if (p.payload?.parent_ref === id && p.status !== S.SENT) await db.put('queue', { ...p, status: S.CANCELLED });
  await update(id, { status: S.CANCELLED });
}

let running = null;
// Kirim semua yang Menunggu. Satu proses pada satu waktu; hasil: { sent, failed, offline?, error? }.
export function syncNow() {
  running ??= send().finally(() => { running = null; });
  return running;
}

async function send() {
  const total = { sent: 0, failed: 0 };
  if (!navigator.onLine) return { ...total, offline: true };
  for (;;) {
    const batch = (await myItems()).filter((i) => i.status === S.WAIT && i.entity_type !== 'PHOTO').sort((a, b) => a.created_at.localeCompare(b.created_at)).slice(0, BATCH);
    if (!batch.length) break;
    for (const i of batch) await db.put('queue', { ...i, status: S.SENDING });
    notify();
    let res;
    try {
      res = await api('POST', '/sync', { device_id: deviceId(), items: batch.map(({ client_ref_id, entity_type, payload }) => ({ client_ref_id, entity_type, payload })) });
    } catch (e) {
      // Jaringan putus / sesi habis / server error: kembali Menunggu, dicoba lagi otomatis.
      for (const i of batch) await db.put('queue', { ...i, status: S.WAIT, attempts: i.attempts + 1 });
      notify();
      return { ...total, error: e.message };
    }
    const byId = new Map(res.data.results.map((r) => [r.client_ref_id, r]));
    for (const i of batch) {
      const r = byId.get(i.client_ref_id);
      const next = r ? applyResult(i, r) : { ...i, status: S.WAIT };
      if (next.status === S.SENT) total.sent++;
      if (next.status === S.FAILED) total.failed++;
      await db.put('queue', next);
    }
    notify();
    if (batch.length < BATCH) break;
  }
  const photos = await uploadPhotos();
  total.sent += photos.sent;
  total.failed += photos.failed;
  for (const i of await db.getAll('queue')) if (isExpired(i)) await db.del('queue', i.client_ref_id);
  await db.setMeta('lastSyncAt', new Date().toISOString());
  // Data ternak dan master diperbarui setiap sinkron berhasil (UF-13).
  if (total.sent) await refreshCache().catch(() => {});
  return total;
}

// Foto diunggah satu per satu (multipart), setelah ternak induknya Terkirim dan punya ID server (DT-05).
async function uploadPhotos() {
  const total = { sent: 0, failed: 0 };
  const waiting = (await myItems()).filter((i) => i.entity_type === 'PHOTO' && i.status === S.WAIT);
  for (const p of waiting) {
    const parent = p.payload.parent_ref ? await db.get('queue', p.payload.parent_ref) : null;
    const animalId = p.payload.animal_id ?? (parent?.status === S.SENT ? parent.entity_id : null);
    if (!animalId) continue; // induk belum terkirim: tunggu putaran berikutnya
    const form = new FormData();
    form.append('photo', p.file, 'foto.jpg');
    form.append('client_ref_id', p.client_ref_id);
    form.append('photo_type', p.payload.photo_type || 'PROFIL');
    form.append('taken_at', p.payload.taken_at || p.created_at);
    try {
      const res = await api('POST', `/animals/${animalId}/photos`, form);
      await db.put('queue', applyResult(p, { status: 'DITERIMA', entity_id: res.data.id }));
      total.sent++;
    } catch (e) {
      if (e.code === 0 || e.code === 401 || e.code >= 500) break; // sinyal/sesi/server sedang gangguan: coba lagi nanti, tetap Menunggu
      await db.put('queue', applyResult(p, { status: 'DITOLAK', message: e.message }));
      total.failed++;
    }
    notify();
  }
  return total;
}

// Dipanggil sekali per halaman (shell.js): sinkron saat dibuka, saat sinyal kembali, dan saat aplikasi aktif lagi.
export async function startAutoSync(onResult) {
  // Item yang tertinggal Mengirim (tab ditutup saat mengirim) dikembalikan ke Menunggu.
  for (const i of await myItems()) if (i.status === S.SENDING) await db.put('queue', { ...i, status: S.WAIT });
  const run = () => syncNow().then(onResult);
  addEventListener('online', run);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') run(); });
  // Event 'online' sering datang sebelum internet benar-benar jalan (HP baru tersambung): coba lagi berkala selama masih ada antrian.
  setInterval(async () => { if (navigator.onLine && document.visibilityState === 'visible' && (await myItems()).some((i) => i.status === S.WAIT)) run(); }, RETRY_MS);
  run();
}

// ---------- data offline ----------

const MASTER = ['farms', 'barns', 'breeds', 'vaccine-types', 'feed-types'];

// shortcut: unduh ulang semua ternak (100 per halaman); ganti ke delta (?updated_since=) jika populasi > ±5.000 ekor.
// Data master kecil (ras, kandang, jenis vaksin/pakan): diambil ulang setiap halaman dibuka saat online.
export async function refreshMaster() {
  for (const kind of MASTER) await db.put('master', { kind, data: (await api('GET', `/master/${kind}`)).data });
}

export async function refreshCache() {
  await refreshMaster();
  const animals = [];
  for (let page = 1; ; page++) {
    const { items, total } = (await api('GET', `/animals?per_page=100&page=${page}`)).data;
    animals.push(...items);
    if (!items.length || animals.length >= total) break;
  }
  await db.replaceAll('animals', animals);
  await db.setMeta('cacheRefreshedAt', new Date().toISOString());
  return animals.length;
}

export const master = async (kind) => (await db.get('master', kind))?.data || [];
