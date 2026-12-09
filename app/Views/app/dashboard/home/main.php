<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">CAPRINA OVERVIEW</div><h2 class="heading">Ringkasan Peternakan</h2><div class="subheading" id="dashSub">KPI, tren populasi, peringatan dini, dan aktivitas terbaru.</div></div>
    <div class="page-actions"><a class="btn btn-primary hidden" id="btnRegister" href="<?= base_url('livestock/register') ?>"><?= icon('plus') ?>Tambah ternak</a></div>
</div>
<div id="dash"><section class="card card-pad"><p class="muted-cell">Memuat…</p></section></div>
<?= $this->endSection() ?>
