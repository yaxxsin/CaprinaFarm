<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div>
        <div class="eyebrow">SINKRONISASI</div>
        <h2 class="heading">Antrian Sinkron</h2>
        <div class="subheading" id="syncInfo">Data yang disimpan di HP dan status pengirimannya ke server.</div>
    </div>
    <div class="page-actions">
        <button class="btn" id="btnRefresh"><?= icon('download') ?>Perbarui data offline</button>
        <button class="btn btn-primary" id="btnSync"><?= icon('arrow') ?>Sinkron sekarang</button>
    </div>
</div>
<div class="summary-grid">
    <div class="summary-box"><div class="summary-label">Menunggu</div><div class="summary-value" id="cWait">0</div><div class="summary-caption">Belum terkirim</div></div>
    <div class="summary-box"><div class="summary-label">Gagal</div><div class="summary-value" id="cFailed">0</div><div class="summary-caption">Perlu diperbaiki</div></div>
    <div class="summary-box"><div class="summary-label">Data offline</div><div class="summary-value" id="cAnimals">0</div><div class="summary-caption" id="cAnimalsAt">ekor ternak di HP</div></div>
</div>
<section class="card card-pad">
    <div class="card-head"><h3 class="card-title">Riwayat antrian</h3><span class="card-meta">Terkirim disimpan 30 hari</span></div>
    <div class="queue-list" id="queueList"></div>
</section>
<?= $this->endSection() ?>
