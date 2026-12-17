<div class="top-left">
    <button class="mobile-menu" id="menuToggle" aria-label="Buka menu"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button>
    <button class="icon-btn collapse-btn" id="collapseToggle" aria-label="Ciutkan menu" aria-expanded="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16M15 10l-2 2 2 2"/></svg></button>
    <h1 class="page-title"><?= esc($title ?? 'Caprina') ?></h1>
</div>
<div class="top-actions">
    <div class="select-wrap"><select class="farm-select" id="farmSelect" aria-label="Pilih peternakan"></select></div>
    <button class="btn btn-primary scan-top" data-action="scan"><?= icon('scan') ?>Scan</button>
    <a class="icon-btn sync-btn" id="syncBtn" href="<?= base_url('sync-queue') ?>" aria-label="Antrian sinkron"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 18a5 5 0 1 1 .9-9.9A6 6 0 0 1 19 10a4 4 0 0 1-1 7.9H7Z"/></svg><span class="sync-count" id="syncCount"></span></a>
    <button class="icon-btn" id="notificationBtn" aria-label="Notifikasi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></button>
</div>
<div class="notification-menu" id="notificationMenu"><h3>Notifikasi terbaru</h3><div class="notification-item"><span>Belum ada notifikasi.</span></div></div>
