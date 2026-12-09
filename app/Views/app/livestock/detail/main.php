<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">MANAJEMEN TERNAK</div><h2 class="heading">Detail Ternak</h2><div class="subheading" id="detailSub">Memuat…</div></div>
    <div class="page-actions">
        <a class="btn" href="<?= base_url('livestock') ?>"><?= icon('arrow') ?>Data ternak</a>
        <div class="more-wrap">
            <button class="btn" type="button" id="moreBtn" aria-haspopup="menu" aria-expanded="false">⋯ Lainnya</button>
            <div class="more-menu" id="moreMenu" role="menu"></div>
        </div>
    </div>
</div>
<div id="detail"></div>
<input class="hidden" id="photoInput" type="file" accept="image/*" capture="environment">
<?= $this->endSection() ?>
