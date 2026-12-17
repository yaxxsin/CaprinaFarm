<script type="module" <?= csp_script_nonce() ?>>
// S16 Akun / Profil: data dari GET /auth/me (fallback ke sesi di perangkat saat offline), ganti sandi, mode gelap, pasang aplikasi (UF-02), keluar.
import { session } from '<?= asset('js/core/shell.js') ?>';
import { $, esc, toast } from '<?= asset('js/core/ui.js') ?>';
import { api } from '<?= asset('js/core/api.js') ?>';
import * as auth from '<?= asset('js/core/auth.js') ?>';

function show(u) {
  $('#pAvatar').textContent = $('#userInitials').textContent;
  $('#pName').textContent = u.full_name;
  $('#pEmail').textContent = u.email;
  $('#pRole').textContent = u.role_name;
  $('#pScope').textContent = u.role === 'OWNER' ? 'Seluruh Peternakan' : u.farms.map((f) => f.name).join(', ');
  $('#pDetail').innerHTML = [['Nama lengkap', u.full_name], ['Email', u.email], ['Nomor HP', u.phone || '—'], ['Peran', u.role_name]]
    .map(([k, v]) => `<div class="detail-item"><span>${k}</span><strong>${esc(v)}</strong></div>`).join('');
}

$('#pwForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const err = (m) => { $('#pwError').textContent = m; };
  const [old, pw, pw2] = ['#pwOld', '#pwNew', '#pwNew2'].map((s) => $(s).value);
  if (!old) return err('Isi kata sandi sekarang.');
  if (pw.length < 8) return err('Kata sandi baru minimal 8 karakter.');
  if (pw !== pw2) return err('Kedua kata sandi tidak sama.');
  if (pw === old) return err('Kata sandi baru harus berbeda dari yang lama.');
  $('#pwSubmit').disabled = true;
  try {
    const user = (await api('POST', '/auth/change-password', { current_password: old, new_password: pw })).data;
    const keep = auth.activeFarmId();
    auth.setSession({ token: auth.token(), user });
    auth.setActiveFarm(keep); // setSession mengembalikan farm ke bawaan
    e.target.reset();
    err('');
    toast('Kata sandi diganti.');
  } catch (ex) {
    err(ex.code === 0 ? 'Ganti kata sandi butuh koneksi internet.' : ex.message);
  } finally {
    $('#pwSubmit').disabled = false;
  }
});

const themeLabel = () => { $('#btnTheme').textContent = document.documentElement.classList.contains('dark') ? 'Matikan' : 'Nyalakan'; };
$('#btnTheme').addEventListener('click', () => {
  localStorage.setItem('caprinaTheme', document.documentElement.classList.toggle('dark') ? 'dark' : 'light');
  themeLabel();
});
themeLabel();
$('#btnLogout').addEventListener('click', () => $('#logoutBtn').click());

// Pasang aplikasi: Android/Chrome memakai prompt yang ditahan shell.js; iOS hanya bisa lewat menu Bagikan.
function installState() {
  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
  $('#btnInstall').classList.toggle('hidden', standalone || !globalThis.caprinaInstallPrompt);
  $('#installText').textContent = standalone ? 'Caprina sudah terpasang di perangkat ini.'
    : ios ? 'Di Safari: ketuk tombol Bagikan → Tambahkan ke Layar Utama → Tambah.'
    : globalThis.caprinaInstallPrompt ? 'Buka dari ikon di layar utama, layar penuh, tetap jalan tanpa sinyal.'
    : 'Buka di Chrome Android, lalu menu ⋮ → Instal aplikasi / Tambahkan ke layar utama.';
}
$('#btnInstall').addEventListener('click', async () => {
  const p = globalThis.caprinaInstallPrompt;
  if (!p) return;
  p.prompt();
  const { outcome } = await p.userChoice;
  globalThis.caprinaInstallPrompt = null;
  if (outcome === 'accepted') toast('Caprina dipasang. Buka dari ikon di layar utama.');
  installState();
});
addEventListener('caprina:installable', installState);
addEventListener('appinstalled', installState);
installState();

$('#btnUsers').classList.toggle('hidden', session.user.role !== 'OWNER');
$('#btnFarms').classList.toggle('hidden', !['OWNER', 'FARM_MANAGER'].includes(session.user.role));
show(session.user);
addEventListener('caprina:user', () => show(session.user)); // shell.js memperbarui sesi dari /auth/me
</script>
