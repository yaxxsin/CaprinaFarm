<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">OPERASIONAL</div><h2 class="heading">Pemberian Pakan</h2><div class="subheading">Riwayat pemberian pakan per kandang dan konsumsi per ekor.</div></div>
    <div class="page-actions"><button class="btn btn-primary hidden" id="btnFeed"><?= icon('plus') ?>Catat pemberian</button></div>
</div>
<a class="pending-note hidden" id="pendingNote" href="<?= base_url('sync-queue') ?>"></a>
<section class="card card-pad">
    <div class="toolbar"><select class="field" id="barn_id" aria-label="Kandang"><option value="">Semua kandang</option></select></div>
    <div class="list-info" id="listInfo">Memuat…</div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Waktu</th><th>Kandang</th><th>Pakan</th><th>Total</th><th>Per ekor</th><th>Dicatat oleh</th></tr></thead>
            <tbody id="feedRows"></tbody>
        </table>
    </div>
    <div class="table-foot"><span id="pageInfo"></span><div class="pagination"><button type="button" id="prevPage" aria-label="Halaman sebelumnya">‹</button><button type="button" id="nextPage" aria-label="Halaman berikutnya">›</button></div></div>
</section>
<?= $this->endSection() ?>
