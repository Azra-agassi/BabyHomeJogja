<?php
$page = 'check';
$title = 'Cek stok';
$q = input('q', '', $_GET);
$rows = stock_summary(['q' => $q, 'only_active' => true]);
$photos = item_photo_ids(array_column($rows, 'id'));
require __DIR__.'/../app/layout_top.php';
?>
<div class="page-head"><h1>Cek stok</h1></div>
<form class="toolbar" method="get"><input type="hidden" name="page" value="check"><input type="search" aria-label="Nama atau varian barang" name="q" value="<?= e($q) ?>" placeholder="Nama atau varian barang"><button class="btn btn-primary">Cari</button></form>
<div class="daily-list"><?php foreach ($rows as $r): ?><article class="card card-body daily-list">
<div class="work-identity">
<?php if (isset($photos[$r['id']])): ?><img class="work-thumb" loading="lazy" src="<?= e(base_url('index.php?page=photo&id=' . $r['id'])) ?>" alt="Foto barang"><?php endif; ?>
<h2><?= e(trim($r['name'].' '.$r['variant'])) ?></h2></div><p><b><?= fmt_num((float)$r['usable']) ?> <?= e($r['unit']) ?></b> layak pakai · <?= e($r['location']) ?></p>
<?php if ($r['usable_expiry']): ?><p>Kedaluwarsa terdekat <?= e(fmt_date($r['usable_expiry'])) ?></p><?php endif; ?>
<a href="<?= e(base_url($mode === 'easy' ? 'index.php?page=out&q=' . rawurlencode($r['sku']) : 'index.php?page=item&id=' . (int) $r['id'])) ?>"><?= $mode === 'easy' ? 'Lihat barang di rak' : 'Lihat rincian' ?> →</a></article><?php endforeach; ?>
<?php if (!$rows): ?><p>Barang belum ditemukan.</p><?php endif; ?></div>
<?php require __DIR__.'/../app/layout_bottom.php'; ?>
