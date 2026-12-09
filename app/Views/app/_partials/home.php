<!DOCTYPE html>
<html lang="id">
<head>
    <?= view('app/_partials/head') ?>
</head>
<body>
    <div class="app">
        <aside class="sidebar" id="sidebar">
            <?= view('app/_partials/sidebar') ?>
        </aside>
        <div class="mobile-overlay" id="mobileOverlay"></div>
        <main class="main">
            <header class="topbar">
                <?= view('app/_partials/navbar') ?>
            </header>
            <section class="content" id="content">
                <?= $this->renderSection('content') ?>
            </section>
        </main>
    </div>
    <?= view('app/_partials/modal') ?>
    <?= view('app/_partials/foot') ?>
    <?= isset($includeJs) ? view($includeJs) : '' ?>
</body>
</html>
