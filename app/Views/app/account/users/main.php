<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">ACCOUNT SETTINGS</div><h2 class="heading">Pengguna</h2><div class="subheading">Tambah pengguna, atur peran dan akses peternakan, atau nonaktifkan akun.</div></div>
    <div class="page-actions">
        <a class="btn btn-soft" href="<?= base_url('account') ?>">← Akun</a>
        <button class="btn btn-primary" id="btnAdd"><?= icon('plus') ?>Tambah pengguna</button>
    </div>
</div>
<section class="card card-pad">
    <div class="list-info" id="listInfo">Memuat…</div>
    <div class="table-wrap"><table>
        <thead><tr><th>Nama</th><th>Email / HP</th><th>Peran</th><th>Peternakan</th><th>Status</th><th></th></tr></thead>
        <tbody id="userRows"></tbody>
    </table></div>
</section>
<?= $this->endSection() ?>
