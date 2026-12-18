<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#f5f6ef">
<meta name="description" content="Caprina — Smart Sheep Farming">
<title><?= esc($title ?? 'Caprina') ?> · Caprina</title>
<link rel="icon" href="<?= base_url('favicon.ico') ?>">
<link rel="manifest" href="<?= base_url('manifest.webmanifest') ?>">
<link rel="apple-touch-icon" href="<?= asset('images/icons/apple-touch-icon.png') ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Caprina">
<script <?= csp_script_nonce() ?>>window.CAPRINA_BASE = <?= json_encode(rtrim(base_url(), '/')) ?>;</script>
<!-- Mode gelap dipasang sebelum CSS dimuat agar tidak berkedip -->
<script <?= csp_script_nonce() ?>>if (localStorage.getItem('caprinaTheme') === 'dark') document.documentElement.classList.add('dark');
if (localStorage.getItem('caprinaSidebar') === 'collapsed') document.documentElement.classList.add('sidebar-collapsed');</script>
<link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
<link rel="stylesheet" href="<?= asset('css/layout.css') ?>">
<link rel="stylesheet" href="<?= asset('css/components.css') ?>">
