<?php
declare(strict_types=1);
$page = 'out';
$title = 'Ambil barang';

$q = input('q', '', $_GET);
$items = stock_summary(['only_active' => true, 'q' => $q, 'search_location' => true]);
$ids = array_column($items, 'id');
$photos = item_photo_ids($ids);
$batchesByItem = fefo_batches_by_item($ids);
$byShelf = [];
foreach ($items as $item) {
    $byShelf[trim($item['location']) ?: 'Lokasi belum dicatat'][] = $item;
}
uksort($byShelf, 'strnatcasecmp');
$undo = $_SESSION['undo_take'] ?? [];
$feedback = $_SESSION['quick_feedback'] ?? [];
unset($_SESSION['quick_feedback']);
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head"><h1>Ambil barang</h1></div>
<form class="pick-search field" method="get" action="<?= e(base_url('index.php')) ?>">
  <input type="hidden" name="page" value="out">
  <label for="find-stock">Cari barang atau rak</label>
  <div class="pick-search-row">
    <input id="find-stock" type="search" name="q" value="<?= e($q) ?>" placeholder="Contoh: susu 400 g atau Rak A1">
    <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Cari</button>
  </div>
  <?php if ($q !== ''): ?><a href="?page=out">Lihat semua barang</a><?php endif; ?>
</form>
<?php if (!$items): ?><p class="card card-body"><?= $q === '' ? 'Belum ada barang yang tercatat.' : 'Barang atau rak tidak ditemukan.' ?></p><?php endif; ?>
<?php foreach ($byShelf as $shelf => $onShelf): ?>
  <section class="pick-shelf">
    <h2><?= icon('box', 20) ?> <?= e((string) $shelf) ?></h2>
    <div class="pick-items">
    <?php foreach ($onShelf as $item): ?>
      <?php
      $id = (int) $item['id'];
      $unit = $item['unit'];
      $batches = $batchesByItem[$id] ?? [];
      $groups = package_groups($batches);
      $usable = array_sum(array_column(array_filter($groups, fn($group) => !$group['expired']), 'qty'));
      ?>
      <article class="card card-body pick-item" id="barang-<?= $id ?>">
        <div class="pick-item-head">
          <div class="work-identity">
            <?php if (isset($photos[$id])): ?>
              <img class="work-thumb" loading="lazy" src="<?= e(base_url('index.php?page=photo&id=' . $id)) ?>" alt="Foto barang">
            <?php endif; ?>
            <div><h3><?= e($item['name']) ?></h3>
              <?php if ($item['variant'] !== ''): ?><p class="pick-muted"><?= e($item['variant']) ?></p><?php endif; ?>
            </div>
          </div>
          <?php if ($usable === 0): ?><span class="badge muted">Stok habis</span>
          <?php elseif ($usable <= (int) $item['low_stock_threshold'] * 100): ?><span class="badge warn">Stok menipis</span><?php endif; ?>
        </div>
        <p><strong><?= fmt_num($usable / 100) ?> <?= e($unit) ?></strong> layak pakai</p>
        <?php if (($feedback['id'] ?? null) === $id): ?>
          <p role="status" class="flash flash-<?= e($feedback['style']) ?>"><?= e($feedback['message']) ?></p>
        <?php endif; ?>
        <?php if (($undo['id'] ?? null) === $id && $undo['until'] > time()): ?>
          <form class="work-undo" data-undo-seconds="<?= (int) ($undo['until'] - time()) ?>" method="post" action="<?= e(base_url('index.php?do=take.undo')) ?>" data-once>
            <?= csrf_field() ?>
            <input type="hidden" name="operation" value="<?= e($undo['token']) ?>">
            <input type="hidden" name="item_id" value="<?= $id ?>">
            <input type="hidden" name="q" value="<?= e($q) ?>">
            <button class="btn" type="submit">Urungkan</button>
          </form>
        <?php endif; ?>
        <?php if ($groups): $version = stock_version($batches); ?><ul class="quick-dates" aria-label="Stok per tanggal">
          <?php foreach ($groups as $date => $group): ?>
            <li class="<?= $group['expired'] ? 'quick-expired' : '' ?>">
              <div><strong><?= e(package_label($date)) ?></strong>
                <p><?= fmt_num($group['qty'] / 100) ?> <?= e($unit) ?></p>
                <?php if ($group['expired']): ?><span class="badge danger">Sudah kedaluwarsa</span><?php endif; ?>
              </div>
              <?php if (!$group['expired'] && $group['qty'] >= 100): ?>
                <form method="post" action="<?= e(base_url('index.php?do=take.quick')) ?>" data-once>
                  <?= csrf_field() ?>
                  <input type="hidden" name="operation" value="<?= operation_token() ?>">
                  <input type="hidden" name="item_id" value="<?= $id ?>">
                  <input type="hidden" name="date" value="<?= e($date) ?>">
                  <input type="hidden" name="version" value="<?= e($version) ?>">
                  <input type="hidden" name="q" value="<?= e($q) ?>">
                  <button type="submit" class="btn btn-primary quick-minus" aria-label="<?= e('Ambil satu ' . $unit . ' · ' . $item['name'] . ' · ' . package_label($date)) ?>">−1</button>
                </form>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul><?php endif; ?>
      </article>
    <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
