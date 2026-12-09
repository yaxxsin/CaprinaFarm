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
    <div class="brand-mark" aria-label="Caprina logo">
        <svg viewBox="0 0 32 32" fill="none" aria-hidden="true"><circle cx="8" cy="8" r="2.5" fill="currentColor"/><circle cx="16" cy="8" r="2.5" fill="#6fc49a"/><circle cx="24" cy="8" r="2.5" fill="currentColor"/><circle cx="8" cy="16" r="2.5" fill="#6fc49a"/><circle cx="16" cy="16" r="2.5" fill="currentColor"/><circle cx="24" cy="16" r="2.5" fill="#6fc49a"/><circle cx="8" cy="24" r="2.5" fill="currentColor"/><circle cx="16" cy="24" r="2.5" fill="#6fc49a"/><circle cx="24" cy="24" r="2.5" fill="currentColor"/></svg>
    </div>
    <div><div class="brand-name">Caprina</div><div class="brand-sub">Smart Goat Farming</div></div>
</div>
<nav class="nav" id="nav">
    <?php foreach ($groups as $label => $items): ?>
        <div class="nav-group">
            <div class="nav-label"><?= esc($label) ?></div>
            <?php foreach ($items as [$key, $text, $ico, $roles]): ?>
                <a class="nav-link<?= $key === $active ? ' active' : '' ?>" href="<?= base_url($key) ?>" data-roles="<?= $roles ?>"><?= icon($ico) . esc($text) ?></a>
            <?php endforeach ?>
        </div>
    <?php endforeach ?>
</nav>
<div class="sidebar-bottom">
    <button class="nav-link" id="themeToggle"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M20.5 15.5A8.5 8.5 0 0 1 8.5 3.5 8.5 8.5 0 1 0 20.5 15.5Z"/></svg>Mode gelap</button>
    <button class="nav-link" id="logoutBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M10 17l5-5-5-5M15 12H3M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>Keluar</button>
    <div class="user-card"><div class="avatar" id="userInitials"></div><div><div class="user-name" id="userName"></div><div class="user-role" id="userRole"></div></div></div>
</div>
