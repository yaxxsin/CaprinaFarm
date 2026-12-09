<script type="module" <?= csp_script_nonce() ?>>
// S15 Antrian sinkron (UF-13): daftar transaksi di HP, kirim manual, kirim ulang atau buang yang Gagal.
import { session } from '<?= asset('js/core/shell.js') ?>';
import { $, esc, icon, status, toast } from '<?= asset('js/core/ui.js') ?>';
import { formatDate, formatNum } from '<?= asset('js/core/format.js') ?>';
import * as sync from '<?= asset('js/core/sync.js') ?>';
import * as db from '<?= asset('js/core/db.js') ?>';

const LABEL = { MENUNGGU: 'Menunggu', MENGIRIM: 'Mengirim', TERKIRIM: 'Terkirim', GAGAL: 'Gagal', DIBATALKAN: 'Dibatalkan' };
const when = (iso) => `${formatDate(iso)} · ${new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}`;

async function render() {
  const items = await sync.listQueue();
  $('#cWait').textContent = items.filter((i) => ['MENUNGGU', 'MENGIRIM'].includes(i.status)).length;
  $('#cFailed').textContent = items.filter((i) => i.status === 'GAGAL').length;
  $('#cAnimals').textContent = formatNum((await db.getAll('animals')).length);
  const cachedAt = await db.getMeta('cacheRefreshedAt');
  $('#cAnimalsAt').textContent = cachedAt ? `ekor · diperbarui ${when(cachedAt)}` : 'ekor · belum diunduh';
  const lastSync = await db.getMeta('lastSyncAt');
  $('#syncInfo').textContent = (navigator.onLine ? 'Online' : 'Tanpa sinyal — data dikirim otomatis saat sinyal kembali') + (lastSync ? ` · sinkron terakhir ${when(lastSync)}` : '');
  $('#btnSync').disabled = !navigator.onLine;
  $('#btnRefresh').disabled = !navigator.onLine;
  $('#queueList').innerHTML = items.length
    ? items.map((i) => `
      <div class="queue-item">
        <div class="activity-icon">${icon(i.status === 'TERKIRIM' ? 'check' : 'clock')}</div>
        <div class="queue-main">
          <div class="queue-title">${esc(i.label)}</div>
          <div class="queue-meta">${when(i.created_at)}${i.attempts ? ` · ${i.attempts}× dikirim` : ''}</div>
          ${i.error ? `<div class="queue-error">${esc(i.error)}</div>` : ''}
          ${i.status === 'GAGAL' ? `<div class="queue-actions">
            <button class="btn btn-soft" data-retry="${i.client_ref_id}">Kirim ulang</button>
            <button class="btn btn-danger" data-discard="${i.client_ref_id}">${icon('trash')}Buang</button></div>` : ''}
        </div>
        ${status(LABEL[i.status], sync.STATUS_KIND[i.status])}
      </div>`).join('')
    : `<div class="empty-state">${icon('check')}<h3>Antrian kosong</h3><p>Semua data sudah terkirim ke server.</p></div>`;
}

if (session) {
  render();
  addEventListener('caprina:queue', render);
  addEventListener('online', render);
  addEventListener('offline', render);

  $('#btnSync').addEventListener('click', async () => {
    const r = await sync.syncNow();
    if (r.error) toast(r.error);
    else toast(r.failed ? `${r.failed} data gagal dikirim. Perbaiki di bawah.` : `${r.sent} data terkirim.`);
  });
  $('#btnRefresh').addEventListener('click', async (e) => {
    e.currentTarget.disabled = true;
    try { toast(`${formatNum(await sync.refreshCache())} data ternak diperbarui.`); } catch (ex) { toast(ex.message); }
    render();
  });
  // shortcut: "Perbaiki data" membuka form asal; dibuat bersama form di Fase 2–4. Sekarang hanya kirim ulang / buang.
  $('#queueList').addEventListener('click', async (e) => {
    const retry = e.target.closest('[data-retry]')?.dataset.retry;
    const discard = e.target.closest('[data-discard]')?.dataset.discard;
    if (retry) sync.retry(retry);
    if (discard && confirm('Buang data ini? Data tidak akan dikirim ke server.')) sync.discard(discard);
  });
}
</script>
