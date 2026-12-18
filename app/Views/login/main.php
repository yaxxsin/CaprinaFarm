<!DOCTYPE html>
<html lang="id">
<head>
    <?= view('app/_partials/head') ?>
</head>
<body>
    <div class="login-wrap">
        <div class="card login-card">
            <div class="brand">
                <img class="brand-mark" src="<?= asset('images/logo-96.png') ?>" alt="Logo Caprina" width="45" height="45">
                <div><div class="brand-name">Caprina</div><div class="brand-sub">Smart Sheep Farming</div></div>
            </div>

            <!-- S01 Login -->
            <form id="stepLogin" novalidate>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input class="form-control" id="email" type="email" autocomplete="username" required>
                </div>
                <div class="form-group">
                    <label for="password">Kata sandi</label>
                    <input class="form-control" id="password" type="password" autocomplete="current-password" required>
                </div>
                <p class="form-error" role="alert"></p>
                <button class="btn btn-primary" type="submit">Masuk</button>
            </form>

            <!-- Ganti kata sandi sementara (login pertama, UF-16) -->
            <form id="stepPassword" class="hidden" novalidate>
                <p class="login-note">Ini login pertama Anda. Ganti kata sandi sementara sebelum melanjutkan.</p>
                <div class="form-group">
                    <label for="newPassword">Kata sandi baru (minimal 8 karakter)</label>
                    <input class="form-control" id="newPassword" type="password" autocomplete="new-password" minlength="8" required>
                </div>
                <div class="form-group">
                    <label for="newPassword2">Ulangi kata sandi baru</label>
                    <input class="form-control" id="newPassword2" type="password" autocomplete="new-password" required>
                </div>
                <p class="form-error" role="alert"></p>
                <button class="btn btn-primary" type="submit">Simpan kata sandi</button>
            </form>

            <!-- S02 Pilih peternakan -->
            <div id="stepFarm" class="hidden">
                <p class="login-note">Pilih peternakan yang ingin dibuka. Bisa diganti nanti dari header.</p>
                <div class="farm-choices" id="farmChoices"></div>
            </div>

            <!-- Unduh data offline -->
            <div id="stepPrepare" class="hidden">
                <p class="login-note" id="prepareText">Menyiapkan data agar bisa dipakai tanpa sinyal…</p>
            </div>
        </div>
    </div>
    <div class="toast" id="toast" role="status"></div>
    <?= view($includeJs) ?>
</body>
</html>
