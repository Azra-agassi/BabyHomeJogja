<?php
declare(strict_types=1);
$page = 'overview';
$title = 'Ringkasan gudang';

$stats = dashboard_stats();
$rows = stock_summary(['only_active' => true]);
$expSoon = setting_int('expiry_soon_days', DEFAULT_EXPIRY_SOON_DAYS);
$org = setting('org_name', 'Jogja Baby Home');

$start = strtotime(date('Y-m-d'));
$labels = [];
for ($i = 0; $i < 7; $i++) {
    $labels[date('Y-m-d', strtotime("+{$i} days", $start))] = date('d', strtotime("+{$i} days", $start));
}

$attention = array_slice(array_values(array_filter($rows, fn($r) => in_array($r['status']['key'], ['lewat', 'hampir', 'menipis', 'kosong'], true))), 0, 6);
$activity = recent_activity(7);

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <h1>Ringkasan gudang</h1>
    <div class="sub">Selamat datang, <?= e($user['name']) ?>. Berikut ringkasan gudang hari ini.</div>
  </div>
  <div class="toolbar">
    <a class="btn btn-sm" href="<?= e(base_url('index.php?page=export')) ?>"><?= icon('download') ?> Export CSV</a>
    <a class="btn btn-primary btn-sm" href="<?= e(base_url('index.php?page=in')) ?>"><?= icon('plus') ?> Tambah Barang Masuk</a>
  </div>
</div>

<div class="stats">
  <div class="stat">
    <div class="label"><?= icon('box') ?> Total Jenis Barang</div>
    <div class="value"><?= fmt_num($stats['items']) ?></div>
    <div class="foot"><?= fmt_num($stats['units'], 0) ?> unit tersedia di gudang</div>
  </div>
  <div class="stat warn">
    <div class="label"><?= icon('alert') ?> Stok Menipis</div>
    <div class="value"><?= fmt_num($stats['low']) ?></div>
    <div class="foot">Perlu diajukan pengadaan / donasi</div>
  </div>
  <div class="stat danger">
    <div class="label"><?= icon('clock') ?> Kedaluwarsa</div>
    <div class="value"><?= fmt_num($stats['expiring'] + $stats['expired']) ?></div>
    <div class="foot"><?= fmt_num($stats['expiring']) ?> hampir - <?= fmt_num($stats['expired']) ?> lewat</div>
  </div>
  <div class="stat">
    <div class="label"><?= icon('out') ?> Keluar Hari Ini</div>
    <div class="value"><?= fmt_num($stats['out_today']) ?></div>
    <div class="foot">Masuk hari ini: <?= fmt_num($stats['in_today']) ?> unit</div>
  </div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head">
      <div>
        <h2>Perlu Diperhatikan</h2>
        <div class="hint">Barang yang harus diprioritaskan diambil atau diajukan</div>
      </div>
      <a class="btn btn-sm btn-ghost" href="<?= e(base_url('index.php?page=expiry')) ?>">Lihat semua <?= icon('arrow') ?></a>
    </div>
    <?php if (!$attention): ?>
      <div class="empty"><div class="big">OK</div>Semua stok dalam kondisi aman.</div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Barang</th>
            <th class="right">Stok</th>
            <th>Kedaluwarsa</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($attention as $r): ?>
          <tr onclick="location.href='<?= e(base_url('index.php?page=item&id=' . $r['id'])) ?>'" style="cursor:pointer">
            <td>
              <div class="cell-item">
                <span class="thumb"><?= icon('baby', 17) ?></span>
                <div>
                  <b><?= e($r['name']) ?></b>
                  <small><?= e($r['location']) ?> - <?= e($r['sku']) ?></small>
                </div>
              </div>
            </td>
            <td class="right num"><?= fmt_num($r['stock']) ?> <span style="color:var(--muted-2);font-weight:400"><?= e($r['unit']) ?></span></td>
            <td style="white-space:nowrap">
              <?php if ($r['nearest_expiry']): ?>
                <?= e(fmt_date($r['nearest_expiry'])) ?>
                <div style="font-size:11.5px;color:var(--muted-2)"><?= e(expiry_label($r['nearest_expiry'])) ?></div>
              <?php else: ?>
                <span style="color:var(--muted-2)">-</span>
              <?php endif; ?>
            </td>
            <td><span class="badge <?= e($r['status']['tone']) ?>"><?= e($r['status']['label']) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head">
      <div>
        <h2>Aktivitas Terbaru</h2>
        <div class="hint">Arus barang masuk dan keluar</div>
      </div>
    </div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:2px">
      <?php if (!$activity): ?>
        <div class="empty">Belum ada aktivitas.</div>
      <?php endif; ?>
      <?php foreach ($activity as $a): ?>
        <div class="plan-row">
          <span class="step" style="<?= $a['kind'] === 'in' ? 'color:#7ee2a4;border-color:rgba(34,197,94,.4)' : 'color:#f7c56e;border-color:rgba(245,180,64,.4)' ?>">
            <?= $a['kind'] === 'in' ? '+' : '−' ?>
          </span>
          <div class="grow">
            <b><?= e($a['name']) ?><?= $a['variant'] ? ' - ' . e($a['variant']) : '' ?></b>
            <small><?= $a['kind'] === 'in' ? 'Masuk dari ' : 'Keluar ke ' ?><?= e($a['info']) ?> - <?= e(fmt_datetime($a['at'])) ?></small>
          </div>
          <span class="plan-qty" style="<?= $a['kind'] === 'in' ? '' : 'color:#f7c56e' ?>">
            <?= $a['kind'] === 'in' ? '+' : '−' ?><?= fmt_num((float) $a['qty']) ?> <?= e($a['unit']) ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div>
      <h2>Kedaluwarsa 7 Hari ke Depan</h2>
      <div class="hint">Kelompok stok yang tanggal kedaluwarsanya jatuh pada tiap hari</div>
    </div>
    <span class="pill-tag">Batas waspada: <?= $expSoon ?> hari</span>
  </div>
  <div class="card-body">
    <?php
    $weekCounts = [];
    foreach (db()->query("SELECT expiry_date, COUNT(*) c FROM batches WHERE qty_remaining > 0 AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 6 DAY) GROUP BY expiry_date") as $b) {
        $weekCounts[$b['expiry_date']] = (int) $b['c'];
    }
    $weekTotal = array_sum($weekCounts);
    ?>
    <?php if ($weekTotal === 0): ?>
      <div class="empty" style="padding:26px 10px">Tidak ada stok yang kedaluwarsa dalam 7 hari ke depan.</div>
    <?php else: ?>
    <?php $max = max($weekCounts); ?>
    <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:10px">
      <?php foreach ($labels as $date => $day): $c = $weekCounts[$date] ?? 0; ?>
        <div title="<?= e(fmt_date($date)) ?>">
          <div style="height:60px;display:flex;align-items:flex-end">
            <div style="width:100%;height:<?= $c ? 20 + (int) (($c / $max) * 40) : 8 ?>px;border-radius:8px 8px 4px 4px;background:<?= $c ? 'linear-gradient(180deg,#f7c56e,rgba(245,180,64,.15))' : 'rgba(139,163,160,.10)' ?>"></div>
          </div>
          <div style="text-align:center;font-size:11px;color:var(--muted-2);margin-top:7px"><?= e($day) ?></div>
          <div style="text-align:center;font-size:11.5px;font-weight:600;color:<?= $c ? '#f7c56e' : 'var(--muted-2)' ?>"><?= $c ? $c . ' batch' : '-' ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
