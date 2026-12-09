// Form aksi di profil ternak (S08 Timbang, S09 Periksa + tutup kasus, S10 Vaksin) dan helper modal form.
// Setiap form memanggil submit(entry, changes, pesan): entry masuk antrian, changes langsung dipakai di data HP.
import { $, $$, esc, icon, openModal, toast } from './ui.js';
import { formatNum, formatDate, enumLabel, addDays, weightChangePct, weightDeltaText, dueVaccines, recentVaccine, toKg } from './format.js';
import { enqueue, listQueue, S } from './sync.js';
import { api, qs } from './api.js';
import { compressPhoto } from './photo.js';

export const today = () => new Date().toISOString().slice(0, 10);
// Tanggal dari input date → ISO: hari ini memakai jam sekarang, tanggal lalu memakai tengah hari.
export const atOf = (d) => (d === today() ? new Date() : new Date(`${d}T12:00:00`)).toISOString();
export const formErr = (msg) => { $('#formError').textContent = msg; return false; };
export const dateField = (label = 'Tanggal') => `<div class="form-group"><label for="fDate">${label}</label><input class="form-control" id="fDate" type="date" max="${today()}" value="${today()}" required></div>`;
export const reasonField = (label = 'Alasan') => `<div class="form-group full"><label for="fReason">${label}</label><textarea class="form-control" id="fReason" maxlength="300" required></textarea></div>`;
export const reasonVal = () => $('#fReason').value.trim();
export const dateVal = () => $('#fDate').value;
const val = (id) => $('#' + id)?.value.trim() ?? '';

export function formModal(title, fields, label, onSubmit) {
  openModal(title, `<form id="actionForm" class="form-grid" novalidate>${fields}<p class="form-error full" id="formError" role="alert"></p></form>`,
    `<button class="btn" type="button" data-modal="close">Batal</button><button class="btn btn-primary" form="actionForm">${label}</button>`);
  $('#actionForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = $('[form="actionForm"]');
    if (btn.disabled) return;
    btn.disabled = true;
    try { await onSubmit(); } finally { btn.disabled = false; }
  });
}

function checkDate(label) {
  if (!dateVal()) return formErr(`Isi tanggal ${label}.`);
  if (dateVal() > today()) return formErr(`Tanggal ${label} tidak boleh di masa depan.`);
  return true;
}

// ---------- S08 Timbang (PB-01, PB-02) ----------

export function weighForm(a, submit) {
  const bcs = ['', '1', '1.5', '2', '2.5', '3', '3.5', '4', '4.5', '5'].map((v) => `<option value="${v}">${v ? v.replace('.', ',') : 'Tidak diisi'}</option>`).join('');
  formModal(`Timbang · ${a.tag_code}`, `
    <div class="form-group"><label for="fWeight">Bobot (kg)</label><input class="form-control big-input" id="fWeight" type="number" inputmode="decimal" step="0.1" min="0.1" max="150" placeholder="0,0" required></div>
    ${dateField('Tanggal timbang')}
    <p class="weight-delta full" id="fDelta">Terakhir ${formatNum(a.last_weight_kg, 1)} kg · ${a.last_weighed_at ? formatDate(a.last_weighed_at) : '—'}</p>
    <div class="form-group"><label for="fBcs">Skor kondisi tubuh (BCS)</label><select class="form-control" id="fBcs">${bcs}</select></div>
    <div class="form-group full"><label for="fNote">Catatan (opsional)</label><textarea class="form-control" id="fNote" maxlength="300"></textarea></div>`, 'Simpan', async () => {
    const kg = Number(val('fWeight'));
    if (!(kg >= 0.1 && kg <= 150)) return formErr('Bobot harus antara 0,1 dan 150 kg.');
    if (!checkDate('timbang')) return;
    const pct = weightChangePct(Number(a.last_weight_kg), kg);
    if (Math.abs(pct) > 20 && !confirm(`Bobot ${pct < 0 ? 'turun' : 'naik'} ${formatNum(Math.abs(pct))}% dari penimbangan terakhir. Yakin benar?\n\nOK = Tetap simpan · Batal = Ubah`)) return;
    const newer = !a.last_weighed_at || dateVal() >= a.last_weighed_at;
    await submit({ entity_type: 'WEIGHING', payload: { animal_id: a.id, weight_kg: kg, bcs: val('fBcs') ? Number(val('fBcs')) : null, weighed_at: atOf(dateVal()), note: val('fNote') || null }, label: `Timbang ${a.tag_code} · ${formatNum(kg, 1)} kg` },
      newer ? { last_weight_kg: kg.toFixed(1), last_weighed_at: dateVal() } : {}, `Bobot ${formatNum(kg, 1)} kg tersimpan.`);
    // PB-01: kembali ke pemindai untuk ekor berikutnya.
    import('./scanner.js').then((m) => m.scanAndOpen());
  });
  const update = () => {
    const kg = Number(val('fWeight'));
    const valid = kg >= 0.1 && kg <= 150;
    $('[form="actionForm"]').disabled = !valid;
    formErr(val('fWeight') && !valid ? 'Bobot harus antara 0,1 dan 150 kg.' : '');
    $('#fDelta').textContent = (valid && weightDeltaText(a.last_weight_kg, a.last_weighed_at, kg, dateVal())) ||
      `Terakhir ${formatNum(a.last_weight_kg, 1)} kg · ${a.last_weighed_at ? formatDate(a.last_weighed_at) : '—'}`;
  };
  $('#fWeight').addEventListener('input', update);
  $('#fDate').addEventListener('change', update);
  update();
  $('#fWeight').focus();
}

// ---------- S09 Pemeriksaan (KS-01–KS-03) ----------

const SYMPTOMS = ['nafsu makan turun', 'diare', 'luka', 'batuk'];

export function examForm(a, role, barns, submit) {
  const limited = role === 'OPERATOR';
  const conditions = limited ? ['SEHAT', 'MONITORING'] : ['SEHAT', 'MONITORING', 'PERAWATAN', 'KARANTINA'];
  const c = a.open_case;
  const head = c
    ? `<p class="case-note full">Kasus terbuka sejak ${formatDate(c.opened_at)} (awal: ${enumLabel(c.initial_condition)}). Catatan ini ditambahkan sebagai tindak lanjut kasus itu.</p>`
    : '';
  const vetOnly = limited ? '' : `
    <div class="form-group full"><label for="fDiagnosis">Diagnosis</label><input class="form-control" id="fDiagnosis" maxlength="150"></div>
    <div class="form-group"><label for="fMedicine">Obat</label><input class="form-control" id="fMedicine" maxlength="100"></div>
    <div class="form-group"><label for="fDose">Dosis obat</label><input class="form-control" id="fDose" maxlength="60" placeholder="Mis. 2 ml, 2× sehari"></div>`;
  let photo = null;
  formModal(`${c ? 'Tindak lanjut' : 'Periksa'} · ${a.tag_code}`, `${head}
    <div class="form-group full"><label>Kondisi</label><div class="chip-group" role="radiogroup">${conditions.map((k) => `<label class="chip"><input type="radio" name="fCond" value="${k}"> ${enumLabel(k)}</label>`).join('')}</div></div>
    <div class="form-group full"><label>Gejala</label><div class="chip-group">${SYMPTOMS.map((s) => `<label class="chip"><input type="checkbox" name="fSym" value="${s}"> ${s}</label>`).join('')}</div>
      <textarea class="form-control" id="fSymNote" maxlength="300" placeholder="Gejala lain / catatan"></textarea></div>
    ${vetOnly}
    <div class="form-group full"><label for="fAction">Tindakan</label><input class="form-control" id="fAction" maxlength="150"></div>
    ${dateField('Tanggal periksa')}
    <div class="form-group"><label>Foto bukti (opsional)</label><label class="btn btn-soft" for="fPhoto">${icon('plus')}<span id="fPhotoLabel">Ambil foto</span></label><input class="hidden" id="fPhoto" type="file" accept="image/*" capture="environment"></div>
    ${limited ? '<p class="login-note full" style="margin:0">Petugas mencatat Sehat atau Monitoring. Diagnosis dan obat diisi dokter hewan.</p>' : ''}`, 'Simpan', async () => {
    const cond = $('input[name="fCond"]:checked')?.value;
    if (!cond) return formErr('Pilih kondisi ternak.');
    if (!checkDate('periksa')) return;
    const at = atOf(dateVal());
    const payload = {
      animal_id: a.id, mode: 'EXAM', condition: cond, symptom_tags: $$('input[name="fSym"]:checked').map((x) => x.value), symptoms_note: val('fSymNote') || null,
      diagnosis: val('fDiagnosis') || null, medicine: val('fMedicine') || null, medicine_dose: val('fDose') || null, action_taken: val('fAction') || null, examined_at: at,
    };
    const openCase = c ? { ...c, followups: c.followups + 1 } : cond === 'SEHAT' ? null : { id: null, opened_at: at, initial_condition: cond, followups: 0 };
    await submit({ entity_type: 'HEALTH', payload, label: `${c ? 'Tindak lanjut' : 'Periksa'} ${a.tag_code} · ${enumLabel(cond)}` },
      { health_status: cond, open_case: openCase }, c ? 'Tindak lanjut tersimpan.' : cond === 'SEHAT' ? 'Pemeriksaan tersimpan.' : 'Pemeriksaan tersimpan, kasus dibuka.');
    if (photo) await enqueue({ entity_type: 'PHOTO', file: photo, payload: { animal_id: a.id, photo_type: 'KESEHATAN', taken_at: at }, label: `Foto bukti ${a.tag_code}` });
    // Karantina → tawarkan pindah ke kandang karantina di peternakan yang sama (UF-06 → UF-10).
    const q = barns.find((b) => b.farm_id === a.farm_id && b.barn_type === 'KARANTINA' && b.status === 'AKTIF');
    if (cond === 'KARANTINA' && q && q.id !== a.barn_id && confirm(`Pindahkan ${a.tag_code} ke ${q.name} (kandang karantina)?`)) {
      await submit({ entity_type: 'MOVEMENT', payload: { animal_id: a.id, movement_type: 'PINDAH_KANDANG', to_barn_id: q.id, moved_at: new Date().toISOString(), reason: 'Karantina dari pemeriksaan kesehatan' }, label: `Pindah ${a.tag_code} ke ${q.name}` },
        { barn_id: q.id }, `Dipindah ke ${q.name}.`);
    }
  });
  $('#fPhoto').addEventListener('change', async (e) => {
    const file = e.target.files[0];
    e.target.value = '';
    if (!file?.type.startsWith('image/')) return;
    try {
      photo = await compressPhoto(file);
      $('#fPhotoLabel').textContent = `Foto siap · ${formatNum(photo.size / 1024)} KB`;
    } catch { toast('Foto tidak bisa dibaca. Coba foto lain.'); }
  });
}

export function closeCaseForm(a, submit) {
  formModal(`Tutup kasus · ${a.tag_code}`, `
    <p class="case-note full">Kasus sejak ${formatDate(a.open_case.opened_at)} · awal ${enumLabel(a.open_case.initial_condition)} · ${a.open_case.followups} tindak lanjut</p>
    <div class="form-group"><label for="fOutcome">Hasil</label><select class="form-control" id="fOutcome" required><option value="">Pilih</option><option value="SEMBUH">Sembuh</option><option value="MATI">Mati</option></select></div>
    ${dateField('Tanggal tutup')}
    <div class="form-group full"><label for="fNote">Catatan (opsional)</label><textarea class="form-control" id="fNote" maxlength="300"></textarea></div>`, 'Tutup kasus', async () => {
    const outcome = val('fOutcome');
    if (!outcome) return formErr('Pilih hasil: Sembuh atau Mati.');
    if (!checkDate('tutup')) return;
    if (outcome === 'MATI' && !confirm(`Status ${a.tag_code} akan menjadi Mati dan tidak lagi dihitung di populasi. Lanjutkan?`)) return;
    await submit({ entity_type: 'HEALTH', payload: { animal_id: a.id, mode: 'CLOSE', outcome, examined_at: atOf(dateVal()), note: val('fNote') || null }, label: `Tutup kasus ${a.tag_code} · ${enumLabel(outcome)}` },
      outcome === 'SEMBUH' ? { health_status: 'SEHAT', open_case: null } : { life_status: 'MATI', life_status_date: dateVal(), open_case: null },
      outcome === 'SEMBUH' ? 'Kasus ditutup, status kembali Sehat.' : 'Kasus ditutup, status ternak Mati.');
  });
}

// ---------- S10 Vaksin (KS-04, KS-07) ----------

export function vaccineForm(a, types, submit) {
  const active = types.filter((t) => t.is_active);
  const name = (id) => types.find((t) => t.id === id)?.name || `Vaksin #${id}`;
  const due = dueVaccines(a.vaccine_status, today());
  const rows = (a.vaccine_status || []).map((s) => {
    const late = s.next_due_date < today();
    const soon = due.includes(s);
    return `<li class="${soon ? 'due' : ''}"><strong>${esc(name(s.vaccine_type_id))}</strong> · terakhir ${formatDate(s.last_at)} · berikutnya ${formatDate(s.next_due_date)}${late ? ' <em>(lewat)</em>' : soon ? ' <em>(segera)</em>' : ''}</li>`;
  }).join('');
  const routes = [...new Set(active.map((t) => t.route))];
  formModal(`Vaksin · ${a.tag_code}`, `
    <div class="full">${due.length ? `<p class="case-note" style="margin:0 0 8px">${due.length} vaksin jatuh tempo untuk ternak ini.</p>` : ''}${rows ? `<ul class="vaccine-status">${rows}</ul>` : '<p class="login-note" style="margin:0">Belum ada riwayat vaksin.</p>'}</div>
    <div class="form-group full"><label for="fType">Jenis vaksin</label><select class="form-control" id="fType" required><option value="">Pilih</option>${active.map((t) => `<option value="${t.id}">${esc(t.name)}</option>`).join('')}</select></div>
    <div class="form-group"><label for="fBatch">Nomor batch</label><input class="form-control" id="fBatch" maxlength="40" autocapitalize="characters" required></div>
    <div class="form-group"><label for="fExpiry">Kedaluwarsa batch</label><input class="form-control" id="fExpiry" type="date" required></div>
    <div class="form-group"><label for="fDose">Dosis <span id="fUnit"></span></label><input class="form-control" id="fDose" type="number" inputmode="decimal" step="0.1" min="0.1" required></div>
    <div class="form-group"><label for="fRoute">Rute</label><select class="form-control" id="fRoute">${routes.map((r) => `<option>${esc(r)}</option>`).join('')}</select></div>
    ${dateField('Tanggal vaksin')}
    <div class="form-group"><label for="fNext">Vaksin berikutnya</label><input class="form-control" id="fNext" type="date" required></div>
    <div class="form-group full"><label for="fNote">Catatan (opsional)</label><input class="form-control" id="fNote" maxlength="200"></div>`, 'Simpan', async () => {
    const t = active.find((x) => x.id === Number(val('fType')));
    if (!t) return formErr('Pilih jenis vaksin.');
    if (!val('fBatch')) return formErr('Nomor batch wajib diisi.');
    if (!val('fExpiry')) return formErr('Tanggal kedaluwarsa batch wajib diisi.');
    if (!checkDate('vaksin')) return;
    if (val('fExpiry') < dateVal()) return formErr('Batch vaksin sudah kedaluwarsa. Pakai batch lain.');
    const dose = Number(val('fDose'));
    if (!(dose > 0)) return formErr('Dosis harus lebih dari 0.');
    if (!val('fNext') || val('fNext') <= dateVal()) return formErr('Tanggal vaksin berikutnya harus setelah tanggal vaksin.');
    const recent = recentVaccine(a.vaccine_status, t.id, dateVal());
    if (recent && !confirm(`${a.tag_code} sudah diberi ${t.name} pada ${formatDate(recent)}. Tetap simpan?`)) return;
    if (['PERAWATAN', 'KARANTINA'].includes(a.health_status) && !confirm('Ternak sedang dalam perawatan. Pastikan vaksin aman diberikan. Tetap simpan?')) return;
    const status = (a.vaccine_status || []).filter((s) => s.vaccine_type_id !== t.id).concat({ vaccine_type_id: t.id, last_at: dateVal(), next_due_date: val('fNext') });
    await submit({ entity_type: 'VACCINATION', payload: { animal_id: a.id, vaccine_type_id: t.id, vaccinated_at: dateVal(), batch_no: val('fBatch'), batch_expiry: val('fExpiry'),
      dose, dose_unit: t.dose_unit, route: val('fRoute'), next_due_date: val('fNext'), note: val('fNote') || null }, label: `Vaksin ${a.tag_code} · ${t.name}` },
    { vaccine_status: status }, `${t.name} tersimpan. Berikutnya ${formatDate(val('fNext'))}.`);
  });
  let nextTouched = false;
  const fill = () => {
    const t = active.find((x) => x.id === Number(val('fType')));
    $('#fUnit').textContent = t ? `(${t.dose_unit})` : '';
    if (!t) return;
    $('#fDose').value = t.default_dose;
    $('#fRoute').value = t.route;
    if (!nextTouched && dateVal()) $('#fNext').value = addDays(dateVal(), t.repeat_interval_days);
  };
  $('#fType').addEventListener('change', () => { nextTouched = false; fill(); });
  $('#fDate').addEventListener('change', () => { if (!nextTouched) fill(); });
  $('#fNext').addEventListener('input', () => { nextTouched = true; });
  if (due[0]) $('#fType').value = String(due[0].vaccine_type_id); // yang paling mendesak dipilih lebih dulu
  fill();
}


// ---------- S13 Pakan per kandang (PK-01–PK-03) ----------

const UNITS = ['KG', 'GRAM', 'LITER'];
const localInput = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); // untuk <input type="datetime-local">
const clock = (iso) => new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });

// Pemberian pakan kandang ini sejak `since`: dari server (jika ada sinyal) + antrian yang belum terkirim.
async function barnFeedings(barnId, since) {
  let rows = [];
  try { rows = (await api('GET', '/feedings' + qs({ barn_id: barnId, since, per_page: 100 }))).data.items; } catch { /* tanpa sinyal: antrian saja */ }
  const pending = (await listQueue()).filter((i) => i.entity_type === 'FEEDING' && [S.WAIT, S.SENDING, S.FAILED].includes(i.status) && i.payload.barn_id === barnId && i.payload.fed_at >= since)
    .map((i) => ({ fed_at: i.payload.fed_at, lines: i.payload.lines.map((l) => ({ ...l, quantity_kg: toKg(l.quantity, l.unit) })) }));
  return rows.concat(pending);
}

// barns: kandang yang boleh dipilih (master, dengan population); barnId: kandang hasil scan (PK-02).
export function feedForm({ barns, feedTypes, barnId = '' }, submit) {
  const types = feedTypes.filter((t) => t.is_active);
  const row = () => `<div class="feed-line"><select class="form-control" data-f="type" aria-label="Jenis pakan"><option value="">Jenis pakan</option>${types.map((t) => `<option value="${t.id}">${esc(t.name)}</option>`).join('')}</select>
    <input class="form-control" data-f="qty" type="number" inputmode="decimal" step="0.1" min="0.1" placeholder="Jumlah" aria-label="Jumlah">
    <select class="form-control" data-f="unit" aria-label="Satuan">${UNITS.map((u) => `<option>${u}</option>`).join('')}</select>
    <button class="icon-btn" type="button" data-f="remove" aria-label="Hapus baris">✕</button></div>`;
  const barnOpts = barns.filter((b) => b.status === 'AKTIF').map((b) => `<option value="${b.id}">${esc(b.name)}${b.population != null ? ` · ${b.population} ekor` : ''}</option>`).join('');
  formModal('Catat pemberian pakan', `
    <div class="form-group"><label for="fBarn">Kandang</label><select class="form-control" id="fBarn" required><option value="">Pilih kandang</option>${barnOpts}</select></div>
    <div class="form-group"><label for="fAt">Waktu pemberian</label><input class="form-control" id="fAt" type="datetime-local" max="${localInput(new Date())}" value="${localInput(new Date())}" required></div>
    <div class="form-group full"><label>Jenis dan jumlah pakan</label><div id="fLines">${row()}</div>
      <button class="btn btn-soft" type="button" id="fAddLine">${icon('plus')}Tambah jenis pakan</button></div>
    <div class="form-group full"><label for="fNote">Catatan (opsional)</label><input class="form-control" id="fNote" maxlength="200"></div>`, 'Simpan', async () => {
    const barn = barns.find((b) => b.id === Number(val('fBarn')));
    if (!barn) return formErr('Pilih kandang.');
    if (!val('fAt')) return formErr('Isi waktu pemberian.');
    const at = new Date(val('fAt'));
    if (at > new Date()) return formErr('Waktu pemberian tidak boleh di masa depan.');
    const lines = $$('#fLines .feed-line').map((r) => ({ feed_type_id: Number($('[data-f="type"]', r).value), quantity: Number($('[data-f="qty"]', r).value), unit: $('[data-f="unit"]', r).value }))
      .filter((l) => l.feed_type_id || l.quantity);
    if (!lines.length) return formErr('Isi minimal satu jenis pakan.');
    if (lines.some((l) => !l.feed_type_id)) return formErr('Pilih jenis pakan di setiap baris.');
    if (lines.some((l) => !(l.quantity > 0))) return formErr('Jumlah pakan harus lebih dari 0.');
    if (new Set(lines.map((l) => l.feed_type_id)).size !== lines.length) return formErr('Jenis pakan yang sama tercatat dua kali. Gabungkan jumlahnya.');
    const iso = at.toISOString();
    const dayStart = new Date(at); dayStart.setHours(0, 0, 0, 0);
    const twoHours = new Date(at.getTime() - 2 * 3600000);
    const earlier = await barnFeedings(barn.id, new Date(Math.min(dayStart, twoHours)).toISOString());
    // PK-01: jenis pakan yang sama untuk kandang ini ≤ 2 jam sebelumnya → konfirmasi.
    for (const l of lines) {
      const dup = earlier.find((f) => f.fed_at >= twoHours.toISOString() && f.fed_at <= iso && f.lines.some((x) => Number(x.feed_type_id) === l.feed_type_id));
      const name = types.find((t) => t.id === l.feed_type_id)?.name.toLowerCase();
      if (dup && !confirm(`${barn.name} sudah diberi ${name} pukul ${clock(dup.fed_at)}. Catat lagi?`)) return false;
    }
    const totalKg = lines.reduce((t, l) => t + toKg(l.quantity, l.unit), 0);
    const todayKg = totalKg + earlier.filter((f) => f.fed_at >= dayStart.toISOString()).reduce((t, f) => t + f.lines.reduce((x, l) => x + Number(l.quantity_kg), 0), 0);
    const heads = barn.population || 0;
    await submit({ entity_type: 'FEEDING', payload: { barn_id: barn.id, fed_at: iso, lines, note: val('fNote') || null }, label: `Pakan ${barn.name} · ${formatNum(totalKg, 1)} kg` }, {},
      heads ? `Tersimpan. ${barn.name} hari ini ${formatNum(todayKg / heads, 2)} kg/ekor (${heads} ekor).` : 'Pemberian pakan tersimpan.');
  });
  $('#fBarn').value = barnId ? String(barnId) : '';
  $('#fAddLine').addEventListener('click', () => $('#fLines').insertAdjacentHTML('beforeend', row()));
  $('#fLines').addEventListener('click', (e) => {
    if (e.target.closest('[data-f="remove"]') && $$('#fLines .feed-line').length > 1) e.target.closest('.feed-line').remove();
  });
  $('#fLines').addEventListener('change', (e) => {
    if (e.target.dataset.f !== 'type') return;
    const t = types.find((x) => x.id === Number(e.target.value));
    if (t) $('[data-f="unit"]', e.target.closest('.feed-line')).value = t.default_unit;
  });
}
