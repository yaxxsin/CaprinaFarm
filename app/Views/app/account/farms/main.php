<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">ACCOUNT SETTINGS</div><h2 class="heading">Peternakan &amp; Kandang</h2><div class="subheading" id="farmSub">Tambah dan ubah peternakan serta kandangnya. Tempat yang tidak dipakai dinonaktifkan, bukan dihapus.</div></div>
    <div class="page-actions">
        <a class="btn btn-soft" href="<?= base_url('account') ?>">← Akun</a>
        <button class="btn btn-primary hidden" id="btnAddFarm"><?= icon('plus') ?>Tambah peternakan</button>
    </div>
</div>
<div id="farmList"><section class="card card-pad"><div class="list-info">Memuat…</div></section></div>
<?= $this->endSection() ?>
