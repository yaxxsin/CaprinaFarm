<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">LAPORAN</div><h2 class="heading">Pusat Laporan</h2><div class="subheading">Buat laporan populasi, pertumbuhan, kesehatan, dan pakan dalam PDF atau Excel.</div></div>
    <div class="page-actions"></div>
</div>
<section class="card card-pad">
    <form id="reportForm" class="form-grid" novalidate>
        <div class="form-group"><label for="rType">Jenis laporan</label><select class="form-control" id="rType"></select></div>
        <div class="form-group"><label for="rFarm">Peternakan</label><select class="form-control" id="rFarm"></select></div>
        <div class="form-group full"><label>Periode</label>
            <div class="chip-group" id="rQuick">
                <label class="chip"><input type="radio" name="rQuick" value="this" checked>Bulan ini</label>
                <label class="chip"><input type="radio" name="rQuick" value="last">Bulan lalu</label>
                <label class="chip"><input type="radio" name="rQuick" value="3">3 bulan</label>
                <label class="chip"><input type="radio" name="rQuick" value="6">6 bulan</label>
            </div>
        </div>
        <div class="form-group"><label for="rFrom">Dari tanggal</label><input class="form-control" id="rFrom" type="date" required></div>
        <div class="form-group"><label for="rTo">Sampai tanggal</label><input class="form-control" id="rTo" type="date" required></div>
        <div class="form-group full"><label>Format</label>
            <div class="chip-group">
                <label class="chip"><input type="radio" name="rFormat" value="PDF" checked>PDF</label>
                <label class="chip"><input type="radio" name="rFormat" value="XLSX">Excel (XLSX)</label>
            </div>
        </div>
        <p class="form-error full" id="formError" role="alert"></p>
        <div class="form-group full"><button class="btn btn-primary" id="rSubmit"><?= icon('download') ?>Buat laporan</button></div>
    </form>
</section>
<section class="card card-pad" style="margin-top:22px">
    <div class="card-head"><div><h3 class="card-title">Laporan terakhir</h3><div class="card-meta" style="margin-top:4px">10 laporan terakhir yang Anda buat</div></div></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Laporan</th><th>Periode</th><th>Peternakan</th><th>Dibuat</th><th>Format</th><th></th></tr></thead>
        <tbody id="reportRows"><tr><td colspan="6" class="muted-cell">Memuat…</td></tr></tbody>
    </table></div>
</section>
<?= $this->endSection() ?>
