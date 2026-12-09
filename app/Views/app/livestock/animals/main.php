<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">MANAJEMEN TERNAK</div><h2 class="heading">Data Ternak</h2><div class="subheading">Daftar kambing per ekor dengan filter dan pencarian eartag.</div></div>
    <div class="page-actions">
        <button class="btn btn-soft" data-action="scan"><?= icon('scan') ?>Scan Eartag</button>
        <a class="btn btn-primary hidden" id="btnRegister" href="<?= base_url('livestock/register') ?>"><?= icon('plus') ?>Registrasi ternak</a>
    </div>
</div>
<a class="pending-note hidden" id="pendingNote" href="<?= base_url('sync-queue') ?>"></a>
<section class="card card-pad">
    <form class="toolbar" id="filters" autocomplete="off">
        <input class="field search-field" id="q" type="search" placeholder="Cari ID eartag atau nama" aria-label="Cari ID eartag atau nama">
        <select class="field" id="barn_id" aria-label="Kandang"><option value="">Semua kandang</option></select>
        <select class="field" id="breed_id" aria-label="Ras"><option value="">Semua ras</option></select>
        <select class="field" id="sex" aria-label="Kelamin"><option value="">Semua kelamin</option><option value="JANTAN">Jantan</option><option value="BETINA">Betina</option></select>
        <select class="field" id="category" aria-label="Kategori"><option value="">Semua kategori</option><option value="INDUKAN">Indukan</option><option value="BAKALAN">Bakalan</option><option value="PEMBESARAN">Pembesaran</option><option value="PEJANTAN">Pejantan</option><option value="SIAP_JUAL">Siap jual</option></select>
        <select class="field" id="health_status" aria-label="Kesehatan"><option value="">Semua kesehatan</option><option value="SEHAT">Sehat</option><option value="MONITORING">Monitoring</option><option value="PERAWATAN">Perawatan</option><option value="KARANTINA">Karantina</option></select>
        <select class="field" id="life_status" aria-label="Status"><option value="AKTIF">Aktif</option><option value="">Semua status</option><option value="TERJUAL">Terjual</option><option value="MATI">Mati</option><option value="AFKIR">Afkir</option></select>
        <select class="field" id="alert" aria-label="Peringatan"><option value="">Semua peringatan</option><option value="case">Kasus kesehatan terbuka</option><option value="vaccine">Vaksin jatuh tempo</option><option value="weigh">Perlu ditimbang</option></select>
    </form>
    <div class="list-info" id="listInfo">Memuat…</div>
    <div class="table-wrap animal-table">
        <table>
            <thead><tr><th>Eartag / Nama</th><th>Ras</th><th>Kelamin · Umur</th><th>Kandang</th><th>Bobot</th><th>Kesehatan</th><th>Status</th></tr></thead>
            <tbody id="animalRows"></tbody>
        </table>
    </div>
    <div class="animal-cards" id="animalCards"></div>
    <div class="table-foot"><span id="pageInfo"></span><div class="pagination"><button type="button" id="prevPage" aria-label="Halaman sebelumnya">‹</button><button type="button" id="nextPage" aria-label="Halaman berikutnya">›</button></div></div>
</section>
<?= $this->endSection() ?>
