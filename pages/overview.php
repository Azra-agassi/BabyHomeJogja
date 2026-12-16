<?php
declare(strict_types=1);
$page = 'overview';
$title = 'Ringkasan gudang';

$stats = dashboard_stats();
$attention = array_slice(array_values(array_filter(
    stock_summary(['only_active' => true]),
    fn($item) => in_array($item['status']['key'], ['lewat', 'hampir', 'menipis', 'kosong'], true)
)), 0, 6);
$activity = can('history') ? recent_activity(7) : [];
$expSoon = setting_int('expiry_soon_days', DEFAULT_EXPIRY_SOON_DAYS);
$weekCounts = [];
foreach (db()->query("SELECT expiry_date, COUNT(*) c FROM batches WHERE qty_remaining > 0 AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 6 DAY) GROUP BY expiry_date") as $batch) {
    $weekCounts[$batch['expiry_date']] = (int) $batch['c'];
}
$chartMax = $weekCounts ? max($weekCounts) : 1;

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <h1>Ringkasan gudang</h1>
    <p class="sub">Pantau stok, tanggal kedaluwarsa, dan aktivitas gudang.</p>
  </div>
  <div class="toolbar">
    <?php require __DIR__ . '/../app/export_menu.php'; ?>
    <?php if (can('receive')): ?><a class="btn btn-primary" href="<?= e(base_url('index.php?page=in')) ?>"><?= icon('plus', 16) ?> Terima barang</a><?php endif; ?>
  </div>
</div>

<div class="stats">
  <?php foreach ([
    ['Jenis barang', 'box', $stats['items'], fmt_num($stats['units'], 0) . ' unit tercatat', ''],
    ['Stok menipis', 'alert', $stats['low'], 'Perlu diajukan pengadaan atau donasi', 'warn'],
    ['Kedaluwarsa', 'clock', $stats['expiring'] + $stats['expired'], $stats['expiring'] . ' mendekati · ' . $stats['expired'] . ' lewat', 'danger'],
    ['Keluar hari ini', 'out', $stats['out_today'], fmt_num($stats['in_today']) . ' unit masuk hari ini', ''],
  ] as [$label, $symbol, $value, $caption, $tone]): ?>
    <div class="stat <?= e($tone) ?>">
      <div class="label"><?= icon($symbol, 17) ?> <?= e($label) ?></div>
      <div class="value"><?= fmt_num($value) ?></div>
      <div class="foot"><?= e($caption) ?></div>
    </div>
  <?php endforeach; ?>
</div>

<div class="overview-panels">
  <section class="card">
    <div class="card-head">
      <div><h2>Kedaluwarsa 7 Hari ke Depan</h2><p class="hint">Jumlah kiriman dengan stok tersisa per tanggal.</p></div>
      <span class="pill-tag">Batas waspada <?= $expSoon ?> hari</span>
    </div>
    <div class="card-body">
      <div class="expiry-chart">
        <?php for ($i = 0; $i < 7; $i++):
          $date = date('Y-m-d', strtotime("+$i days"));
          $count = $weekCounts[$date] ?? 0;
          $height = $count ? max(6, round(100 * $count / $chartMax)) : 2;
        ?>
          <div class="expiry-day" title="<?= e(fmt_date($date)) ?> · <?= $count ?> kiriman">
            <div class="chart-track" aria-hidden="true"><div class="chart-bar <?= $count ? '' : 'is-zero' ?>" style="--bar-height:<?= $height ?>%"></div></div>
            <small><?= e(date('d/m', strtotime($date))) ?></small>
            <div class="chart-value"><?= $count ?></div>
          </div>
        <?php endfor; ?>
      </div>
      <?php if (!$weekCounts): ?><p class="chart-empty-note">Tidak ada stok yang kedaluwarsa dalam 7 hari ke depan.</p><?php endif; ?>
    </div>
  </section>

  <?php if (can('stock')): ?>
  <section class="card">
    <div class="card-head">
      <h2>Perlu diperiksa</h2>
      <a class="btn btn-sm btn-ghost" href="?page=expiry">Lihat semua <?= icon('arrow', 15) ?></a>
    </div>
    <?php if (!$attention): ?><p class="card-body pick-muted">Semua stok dalam kondisi aman.</p><?php endif; ?>
    <div class="home-list">
      <?php foreach ($attention as $item): ?>
        <a class="home-row" href="<?= e(base_url('index.php?page=item&id=' . (int) $item['id'])) ?>">
          <span class="compact-icon <?= e($item['status']['tone']) ?>"><?= icon('box', 17) ?></span>
          <span class="home-row-text">
            <strong><?= e($item['name']) ?></strong>
            <small><?= e($item['location']) ?> · <?= fmt_num($item['stock']) ?> <?= e($item['unit']) ?>
              <?php if ($item['nearest_expiry']): ?> · Kedaluwarsa <?= e(fmt_date($item['nearest_expiry'])) ?><?php endif; ?>
            </small>
            <span class="badge <?= e($item['status']['tone']) ?>"><?= e($item['status']['label']) ?></span>
          </span>
          <?= icon('arrow', 16) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</div>

<?php if (can('history')): ?>
<section class="card overview-activity">
  <div class="card-head">
    <h2>Aktivitas Terbaru</h2>
    <a class="btn btn-sm btn-ghost" href="?page=history">Lihat riwayat <?= icon('arrow', 15) ?></a>
  </div>
  <?php if (!$activity): ?>
    <p class="card-body pick-muted">Belum ada aktivitas.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Barang</th><th>Jenis</th><th>Jumlah</th><th>Sumber atau tujuan</th><th>Waktu</th></tr></thead>
        <tbody>
          <?php foreach ($activity as $entry): $received = $entry['kind'] === 'in'; ?>
            <tr>
              <td><div class="cell-item"><span class="thumb"><?= icon('box', 17) ?></span><div><b><?= e($entry['name']) ?></b><small><?= e($entry['variant']) ?></small></div></div></td>
              <td><span class="badge <?= $received ? 'ok' : 'muted' ?>"><?= $received ? 'Masuk' : 'Keluar' ?></span></td>
              <td class="num activity-<?= $received ? 'in' : 'out' ?>"><?= $received ? '+' : '−' ?><?= fmt_num((float) $entry['qty']) ?> <?= e($entry['unit']) ?></td>
              <td><?= e($entry['info']) ?></td>
              <td><?= e(fmt_datetime($entry['at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
