// Pemindai eartag S04 (SC-01–SC-06). Kamera memakai BarcodeDetector bawaan (Chrome Android); browser tanpa itu
// (Chrome/Edge Windows, Safari iOS) memuat polyfill zxing-wasm lokal dari assets/vendor, sekali, saat scan pertama.
import { $, esc, base, toast, openModal, closeModal } from './ui.js';
import { normalizeTag, findByTag } from './format.js';
import * as db from './db.js';
import * as auth from './auth.js';
import { api } from './api.js';
import { enqueue, S } from './sync.js';

const TIMEOUT_MS = 15000;
const CONSENT_KEY = 'caprinaCameraOk';
let stream = null;
let resolver = null;
let timer = null;
let lastFix = null; // lokasi terakhir; diambil di latar dan tidak pernah menunda pembukaan profil
let wired = false;

const status = (msg) => { $('#scanStatus').textContent = msg; };

// Matikan semua track kamera (wajib sebelum pindah layar, agar lampu kamera padam).
function stopCamera() {
  clearTimeout(timer);
  stream?.getTracks().forEach((t) => t.stop());
  stream = null;
  const v = $('#scanVideo');
  if (v) v.srcObject = null;
}

function close(code = null) {
  stopCamera();
  $('#scanBackdrop').classList.remove('open');
  $('#scanBackdrop').setAttribute('aria-hidden', 'true');
  const r = resolver;
  resolver = null;
  r?.(code);
}

function wire() {
  if (wired) return;
  wired = true;
  $('#scanClose').addEventListener('click', () => close(null));
  $('#scanBackdrop').addEventListener('click', (e) => { if (e.target.id === 'scanBackdrop') close(null); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && resolver) close(null); });
  $('#scanManual').addEventListener('submit', (e) => {
    e.preventDefault();
    const code = normalizeTag($('#manualTag').value);
    if (!code) return $('#manualTag').focus();
    close(code);
  });
  $('#scanAllow').addEventListener('click', () => {
    localStorage.setItem(CONSENT_KEY, '1');
    $('#scanConsent').classList.add('hidden');
    startCamera();
  });
  addEventListener('pagehide', stopCamera);
  document.addEventListener('visibilitychange', () => { if (document.hidden && resolver) close(null); });
}

function warmLocation() {
  navigator.geolocation?.getCurrentPosition(
    (p) => { lastFix = { latitude: +p.coords.latitude.toFixed(6), longitude: +p.coords.longitude.toFixed(6), accuracy_m: Math.round(p.coords.accuracy) }; },
    () => {},
    { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 },
  );
}

function beep() {
  try {
    const ctx = new AudioContext();
    const o = ctx.createOscillator();
    const g = ctx.createGain();
    o.frequency.value = 880;
    g.gain.value = 0.08;
    o.connect(g).connect(ctx.destination);
    o.start();
    o.stop(ctx.currentTime + 0.12);
    o.onended = () => ctx.close();
  } catch { /* tanpa bunyi pun tidak apa-apa */ }
}

const VENDOR = `${base}/assets/vendor/barcode-detector`;
// Pasang window.BarcodeDetector jika belum ada; wasm diambil dari server sendiri (bukan CDN) agar jalan offline.
async function ensureDetector() {
  if ('BarcodeDetector' in window) return true;
  try {
    const { setZXingModuleOverrides } = await import(`${VENDOR}/polyfill.js`);
    setZXingModuleOverrides({ locateFile: (path, prefix) => (path.endsWith('.wasm') ? `${VENDOR}/${path}` : prefix + path) });
    return 'BarcodeDetector' in window;
  } catch {
    return false;
  }
}

async function startCamera() {
  const preview = $('#scanPreview');
  if (!(await ensureDetector()) || !navigator.mediaDevices?.getUserMedia) {
    preview.classList.add('hidden');
    $('#scanNote').textContent = 'Pemindai kamera belum didukung di browser ini. Ketik ID eartag di bawah.';
    $('#scanNote').classList.remove('hidden');
    return $('#manualTag').focus();
  }
  if (!localStorage.getItem(CONSENT_KEY)) {
    preview.classList.add('hidden');
    return $('#scanConsent').classList.remove('hidden');
  }
  preview.classList.remove('hidden');
  warmLocation();
  status('Membuka kamera…');
  try {
    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
  } catch (e) {
    preview.classList.add('hidden');
    $('#scanNote').textContent = e.name === 'NotAllowedError'
      ? 'Izin kamera ditolak. Ketik ID eartag di bawah, atau izinkan kamera lewat ikon gembok di bilah alamat.'
      : 'Kamera tidak bisa dibuka. Ketik ID eartag di bawah.';
    $('#scanNote').classList.remove('hidden');
    return $('#manualTag').focus();
  }
  if (!resolver) return stopCamera(); // pemindai ditutup saat menunggu izin
  const video = $('#scanVideo');
  video.srcObject = stream;
  await video.play().catch(() => {});
  const supported = await BarcodeDetector.getSupportedFormats().catch(() => []);
  const detector = new BarcodeDetector({ formats: ['qr_code', 'code_128'].filter((f) => !supported.length || supported.includes(f)) });
  status('Arahkan kamera ke QR code / barcode eartag');
  timer = setTimeout(() => {
    status('Kode belum terbaca. Dekatkan kamera, atau ketik ID eartag di bawah.');
    $('#manualTag').focus();
  }, TIMEOUT_MS);
  const tick = async () => {
    if (!stream) return;
    try {
      const [hit] = await detector.detect(video);
      const code = normalizeTag(hit?.rawValue);
      if (code) {
        navigator.vibrate?.(80);
        beep();
        return close(code);
      }
    } catch { /* frame belum siap */ }
    setTimeout(tick, 200);
  };
  tick();
}

// Buka pemindai; hasil: kode eartag baku, atau null jika ditutup.
export function scanCode({ title = 'Scan Eartag', hint = 'Pindai QR code / barcode pada eartag kambing' } = {}) {
  wire();
  if (resolver) close(null);
  $('#scanTitle').textContent = title;
  $('#scanHint').textContent = hint;
  $('#manualTag').value = '';
  $('#scanNote').classList.add('hidden');
  $('#scanConsent').classList.add('hidden');
  $('#scanBackdrop').classList.add('open');
  $('#scanBackdrop').setAttribute('aria-hidden', 'false');
  return new Promise((r) => { resolver = r; startCamera(); });
}

// Transaksi di antrian yang sudah memakai kode ini (registrasi/ganti tag yang belum terkirim).
async function pendingWithTag(code) {
  const items = await db.getAll('queue');
  return items.find((i) => [S.WAIT, S.SENDING, S.FAILED].includes(i.status) &&
    ((i.entity_type === 'ANIMAL' && i.payload.tag_code === code) || (i.entity_type === 'TAG' && i.payload.new_tag_code === code)));
}

// Cek ID ganda di perangkat sebelum registrasi/ganti eartag (server tetap memeriksa ulang).
export async function tagInUse(code) {
  if (findByTag(code, await db.getAll('animals'))) return `ID eartag ${code} sudah dipakai ternak lain. Scan eartag lain.`;
  if (await pendingWithTag(code)) return `ID eartag ${code} sudah dipakai di data yang menunggu sinkron.`;
  return null;
}

const openAnimal = (id, note) => {
  if (note) sessionStorage.setItem('caprinaFlash', note);
  location.href = `${base}/livestock/detail?id=${id}`;
};

function showUnknown(code, offline) {
  const canRegister = auth.user()?.role !== 'VET';
  openModal('Eartag belum terdaftar',
    `<p class="login-note" style="margin:0">Eartag <strong>${esc(code)}</strong> ${offline ? 'tidak ada di data HP. Tanpa sinyal, data dari server belum bisa dicek.' : 'belum terdaftar.'}</p>`,
    `<button class="btn" data-modal="rescan">Scan lagi</button>${canRegister ? `<a class="btn btn-primary" href="${base}/livestock/register?tag=${encodeURIComponent(code)}">Registrasi ternak dengan ID ini</a>` : ''}`);
}

// Alur tombol Scan: kode → cari di data HP → (jika tidak ada) tanya server → buka profil (SC-02, SC-05, SC-06).
export async function scanAndOpen() {
  const code = await scanCode();
  if (!code) return;
  const now = new Date().toISOString();
  const local = findByTag(code, await db.getAll('animals'));
  if (local) {
    await enqueue({ entity_type: 'SCAN', payload: { animal_id: local.animal.id, raw_code: code, result: 'FOUND', scanned_at: now, ...lastFix }, label: `Scan ${code}` });
    return openAnimal(local.animal.id, local.replaced ? `Eartag ${code} sudah diganti dengan ${local.animal.tag_code}.` : '');
  }
  try {
    const { data } = await api('GET', `/scan/${encodeURIComponent(code)}`); // server ikut mencatat scan ini
    openAnimal(data.animal.id, data.replaced_by ? `Eartag ${code} sudah diganti dengan ${data.replaced_by}.` : '');
  } catch (e) {
    if (e.code === 0) {
      await enqueue({ entity_type: 'SCAN', payload: { animal_id: null, raw_code: code, result: 'NOT_FOUND', scanned_at: now, ...lastFix }, label: `Scan ${code}` });
      if (await pendingWithTag(code)) return toast(`Eartag ${code} baru diregistrasi di HP ini dan menunggu sinkron.`);
      return showUnknown(code, true);
    }
    if (e.code === 404) return showUnknown(code, false);
    if (e.code === 403) {
      return openModal('Ternak peternakan lain', `<p class="login-note" style="margin:0">Eartag <strong>${esc(code)}</strong>: ${esc(e.message)}</p>`, '<button class="btn" data-modal="rescan">Scan lagi</button>');
    }
    toast(e.message);
  }
}

document.addEventListener('click', (e) => {
  if (e.target.closest('[data-modal="rescan"]')) { closeModal(); scanAndOpen(); }
});
