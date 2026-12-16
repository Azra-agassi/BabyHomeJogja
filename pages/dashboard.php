<?php
declare(strict_types=1);
$page = 'dashboard';
$title = 'Beranda';
$activity = can('history') ? recent_activity(3) : [];
$alerts = can('stock') ? array_slice(array_values(array_filter(
    stock_summary(['only_active' => true]),
    fn($item) => $item['status']['key'] !== 'aman'
)), 0, 3) : [];
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head home-heading">
  <div>
    <small>Gudang Baby Home</small>
    <h1>Halo, <?= e($user['name']) ?>!</h1>
    <p class="sub">Apa yang ingin dicatat hari ini?</p>
  </div>
</div>
<div class="daily-actions">
  <?php foreach ([
    'in' => ['Terima barang', 'in', 'Catat barang yang baru datang.'],
    'out' => ['Ambil barang', 'out', 'Kurangi stok dari rak yang sesuai.'],
    'check' => ['Cek stok', 'search', 'Lihat sisa barang dan lokasinya.'],
  ] as $route => [$label, $symbol, $description]): ?>
    <?php if (!can_open_page($route)) continue; ?>
    <a class="card daily-action" data-route="<?= $route ?>" href="<?= e(base_url('index.php?page=' . $route)) ?>">
      <span class="daily-action-icon"><?= icon($symbol, 23) ?></span>
      <span class="daily-action-title"><?= e($label) ?></span>
      <small><?= e($description) ?></small>
      <span class="daily-action-arrow"><?= icon('arrow', 19) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<div class="home-panels">
<?php if (can('stock')): ?>
  <section class="card">
    <div class="card-head"><h2><?= icon('alert', 18) ?> Perlu diperiksa</h2></div>
    <?php if (!$alerts): ?><p class="card-body pick-muted">Belum ada stok yang perlu diperiksa.</p><?php endif; ?>
    <div class="home-list">
      <?php foreach ($alerts as $item): ?>
        <a class="home-row" href="<?= e(base_url($mode === 'easy' && can('take') ? 'index.php?page=out&q=' . rawurlencode($item['sku']) : 'index.php?page=item&id=' . (int) $item['id'])) ?>">
          <span class="compact-icon <?= e($item['status']['tone']) ?>"><?= icon('box', 17) ?></span>
          <span class="home-row-text">
            <strong><?= e(trim($item['name'] . ' ' . $item['variant'])) ?></strong>
            <small><?= e($item['location']) ?> · <?= fmt_num((float) $item['usable']) ?> <?= e($item['unit']) ?> layak pakai</small>
            <span class="badge <?= e($item['status']['tone']) ?>"><?= e($item['status']['label']) ?></span>
          </span>
          <?= icon('arrow', 17) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>
<?php if (can('history')): ?>
  <section class="card">
    <div class="card-head"><h2><?= icon('clock', 18) ?> Catatan terakhir</h2></div>
    <?php if (!$activity): ?><p class="card-body pick-muted">Belum ada pencatatan.</p><?php endif; ?>
    <ul class="home-list">
      <?php foreach ($activity as $entry): $received = $entry['kind'] === 'in'; ?>
        <li class="home-row">
          <span class="compact-icon"><?= icon($received ? 'in' : 'out', 17) ?></span>
          <div class="home-row-text">
            <strong><?= e(trim($entry['name'] . ' ' . $entry['variant'])) ?></strong>
            <small><?= fmt_num((float) $entry['qty']) ?> <?= e($entry['unit']) ?> <?= $received ? 'diterima' : 'diambil' ?> · <?= e(fmt_date(substr($entry['at'], 0, 10))) ?></small>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($mode === 'advanced'): ?><a class="home-panel-link" href="?page=history">Lihat riwayat →</a><?php endif; ?>
  </section>
<?php endif; ?>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
