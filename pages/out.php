<?php
declare(strict_types=1);
$page = 'out';
$title = 'Ambil barang';

$q = input('q', '', $_GET);
$items = stock_summary(['only_active' => true]);
$matches = $q !== '' ? array_fill_keys(array_column(
    stock_summary(['only_active' => true, 'q' => $q, 'search_location' => true]), 'id'
), true) : null;
$selectedItem = (int) input('item', '', $_GET);
$ids = array_column($items, 'id');
$photos = item_photo_ids($ids);
$batchesByItem = fefo_batches_by_item($ids);
$unitPhotoCounts = $ids ? take_photo_counts() : [];
$byShelf = [];
foreach ($items as $item) {
    $byShelf[trim($item['location']) ?: 'Lokasi belum dicatat'][] = $item;
}
uksort($byShelf, 'strnatcasecmp');
$undo = can('undo') ? ($_SESSION['undo_take'] ?? []) : [];
$feedback = $_SESSION['quick_feedback'] ?? [];
unset($_SESSION['quick_feedback']);
$takeFields = function (int $id, string $date, string $version, string $method) use ($q): void {
    ?>
    <?= csrf_field() ?>
    <input type="hidden" name="operation" value="<?= operation_token() ?>">
    <input type="hidden" name="item_id" value="<?= $id ?>">
    <input type="hidden" name="date" value="<?= e($date) ?>">
    <input type="hidden" name="version" value="<?= e($version) ?>">
    <input type="hidden" name="method" value="<?= e($method) ?>">
    <input type="hidden" name="q" value="<?= e($q) ?>">
    <?php
};
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div><h1>Ambil barang</h1><p class="sub">Buka rincian barang, lalu cocokkan tanggal pada kemasan sebelum mengambil.</p></div>
</div>
<form class="card easy-search pick-search field" data-take-search method="get" action="<?= e(base_url('index.php')) ?>">
  <input type="hidden" name="page" value="out">
  <label for="find-stock">Cari barang atau rak</label>
  <div class="pick-search-row">
    <input id="find-stock" type="search" name="q" value="<?= e($q) ?>" placeholder="Contoh: susu 400 g atau Rak A1">
    <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Cari</button>
  </div>
  <a href="?page=out" data-take-clear <?= $q === '' ? 'hidden' : '' ?>>Lihat semua barang</a>
</form>
<p class="card card-body" role="status" data-take-empty <?= $items && $matches !== [] ? 'hidden' : '' ?>>
  <?= !$items ? 'Belum ada barang yang tercatat.' : 'Barang atau rak tidak ditemukan.' ?>
</p>
<?php foreach ($byShelf as $shelf => $onShelf): ?>
  <?php $showShelf = $matches === null || array_intersect_key($matches, array_flip(array_column($onShelf, 'id'))); ?>
  <section class="pick-shelf" data-take-shelf <?= $showShelf ? '' : 'hidden' ?>>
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
      <details class="card pick-item take-card" id="barang-<?= $id ?>"
               data-take-item="<?= e(implode(' ', [$item['name'], $item['variant'], $item['sku'], $shelf])) ?>"
               <?= $matches === null || isset($matches[$id]) ? '' : 'hidden' ?>
               <?= $selectedItem === $id || ($feedback['id'] ?? null) === $id || ($undo['id'] ?? null) === $id ? 'open' : '' ?>>
        <summary class="take-summary">
          <span class="pick-item-head">
            <span class="work-identity">
              <?php if (isset($photos[$id])): ?>
                <img class="work-thumb" loading="lazy" src="<?= e(base_url('index.php?page=photo&id=' . $id)) ?>" alt="">
              <?php endif; ?>
              <span><strong><?= e($item['name']) ?></strong>
                <?php if ($item['variant'] !== ''): ?><span class="pick-muted"><?= e($item['variant']) ?></span><?php endif; ?>
              </span>
            </span>
            <?php if ($usable === 0): ?><span class="badge muted">Stok habis</span>
            <?php elseif ($usable <= (int) $item['low_stock_threshold'] * 100): ?><span class="badge warn">Stok menipis</span><?php endif; ?>
          </span>
          <span class="pick-item-stock"><strong><?= fmt_num($usable / 100) ?> <?= e($unit) ?></strong> layak pakai</span>
          <span class="take-chevron" aria-hidden="true"><?= icon('arrow', 16) ?></span>
        </summary>
        <div class="take-card-body">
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
          <?php foreach ($groups as $date => $group):
            $photoCount = $unitPhotoCounts[$id][$date] ?? 0;
            $photoPanelId = 'foto-ambil-' . $id . '-' . $date;
          ?>
            <li class="<?= $group['expired'] ? 'quick-expired' : '' ?>">
              <div class="take-date-row">
                <div class="take-date-info">
                  <strong><?= e(package_label($date)) ?></strong>
                  <p><?= fmt_num($group['qty'] / 100) ?> <?= e($unit) ?></p>
                  <?php if ($group['expired']): ?><span class="badge danger">Sudah kedaluwarsa</span><?php endif; ?>
                  <?php if ($photoCount): ?>
                    <button class="btn btn-sm take-photo-toggle" type="button" data-take-photo-toggle
                            aria-controls="<?= e($photoPanelId) ?>" aria-expanded="false">
                      <?= icon('camera', 15) ?> <span data-take-photo-label>Lihat foto (<?= $photoCount ?>)</span>
                    </button>
                  <?php else: ?><p class="take-photo-empty">Belum ada foto</p><?php endif; ?>
                </div>
              <?php if (!$group['expired']): ?>
                <div class="take-actions">
                  <?php if ($group['qty'] >= 100): ?>
                    <form method="post" action="<?= e(base_url('index.php?do=take.quick')) ?>" data-once>
                      <?php $takeFields($id, $date, $version, 'one'); ?>
                      <button type="submit" class="btn">Ambil 1</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" action="<?= e(base_url('index.php?do=take.quick')) ?>" data-once>
                    <?php $takeFields($id, $date, $version, 'all'); ?>
                    <button type="submit" class="btn btn-primary">Ambil semua</button>
                  </form>
                  <details class="take-custom">
                    <summary>Ambil sesuai jumlah</summary>
                    <form method="post" action="<?= e(base_url('index.php?do=take.quick')) ?>" class="take-quantity" data-once>
                      <?php $takeFields($id, $date, $version, 'quantity'); ?>
                      <label>Jumlah (<?= e($unit) ?>)
                        <input type="number" inputmode="decimal" name="qty" required min="0.01" step="0.01" max="<?= $group['qty'] / 100 ?>">
                      </label>
                      <button type="submit" class="btn btn-primary">Ambil jumlah ini</button>
                    </form>
                  </details>
                </div>
              <?php endif; ?>
              </div>
              <?php if ($photoCount): ?>
                <section class="take-photo-gallery" id="<?= e($photoPanelId) ?>" hidden
                         data-take-photo-gallery="<?= e(base_url('index.php?page=take-photos&item=' . $id . '&date=' . rawurlencode($date))) ?>">
                  <h3>Foto penerimaan</h3>
                  <div class="take-photo-grid" data-take-photo-grid></div>
                  <p class="take-photo-message" data-take-photo-message role="status"></p>
                  <button class="btn btn-sm" type="button" data-take-photo-more hidden>Tampilkan lagi</button>
                </section>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul><?php else: ?><p>Belum ada stok untuk diambil.</p><?php endif; ?>
        </div>
      </details>
    <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
