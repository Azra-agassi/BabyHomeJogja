<?php
declare(strict_types=1);
/** Layout utama: sidebar + topbar. Variabel $page dan $title dipakai untuk highlight menu. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';
$user = $user ?? require_login();
$nav = [
    'dashboard' => ['Beranda', 'grid'],
    'check' => ['Cek stok', 'search'],
    'items'     => ['Stok Barang', 'box'],
    'in'        => ['Terima barang', 'in'],
    'out'       => ['Ambil barang', 'out'],
    'expiry'    => ['Kedaluwarsa', 'clock'],
    'overview' => ['Ringkasan gudang', 'grid'],
    'history'   => ['Riwayat', 'list'],
    'settings'  => ['Pengaturan', 'gear'],
];
$mode = $mode ?? 'easy';
if ($mode === 'easy') {
    $nav = array_intersect_key($nav, array_flip(['dashboard', 'in', 'out', 'check']));
}
$page = $page ?? 'dashboard';
$title = $title ?? 'Dashboard';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(base_url('assets/app.css')) ?>">
<link rel="icon" href="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAzMiAzMiI+PHJlY3Qgd2lkdGg9IjMyIiBoZWlnaHQ9IjMyIiByeD0iOCIgZmlsbD0iIzIyYzU1ZSIvPjx0ZXh0IHg9IjE2IiB5PSIyMyIgZm9udC1zaXplPSIxOCIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXdlaWdodD0iYm9sZCIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZmlsbD0iIzA0MTMwYSI+QjwvdGV4dD48L3N2Zz4=">
</head>
<body class="mode-<?= e($mode) ?>">
<div class="shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(base_url('index.php')) ?>">
      <span class="brand-mark">B</span>
      <span class="brand-text"><b>BABY HOME</b><small>INVENTORY</small></span>
    </a>

    <nav class="nav">
      <div class="nav-label">Menu Utama</div>
      <?php foreach ($nav as $key => [$label, $icon]): ?>
        <?php if ($key === 'settings' && $user['role'] !== 'admin') continue; ?>
        <a class="nav-item <?= $page === $key ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=' . $key)) ?>">
          <?= icon($icon) ?><span><?= e($label) ?></span>
        </a>
        <?php if ($key === 'history'): ?><div class="nav-label" style="margin-top:14px">Lainnya</div><?php endif; ?>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot">
      <div class="user-chip">
        <span class="avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span>
        <span class="user-meta"><b><?= e($user['name']) ?></b><small><?= e(ucfirst($user['role'])) ?></small></span>
      </div>
      <form method="post" action="<?= e(base_url('index.php?page=logout')) ?>" class="logout-form">
        <?= csrf_field() ?>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('logout') ?> Keluar</button>
      </form>
    </div>
  </aside>

  <main class="main">
    <header class="topbar">
      <button aria-label="Buka menu" class="icon-btn only-mobile" type="button" onclick="document.body.classList.toggle('nav-open')"><?= icon('menu') ?></button>
      <span class="current-mode"><?= $mode === 'easy' ? 'Mode Mudah' : 'Mode Lanjutan' ?></span>
      <form class="search" method="get" action="<?= e(base_url('index.php')) ?>">
        <input type="hidden" name="page" value="check">
        <span class="search-ico"><?= icon('search') ?></span>
        <input type="search" name="q" aria-label="Cari stok" placeholder="Cari stok" value="<?= e(input('q', '', $_GET)) ?>">
      </form>
      <form class="mode-switch" method="post" action="<?= e(base_url('index.php?do=mode.change')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="page" value="<?= e($page) ?>">
        <button class="btn btn-sm" type="submit" name="mode" value="<?= $mode === 'easy' ? 'advanced' : 'easy' ?>">
          <?= $mode === 'easy' ? 'Mode Lanjutan' : 'Kembali ke Mode Mudah' ?>
        </button>
      </form>
    </header>

    <div class="content">
      <?php foreach (take_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= $f['message'] ?></div>
      <?php endforeach; ?>
