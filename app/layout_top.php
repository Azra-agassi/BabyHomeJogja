<?php
declare(strict_types=1);
/** Layout utama: sidebar + topbar. Variabel $page dan $title dipakai untuk highlight menu. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';
$user = $user ?? require_login();
$mode = $mode ?? 'easy';
$page = $page ?? 'dashboard';
$title = $title ?? 'Beranda';
$home = $mode === 'advanced' && can('summary') ? 'overview' : 'dashboard';
$activePage = $page === 'photos' ? 'in' : ($page === 'item' ? 'items' : $page);
$brandUrl = base_url('assets/jogja-baby-home.png');
$navigation = [
    'Gudang' => [
        $home => [$mode === 'easy' ? 'Beranda' : 'Ringkasan gudang', 'grid'],
        'in'  => ['Terima barang', 'in'],
        'out' => [$mode === 'easy' ? 'Ambil barang' : 'Ambil beberapa barang', 'out'],
        'check' => ['Cek stok', 'search'],
    ],
];
if ($mode === 'advanced') {
    $navigation['Pengelolaan'] = [
        'items'   => ['Stok barang', 'box'],
        'expiry'  => ['Kedaluwarsa', 'clock'],
        'history' => ['Riwayat', 'list'],
    ];
    if ($user['role'] === 'admin') {
        $navigation['Pengelolaan']['settings'] = ['Pengaturan', 'gear'];
    }
}
if (!defined('PRACTICE_REQUEST')) {
    $navigation['Gudang']['donations'] = ['Donasi', 'in'];
    $navigation['Panduan']['tutorial'] = ['Bantuan', 'help'];
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> - Gudang Jogja Baby Home</title>
<link rel="stylesheet" href="<?= e(versioned_asset_url('app.css')) ?>">
<link rel="icon" type="image/png" href="<?= e($brandUrl) ?>">
</head>
<body class="mode-<?= e($mode) ?> page-<?= e($page) ?><?= defined('PRACTICE_REQUEST') ? ' practice-active' : '' ?>">
<div class="shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(base_url('index.php?page=' . $home)) ?>">
      <img class="brand-logo" src="<?= e($brandUrl) ?>" width="54" height="44" alt="">
      <span class="brand-text"><b>Jogja Baby Home</b><small>Gudang &amp; stok</small></span>
    </a>

    <nav class="nav" aria-label="Menu gudang">
      <?php foreach ($navigation as $label => $group): ?>
        <?php $group = array_filter($group, 'can_open_page', ARRAY_FILTER_USE_KEY); if (!$group) continue; ?>
        <div class="nav-label"><?= e($label) ?></div>
        <?php foreach ($group as $key => [$label, $symbol]): ?>
          <a class="nav-item <?= $activePage === $key ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=' . $key)) ?>" <?= $activePage === $key ? 'aria-current="page"' : '' ?>>
            <?= icon($symbol) ?><span><?= e($label) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot">
      <div class="user-chip">
        <span class="avatar"><?= e(strtoupper(substr($user['name'], 0, 1))) ?></span>
        <span class="user-meta"><b><?= e($user['name']) ?></b><small><?= e(ucfirst($user['role'])) ?></small></span>
      </div>
      <form method="post" action="<?= e(base_url('index.php?page=logout')) ?>" class="logout-form">
        <?= csrf_field() ?>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('logout') ?> <?= defined('PRACTICE_REQUEST') ? 'Keluar latihan' : 'Keluar' ?></button>
      </form>
    </div>
  </aside>

  <div class="nav-scrim" aria-hidden="true"></div>
  <main class="main">
    <header class="topbar">
      <button aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false" class="icon-btn only-mobile" type="button" data-menu-toggle><?= icon('menu') ?></button>
      <img class="mobile-brand" src="<?= e($brandUrl) ?>" width="32" height="30" alt="">
      <span class="current-mode"><?= $mode === 'easy' ? 'Mode Mudah' : 'Mode Lanjutan' ?></span>
<?php if (can('stock')): ?>
      <form class="search" method="get" action="<?= e(base_url('index.php')) ?>">
        <input type="hidden" name="page" value="check">
        <span class="search-ico"><?= icon('search') ?></span>
        <input type="search" name="q" aria-label="Cari stok" placeholder="Cari stok" value="<?= e(input('q', '', $_GET)) ?>">
      </form>
<?php endif; ?>
<?php if (can('advanced')): ?>
      <form class="mode-switch" method="post" action="<?= e(base_url('index.php?do=mode.change')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="page" value="<?= e($page) ?>">
        <button class="btn btn-sm" type="submit" name="mode" value="<?= $mode === 'easy' ? 'advanced' : 'easy' ?>">
          <?= $mode === 'easy' ? 'Mode Lanjutan' : 'Kembali ke Mode Mudah' ?>
        </button>
      </form>
<?php endif; ?>
    </header>

    <div class="content">
      <?php if (defined('PRACTICE_REQUEST')): ?>
        <div class="practice-banner" role="status"><strong>Mode Latihan · Data contoh</strong> <span>Perubahan di sini hanya berlaku selama latihan.</span></div>
      <?php endif; ?>
      <?php foreach (take_flashes() as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>"><?= $f['message'] ?></div>
      <?php endforeach; ?>
