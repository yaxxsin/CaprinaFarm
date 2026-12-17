<?php
// Menu MVP (prd.md). data-roles: peran yang boleh melihat menu; disembunyikan oleh shell.js.
$all = 'OWNER FARM_MANAGER OPERATOR VET';
$groups = [
    'Overview'         => [['dashboard', 'Beranda', 'dashboard', $all]],
    'Manajemen Ternak' => [['livestock', 'Data Ternak', 'goat', $all]],
    'Operasional'      => [['feeding', 'Pakan', 'feed', $all], ['report', 'Laporan', 'report', 'OWNER FARM_MANAGER VET']],
    'Akun'             => [['account', 'Akun / Profil', 'user', $all]],
];
$active = $menu ?? '';
?>
<div class="brand">
    <img class="brand-mark" src="<?= asset('images/logo-96.png') ?>" alt="Logo Caprina" width="45" height="45">
    <div><div class="brand-name">Caprina</div><div class="brand-sub">Smart Goat Farming</div></div>
</div>
<nav class="nav" id="nav">
    <?php foreach ($groups as $label => $items): ?>
        <div class="nav-group">
            <div class="nav-label"><?= esc($label) ?></div>
            <?php foreach ($items as [$key, $text, $ico, $roles]): ?>
                <a class="nav-link<?= $key === $active ? ' active' : '' ?>" href="<?= base_url($key) ?>" title="<?= esc($text) ?>" data-roles="<?= $roles ?>"><?= icon($ico) . esc($text) ?></a>
            <?php endforeach ?>
        </div>
    <?php endforeach ?>
</nav>
<div class="sidebar-bottom">
    <button class="nav-link" id="themeToggle" title="Mode gelap"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20.5 15.5A8.5 8.5 0 0 1 8.5 3.5 8.5 8.5 0 1 0 20.5 15.5Z"/></svg>Mode gelap</button>
    <button class="nav-link" id="logoutBtn" title="Keluar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10 17l5-5-5-5M15 12H3M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>Keluar</button>
    <div class="user-card"><div class="avatar" id="userInitials"></div><div><div class="user-name" id="userName"></div><div class="user-role" id="userRole"></div></div></div>
</div>
