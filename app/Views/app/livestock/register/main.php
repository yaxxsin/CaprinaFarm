<?= $this->extend('app/_partials/home') ?>
<?= $this->section('content') ?>
<div class="page-intro">
    <div><div class="eyebrow">MANAJEMEN TERNAK</div><h2 class="heading">Registrasi Ternak</h2><div class="subheading">Timbang, isi data, foto, lalu pasang dan scan eartag.</div></div>
    <div class="page-actions"><a class="btn" href="<?= base_url('livestock') ?>"><?= icon('arrow') ?>Data ternak</a></div>
</div>
<section class="card card-pad wizard" id="wizard">
    <ol class="wizard-steps" id="wizardSteps"><li>Bobot</li><li>Data</li><li>Foto</li><li>Eartag</li><li>Simpan</li></ol>

    <form class="wizard-step" data-step="1" novalidate>
        <div class="form-group"><label for="weight">Bobot awal (kg)</label><input class="form-control big-input" id="weight" type="number" inputmode="decimal" step="0.1" min="0.1" max="150" placeholder="0,0" required></div>
        <p class="login-note">Bobot ini otomatis menjadi catatan penimbangan pertama.</p>
    </form>

    <form class="wizard-step hidden" data-step="2" novalidate>
        <div class="form-grid">
            <div class="form-group"><label for="name">Nama (opsional)</label><input class="form-control" id="name" maxlength="60"></div>
            <div class="form-group"><label for="breed">Ras</label><select class="form-control" id="breed" required></select></div>
            <div class="form-group"><label for="sex">Kelamin</label><select class="form-control" id="sex" required><option value="">Pilih</option><option value="BETINA">Betina</option><option value="JANTAN">Jantan</option></select></div>
            <div class="form-group"><label for="category">Kategori</label><select class="form-control" id="category" required><option value="">Pilih</option><option value="INDUKAN">Indukan</option><option value="BAKALAN">Bakalan</option><option value="PEMBESARAN">Pembesaran</option><option value="PEJANTAN">Pejantan</option><option value="SIAP_JUAL">Siap jual</option></select></div>
            <div class="form-group" id="birthDateGroup"><label for="birthDate">Tanggal lahir</label><input class="form-control" id="birthDate" type="date"></div>
            <div class="form-group hidden" id="ageGroup"><label for="ageMonths">Perkiraan umur (bulan)</label><input class="form-control" id="ageMonths" type="number" inputmode="numeric" min="0" max="240"></div>
            <div class="form-group check-group"><label><input type="checkbox" id="birthUnknown"> Tanggal lahir tidak diketahui</label></div>
            <div class="form-group"><label for="farm">Peternakan</label><select class="form-control" id="farm" required></select></div>
            <div class="form-group"><label for="barn">Kandang</label><select class="form-control" id="barn" required></select><div class="field-note" id="barnNote"></div></div>
            <div class="form-group"><label for="origin">Asal ternak</label><select class="form-control" id="origin"><option value="INTERNAL">Lahir di peternakan</option><option value="BELI">Beli</option><option value="HIBAH">Hibah</option><option value="LAINNYA">Lainnya</option></select></div>
            <div class="form-group hidden" id="originNoteGroup"><label for="originNote">Keterangan asal</label><input class="form-control" id="originNote" maxlength="120" placeholder="Mis. dibeli dari pasar hewan …"></div>
            <div class="form-group"><label for="nationalTag">No. eartag pemerintah (opsional)</label><input class="form-control" id="nationalTag" maxlength="40"></div>
        </div>
    </form>

    <form class="wizard-step hidden" data-step="3" novalidate>
        <div class="photo-pick">
            <div class="goat-photo photo-preview" id="photoPreview"><?= icon('goat') ?></div>
            <div>
                <label class="btn btn-soft" for="photoInput"><?= icon('plus') ?>Ambil / pilih foto</label>
                <input class="hidden" id="photoInput" type="file" accept="image/*" capture="environment">
                <p class="login-note" id="photoNote">Opsional. Foto dikecilkan di HP sebelum dikirim.</p>
            </div>
        </div>
    </form>

    <form class="wizard-step hidden" data-step="4" novalidate>
        <div class="tag-box"><span>ID eartag</span><strong id="tagValue">Belum discan</strong></div>
        <button class="btn btn-primary" type="button" id="btnScanTag"><?= icon('scan') ?>Scan eartag</button>
        <p class="login-note">Pasang eartag di telinga kambing, lalu scan. Jika kode tidak terbaca, ketik ID di layar scan.</p>
    </form>

    <form class="wizard-step hidden" data-step="5" novalidate>
        <div class="goat-info-grid" id="summary"></div>
    </form>

    <div class="wizard-done" id="done">
        <div class="empty-state" style="padding:24px 10px"><?= icon('check') ?><h3 id="doneTitle">Ternak tersimpan</h3><p id="doneText"></p></div>
        <div class="wizard-actions">
            <button class="btn" type="button" id="btnTestScan"><?= icon('scan') ?>Scan uji eartag</button>
            <a class="btn hidden" id="btnOpen" href="#"><?= icon('eye') ?>Buka profil</a>
            <button class="btn btn-primary" type="button" id="btnNext"><?= icon('plus') ?>Registrasi berikutnya</button>
        </div>
    </div>

    <p class="form-error" id="wizardError" role="alert"></p>
    <div class="wizard-actions" id="wizardNav">
        <button class="btn" type="button" id="btnBack">Kembali</button>
        <button class="btn btn-primary" type="button" id="btnForward">Lanjut</button>
    </div>
</section>
<?= $this->endSection() ?>
