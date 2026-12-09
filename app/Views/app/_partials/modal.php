<!-- Wadah modal bersama (form S06, S08–S10, S13 memakai ini mulai fase 2) -->
<div class="modal-backdrop" id="modalBackdrop">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-head"><h2 id="modalTitle"></h2><button class="icon-btn" id="modalClose" style="width:34px;height:34px;border-radius:10px" aria-label="Tutup">✕</button></div>
        <div id="modalBody"></div>
    </div>
</div>
<!-- Pemindai eartag S04 (public/assets/js/core/scanner.js) -->
<div class="scan-backdrop" id="scanBackdrop" aria-hidden="true">
    <section class="scan-modal" role="dialog" aria-modal="true" aria-labelledby="scanTitle">
        <header class="modal-head"><div><h2 id="scanTitle">Scan Eartag</h2><div class="card-meta" id="scanHint"></div></div><button class="icon-btn" id="scanClose" style="width:34px;height:34px;border-radius:10px" aria-label="Tutup">✕</button></header>
        <div class="scan-body">
            <div class="scan-consent hidden" id="scanConsent">
                <strong>Izinkan kamera dan lokasi</strong>
                <p>Kamera hanya dipakai untuk membaca eartag. Lokasi HP dicatat bersama setiap scan untuk tab Tracking; boleh ditolak, scan tetap jalan.</p>
                <button class="btn btn-primary" id="scanAllow" type="button"><?= icon('scan') ?>Izinkan dan mulai scan</button>
            </div>
            <div class="scan-preview" id="scanPreview"><video id="scanVideo" muted playsinline></video><div class="scan-frame"><span></span></div><div class="scan-preview-label" id="scanStatus"></div></div>
            <p class="scan-note hidden" id="scanNote"></p>
            <form class="scan-manual" id="scanManual" autocomplete="off">
                <label for="manualTag">Input ID eartag manual</label>
                <div class="scan-manual-row"><input class="form-control" id="manualTag" autocapitalize="characters" spellcheck="false" placeholder="CAP-000123"><button class="btn btn-primary">Cari</button></div>
            </form>
        </div>
    </section>
</div>
<button class="scan-fab" data-action="scan" aria-label="Scan eartag"><?= icon('scan') ?></button>
<div class="toast" id="toast" role="status"></div>
