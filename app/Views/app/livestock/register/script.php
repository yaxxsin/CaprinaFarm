<script type="module" <?= csp_script_nonce() ?>>
// S06 Registrasi ternak (DT-02, DT-05): bobot → data → foto → scan eartag → simpan → scan uji.
// Disimpan lewat antrian (ANIMAL), foto menyusul sebagai PHOTO setelah ternaknya Terkirim.
import { session, farmId } from '<?= asset('js/core/shell.js') ?>';
import { $, $$, esc, base, toast } from '<?= asset('js/core/ui.js') ?>';
import { master, enqueue, listQueue, S, SAVED_OFFLINE_MSG } from '<?= asset('js/core/sync.js') ?>';
import { scanCode, tagInUse } from '<?= asset('js/core/scanner.js') ?>';
import { compressPhoto } from '<?= asset('js/core/photo.js') ?>';
import { formatNum, formatDate, enumLabel, normalizeTag } from '<?= asset('js/core/format.js') ?>';

if (session.user.role === 'VET') {
  sessionStorage.setItem('caprinaFlash', 'Anda tidak punya akses untuk tindakan ini.');
  location.replace(`${base}/livestock`);
}

const LAST = 5;
let step = 1;
let tag = normalizeTag(new URLSearchParams(location.search).get('tag')) || '';
let photo = null; // Blob hasil kompres
let savedRef = null; // client_ref_id transaksi ANIMAL terakhir
const barns = await master('barns');
const breeds = await master('breeds');

const err = (msg = '') => { $('#wizardError').textContent = msg; return !msg; };
const val = (id) => $('#' + id).value.trim();
const today = () => new Date().toISOString().slice(0, 10);

function birthDate() {
  if (!$('#birthUnknown').checked) return val('birthDate');
  const m = Number(val('ageMonths'));
  if (!(m >= 0) || val('ageMonths') === '') return '';
  const d = new Date();
  d.setMonth(d.getMonth() - m);
  return d.toISOString().slice(0, 10);
}

function fillBarns() {
  const keep = $('#barn').value;
  $('#barn').innerHTML = '<option value="">Pilih kandang</option>' + barns.filter((b) => String(b.farm_id) === $('#farm').value && b.status === 'AKTIF')
    .map((b) => `<option value="${b.id}">${esc(b.name)}${b.population != null ? ` · ${b.population}/${b.capacity}` : ''}</option>`).join('');
  $('#barn').value = [...$('#barn').options].some((o) => o.value === keep) ? keep : '';
  barnNote();
}
function barnNote() {
  const b = barns.find((x) => String(x.id) === $('#barn').value);
  const full = b && b.population != null && b.population >= b.capacity;
  $('#barnNote').textContent = full ? `Kandang sudah penuh (${b.population}/${b.capacity}). Tetap bisa disimpan.` : '';
}

const checks = {
  1() {
    const kg = Number(val('weight'));
    return err(kg >= 0.1 && kg <= 150 ? '' : 'Bobot harus antara 0,1 dan 150 kg.');
  },
  2() {
    for (const [id, label] of [['breed', 'Ras'], ['sex', 'Kelamin'], ['category', 'Kategori'], ['farm', 'Peternakan'], ['barn', 'Kandang']]) {
      if (!val(id)) return err(`${label} wajib dipilih.`);
    }
    const bd = birthDate();
    if (!bd) return err($('#birthUnknown').checked ? 'Isi perkiraan umur dalam bulan.' : 'Isi tanggal lahir, atau centang "Tanggal lahir tidak diketahui".');
    if (bd > today()) return err('Tanggal lahir tidak boleh di masa depan.');
    return err();
  },
  3: () => err(),
  async 4() {
    if (!tag) return err('Scan eartag dulu.');
    const used = await tagInUse(tag);
    return err(used || '');
  },
};

function summary() {
  const breed = breeds.find((b) => String(b.id) === val('breed'))?.name;
  const farm = session.user.farms.find((f) => String(f.id) === val('farm'))?.name;
  const barn = barns.find((b) => String(b.id) === val('barn'))?.name;
  const rows = [
    ['ID eartag', tag], ['Bobot awal', `${formatNum(val('weight'), 1)} kg`], ['Nama', val('name') || '—'], ['Ras', breed],
    ['Kelamin', enumLabel(val('sex'))], ['Lahir', `${formatDate(birthDate())}${$('#birthUnknown').checked ? ' (perkiraan)' : ''}`],
    ['Kategori', enumLabel(val('category'))], ['Peternakan', farm], ['Kandang', barn], ['Asal', $('#origin').selectedOptions[0].text],
    ['No. pemerintah', val('nationalTag') || '—'], ['Foto', photo ? 'Ada' : 'Tidak ada'],
  ];
  $('#summary').innerHTML = rows.map(([k, v]) => `<div class="goat-info-item"><span>${k}</span><strong>${esc(v)}</strong></div>`).join('');
}

function show(n) {
  step = n;
  $$('.wizard-step').forEach((f) => f.classList.toggle('hidden', Number(f.dataset.step) !== n));
  $$('#wizardSteps li').forEach((li, i) => { li.classList.toggle('active', i + 1 === n); li.classList.toggle('done', i + 1 < n); });
  $('#btnBack').disabled = n === 1;
  $('#btnForward').textContent = n === LAST ? 'Simpan' : 'Lanjut';
  $('#tagValue').textContent = tag || 'Belum discan';
  if (n === LAST) summary();
  err();
  $(`.wizard-step[data-step="${n}"] input, .wizard-step[data-step="${n}"] select`)?.focus();
}

async function save() {
  const at = new Date().toISOString();
  const payload = {
    tag_code: tag, initial_weight_kg: Number(val('weight')), name: val('name') || null, breed_id: Number(val('breed')), sex: val('sex'),
    birth_date: birthDate(), birth_date_estimated: $('#birthUnknown').checked, category: val('category'), farm_id: Number(val('farm')),
    barn_id: Number(val('barn')), origin: val('origin'), origin_note: val('originNote') || null, national_tag_no: val('nationalTag') || null, registered_at: at,
  };
  const item = await enqueue({ entity_type: 'ANIMAL', payload, label: `Registrasi ${tag} · ${formatNum(payload.initial_weight_kg, 1)} kg` });
  savedRef = item.client_ref_id;
  if (photo) await enqueue({ entity_type: 'PHOTO', file: photo, payload: { parent_ref: savedRef, photo_type: 'PROFIL', taken_at: at }, label: `Foto profil ${tag}` });
  $('#wizard').classList.add('is-done');
  $('#doneTitle').textContent = `${tag} tersimpan`;
  $('#doneText').textContent = navigator.onLine ? 'Data sedang dikirim ke server.' : SAVED_OFFLINE_MSG;
  $('#btnOpen').classList.add('hidden');
}

// Setelah Terkirim, tampilkan tombol ke profil ternak yang baru.
addEventListener('caprina:queue', async () => {
  if (!savedRef) return;
  const item = (await listQueue()).find((i) => i.client_ref_id === savedRef);
  if (item?.status === S.SENT) {
    $('#btnOpen').href = `${base}/livestock/detail?id=${item.entity_id}`;
    $('#btnOpen').classList.remove('hidden');
    $('#doneText').textContent = 'Data sudah diterima server.';
  } else if (item?.status === S.FAILED) {
    $('#doneText').textContent = `Ditolak server: ${item.error} Perbaiki lewat Antrian sinkron.`;
  }
});

$('#btnForward').addEventListener('click', async () => {
  $('#btnForward').disabled = true;
  try {
    if (step < LAST) { if (await checks[step]()) show(step + 1); }
    else if (await checks[4]()) await save();
  } finally { $('#btnForward').disabled = false; }
});
$('#btnBack').addEventListener('click', () => step > 1 && show(step - 1));
$$('.wizard-step').forEach((f) => f.addEventListener('submit', (e) => { e.preventDefault(); $('#btnForward').click(); }));

$('#btnScanTag').addEventListener('click', async () => {
  const code = await scanCode({ title: 'Scan eartag baru', hint: 'Pindai eartag yang baru dipasang' });
  if (!code) return;
  const used = await tagInUse(code);
  if (used) return err(used);
  tag = code;
  $('#tagValue').textContent = tag;
  err();
});

$('#btnTestScan').addEventListener('click', async () => {
  const code = await scanCode({ title: 'Scan uji eartag', hint: `Pastikan eartag ${tag} terbaca` });
  if (!code) return;
  toast(code === tag ? `Eartag ${tag} terbaca dengan benar.` : `Terbaca ${code}, bukan ${tag}. Periksa pemasangan eartag.`);
});

$('#btnNext').addEventListener('click', () => {
  // Peternakan, kandang, ras, kategori, dan asal dibiarkan: biasanya sama untuk satu rombongan.
  for (const id of ['weight', 'name', 'sex', 'birthDate', 'ageMonths', 'nationalTag', 'originNote']) $('#' + id).value = '';
  tag = '';
  photo = null;
  savedRef = null;
  $('#photoPreview').innerHTML = $('#photoPreview').dataset.empty;
  $('#photoNote').textContent = 'Opsional. Foto dikecilkan di HP sebelum dikirim.';
  $('#wizard').classList.remove('is-done');
  show(1);
});

$('#photoInput').addEventListener('change', async (e) => {
  const file = e.target.files[0];
  e.target.value = '';
  if (!file) return;
  if (!file.type.startsWith('image/')) return toast('Pilih file foto.');
  $('#photoNote').textContent = 'Mengecilkan foto…';
  try {
    photo = await compressPhoto(file);
    $('#photoPreview').innerHTML = `<img src="${URL.createObjectURL(photo)}" alt="Foto ternak">`;
    $('#photoNote').textContent = `Foto siap · ${formatNum(photo.size / 1024)} KB`;
  } catch {
    photo = null;
    $('#photoNote').textContent = 'Foto tidak bisa dibaca. Coba foto lain.';
  }
});

$('#birthUnknown').addEventListener('change', (e) => {
  $('#birthDateGroup').classList.toggle('hidden', e.target.checked);
  $('#ageGroup').classList.toggle('hidden', !e.target.checked);
});
$('#origin').addEventListener('change', () => $('#originNoteGroup').classList.toggle('hidden', val('origin') === 'INTERNAL'));
$('#farm').addEventListener('change', fillBarns);
$('#barn').addEventListener('change', barnNote);

$('#birthDate').max = today();
$('#photoPreview').dataset.empty = $('#photoPreview').innerHTML;
$('#breed').innerHTML = '<option value="">Pilih ras</option>' + breeds.filter((b) => b.is_active).map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join('');
$('#farm').innerHTML = session.user.farms.map((f) => `<option value="${f.id}">${esc(f.code)} · ${esc(f.name)}</option>`).join('');
$('#farm').value = farmId() || String(session.user.farms[0]?.id ?? '');
fillBarns();
show(1);
</script>
