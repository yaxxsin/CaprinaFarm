<script type="module" <?= csp_script_nonce() ?>>
// S05 Daftar ternak (DT-01). Online: filter + paginasi di server. Tanpa sinyal: filter yang sama atas data HP.
import { session, farmId } from '<?= asset('js/core/shell.js') ?>';
import { $, $$, esc, base, status, toast, icon } from '<?= asset('js/core/ui.js') ?>';
import { api, qs } from '<?= asset('js/core/api.js') ?>';
import * as db from '<?= asset('js/core/db.js') ?>';
import { master, listQueue, S } from '<?= asset('js/core/sync.js') ?>';
import { formatNum, formatDate, ageLabel, enumLabel, healthKind, alertKinds } from '<?= asset('js/core/format.js') ?>';

const PER_PAGE = 20;
const FILTERS = ['barn_id', 'breed_id', 'sex', 'category', 'health_status', 'life_status', 'alert'];
const LIFE_KIND = { AKTIF: 'success', TERJUAL: 'info', MATI: 'danger', AFKIR: 'warning' };
let page = 1;
let barns = [];
let breeds = [];
let farms = [];
const todayIso = () => new Date().toISOString();

const params = () => Object.fromEntries([['farm_id', farmId()], ['q', $('#q').value.trim()], ...FILTERS.map((k) => [k, $('#' + k).value])]);

function localPage(all, p) {
  const q = p.q.toLowerCase();
  const rows = all.filter((a) => (!p.farm_id || String(a.farm_id) === p.farm_id) &&
    FILTERS.every((k) => !p[k] || (k === 'alert' ? alertKinds(a, farms.find((f) => f.id === a.farm_id), todayIso()).includes(p[k]) : String(a[k]) === p[k])) &&
    (!q || a.tag_code.toLowerCase().includes(q) || (a.name || '').toLowerCase().includes(q))).sort((a, b) => b.id - a.id);
  return { items: rows.slice((page - 1) * PER_PAGE, page * PER_PAGE), page, per_page: PER_PAGE, total: rows.length };
}

const barnName = (id) => barns.find((b) => b.id === id)?.name || '—';
const breedName = (id) => breeds.find((b) => b.id === id)?.name || '—';
const href = (a) => `${base}/livestock/detail?id=${a.id}`;

function render({ items, total }, offline, refreshedAt) {
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  $('#listInfo').textContent = offline
    ? `Tanpa sinyal · data HP${refreshedAt ? ` diperbarui ${formatDate(refreshedAt)}` : ''} · ${formatNum(total)} ekor`
    : `${formatNum(total)} ekor`;
  $('#pageInfo').textContent = `Halaman ${page} dari ${pages}`;
  $('#prevPage').disabled = page <= 1;
  $('#nextPage').disabled = page >= pages;
  if (!items.length) {
    $('#animalRows').innerHTML = '<tr><td colspan="7" class="muted-cell">Tidak ada ternak yang cocok dengan filter.</td></tr>';
    $('#animalCards').innerHTML = '<p class="muted-cell" style="font-size:12px">Tidak ada ternak yang cocok dengan filter.</p>';
    return;
  }
  const life = (a) => status(enumLabel(a.life_status), LIFE_KIND[a.life_status]);
  const health = (a) => status(enumLabel(a.health_status), healthKind(a.health_status));
  $('#animalRows').innerHTML = items.map((a) => `<tr class="row-link" data-href="${href(a)}">
    <td><a class="strong-cell" href="${href(a)}">${esc(a.tag_code)}</a><div class="muted-cell">${esc(a.name || '—')}</div></td>
    <td>${esc(breedName(a.breed_id))}</td><td>${enumLabel(a.sex)} · ${ageLabel(a.birth_date)}</td><td>${esc(barnName(a.barn_id))}</td>
    <td>${formatNum(a.last_weight_kg, 1)} kg</td><td>${health(a)}</td><td>${life(a)}</td></tr>`).join('');
  $('#animalCards').innerHTML = items.map((a) => `<a class="animal-card" href="${href(a)}">
    <div class="animal-card-icon">${icon('goat')}</div>
    <div class="animal-card-main"><strong>${esc(a.tag_code)}</strong>${a.name ? ` · ${esc(a.name)}` : ''}
      <div class="queue-meta">${esc(breedName(a.breed_id))} · ${enumLabel(a.sex)} · ${ageLabel(a.birth_date)} · ${esc(barnName(a.barn_id))}</div>
      <div class="animal-card-tags">${health(a)}${a.life_status !== 'AKTIF' ? life(a) : ''}</div></div>
    <div class="animal-card-weight">${formatNum(a.last_weight_kg, 1)}<span>kg</span></div></a>`).join('');
}

let seq = 0; // hanya hasil permintaan terakhir yang ditampilkan (ketikan cepat / ganti filter beruntun)
async function load() {
  const p = params();
  const mine = ++seq;
  let args;
  try {
    args = [(await api('GET', '/animals' + qs({ ...p, page, per_page: PER_PAGE }))).data, false];
  } catch (e) {
    if (e.code !== 0) return mine === seq && toast(e.message);
    args = [localPage(await db.getAll('animals'), p), true, await db.getMeta('cacheRefreshedAt')];
  }
  if (mine === seq) render(...args);
}

async function fillOptions() {
  [barns, breeds, farms] = [await master('barns'), await master('breeds'), await master('farms')];
  const keep = $('#barn_id').value;
  $('#barn_id').innerHTML = '<option value="">Semua kandang</option>' +
    barns.filter((b) => !farmId() || String(b.farm_id) === farmId()).map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join('');
  $('#barn_id').value = [...$('#barn_id').options].some((o) => o.value === keep) ? keep : '';
  if ($('#breed_id').options.length < 2) $('#breed_id').innerHTML += breeds.map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join('');
}

async function showPending() {
  const n = (await listQueue()).filter((i) => i.entity_type === 'ANIMAL' && [S.WAIT, S.SENDING, S.FAILED].includes(i.status)).length;
  $('#pendingNote').textContent = `${n} ternak baru tersimpan di HP dan menunggu sinkron · lihat Antrian sinkron`;
  $('#pendingNote').classList.toggle('hidden', !n);
}

const reload = () => { page = 1; load(); };
let typing;
$('#q').addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(reload, 300); });
$('#filters').addEventListener('submit', (e) => { e.preventDefault(); reload(); });
FILTERS.forEach((k) => $('#' + k).addEventListener('change', reload));
$('#prevPage').addEventListener('click', () => { page--; load(); });
$('#nextPage').addEventListener('click', () => { page++; load(); });
$('#animalRows').addEventListener('click', (e) => { const tr = e.target.closest('tr[data-href]'); if (tr && !e.target.closest('a')) location.href = tr.dataset.href; });
addEventListener('caprina:farmchange', async () => { await fillOptions(); reload(); });
addEventListener('caprina:queue', () => { showPending(); });

$('#btnRegister').classList.toggle('hidden', session.user.role === 'VET');
await fillOptions();
// Tautan dari Beranda/notifikasi: ?alert=vaccine, ?health_status=MONITORING, ?category=…
for (const [k, v] of new URLSearchParams(location.search)) if (FILTERS.includes(k)) $('#' + k).value = v;
load();
showPending();
</script>
