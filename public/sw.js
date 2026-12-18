// Service Worker Caprina: aplikasi tetap terbuka tanpa sinyal.
// - Halaman (kerangka CI4, tanpa data pengguna) dan aset: jaringan dulu (maks 4 detik), lalu cache.
//   Aset sengaja tidak stale-while-revalidate: halaman baru + JS lama dari cache bisa tidak cocok setelah rilis.
// - /api/: tidak pernah di-cache di sini; data offline ada di IndexedDB (sync.js).
// Naikkan VERSION setiap rilis agar cache lama dibuang.
const VERSION = 'caprina-v20';

const PAGES = ['login', 'dashboard', 'livestock', 'livestock/detail', 'livestock/register', 'feeding', 'report', 'account', 'account/farms', 'sync-queue'];
const ASSETS = [
  'manifest.webmanifest', 'favicon.ico',
  'assets/css/tokens.css', 'assets/css/layout.css', 'assets/css/components.css',
  'assets/images/icons.svg', 'assets/images/logo-96.png', 'assets/images/icons/icon-192.png', 'assets/images/icons/apple-touch-icon.png',
  ...['shell', 'ui', 'api', 'auth', 'config', 'format', 'db', 'sync', 'scanner', 'photo', 'animal-forms'].map((f) => `assets/js/core/${f}.js`),
  // pemindai di browser tanpa BarcodeDetector + QR eartag; disimpan sejak awal agar jalan tanpa sinyal
  'assets/vendor/barcode-detector/polyfill.js', 'assets/vendor/barcode-detector/zxing-exported.js', 'assets/vendor/barcode-detector/zxing_reader.wasm',
  'assets/vendor/qrcode-generator/qrcode.js',
];

const url = (path) => new URL(path, self.registration.scope).href;

self.addEventListener('install', (e) => {
  // cache: 'reload' = ambil dari server, bukan dari cache browser (Cloudflare menyuruh browser menyimpan aset 4 jam)
  e.waitUntil(caches.open(VERSION).then((c) => c.addAll([...PAGES, ...ASSETS].map((p) => new Request(url(p), { cache: 'reload' })))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys()
    .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  const u = new URL(req.url);
  if (req.method !== 'GET' || u.origin !== location.origin || u.pathname.includes('/api/')) return;
  e.respondWith(networkFirst(req, u, req.mode === 'navigate'));
});

async function networkFirst(req, u, isPage) {
  const key = u.origin + u.pathname; // abaikan query: satu kerangka per halaman, satu salinan per aset
  const cache = await caches.open(VERSION);
  try {
    // aset: tanya server dulu (balasan 304 murah) agar file rilis baru tidak tertahan cache browser; navigasi tidak boleh diberi opsi
    const res = await Promise.race([fetch(isPage ? req : new Request(req, { cache: 'no-cache' })), new Promise((_, rej) => setTimeout(() => rej(new Error('timeout')), 4000))]);
    if (res.ok && !res.redirected) cache.put(key, res.clone());
    return res;
  } catch {
    const hit = await cache.match(key);
    if (hit) return hit;
    if (isPage) return (await cache.match(url('dashboard'))) ||
      new Response('Tanpa sinyal dan halaman belum tersimpan di HP.', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
    return Response.error();
  }
}
