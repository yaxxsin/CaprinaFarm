<script type="module" <?= csp_script_nonce() ?>>
// Kelola peternakan (Owner) dan kandang (Owner, Farm Manager di peternakannya). Butuh sinyal; setelah simpan,
// data master di HP diperbarui agar dropdown kandang di registrasi/pindah kandang langsung ikut.
import { session, refreshUser } from '<?= asset('js/core/shell.js') ?>';
import { $, esc, base, icon, status, toast, closeModal } from '<?= asset('js/core/ui.js') ?>';
import { api } from '<?= asset('js/core/api.js') ?>';
import { refreshCache } from '<?= asset('js/core/sync.js') ?>';
import { formModal, formErr } from '<?= asset('js/core/animal-forms.js') ?>';
import { formatNum, enumLabel } from '<?= asset('js/core/format.js') ?>';

const OWNER = session.user.role === 'OWNER';
if (!OWNER && session.user.role !== 'FARM_MANAGER') location.replace(`${base}/account`);
const BARN_TYPES = [['INDUKAN', 'Indukan'], ['PEMBESARAN', 'Pembesaran'], ['KARANTINA', 'Karantina'], ['ANAK', 'Anak'], ['PEJANTAN', 'Pejantan']];
let farms = [];

const active = (x) => (x.status === 'AKTIF' ? status('Aktif', 'success') : status('Nonaktif', 'danger'));
const fill = (x) => `${formatNum(x.population)} / ${formatNum(x.capacity)} ekor`;

function render() {
  $('#farmList').innerHTML = farms.map((f) => `<section class="card card-pad" style="margin-bottom:18px">
    <div class="card-head"><div><h3 class="card-title">${esc(f.code)} · ${esc(f.name)}</h3>
      <div class="card-meta" style="margin-top:4px">${esc([f.city, f.province].filter(Boolean).join(', ') || '—')} · ${fill(f)} · timbang tiap ${f.weighing_interval_days} hari</div></div>
      <div class="head-actions">${active(f)}${OWNER ? `<button class="btn btn-soft" type="button" data-farm="${f.id}">Ubah</button>` : ''}
        <button class="btn" type="button" data-addbarn="${f.id}">${icon('plus')}Kandang</button></div></div>
    <div class="table-wrap"><table><thead><tr><th>Kandang</th><th>Jenis</th><th>Isi</th><th>Penanggung jawab</th><th>Status</th><th></th></tr></thead>
      <tbody>${f.barns.map((b) => `<tr><td class="strong-cell">${esc(b.name)}</td><td>${enumLabel(b.barn_type)}</td><td>${fill(b)}</td>
        <td>${esc(b.pic_name || '—')}</td><td>${active(b)}</td><td><button class="btn btn-soft" type="button" data-barn="${b.id}">Ubah</button></td></tr>`).join('')
        || '<tr><td colspan="6" class="muted-cell">Belum ada kandang. Tambahkan kandang sebelum meregistrasi ternak.</td></tr>'}</tbody></table></div>
  </section>`).join('') || '<section class="card card-pad"><div class="list-info">Belum ada peternakan.</div></section>';
}

async function load() {
  try {
    farms = (await api('GET', '/farms')).data;
    render();
  } catch (e) {
    $('#farmList').innerHTML = `<section class="card card-pad"><div class="list-info">${esc(e.code === 0 ? 'Kelola peternakan butuh koneksi internet.' : e.message)}</div></section>`;
  }
}

// Setelah simpan: daftar, data master di HP, dan daftar peternakan di sesi (pemilih peternakan) ikut diperbarui.
async function saved(msg) {
  closeModal();
  toast(msg);
  await load();
  await refreshCache().catch(() => {});
  await refreshUser();
}
const failMsg = (e) => formErr(e.code === 0 ? 'Butuh koneksi internet.' : e.message);
const input = (id, label, value, attrs = '') => `<div class="form-group"><label for="${id}">${label}</label><input class="form-control" id="${id}" value="${esc(value ?? '')}" ${attrs}></div>`;
const statusField = (x) => (x ? `<div class="form-group"><label for="fStatus">Status</label><select class="form-control" id="fStatus">
  <option value="AKTIF"${x.status === 'AKTIF' ? ' selected' : ''}>Aktif</option><option value="NONAKTIF"${x.status === 'NONAKTIF' ? ' selected' : ''}>Nonaktif</option></select></div>` : '');
const v = (id) => $('#' + id).value.trim();

function farmForm(f = null) {
  formModal(f ? `Ubah peternakan · ${f.code}` : 'Tambah peternakan', `
    ${input('fCode', 'Kode (format CAP-A01)', f?.code, 'maxlength="7" required style="text-transform:uppercase"')}
    ${input('fName', 'Nama peternakan', f?.name, 'maxlength="100" required')}
    ${input('fCity', 'Kota / kabupaten', f?.city, 'maxlength="100"')}
    ${input('fProvince', 'Provinsi', f?.province, 'maxlength="100"')}
    ${input('fCapacity', 'Kapasitas (ekor)', f?.capacity, 'type="number" min="1" inputmode="numeric" required')}
    ${input('fInterval', 'Interval timbang (hari)', f?.weighing_interval_days ?? 30, 'type="number" min="1" inputmode="numeric" required')}
    <div class="form-group full"><label for="fAddress">Alamat</label><textarea class="form-control" id="fAddress" maxlength="300">${esc(f?.address || '')}</textarea></div>
    ${statusField(f)}
    ${f ? `<div class="form-group full"><button class="btn btn-danger" type="button" id="btnDeleteFarm" style="align-self:flex-start">Hapus peternakan</button>
      <span class="muted-cell" style="font-size:11px">Hanya untuk peternakan yang belum punya riwayat (salah input). Yang sudah dipakai, nonaktifkan saja.</span></div>` : ''}`, f ? 'Simpan' : 'Tambah', async () => {
    const body = { code: v('fCode').toUpperCase(), name: v('fName'), city: v('fCity'), province: v('fProvince'), address: v('fAddress'),
      capacity: Number(v('fCapacity')), weighing_interval_days: Number(v('fInterval')), ...(f ? { status: v('fStatus') } : {}) };
    if (!/^CAP-[A-Z]\d{2}$/.test(body.code)) return formErr('Kode harus berformat CAP-A01.');
    if (!body.name) return formErr('Nama peternakan wajib diisi.');
    try {
      await api(f ? 'PATCH' : 'POST', f ? `/farms/${f.id}` : '/farms', body);
      await saved(f ? 'Peternakan diperbarui.' : 'Peternakan ditambahkan.');
    } catch (e) { failMsg(e); }
  });
  $('#btnDeleteFarm')?.addEventListener('click', async () => {
    if (!confirm(`Hapus ${f.code} · ${f.name} beserta ${f.barns.length} kandangnya? Tindakan ini tidak bisa dibatalkan.`)) return;
    try {
      await api('DELETE', `/farms/${f.id}`);
      await saved('Peternakan dihapus.');
    } catch (e) { failMsg(e); }
  });
}

function barnForm(farm, b = null) {
  formModal(b ? `Ubah kandang · ${b.name}` : `Tambah kandang · ${farm.name}`, `
    ${input('fName', 'Nama kandang', b?.name, 'maxlength="100" required')}
    <div class="form-group"><label for="fType">Jenis kandang</label><select class="form-control" id="fType" required><option value="">Pilih</option>
      ${BARN_TYPES.map(([k, l]) => `<option value="${k}"${b?.barn_type === k ? ' selected' : ''}>${l}</option>`).join('')}</select></div>
    ${input('fCapacity', 'Kapasitas (ekor)', b?.capacity, 'type="number" min="1" inputmode="numeric" required')}
    ${input('fPic', 'Penanggung jawab', b?.pic_name, 'maxlength="100"')}
    ${statusField(b)}`, b ? 'Simpan' : 'Tambah', async () => {
    const body = { farm_id: farm.id, name: v('fName'), barn_type: v('fType'), capacity: Number(v('fCapacity')), pic_name: v('fPic'), ...(b ? { status: v('fStatus') } : {}) };
    if (!body.name) return formErr('Nama kandang wajib diisi.');
    if (!body.barn_type) return formErr('Pilih jenis kandang.');
    try {
      await api(b ? 'PATCH' : 'POST', b ? `/barns/${b.id}` : '/barns', body);
      await saved(b ? 'Kandang diperbarui.' : 'Kandang ditambahkan.');
    } catch (e) { failMsg(e); }
  });
}

$('#btnAddFarm').classList.toggle('hidden', !OWNER);
$('#btnAddFarm').addEventListener('click', () => farmForm());
$('#farmList').addEventListener('click', (e) => {
  const t = e.target.closest('[data-farm], [data-addbarn], [data-barn]');
  if (!t) return;
  const id = Number(t.dataset.farm || t.dataset.addbarn || t.dataset.barn);
  if (t.dataset.farm) return farmForm(farms.find((f) => f.id === id));
  if (t.dataset.addbarn) return barnForm(farms.find((f) => f.id === id));
  const farm = farms.find((f) => f.barns.some((b) => b.id === id));
  barnForm(farm, farm.barns.find((b) => b.id === id));
});
addEventListener('online', load);
load();
</script>
