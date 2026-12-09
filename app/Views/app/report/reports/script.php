<script type="module" <?= csp_script_nonce() ?>>
// S14 Laporan (UF-15, LP-01–LP-04). Dibuat di server; butuh koneksi. Dokter hewan hanya laporan Kesehatan.
import { session, farmId } from '<?= asset('js/core/shell.js') ?>';
import { $, esc, toast } from '<?= asset('js/core/ui.js') ?>';
import { api } from '<?= asset('js/core/api.js') ?>';
import { formatDate, addDays } from '<?= asset('js/core/format.js') ?>';

const TYPES = [['POPULASI', 'Populasi'], ['BOBOT', 'Pertumbuhan bobot'], ['KESEHATAN', 'Kesehatan dan vaksinasi'], ['PAKAN', 'Pakan']];
const OFFLINE = 'Laporan butuh koneksi internet.';
const u = session.user;
const iso = (d) => d.toISOString().slice(0, 10);
const todayIso = () => iso(new Date());
const monthStart = (back) => { const d = new Date(); d.setUTCDate(1); d.setUTCMonth(d.getUTCMonth() - back); return iso(d); };

// Pilihan cepat periode → tanggal dari/sampai.
function quick(v) {
  const range = { this: [monthStart(0), todayIso()], last: [monthStart(1), addDays(monthStart(0), -1)], 3: [monthStart(2), todayIso()], 6: [monthStart(5), todayIso()] }[v];
  [$('#rFrom').value, $('#rTo').value] = range;
}

function online() {
  $('#rSubmit').disabled = !navigator.onLine;
  if (!navigator.onLine) $('#formError').textContent = OFFLINE;
  else if ($('#formError').textContent === OFFLINE) $('#formError').textContent = '';
}

async function download(id) {
  try {
    const { url, filename } = (await api('GET', `/reports/${id}/download`)).data;
    const a = Object.assign(document.createElement('a'), { href: url, download: filename, target: '_blank', rel: 'noopener' });
    document.body.append(a); a.click(); a.remove();
  } catch (e) { toast(e.code === 0 ? OFFLINE : e.message); }
}

async function loadList() {
  try {
    const rows = (await api('GET', '/reports')).data;
    $('#reportRows').innerHTML = rows.length ? rows.map((r) => `<tr><td class="strong-cell">${esc(r.title)}</td><td>${formatDate(r.date_from)} – ${formatDate(r.date_to)}</td>
      <td>${esc(r.farm_name)}</td><td>${formatDate(r.created_at)}</td><td>${r.format === 'XLSX' ? 'Excel' : 'PDF'}</td>
      <td><button class="btn btn-soft" type="button" data-dl="${r.id}">Unduh</button></td></tr>`).join('')
      : '<tr><td colspan="6" class="muted-cell">Belum ada laporan.</td></tr>';
  } catch (e) {
    $('#reportRows').innerHTML = `<tr><td colspan="6" class="muted-cell">${e.code === 0 ? 'Daftar laporan tampil saat ada sinyal.' : esc(e.message)}</td></tr>`;
  }
}

$('#rType').innerHTML = TYPES.filter(([k]) => u.role !== 'VET' || k === 'KESEHATAN').map(([k, l]) => `<option value="${k}">${l}</option>`).join('');
$('#rFarm').innerHTML = (u.role === 'OWNER' ? '<option value="">Semua Peternakan</option>' : '') + u.farms.map((f) => `<option value="${f.id}">${esc(f.name)}</option>`).join('');
$('#rFarm').value = farmId() || $('#rFarm').options[0].value;
$('#rFrom').max = $('#rTo').max = todayIso();
quick('this');
$('#rQuick').addEventListener('change', (e) => quick(e.target.value));
[$('#rFrom'), $('#rTo')].forEach((el) => el.addEventListener('input', () => { const c = $('input[name="rQuick"]:checked'); if (c) c.checked = false; }));
$('#reportRows').addEventListener('click', (e) => { const b = e.target.closest('[data-dl]'); if (b) download(b.dataset.dl); });

$('#reportForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const from = $('#rFrom').value, to = $('#rTo').value;
  if (!from || !to || from > to) return ($('#formError').textContent = 'Tanggal awal harus sebelum tanggal akhir.');
  if (to > todayIso()) return ($('#formError').textContent = 'Tanggal akhir tidak boleh di masa depan.');
  $('#formError').textContent = '';
  const btn = $('#rSubmit');
  btn.disabled = true;
  btn.lastChild.textContent = 'Membuat laporan…';
  try {
    const r = (await api('POST', '/reports', { type: $('#rType').value, farm_id: $('#rFarm').value, date_from: from, date_to: to, format: $('input[name="rFormat"]:checked').value })).data;
    toast(`${r.title} selesai (${r.rows} baris). Mengunduh…`);
    await loadList();
    download(r.id);
  } catch (err) {
    $('#formError').textContent = err.code === 0 ? OFFLINE : err.message;
  } finally {
    btn.lastChild.textContent = 'Buat laporan';
    online();
  }
});
addEventListener('online', () => { online(); loadList(); });
addEventListener('offline', online);
online();
loadList();
</script>
