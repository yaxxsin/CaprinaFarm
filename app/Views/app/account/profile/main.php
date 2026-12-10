<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">ACCOUNT SETTINGS</div><h2 class="heading">Akun &amp; Profil</h2><div class="subheading">Informasi akun dan preferensi penggunaan aplikasi.</div></div>
    <div class="page-actions"><a class="btn btn-soft hidden" id="btnUsers" href="<?= base_url('account/users') ?>"><?= icon('users') ?>Kelola pengguna</a><a class="btn btn-soft hidden" id="btnFarms" href="<?= base_url('account/farms') ?>"><?= icon('barn') ?>Peternakan &amp; kandang</a></div>
</div>
<div class="profile-grid">
    <section class="card profile-card">
        <div class="profile-avatar" id="pAvatar"></div>
        <h3 style="margin:0;color:var(--green-900)" id="pName"></h3>
        <div style="font-size:12px;color:var(--muted);margin:4px 0 14px" id="pEmail"></div>
        <span class="status success" id="pRole"></span>
        <div style="margin-top:20px;text-align:left;border-top:1px solid var(--border);padding-top:14px">
            <div class="summary-label">Akses peternakan</div><strong style="font-size:13px" id="pScope"></strong>
        </div>
    </section>
    <div class="profile-stack">
        <section class="card card-pad">
            <div class="card-head"><h3 class="card-title">Informasi akun</h3></div>
            <div class="profile-detail" id="pDetail"></div>
        </section>
        <section class="card card-pad">
            <div class="card-head"><h3 class="card-title">Ganti kata sandi</h3></div>
            <form id="pwForm" class="form-grid" novalidate>
                <div class="form-group full"><label for="pwOld">Kata sandi sekarang</label><input class="form-control" id="pwOld" type="password" autocomplete="current-password" required></div>
                <div class="form-group"><label for="pwNew">Kata sandi baru (minimal 8 karakter)</label><input class="form-control" id="pwNew" type="password" autocomplete="new-password" minlength="8" required></div>
                <div class="form-group"><label for="pwNew2">Ulangi kata sandi baru</label><input class="form-control" id="pwNew2" type="password" autocomplete="new-password" required></div>
                <p class="form-error full" id="pwError" role="alert"></p>
                <div class="form-group full"><button class="btn btn-primary" id="pwSubmit">Simpan kata sandi</button></div>
            </form>
        </section>
        <section class="card card-pad">
            <div class="card-head"><h3 class="card-title">Aplikasi</h3></div>
            <div class="setting-row"><div><strong>Mode gelap</strong><span>Lebih nyaman di kandang yang gelap atau malam hari.</span></div><button class="btn btn-soft" type="button" id="btnTheme"></button></div>
            <div class="setting-row" id="installRow"><div><strong>Pasang Caprina di HP</strong><span id="installText">Buka dari ikon di layar utama, layar penuh, tetap jalan tanpa sinyal.</span></div><button class="btn btn-primary hidden" type="button" id="btnInstall">Pasang</button></div>
            <div class="setting-row"><div><strong>Keluar</strong><span>Data yang belum terkirim harus disinkronkan dulu.</span></div><button class="btn btn-soft" type="button" id="btnLogout">Keluar</button></div>
        </section>
    </div>
</div>
<?= $this->endSection() ?>
