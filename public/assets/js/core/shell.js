// Kerangka halaman (dimuat oleh _partials/foot.php): cek login dan peran, isi header/sidebar.
// Skrip halaman memakai: import { session, farmId } from '.../shell.js'
import { $, $$, esc, toast, base, closeModal } from './ui.js';
import { api, qs } from './api.js';
import * as auth from './auth.js';
import * as db from './db.js';
import { startAutoSync, unsent, refreshMaster } from './sync.js';

const NO_ACCESS = 'Anda tidak punya akses untuk tindakan ini.';
const goto = (path) => location.replace(`${base}/${path}`);
const flash = (msg) => sessionStorage.setItem('caprinaFlash', msg);

// UF-02: tahan prompt "Pasang aplikasi" Chrome; tombol Pasang ada di Akun (S16).
addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); globalThis.caprinaInstallPrompt = e; dispatchEvent(new Event('caprina:installable')); });

// Belum login, atau masih wajib ganti kata sandi sementara → kembali ke halaman login.
if (!auth.isLoggedIn() || auth.user().must_change_password) goto('login');

export const session = auth.getSession();
export const farmId = () => auth.activeFarmId();

function guardRole() {
  const role = session.user.role;
  $$('.nav-link[data-roles]').forEach((a) => a.classList.toggle('hidden', !a.dataset.roles.split(' ').includes(role)));
  const current = $('.nav-link.active');
  if (current?.classList.contains('hidden')) { flash(NO_ACCESS); goto('dashboard'); return false; }
  return true;
}

function fillHeader() {
  const u = session.user;
  $('#userName').textContent = u.full_name;
  $('#userRole').textContent = u.role_name;
  $('#userInitials').textContent = u.full_name.replace(/^drh\.\s*/i, '').split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase();
  const opts = (u.role === 'OWNER' ? ['<option value="">Semua Peternakan</option>'] : [])
    .concat(u.farms.map((f) => `<option value="${f.id}">${esc(f.code)} · ${esc(f.name)}</option>`));
  const sel = $('#farmSelect');
  sel.innerHTML = opts.join('');
  sel.value = auth.activeFarmId();
  sel.disabled = opts.length < 2;
}

// Profil di sesi disimpan saat login; perbarui dari server (nama, peran, peternakan bisa diubah Owner kapan saja).
export async function refreshUser() {
  try {
    auth.setUser((await api('GET', '/auth/me')).data);
    fillHeader();
    dispatchEvent(new Event('caprina:user'));
  } catch { /* tanpa sinyal: tetap pakai data sesi */ }
}

// Indikator header: jumlah data belum terkirim; ikon merah saat tanpa sinyal.
async function updateSyncBadge() {
  const n = await unsent();
  const b = $('#syncBtn');
  $('#syncCount').textContent = n || '';
  b.classList.toggle('offline', !navigator.onLine);
  b.title = (navigator.onLine ? '' : 'Tanpa sinyal · ') + (n ? `${n} data belum terkirim` : 'Semua data terkirim');
}

// S18 Notifikasi (KS-07): peringatan dini dari GET /alerts untuk peternakan aktif.
async function loadAlerts() {
  const menu = $('#notificationMenu');
  try {
    const alerts = (await api('GET', '/alerts' + qs({ farm_id: auth.activeFarmId() }))).data;
    $('#notificationBtn').classList.toggle('has-alert', alerts.length > 0);
    menu.innerHTML = '<h3>Notifikasi terbaru</h3>' + (alerts.length
      ? alerts.map((a) => `<a class="notification-item" href="${base}/livestock?alert=${a.kind}"><strong>${esc(a.title)}</strong><span>${esc(a.text)}</span></a>`).join('')
      : '<div class="notification-item"><span>Tidak ada peringatan.</span></div>');
  } catch (e) {
    if (e.code === 0) menu.innerHTML = '<h3>Notifikasi terbaru</h3><div class="notification-item"><span>Notifikasi tampil saat ada sinyal.</span></div>';
  }
}

function wire() {
  const closeSidebar = () => { $('#sidebar').classList.remove('open'); $('#mobileOverlay').classList.remove('open'); };
  $('#menuToggle').addEventListener('click', () => { $('#sidebar').classList.add('open'); $('#mobileOverlay').classList.add('open'); });
  $('#mobileOverlay').addEventListener('click', closeSidebar);
  const collapse = $('#collapseToggle');
  const syncCollapse = () => {
    const on = document.documentElement.classList.contains('sidebar-collapsed');
    collapse.setAttribute('aria-expanded', String(!on));
    collapse.setAttribute('aria-label', on ? 'Lebarkan menu' : 'Ciutkan menu');
  };
  syncCollapse();
  collapse.addEventListener('click', () => {
    localStorage.setItem('caprinaSidebar', document.documentElement.classList.toggle('sidebar-collapsed') ? 'collapsed' : 'open');
    syncCollapse();
  });
  $('#farmSelect').addEventListener('change', (e) => {
    auth.setActiveFarm(e.target.value);
    dispatchEvent(new CustomEvent('caprina:farmchange', { detail: e.target.value }));
  });
  $('#themeToggle').addEventListener('click', () => {
    const dark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('caprinaTheme', dark ? 'dark' : 'light');
  });
  $('#notificationBtn').addEventListener('click', () => { if ($('#notificationMenu').classList.toggle('open')) loadAlerts(); });
  document.addEventListener('click', (e) => {
    if (!e.target.closest('#notificationBtn, #notificationMenu')) $('#notificationMenu').classList.remove('open');
    if (e.target.closest('[data-action="scan"]')) import('./scanner.js').then((m) => m.scanAndOpen());
    if (e.target.id === 'modalBackdrop' || e.target.closest('#modalClose, [data-modal="close"]')) closeModal();
  });
  $('#logoutBtn').addEventListener('click', async () => {
    const n = await unsent();
    if (n) return toast(`Masih ada ${n} data belum terkirim. Sinkronkan dulu sebelum keluar.`);
    await api('POST', '/auth/logout').catch(() => {});
    await db.clearUserData();
    auth.clearSession();
    goto('login');
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeModal(); });
  addEventListener('caprina:queue', updateSyncBadge);
  addEventListener('online', updateSyncBadge);
  addEventListener('offline', updateSyncBadge);
  addEventListener('caprina:unauthorized', () => {
    auth.clearSession();
    flash('Sesi Anda berakhir. Silakan masuk lagi. Data yang belum terkirim tetap aman.');
    goto('login');
  });
}

if (session && !session.user.must_change_password && guardRole()) {
  fillHeader();
  refreshUser();
  if (navigator.onLine) refreshMaster().catch(() => {}); // pilihan baru (mis. ras) muncul tanpa login ulang
  wire();
  const msg = sessionStorage.getItem('caprinaFlash');
  if (msg) { sessionStorage.removeItem('caprinaFlash'); toast(msg); }
  updateSyncBadge();
  loadAlerts();
  addEventListener('caprina:farmchange', loadAlerts);
  startAutoSync((r) => { if (r.failed) toast(`${r.failed} data gagal dikirim. Buka Antrian sinkron untuk memperbaiki.`); });
  if ('serviceWorker' in navigator) navigator.serviceWorker.register(`${base}/sw.js`).catch(() => {});
}
