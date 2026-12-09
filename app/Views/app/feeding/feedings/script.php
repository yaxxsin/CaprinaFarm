<script type="module" <?= csp_script_nonce() ?>>
// S12 Daftar pakan (PK-01–PK-03). Riwayat butuh sinyal; catatan baru masuk antrian dan tetap bisa dibuat tanpa sinyal.
import { session, farmId } from '<?= asset('js/core/shell.js') ?>';
import { $, esc, toast, closeModal } from '<?= asset('js/core/ui.js') ?>';
import { api, qs } from '<?= asset('js/core/api.js') ?>';
import { master, enqueue, listQueue, S } from '<?= asset('js/core/sync.js') ?>';
import { formatNum, formatDate } from '<?= asset('js/core/format.js') ?>';
import { feedForm } from '<?= asset('js/core/animal-forms.js') ?>';

const PER_PAGE = 20;
const SAVED_OFFLINE_MSG = 'Tersimpan di HP. Akan dikirim otomatis saat ada sinyal.';
let page = 1;
let barns = [];
const time = (iso) => `${formatDate(iso)} ${new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}`;
const farmBarns = () => barns.filter((b) => !farmId() || String(b.farm_id) === farmId());

let seq = 0;
async function load() {
  const mine = ++seq;
  try {
    const { items, total } = (await api('GET', '/feedings' + qs({ farm_id: farmId(), barn_id: $('#barn_id').value, page, per_page: PER_PAGE }))).data;
    if (mine !== seq) return;
    const pages = Math.max(1, Math.ceil(total / PER_PAGE));
    $('#listInfo').textContent = `${formatNum(total)} catatan`;
    $('#pageInfo').textContent = `Halaman ${page} dari ${pages}`;
    $('#prevPage').disabled = page <= 1;
    $('#nextPage').disabled = page >= pages;
    $('#feedRows').innerHTML = items.length ? items.map((f) => `<tr><td>${time(f.fed_at)}</td><td class="strong-cell">${esc(f.barn_name)}</td>
      <td>${f.lines.map((l) => `${esc(l.name)} ${formatNum(l.quantity, 1)} ${l.unit.toLowerCase()}`).join('<br>')}</td>
      <td>${formatNum(f.total_kg, 1)} kg</td><td>${formatNum(f.kg_per_head, 2)} kg · ${f.heads_count} ekor</td><td class="muted-cell">${esc(f.by)}</td></tr>`).join('')
      : '<tr><td colspan="6" class="muted-cell">Belum ada catatan pemberian pakan.</td></tr>';
  } catch (e) {
    if (mine !== seq) return;
    if (e.code !== 0) return toast(e.message);
    $('#listInfo').textContent = 'Tanpa sinyal · riwayat pakan tampil saat ada sinyal. Pencatatan tetap bisa dilakukan.';
    $('#feedRows').innerHTML = '';
    $('#pageInfo').textContent = '';
  }
}

async function showPending() {
  const n = (await listQueue()).filter((i) => i.entity_type === 'FEEDING' && [S.WAIT, S.SENDING, S.FAILED].includes(i.status)).length;
  $('#pendingNote').textContent = `${n} catatan pakan tersimpan di HP dan menunggu sinkron · lihat Antrian sinkron`;
  $('#pendingNote').classList.toggle('hidden', !n);
}

async function fillBarns() {
  barns = await master('barns');
  const keep = $('#barn_id').value;
  $('#barn_id').innerHTML = '<option value="">Semua kandang</option>' + farmBarns().map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join('');
  $('#barn_id').value = [...$('#barn_id').options].some((o) => o.value === keep) ? keep : '';
}

async function submit(entry, _changes, okMsg) {
  await enqueue(entry);
  closeModal();
  toast(navigator.onLine ? okMsg : SAVED_OFFLINE_MSG);
  showPending();
}

$('#btnFeed').classList.toggle('hidden', session.user.role === 'VET');
$('#btnFeed').addEventListener('click', async () => feedForm({ barns: farmBarns(), feedTypes: await master('feed-types'), barnId: $('#barn_id').value }, submit));
$('#barn_id').addEventListener('change', () => { page = 1; load(); });
$('#prevPage').addEventListener('click', () => { page--; load(); });
$('#nextPage').addEventListener('click', () => { page++; load(); });
addEventListener('caprina:farmchange', async () => { await fillBarns(); page = 1; load(); });
addEventListener('caprina:queue', () => { showPending(); load(); });
await fillBarns();
load();
showPending();
</script>
