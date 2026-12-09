<script type="module" <?= csp_script_nonce() ?>>
// S01 Login + S02 Pilih peternakan (UF-01): masuk → ganti sandi sementara → pilih farm → unduh data offline → Beranda.
import { $, esc, toast, base } from '<?= asset('js/core/ui.js') ?>';
import { api } from '<?= asset('js/core/api.js') ?>';
import { config } from '<?= asset('js/core/config.js') ?>';
import { refreshCache } from '<?= asset('js/core/sync.js') ?>';
import * as auth from '<?= asset('js/core/auth.js') ?>';

const show = (id) => ['stepLogin', 'stepPassword', 'stepFarm', 'stepPrepare'].forEach((s) => $('#' + s).classList.toggle('hidden', s !== id));
const fail = (form, msg) => { $('.form-error', form).textContent = msg; $('button', form).disabled = false; };
let currentPassword = '';

const msg = sessionStorage.getItem('caprinaFlash');
if (msg) { sessionStorage.removeItem('caprinaFlash'); toast(msg); }
if (auth.isLoggedIn()) auth.user().must_change_password ? show('stepPassword') : location.replace(`${base}/dashboard`);

function next() {
  const u = auth.user();
  if (u.must_change_password) return show('stepPassword');
  const choices = (u.role === 'OWNER' ? [{ id: '', name: 'Semua Peternakan', code: 'Semua' }] : []).concat(u.farms);
  if (choices.length > 1) {
    $('#farmChoices').innerHTML = choices.map((f) =>
      `<button type="button" class="btn farm-choice" data-farm="${f.id}"><strong>${esc(f.name)}</strong><span>${esc(f.code)}</span></button>`).join('');
    return show('stepFarm');
  }
  prepare();
}

async function prepare() {
  show('stepPrepare');
  navigator.storage?.persist?.(); // minta penyimpanan permanen agar data offline tidak dihapus browser
  try {
    const n = await refreshCache();
    $('#prepareText').textContent = `${n} data ternak siap dipakai tanpa sinyal.`;
  } catch {
    sessionStorage.setItem('caprinaFlash', 'Data offline belum lengkap. Akan dicoba lagi saat sinkron.');
  }
  location.replace(`${base}/dashboard`);
}

$('#stepLogin').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.currentTarget;
  const email = $('#email').value.trim(), password = $('#password').value;
  if (!email || !password) return fail(form, 'Email dan kata sandi wajib diisi.');
  if (!config.useMock && !navigator.onLine) return fail(form, 'Login pertama butuh koneksi internet.');
  $('button', form).disabled = true;
  $('.form-error', form).textContent = '';
  try {
    auth.setSession((await api('POST', '/auth/login', { email, password })).data);
    currentPassword = password;
    next();
  } catch (ex) {
    fail(form, ex.code === 0 ? 'Login pertama butuh koneksi internet.' : ex.message);
  }
});

$('#stepPassword').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.currentTarget;
  const pw = $('#newPassword').value;
  if (pw.length < 8) return fail(form, 'Kata sandi baru minimal 8 karakter.');
  if (pw !== $('#newPassword2').value) return fail(form, 'Kedua kata sandi tidak sama.');
  if (!currentPassword) { auth.clearSession(); location.reload(); return; } // halaman dimuat ulang: masuk lagi
  $('button', form).disabled = true;
  try {
    const user = (await api('POST', '/auth/change-password', { current_password: currentPassword, new_password: pw })).data;
    auth.setSession({ token: auth.token(), user });
    toast('Kata sandi diganti.');
    next();
  } catch (ex) {
    fail(form, ex.message);
  }
});

$('#farmChoices').addEventListener('click', (e) => {
  const b = e.target.closest('[data-farm]');
  if (!b) return;
  auth.setActiveFarm(b.dataset.farm);
  prepare();
});
</script>
