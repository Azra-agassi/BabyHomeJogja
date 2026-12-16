<?php
declare(strict_types=1);
$page = 'check';
$title = 'Cek stok';
$q = input('q', '', $_GET);
if (defined('PRACTICE_REQUEST') && $q !== '' && $q !== 'LAT-SUSU') {
    practice_record('stock');
}
$rows = stock_summary(['q' => $q, 'only_active' => true]);
$photos = item_photo_ids(array_column($rows, 'id'));
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div><h1>Cek stok</h1><p class="sub">Cari barang untuk melihat sisa stok dan lokasinya.</p></div>
</div>
<form class="card easy-search pick-search field" method="get" action="<?= e(base_url('index.php')) ?>">
  <input type="hidden" name="page" value="check">
  <label for="check-query">Cari barang</label>
  <div class="pick-search-row">
    <input id="check-query" type="search" name="q" value="<?= e($q) ?>" placeholder="Contoh: Pampers atau susu">
    <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Cari</button>
  </div>
</form>
<?php if (!$rows): ?><p class="card card-body">Barang belum ditemukan.</p><?php endif; ?>
<div class="stock-grid">
  <?php foreach ($rows as $item): ?>
    <article class="card card-body stock-card">
      <div class="work-identity">
        <?php if (isset($photos[$item['id']])): ?>
          <img class="work-thumb stock-thumb" loading="lazy" src="<?= e(base_url('index.php?page=photo&id=' . $item['id'])) ?>" alt="">
        <?php else: ?>
          <span class="compact-icon stock-thumb"><?= icon('box', 22) ?></span>
        <?php endif; ?>
        <div>
          <h2><?= e($item['name']) ?></h2>
          <?php if ($item['variant'] !== ''): ?><p class="pick-muted"><?= e($item['variant']) ?></p><?php endif; ?>
        </div>
      </div>
      <dl class="stock-facts">
        <div><dt>Stok layak pakai</dt><dd><?= fmt_num((float) $item['usable']) ?> <?= e($item['unit']) ?></dd></div>
        <div><dt>Lokasi</dt><dd><?= e($item['location']) ?></dd></div>
        <?php if ($item['usable_expiry']): ?><div class="stock-expiry"><dt>Kedaluwarsa terdekat</dt><dd><?= e(fmt_date($item['usable_expiry'])) ?></dd></div><?php endif; ?>
      </dl>
      <div><span class="badge <?= e($item['status']['tone']) ?>"><?= e($item['status']['label']) ?></span></div>
      <a class="btn btn-primary" href="<?= e(base_url($mode === 'easy' && can('take') ? 'index.php?page=out&q=' . rawurlencode($item['sku']) : 'index.php?page=item&id=' . (int) $item['id'])) ?>">
        <?= $mode === 'easy' && can('take') ? 'Lihat barang di rak' : 'Lihat rincian' ?> <?= icon('arrow', 16) ?>
      </a>
    </article>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
