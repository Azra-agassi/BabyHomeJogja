<?php
$page = 'dashboard';
$title = 'Beranda';
$activity = recent_activity(3);
$alerts = array_filter(stock_summary(['only_active' => true]), fn($r) => $r['status']['key'] !== 'aman');
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head"><h1>Gudang Baby Home</h1></div>
<div class="daily-actions">
<?php foreach (['in' => ['Terima barang','in'], 'out' => ['Ambil barang','out'], 'check' => ['Cek stok','search']] as $route => [$label,$symbol]): ?>
<a class="card daily-action" href="?page=<?= $route ?>"><?= icon($symbol,26) ?><?= $label ?></a>
<?php endforeach; ?>
</div>
<section class="card card-body daily-list"><h2>Catatan terakhir</h2>
<?php if (!$activity): ?><p>Belum ada pencatatan.</p><?php endif; ?>
<?php foreach ($activity as $r): ?><p><b><?= e($r['name'].' '.$r['variant']) ?></b><br><?= fmt_num((float)$r['qty']) ?> <?= e($r['unit']) ?> <?= $r['kind']==='in'?'diterima':'diambil' ?> · <?= e(fmt_date(substr($r['at'],0,10))) ?></p><?php endforeach; ?>
<?php if ($mode === 'advanced'): ?><a href="?page=history">Lihat riwayat →</a><?php endif; ?></section>
<?php if ($alerts): ?><section class="card card-body daily-list"><h2>Perlu diperiksa</h2>
<?php foreach (array_slice($alerts,0,3) as $r): ?><a href="<?= e(base_url($mode === 'easy' ? 'index.php?page=out&q=' . rawurlencode($r['sku']) : 'index.php?page=item&id=' . (int) $r['id'])) ?>"><?= e($r['name'].' '.$r['variant']) ?> · <?= e($r['status']['label']) ?> · <?= fmt_num((float)$r['usable']) ?> <?= e($r['unit']) ?> layak pakai →</a><?php endforeach; ?></section><?php endif; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
