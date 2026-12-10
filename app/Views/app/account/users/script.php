<script type="module" <?= csp_script_nonce() ?>>
// S17 Pengguna (UF-16), hanya Owner. Sandi sementara tampil sekali; Owner tidak bisa menonaktifkan akunnya sendiri.
import { session, refreshUser } from '<?= asset('js/core/shell.js') ?>';
import { $, $$, esc, base, status, toast, closeModal, openModal } from '<?= asset('js/core/ui.js') ?>';
import { api } from '<?= asset('js/core/api.js') ?>';
import { formModal, formErr } from '<?= asset('js/core/animal-forms.js') ?>';
import { master } from '<?= asset('js/core/sync.js') ?>';
import { formatDate } from '<?= asset('js/core/format.js') ?>';

if (session.user.role !== 'OWNER') location.replace(`${base}/account`);
const ROLES = [['OWNER', 'Owner'], ['FARM_MANAGER', 'Farm Manager'], ['OPERATOR', 'Petugas Kandang'], ['VET', 'Dokter Hewan']];
const farms = await master('farms');
let users = [];

const farmsText = (u) => (u.role === 'OWNER' ? 'Semua peternakan' : u.farms.map((f) => f.name.replace('Peternakan ', '')).join(', ') || '—');

async function load() {
  try {
    users = (await api('GET', '/users')).data;
    $('#listInfo').textContent = `${users.length} pengguna · ${users.filter((u) => u.is_active).length} aktif`;
    $('#userRows').innerHTML = users.map((u) => `<tr><td class="strong-cell">${esc(u.full_name)}${u.id === session.user.id ? ' <span class="muted-cell">(Anda)</span>' : ''}
        <div class="muted-cell">${u.last_login_at ? `Terakhir masuk ${formatDate(u.last_login_at)}` : u.must_change_password ? 'Belum pernah masuk' : ''}</div></td>
      <td>${esc(u.email)}<div class="muted-cell">${esc(u.phone || '—')}</div></td><td>${esc(u.role_name)}</td><td>${esc(farmsText(u))}</td>
      <td>${u.is_active ? status('Aktif', 'success') : status('Nonaktif', 'danger')}</td>
      <td><button class="btn btn-soft" type="button" data-edit="${u.id}">Ubah</button></td></tr>`).join('');
  } catch (e) {
    $('#listInfo').textContent = e.code === 0 ? 'Kelola pengguna butuh koneksi internet.' : e.message;
  }
}

// Field peran + peternakan; peternakan disembunyikan untuk Owner (akses semua).
const fields = (u = { role: 'OPERATOR' }) => `
  <div class="form-group"><label for="fName">Nama lengkap</label><input class="form-control" id="fName" maxlength="100" value="${esc(u.full_name || '')}" required></div>
  <div class="form-group"><label for="fEmail">Email</label><input class="form-control" id="fEmail" type="email" value="${esc(u.email || '')}" ${u.id ? 'disabled' : 'required'}></div>
  <div class="form-group"><label for="fPhone">Nomor HP</label><input class="form-control" id="fPhone" type="tel" inputmode="tel" maxlength="20" value="${esc(u.phone || '')}"></div>
  <div class="form-group"><label for="fRole">Peran</label><select class="form-control" id="fRole">${ROLES.map(([k, l]) => `<option value="${k}"${k === u.role ? ' selected' : ''}>${l}</option>`).join('')}</select></div>
  <div class="form-group full" id="fFarmsGroup"><label>Peternakan yang boleh diakses</label><div class="chip-group">${farms.map((f) =>
    `<label class="chip"><input type="checkbox" name="fFarm" value="${f.id}"${u.farms?.some((x) => x.id === f.id) ? ' checked' : ''}> ${esc(f.name)}</label>`).join('')}</div></div>`;

function wireRole() {
  const sync = () => $('#fFarmsGroup').classList.toggle('hidden', $('#fRole').value === 'OWNER');
  $('#fRole').addEventListener('change', sync);
  sync();
}
const values = () => ({ full_name: $('#fName').value.trim(), phone: $('#fPhone').value.trim(), role: $('#fRole').value, farm_ids: $$('input[name="fFarm"]:checked').map((i) => Number(i.value)) });
const valid = (v) => {
  if (!v.full_name) return formErr('Nama wajib diisi.');
  if (v.role !== 'OWNER' && !v.farm_ids.length) return formErr('Pilih minimal satu peternakan.');
  return true;
};
const failMsg = (e) => formErr(e.code === 0 ? 'Butuh koneksi internet.' : e.message);

function addUser() {
  formModal('Tambah pengguna', fields(), 'Tambah', async () => {
    const v = { ...values(), email: $('#fEmail').value.trim() };
    if (valid(v) !== true) return;
    if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v.email)) return formErr('Format email tidak valid.');
    try {
      const { user, temporary_password } = (await api('POST', '/users', v)).data;
      await load();
      // Tampil sekali: tidak disimpan di HP dan tidak bisa dilihat lagi.
      openModal('Pengguna ditambahkan', `<p style="font-size:13px;margin-top:0">Bagikan kata sandi sementara ini ke <strong>${esc(user.full_name)}</strong> (${esc(user.email)}). Kata sandi ini hanya tampil sekali dan wajib diganti saat login pertama.</p>
        <div class="temp-password">${esc(temporary_password)}</div>`,
        '<button class="btn" type="button" id="copyPw">Salin</button><button class="btn btn-primary" type="button" data-modal="close">Selesai</button>');
      $('#copyPw').addEventListener('click', () => navigator.clipboard?.writeText(temporary_password).then(() => toast('Kata sandi disalin.'), () => toast('Salin manual dari layar.')));
    } catch (e) { failMsg(e); }
  });
  wireRole();
}

function editUser(u) {
  const self = u.id === session.user.id;
  formModal(`Ubah pengguna · ${u.full_name}`, `${fields(u)}
    <div class="form-group full"><label class="chip" style="align-self:flex-start"><input type="checkbox" id="fActive"${u.is_active ? ' checked' : ''}${self ? ' disabled' : ''}> Akun aktif</label>
      <span class="muted-cell" style="font-size:11px">${self ? 'Anda tidak bisa menonaktifkan akun sendiri.' : 'Akun nonaktif langsung keluar dari semua perangkat.'}</span></div>`, 'Simpan', async () => {
    const v = { ...values(), is_active: $('#fActive').checked };
    if (valid(v) !== true) return;
    if (u.is_active && !v.is_active && !confirm(`Nonaktifkan ${u.full_name}? Akun ini langsung keluar dari semua perangkat.`)) return;
    try {
      await api('PATCH', `/users/${u.id}`, v);
      if (self) refreshUser(); // nama di sidebar/profil ikut berubah
      closeModal();
      toast('Pengguna diperbarui.');
      load();
    } catch (e) { failMsg(e); }
  });
  if (self) $('#fRole').disabled = true;
  wireRole();
}

$('#btnAdd').addEventListener('click', addUser);
$('#userRows').addEventListener('click', (e) => { const b = e.target.closest('[data-edit]'); if (b) editUser(users.find((u) => u.id === Number(b.dataset.edit))); });
addEventListener('online', load);
load();
</script>
