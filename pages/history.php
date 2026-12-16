<?php
declare(strict_types=1);
$page = 'history';
$title = 'Riwayat';
$kind = input('kind', 'all', $_GET);

$pdo = db();
$out = $pdo->query("SELECT o.created_at AS at, 'out' AS kind, i.name, i.variant, i.unit, i.location, o.qty, o.dest AS info, o.note, op.reversed_at, u.name AS by_name
                    FROM stock_out o JOIN items i ON i.id = o.item_id LEFT JOIN users u ON u.id = o.created_by LEFT JOIN stock_operations op ON op.id=o.operation_id
                    ORDER BY o.created_at DESC, o.id DESC LIMIT 80")->fetchAll();
$donationColumn = defined('PRACTICE_REQUEST') ? 'NULL AS donation_id' : 'd.donation_id';
$donationJoin = defined('PRACTICE_REQUEST') ? '' : 'LEFT JOIN donation_batches d ON d.batch_id=b.id';
$in = $pdo->query("SELECT b.id AS batch_id, b.created_at AS at, 'in' AS kind, i.name, i.variant, i.unit, i.location, b.qty_in AS qty, b.source AS info, b.note, u.name AS by_name, $donationColumn,
                   EXISTS(SELECT 1 FROM batch_unit_photos p WHERE p.batch_id=b.id) AS has_unit_photos
                   FROM batches b JOIN items i ON i.id = b.item_id LEFT JOIN users u ON u.id = b.created_by
                   $donationJoin
                   ORDER BY b.created_at DESC, b.id DESC LIMIT 80")->fetchAll();

$rows = match ($kind) {
    'in' => $in,
    'out' => $out,
    default => array_slice(array_merge($out, $in), 0, 100),
};
if ($kind === 'all') {
    usort($rows, fn($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
}

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <h1>Riwayat Pergerakan</h1>
    <div class="sub">Catatan semua barang masuk dan keluar.</div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <form class="chips" method="get" action="<?= e(base_url('index.php')) ?>">
      <input type="hidden" name="page" value="history">
      <button class="chip <?= $kind === 'all' ? 'active' : '' ?>" name="kind" value="all" type="submit">Semua</button>
      <button class="chip <?= $kind === 'in' ? 'active' : '' ?>" name="kind" value="in" type="submit">Masuk</button>
      <button class="chip <?= $kind === 'out' ? 'active' : '' ?>" name="kind" value="out" type="submit">Keluar</button>
    </form>
    <span class="pill-tag"><?= fmt_num(count($rows)) ?> catatan</span>
  </div>

  <?php if (!$rows): ?>
    <div class="empty">Belum ada pergerakan stok.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Waktu</th>
          <th>Jenis</th>
          <th>Barang</th>
          <th>Lokasi</th>
          <th class="right">Jumlah</th>
          <th>Keterangan</th>
          <th>Dicatat oleh</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td style="white-space:nowrap"><?= e(fmt_datetime($r['at'])) ?></td>
          <td>
            <span class="badge <?= $r['kind'] === 'in' ? 'ok' : 'warn' ?>"><?= $r['kind'] === 'in' ? 'Masuk' : (!empty($r['reversed_at']) ? 'Dibatalkan' : 'Keluar') ?></span>
          </td>
          <td>
            <b><?= e($r['name']) ?></b>
            <?php if ($r['variant']): ?><div style="font-size:11.5px;color:var(--muted-2)"><?= e($r['variant']) ?></div><?php endif; ?>
          </td>
          <td><span class="pill-tag"><?= e($r['location']) ?></span></td>
          <td class="right num" style="color:<?= $r['kind'] === 'in' ? 'var(--ok)' : 'var(--warn)' ?>">
            <?= $r['kind'] === 'in' ? '+' : '−' ?><?= fmt_num((float) $r['qty']) ?>
            <span style="color:var(--muted-2);font-weight:400"><?= e($r['unit']) ?></span>
          </td>
          <td>
            <?= $r['kind'] === 'in' ? 'Dari ' : 'Ke ' ?><?= e($r['info']) ?>
            <?php if ($r['kind'] === 'in'): ?>
              <?php if ($r['donation_id'] && can('donation_view')): ?>
                <div><a class="btn btn-sm btn-ghost" href="<?= e(base_url('index.php?page=donations&id=' . (int) $r['donation_id'])) ?>">Lihat donasi</a></div>
              <?php endif; ?>
              <?php if ($r['has_unit_photos'] || !$r['donation_id']): ?>
                <div><a class="btn btn-sm btn-ghost" href="<?= e(base_url('index.php?page=photos&view_batch=' . (int) $r['batch_id'])) ?>">Lihat foto satuan</a></div>
              <?php endif; ?>
            <?php endif; ?>
            <?php if ($r['note']): ?><div style="font-size:11.5px;color:var(--muted-2)"><?= e($r['note']) ?></div><?php endif; ?>
          </td>
          <td style="color:var(--muted)"><?= e($r['by_name'] ?: '-') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
