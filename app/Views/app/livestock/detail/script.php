<script type="module" <?= csp_script_nonce() ?>>
// S07 Detail ternak (DT-04, DT-07–DT-11). Online: dari server (dan cache diperbarui). Tanpa sinyal: data HP;
// tab Tracking/Riwayat butuh sinyal. Perubahan lewat antrian, tampilan langsung diperbarui di data HP.
import { session } from '<?= asset('js/core/shell.js') ?>';
import { $, $$, esc, base, icon, status, toast, openModal, closeModal } from '<?= asset('js/core/ui.js') ?>';
import { api } from '<?= asset('js/core/api.js') ?>';
import * as db from '<?= asset('js/core/db.js') ?>';
import { master, enqueue, SAVED_OFFLINE_MSG } from '<?= asset('js/core/sync.js') ?>';
import { scanCode, tagInUse } from '<?= asset('js/core/scanner.js') ?>';
import { compressPhoto } from '<?= asset('js/core/photo.js') ?>';
import { formModal, formErr, dateField, reasonField, reasonVal, dateVal, atOf, today, weighForm, examForm, closeCaseForm, vaccineForm, feedForm } from '<?= asset('js/core/animal-forms.js') ?>';
import { formatNum, formatDate, ageLabel, enumLabel, healthKind } from '<?= asset('js/core/format.js') ?>';
import qrcode from '<?= asset('vendor/qrcode-generator/qrcode.js') ?>';

const id = Number(new URLSearchParams(location.search).get('id'));
const role = session.user.role;
const LIFE_KIND = { AKTIF: 'success', TERJUAL: 'info', MATI: 'danger', AFKIR: 'warning' };
const EVENT_ICON = { REGISTRASI: 'plus', TIMBANG: 'scale', PERIKSA: 'heart', TUTUP_KASUS: 'check', VAKSIN: 'calendar', PINDAH_KANDANG: 'barn', UBAH_STATUS: 'heart', BATAL_STATUS: 'clock', GANTI_EARTAG: 'scan', FOTO: 'eye' };
const EVENT_TYPES = ['REGISTRASI', 'TIMBANG', 'PERIKSA', 'TUTUP_KASUS', 'VAKSIN', 'PINDAH_KANDANG', 'UBAH_STATUS', 'BATAL_STATUS', 'GANTI_EARTAG', 'FOTO'];
// [aksi, label, ikon, peran yang boleh] — mengikuti matriks peran di user flow.md
const QUICK = [['weigh', 'Timbang', 'scale', null], ['exam', 'Periksa', 'heart', null], ['vaccine', 'Vaksin', 'calendar', ['OWNER', 'FARM_MANAGER', 'VET']], ['feed', 'Pakan kandang', 'feed', ['OWNER', 'FARM_MANAGER', 'OPERATOR']]];
const barns = await master('barns');
const breeds = await master('breeds');
const vaccineTypes = await master('vaccine-types');
let a = null;
let offline = false;
let tab = 'overview';
let photoUrl = '';

const barnName = (bid) => barns.find((b) => b.id === bid)?.name || '—';
const farmName = (fid) => session.user.farms.find((f) => f.id === fid)?.name || '—';
const active = () => a.life_status === 'AKTIF';
const info = (k, v) => `<div class="goat-info-item"><span>${k}</span><strong>${esc(v ?? '—')}</strong></div>`;
const needSignal = (what) => `<div class="empty-state" style="padding:30px 10px">${icon('clock')}<h3>Butuh sinyal</h3><p>${what} diambil dari server. Buka lagi saat ada sinyal.</p></div>`;

function fail(title, text) {
  $('#detailSub').textContent = '';
  $('#moreBtn').classList.add('hidden');
  $('#detail').innerHTML = `<section class="card card-pad"><div class="empty-state">${icon('goat')}<h3>${esc(title)}</h3><p>${esc(text)}</p></div></section>`;
}

async function load() {
  try {
    a = (await api('GET', `/animals/${id}`)).data;
    offline = false;
    await db.put('animals', a);
    if (a.main_photo_id) photoUrl = (await api('GET', `/photos/${a.main_photo_id}/url`).catch(() => null))?.data.url || '';
  } catch (e) {
    if (e.code !== 0) return fail('Ternak tidak bisa dibuka', e.message);
    a = await db.get('animals', id);
    offline = true;
    if (!a) return fail('Belum ada di data HP', 'Ternak ini belum ada di data offline. Buka lagi saat ada sinyal.');
  }
  render();
}

function menuItems() {
  const can = {
    move: active(),
    status: active() && ['OWNER', 'FARM_MANAGER'].includes(role),
    revert: !active() && role === 'OWNER',
    tag: active() && role !== 'VET',
    photo: active(),
    qr: true,
    edit: ['OWNER', 'FARM_MANAGER'].includes(role),
  };
  return [['qr', 'QR eartag'], ['edit', 'Ubah data'], ['move', 'Pindah kandang'], ['status', 'Ubah status'], ['revert', 'Batalkan status'], ['tag', 'Ganti eartag'], ['photo', 'Ganti foto']]
    .filter(([k]) => can[k]).map(([k, label]) => `<button type="button" role="menuitem" data-menu="${k}">${label}</button>`).join('');
}

// Dihitung dari status vaksin per jenis di data ternak, sehingga sama saat online maupun tanpa sinyal.
function nextVaccine() {
  const s = [...(a.vaccine_status || [])].sort((x, y) => x.next_due_date.localeCompare(y.next_due_date))[0];
  if (!s) return '—';
  const name = vaccineTypes.find((t) => t.id === s.vaccine_type_id)?.name || '';
  return `${formatDate(s.next_due_date)}<span style="display:block;font-size:10px;color:var(--muted);font-weight:600;margin-top:3px">${esc(name)}${s.next_due_date < today() ? ' · lewat' : ''}</span>`;
}

// Kotak kasus terbuka di tab Riwayat: tindak lanjut (semua peran) dan tutup kasus (bukan Petugas).
function caseBox() {
  const c = a.open_case;
  if (!c || !active()) return '';
  return `<div class="case-box"><div><strong>Kasus kesehatan terbuka</strong><p>Sejak ${formatDate(c.opened_at)} · awal ${enumLabel(c.initial_condition)} · sekarang ${enumLabel(a.health_status)} · ${c.followups} tindak lanjut</p></div>
    <div class="case-actions"><button class="btn" type="button" data-case="followup">${icon('plus')}Tindak lanjut</button>${role === 'OPERATOR' ? '' : `<button class="btn btn-primary" type="button" data-case="close">${icon('check')}Tutup kasus</button>`}</div></div>`;
}

function render() {
  const breed = breeds.find((b) => b.id === a.breed_id)?.name || '—';
  $('#detailSub').textContent = `${a.tag_code}${a.name ? ` · ${a.name}` : ''}${offline ? ' · data HP (tanpa sinyal)' : ''}`;
  $('#moreMenu').innerHTML = menuItems();
  $('#moreBtn').classList.toggle('hidden', !$('#moreMenu').innerHTML);
  const banner = active() ? '' : `<div class="alert ${a.life_status === 'MATI' ? '' : 'warning'}" style="margin-bottom:16px"><div class="alert-title">Ternak ${enumLabel(a.life_status).toLowerCase()}${a.life_status_date ? ` sejak ${formatDate(a.life_status_date)}` : ''}</div><div class="alert-text">Tidak dihitung di populasi. Aksi cepat disembunyikan; semua riwayat tetap bisa dibaca.</div></div>`;
  const quick = active() ? `<div class="quick-actions">${QUICK.filter(([, , , roles]) => !roles || roles.includes(role)).map(([k, label, ico]) => `<button class="btn" type="button" data-quick="${k}">${icon(ico)}${label}</button>`).join('')}</div>` : '';
  $('#detail').innerHTML = `${banner}
  <section class="card card-pad">
    <div class="goat-hero">
      <div class="goat-photo">${photoUrl ? `<button type="button" class="photo-zoom" id="photoZoom" aria-label="Perbesar foto ${esc(a.tag_code)}"><img src="${esc(photoUrl)}" alt="Foto ${esc(a.tag_code)}"></button>` : icon('goat')}</div>
      <div class="goat-hero-main"><h3>${esc(a.tag_code)}${a.name ? ` · ${esc(a.name)}` : ''}</h3>
        <p>${esc(breed)} · ${enumLabel(a.sex)} · ${ageLabel(a.birth_date)}${a.birth_date_estimated ? ' (perkiraan)' : ''}</p>
        <div class="goat-hero-tags">${status(enumLabel(a.health_status), healthKind(a.health_status))}${status(enumLabel(a.life_status), LIFE_KIND[a.life_status])}${status(enumLabel(a.category), '')}</div></div>
    </div>
    ${quick}
    <div class="goat-detail-stats">
      <div class="goat-stat"><span>Bobot terakhir</span><strong>${formatNum(a.last_weight_kg, 1)} kg</strong><span style="margin:4px 0 0">${a.last_weighed_at ? formatDate(a.last_weighed_at) : '—'}</span></div>
      <div class="goat-stat"><span>Umur</span><strong>${ageLabel(a.birth_date)}</strong></div>
      <div class="goat-stat"><span>Kandang</span><strong>${esc(barnName(a.barn_id))}</strong></div>
      <div class="goat-stat"><span>Vaksin berikutnya</span><strong>${nextVaccine()}</strong></div>
    </div>
    <div class="goat-detail-tabs" role="tablist">${[['overview', 'Overview'], ['tracking', 'Tracking'], ['history', 'Riwayat']].map(([k, l]) => `<button class="goat-detail-tab${tab === k ? ' active' : ''}" role="tab" data-tab="${k}">${l}</button>`).join('')}</div>
    <div id="tabBody"></div>
  </section>`;
  renderTab();
}

async function renderTab() {
  const body = $('#tabBody');
  if (tab === 'overview') {
    const oldTags = (a.tags || []).filter((t) => t.removed_at).map((t) => `${t.tag_code} (dicabut ${formatDate(t.removed_at)}, ${enumLabel(t.remove_reason).toLowerCase()})`);
    body.innerHTML = `<div class="goat-info-grid">${[
      info('ID eartag', a.tag_code), info('No. eartag pemerintah', a.national_tag_no), info('Nama', a.name), info('Ras', breeds.find((b) => b.id === a.breed_id)?.name),
      info('Kelamin', enumLabel(a.sex)), info('Tanggal lahir', `${formatDate(a.birth_date)}${a.birth_date_estimated ? ' (perkiraan)' : ''}`), info('Kategori', enumLabel(a.category)),
      info('Peternakan', farmName(a.farm_id)), info('Kandang', barnName(a.barn_id)), info('Asal', enumLabel(a.origin) + (a.origin_note ? ` · ${a.origin_note}` : '')),
      info('Kesehatan', enumLabel(a.health_status)), info('Eartag lama', oldTags.join('; ') || (a.previous_tags || []).join(', ') || '—'),
    ].join('')}</div>`;
    return;
  }
  if (offline) { body.innerHTML = needSignal(tab === 'tracking' ? 'Riwayat scan' : 'Riwayat aktivitas'); return; }
  body.innerHTML = '<p class="muted-cell" style="font-size:12px">Memuat…</p>';
  try {
    if (tab === 'tracking') {
      const scans = (await api('GET', `/animals/${id}/scans`)).data;
      const last = scans[0];
      const where = (s) => [s.barn_name, s.farm_name].filter(Boolean).join(' · ') || '—';
      const coords = (s) => (s.latitude != null ? ` · ${s.latitude}, ${s.longitude} (±${s.accuracy_m ?? '?'} m)` : '');
      body.innerHTML = `<div class="tracking-summary">
        <div class="summary-box"><div class="summary-label">Lokasi terakhir</div><div class="summary-value" style="font-size:16px">${esc(last ? where(last) : '—')}</div></div>
        <div class="summary-box"><div class="summary-label">Scan terakhir</div><div class="summary-value" style="font-size:16px">${last ? formatDate(last.scanned_at) : '—'}</div><div class="summary-caption">${esc(last?.user_name || '')}</div></div>
        <div class="summary-box"><div class="summary-label">Jumlah scan</div><div class="summary-value" style="font-size:16px">${formatNum(scans.length)}</div></div></div>
        ${scans.length ? scans.map((s) => `<div class="tracking-event"><div class="tracking-event-icon">${icon('pin')}</div><div><strong style="font-size:12px">${esc(where(s))}</strong>
          <div class="queue-meta">${formatDate(s.scanned_at)} · ${new Date(s.scanned_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })} · ${esc(s.user_name)}${esc(coords(s))}</div></div></div>`).join('')
        : '<p class="muted-cell" style="font-size:12px">Belum ada riwayat scan.</p>'}`;
    } else {
      const type = $('#eventType')?.value || '';
      const events = (await api('GET', `/animals/${id}/timeline${type ? `?type=${type}` : ''}`)).data;
      body.innerHTML = `${caseBox()}<div class="toolbar"><select class="field" id="eventType" aria-label="Jenis aktivitas"><option value="">Semua aktivitas</option>${EVENT_TYPES.map((t) => `<option value="${t}"${t === type ? ' selected' : ''}>${enumLabel(t)}</option>`).join('')}</select></div>
        <div class="goat-timeline">${events.length ? events.map((e) => `<div class="goat-timeline-item"><div class="goat-timeline-icon">${icon(EVENT_ICON[e.type] || 'clock')}</div>
          <div class="goat-timeline-copy"><strong>${esc(e.title)}</strong><p>${formatDate(e.at)} · ${esc(e.by)}${e.desc ? ` · ${esc(e.desc)}` : ''}</p></div></div>`).join('')
        : '<p class="muted-cell" style="font-size:12px">Belum ada aktivitas jenis ini.</p>'}</div>`;
      $('#eventType').addEventListener('change', renderTab);
    }
  } catch (e) {
    body.innerHTML = e.code === 0 ? needSignal(tab === 'tracking' ? 'Riwayat scan' : 'Riwayat aktivitas') : `<p class="form-error">${esc(e.message)}</p>`;
  }
}

// Simpan lewat antrian + perbarui data HP agar layar langsung menampilkan perubahan.
async function submit(entry, changes, okMsg) {
  await enqueue(entry);
  a = { ...a, ...changes };
  await db.put('animals', a);
  closeModal();
  render();
  toast(navigator.onLine ? okMsg : SAVED_OFFLINE_MSG);
}


// QR eartag (prd.md → Isi QR eartag): isi = tag_code polos, error correction H, kode juga tercetak sebagai teks.
function qrSvg(code) {
  const q = qrcode(0, 'H');
  q.addData(code);
  q.make();
  return q.createSvgTag({ cellSize: 8, margin: 2, scalable: true, alt: `QR ${code}` });
}

const actions = {
  qr() {
    const label = `<div class="qr-label">${qrSvg(a.tag_code)}<strong>${esc(a.tag_code)}</strong>${a.name ? `<span>${esc(a.name)}</span>` : ''}</div>`;
    openModal(`QR eartag · ${a.tag_code}`, label, '<button class="btn" type="button" data-modal="close">Tutup</button><button class="btn btn-primary" type="button" id="printQr">Cetak label</button>');
    $('#printQr').addEventListener('click', () => {
      const sheet = Object.assign(document.createElement('div'), { id: 'printLabel', innerHTML: label });
      document.body.append(sheet);
      document.body.classList.add('printing');
      addEventListener('afterprint', () => { sheet.remove(); document.body.classList.remove('printing'); }, { once: true });
      print();
    });
  },
  move() {
    const options = barns.filter((b) => b.farm_id === a.farm_id && b.id !== a.barn_id && b.status === 'AKTIF')
      .map((b) => `<option value="${b.id}">${esc(b.name)}${b.population != null ? ` · ${b.population}/${b.capacity}` : ''}</option>`).join('');
    formModal(`Pindah kandang · ${a.tag_code}`, `<div class="form-group full"><label>Kandang sekarang</label><input class="form-control" value="${esc(barnName(a.barn_id))}" disabled></div>
      <div class="form-group"><label for="fBarn">Kandang tujuan</label><select class="form-control" id="fBarn" required><option value="">Pilih</option>${options}</select></div>${dateField()}${reasonField()}`, 'Pindahkan', async () => {
      const to = Number($('#fBarn').value);
      if (!to) return formErr('Pilih kandang tujuan.');
      if (!dateVal()) return formErr('Isi tanggal.');
      if (!reasonVal()) return formErr('Alasan wajib diisi.');
      await submit({ entity_type: 'MOVEMENT', payload: { animal_id: a.id, movement_type: 'PINDAH_KANDANG', to_barn_id: to, moved_at: atOf(dateVal()), reason: reasonVal() }, label: `Pindah ${a.tag_code} ke ${barnName(to)}` },
        { barn_id: to }, `Dipindah ke ${barnName(to)}.`);
    });
  },
  status() {
    formModal(`Ubah status · ${a.tag_code}`, `<div class="form-group"><label for="fStatus">Status baru</label><select class="form-control" id="fStatus" required><option value="">Pilih</option><option value="TERJUAL">Terjual</option><option value="MATI">Mati</option><option value="AFKIR">Afkir</option></select></div>${dateField()}${reasonField('Alasan / keterangan')}`, 'Ubah status', async () => {
      const to = $('#fStatus').value;
      if (!to) return formErr('Pilih status baru.');
      if (!dateVal()) return formErr('Isi tanggal.');
      if (!reasonVal()) return formErr('Alasan wajib diisi.');
      if (!confirm(`Ubah status ${a.tag_code} menjadi ${enumLabel(to)}? Ternak tidak lagi dihitung di populasi.${to === 'MATI' ? ' Kasus kesehatan yang masih terbuka ikut ditutup.' : ''}`)) return;
      await submit({ entity_type: 'MOVEMENT', payload: { animal_id: a.id, movement_type: 'UBAH_STATUS', to_status: to, moved_at: atOf(dateVal()), reason: reasonVal() }, label: `Status ${a.tag_code} → ${enumLabel(to)}` },
        { life_status: to, life_status_date: dateVal() }, `Status diubah menjadi ${enumLabel(to)}.`);
    });
  },
  revert() {
    formModal(`Batalkan status · ${a.tag_code}`, `<p class="login-note full" style="margin:0">Status ${enumLabel(a.life_status)} dibatalkan dan ternak kembali Aktif.</p>${reasonField('Alasan pembatalan')}`, 'Batalkan status', async () => {
      if (!reasonVal()) return formErr('Alasan wajib diisi.');
      if (!confirm(`Kembalikan ${a.tag_code} menjadi Aktif?`)) return;
      await submit({ entity_type: 'MOVEMENT', payload: { animal_id: a.id, movement_type: 'BATAL_STATUS', moved_at: new Date().toISOString(), reason: reasonVal() }, label: `Batal status ${a.tag_code}` },
        { life_status: 'AKTIF', life_status_date: null }, 'Status dibatalkan, ternak kembali Aktif.');
    });
  },
  tag() {
    let code = '';
    formModal(`Ganti eartag · ${a.tag_code}`, `<div class="form-group"><label for="fTagReason">Alasan</label><select class="form-control" id="fTagReason" required><option value="">Pilih</option><option value="HILANG">Hilang</option><option value="RUSAK">Rusak</option><option value="TIDAK_TERBACA">Tidak terbaca</option></select></div>${dateField()}
      <div class="form-group full"><div class="tag-box" style="margin:0"><span>Eartag baru</span><strong id="fNewTag">Belum discan</strong></div><button class="btn btn-soft" type="button" id="fScan">${icon('scan')}Scan eartag baru</button></div>`, 'Ganti eartag', async () => {
      if (!$('#fTagReason').value) return formErr('Pilih alasan.');
      if (!code) return formErr('Scan eartag baru dulu.');
      const used = await tagInUse(code);
      if (used) return formErr(used);
      const old = a.tag_code;
      await submit({ entity_type: 'TAG', payload: { animal_id: a.id, new_tag_code: code, reason: $('#fTagReason').value, replaced_at: atOf(dateVal()) }, label: `Ganti eartag ${old} → ${code}` },
        { tag_code: code, previous_tags: [...(a.previous_tags || []), old] }, `Eartag diganti ke ${code}. ${old} tidak bisa dipakai lagi.`);
    });
    $('#fScan').addEventListener('click', async () => {
      const c = await scanCode({ title: 'Scan eartag baru', hint: `Pengganti ${a.tag_code}` });
      if (!c) return;
      const used = await tagInUse(c);
      if (used) return formErr(used);
      code = c;
      $('#fNewTag').textContent = c;
      formErr('');
    });
  },
  photo: () => $('#photoInput').click(),
  // Koreksi data identitas: langsung ke server (bukan antrian), agar bentrok data terlihat saat itu juga.
  edit() {
    const opt = (list, cur) => list.map(([v, l]) => `<option value="${v}"${v === cur ? ' selected' : ''}>${esc(l)}</option>`).join('');
    const field = (label, html, full = '') => `<div class="form-group${full}"><label for="${html.match(/id="(\w+)"/)[1]}">${label}</label>${html}</div>`;
    formModal(`Ubah data · ${a.tag_code}`, [
      field('Nama (opsional)', `<input class="form-control" id="eName" maxlength="60" value="${esc(a.name || '')}">`),
      field('Ras', `<select class="form-control" id="eBreed" required>${opt(breeds.map((b) => [String(b.id), b.name]), String(a.breed_id))}</select>`),
      field('Kelamin', `<select class="form-control" id="eSex">${opt([['BETINA', 'Betina'], ['JANTAN', 'Jantan']], a.sex)}</select>`),
      field('Kategori', `<select class="form-control" id="eCategory">${opt([['INDUKAN', 'Indukan'], ['BAKALAN', 'Bakalan'], ['PEMBESARAN', 'Pembesaran'], ['PEJANTAN', 'Pejantan'], ['SIAP_JUAL', 'Siap jual']], a.category)}</select>`),
      field('Tanggal lahir', `<input class="form-control" id="eBirth" type="date" max="${today()}" value="${esc(a.birth_date || '')}" required>`),
      `<div class="form-group check-group"><label><input type="checkbox" id="eEstimated"${a.birth_date_estimated ? ' checked' : ''}> Tanggal lahir perkiraan</label></div>`,
      field('Asal ternak', `<select class="form-control" id="eOrigin">${opt([['INTERNAL', 'Lahir di peternakan'], ['BELI', 'Beli'], ['HIBAH', 'Hibah'], ['LAINNYA', 'Lainnya']], a.origin)}</select>`),
      field('Keterangan asal', `<input class="form-control" id="eOriginNote" maxlength="120" value="${esc(a.origin_note || '')}">`),
      field('No. eartag pemerintah (opsional)', `<input class="form-control" id="eNational" maxlength="40" value="${esc(a.national_tag_no || '')}">`, ' full'),
    ].join(''), 'Simpan', async () => {
      if (!$('#eBirth').value) return formErr('Isi tanggal lahir.');
      if ($('#eBirth').value > today()) return formErr('Tanggal lahir tidak boleh di masa depan.');
      try {
        a = (await api('PATCH', `/animals/${a.id}`, {
          name: $('#eName').value, breed_id: Number($('#eBreed').value), sex: $('#eSex').value, category: $('#eCategory').value,
          birth_date: $('#eBirth').value, birth_date_estimated: $('#eEstimated').checked, origin: $('#eOrigin').value,
          origin_note: $('#eOriginNote').value, national_tag_no: $('#eNational').value,
        })).data;
      } catch (e) {
        return formErr(e.code === 0 ? 'Ubah data butuh sinyal. Coba lagi saat online.' : e.message);
      }
      await db.put('animals', a);
      closeModal();
      render();
      toast('Data ternak diperbarui.');
    });
  },
};

const quick = {
  weigh: () => weighForm(a, submit),
  exam: () => examForm(a, role, barns, submit),
  vaccine: () => vaccineForm(a, vaccineTypes, submit),
  feed: async () => feedForm({ barns: barns.filter((b) => b.farm_id === a.farm_id), feedTypes: await master('feed-types'), barnId: a.barn_id }, submit),
};

$('#photoInput').addEventListener('change', async (e) => {
  const file = e.target.files[0];
  e.target.value = '';
  if (!file?.type.startsWith('image/')) return;
  try {
    const blob = await compressPhoto(file);
    await enqueue({ entity_type: 'PHOTO', file: blob, payload: { animal_id: a.id, photo_type: 'PROFIL', taken_at: new Date().toISOString() }, label: `Foto profil ${a.tag_code}` });
    photoUrl = URL.createObjectURL(blob);
    render();
    toast(navigator.onLine ? 'Foto sedang dikirim.' : SAVED_OFFLINE_MSG);
  } catch {
    toast('Foto tidak bisa dibaca. Coba foto lain.');
  }
});

$('#moreBtn').addEventListener('click', () => {
  const open = $('#moreMenu').classList.toggle('open');
  $('#moreBtn').setAttribute('aria-expanded', String(open));
});
document.addEventListener('click', (e) => {
  if (e.target.closest('#photoZoom')) return openModal(`Foto · ${a.tag_code}`, `<img class="photo-full" src="${esc(photoUrl)}" alt="Foto ${esc(a.tag_code)}">`, '<button class="btn" type="button" data-modal="close">Tutup</button>');
  if (!e.target.closest('.more-wrap')) $('#moreMenu').classList.remove('open');
  const m = e.target.closest('[data-menu]');
  if (m) { $('#moreMenu').classList.remove('open'); actions[m.dataset.menu](); }
  const t = e.target.closest('[data-tab]');
  if (t) { tab = t.dataset.tab; $$('.goat-detail-tab').forEach((b) => b.classList.toggle('active', b === t)); renderTab(); }
  const q = e.target.closest('[data-quick]');
  if (q) quick[q.dataset.quick]();
  const k = e.target.closest('[data-case]');
  if (k) (k.dataset.case === 'close' ? closeCaseForm : (x, sub) => examForm(x, role, barns, sub))(a, submit);
});

if (!id) fail('Ternak tidak ditemukan', 'Buka ternak dari Data Ternak atau lewat Scan.');
else load();
</script>
