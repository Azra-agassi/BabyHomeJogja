<?php
declare(strict_types=1);
$page = 'item';
$title = 'Detail Barang';

$id = (int) input('id', '', $_GET);
$item = $id ? item_with_batches($id) : null;
if (!$item) {
    flash('error', 'Barang tidak ditemukan.');
    redirect('index.php?page=items');
}

$expSoon = setting_int('expiry_soon_days', DEFAULT_EXPIRY_SOON_DAYS);
$today = date('Y-m-d');
$soonDate = date('Y-m-d', strtotime("+{$expSoon} days"));
$total = 0.0;
$usable = 0.0;
$expiredQty = 0.0;
$nearest = null;
foreach ($item['batches'] as $b) {
    $q = (float) $b['qty_remaining'];
    $total += $q;
    if ($b['is_expired']) {
        $expiredQty += $q;
    } else {
        $usable += $q;
        if ($b['expiry_date'] !== null && ($nearest === null || $b['expiry_date'] < $nearest)) {
            $nearest = $b['expiry_date'];
        }
    }
}
$status = item_status([
    'stock' => $total,
    'low_stock_threshold' => $item['low_stock_threshold'],
    'nearest_expiry' => $nearest,
    'overdue_expiry' => $expiredQty > 0 ? $today : null,
], $today, $soonDate, $expSoon);

$history = db()->prepare("SELECT o.qty, o.dest, o.note, o.created_at, op.reversed_at, u.name AS by_name
                          FROM stock_out o LEFT JOIN users u ON u.id = o.created_by LEFT JOIN stock_operations op ON op.id=o.operation_id
                          WHERE o.item_id = ? ORDER BY o.created_at DESC, o.id DESC LIMIT 20");
$history->execute([$id]);
$history = $history->fetchAll();

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <a href="<?= e(base_url('index.php?page=items')) ?>" style="color:var(--muted-2);font-size:12.5px">← Kembali ke stok</a>
    <h1 style="margin-top:6px"><?= e($item['name']) ?></h1>
    <div class="sub"><?= e($item['variant'] ?: $item['category']) ?> - <span class="mono"><?= e($item['sku']) ?></span></div>
  </div>
  <div class="toolbar">
    <?php if (can('receive')): ?><a class="btn btn-sm" href="<?= e(base_url('index.php?page=in&item=' . $item['id'])) ?>"><?= icon('in') ?> Barang Masuk</a><?php endif; ?>
    <?php if (can('take')): ?><a class="btn btn-primary btn-sm" href="<?= e(base_url('index.php?page=out&item=' . $item['id'])) ?>"><?= icon('out') ?> Barang Keluar</a><?php endif; ?>
  </div>
</div>

<div class="stats">
  <div class="stat">
    <div class="label"><?= icon('box') ?> Total Stok</div>
    <div class="value"><?= fmt_num($total) ?> <span style="font-size:14px;color:var(--muted);font-weight:500"><?= e($item['unit']) ?></span></div>
    <div class="foot"><?= count($item['batches']) ?> kelompok aktif</div>
  </div>
  <div class="stat <?= $expiredQty > 0 ? 'danger' : '' ?>">
    <div class="label"><?= icon('check') ?> Layak Pakai</div>
    <div class="value"><?= fmt_num($usable) ?></div>
    <div class="foot"><?= $expiredQty > 0 ? fmt_num($expiredQty) . ' unit kedaluwarsa' : 'Tidak ada stok kedaluwarsa' ?></div>
  </div>
  <div class="stat <?= $nearest && $nearest <= $soonDate ? 'warn' : '' ?>">
    <div class="label"><?= icon('clock') ?> Kedaluwarsa Terdekat</div>
    <div class="value" style="font-size:19px"><?= e($nearest ? fmt_date($nearest) : '-') ?></div>
    <div class="foot"><?= $nearest ? e(expiry_label($nearest)) : 'Tanpa tanggal kedaluwarsa' ?></div>
  </div>
  <div class="stat">
    <div class="label"><?= icon('gear') ?> Status</div>
    <div class="value" style="font-size:16px;padding-top:6px"><span class="badge <?= e($status['tone']) ?>"><?= e($status['label']) ?></span></div>
    <div class="foot">Lokasi: <?= e($item['location']) ?></div>
  </div>
</div>

<div class="two-col">
  <div class="card">
    <div class="card-head">
      <div><h2>Kelompok Stok</h2><div class="hint">Urut sesuai prioritas pengambilan</div></div>
      <span class="pill-tag">FEFO lalu FIFO</span>
    </div>
    <?php if (!$item['batches']): ?>
      <div class="empty"><div class="big"></div>Belum ada stok untuk barang ini.</div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Masuk</th>
            <th>Kedaluwarsa</th>
            <th class="right">Awal</th>
            <th class="right">Sisa</th>
            <?php if (can('history')): ?><th>Sumber</th><?php endif; ?>
            <?php if ($user['role'] === 'admin'): ?><th></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php $n = 1; foreach ($item['batches'] as $b): ?>
          <tr>
            <td class="mono"><?= $b['is_expired'] ? '-' : $n++ ?></td>
            <td><?= e(fmt_date($b['received_at'])) ?></td>
            <td>
              <?= e($b['expiry_date'] ? fmt_date($b['expiry_date']) : '-') ?>
              <?php if ($b['is_expired']): ?>
                <div style="margin-top:3px"><span class="badge danger">Kedaluwarsa</span></div>
              <?php elseif ($b['expiry_date']): ?>
                <div style="font-size:11px;color:var(--muted-2)"><?= e(expiry_label($b['expiry_date'])) ?></div>
              <?php endif; ?>
            </td>
            <td class="right mono"><?= fmt_num((float) $b['qty_in']) ?></td>
            <td class="right num"><?= fmt_num((float) $b['qty_remaining']) ?></td>
            <?php if (can('history')): ?>
            <td>
              <span class="pill-tag"><?= e($b['source']) ?></span>
              <?php if ($b['note']): ?><div style="font-size:11px;color:var(--muted-2);margin-top:3px"><?= e($b['note']) ?></div><?php endif; ?>
            </td>
            <?php endif; ?>
            <?php if ($user['role'] === 'admin'): ?>
            <td class="right">
              <form method="post" action="<?= e(base_url('index.php?do=batch.delete')) ?>" data-confirm="Hapus kelompok ini beserta riwayat keluarnya?" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                <button class="btn btn-sm btn-ghost" title="Hapus"><?= icon('trash', 15) ?></button>
              </form>
            </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php if (can('history')): ?>
  <div class="card">
    <div class="card-head"><div><h2>Riwayat Keluar</h2><div class="hint">20 transaksi terakhir</div></div></div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:2px">
      <?php if (!$history): ?><div class="empty">Belum ada pengeluaran.</div><?php endif; ?>
      <?php foreach ($history as $h): ?>
        <div class="plan-row">
          <span class="step" style="color:var(--warn);border-color:var(--line)">−</span>
          <div class="grow">
            <b><?= e($h['dest']) ?></b>
            <small><?= e(fmt_datetime($h['created_at'])) ?><?= $h['by_name'] ? ' - ' . e($h['by_name']) : '' ?><?= $h['note'] ? ' - ' . e($h['note']) : '' ?></small>
          </div>
          <span class="plan-qty" style="color:var(--warn)"><?= !empty($h['reversed_at']) ? 'Dibatalkan · ' : '' ?><?= fmt_num((float) $h['qty']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if (can('edit_item')): ?>
<div class="card">
  <div class="card-head"><div><h2>Data Barang</h2><div class="hint">Perubahan di sini tidak memengaruhi stok.</div></div>
    <form method="post" action="<?= e(base_url('index.php?do=item.toggle')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
      <button class="btn btn-sm btn-ghost" type="submit"><?= $item['is_active'] ? 'Nonaktifkan barang' : 'Aktifkan kembali' ?></button>
    </form>
  </div>
  <form class="card-body" method="post" action="<?= e(base_url('index.php?do=item.update')) ?>" data-once>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
    <div class="form-grid">
      <div class="field"><label>Nama barang</label><input type="text" name="name" required value="<?= e($item['name']) ?>"></div>
      <div class="field"><label>Varian</label><input type="text" name="variant" value="<?= e($item['variant']) ?>"></div>
      <div class="field"><label>Kategori</label>
        <select name="category">
          <?php foreach (category_choices() as $c): ?>
            <option <?= $item['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Satuan</label>
        <select name="unit">
          <?php foreach (['kaleng', 'box', 'pcs', 'pack', 'botol', 'sachet'] as $u): ?>
            <option <?= $item['unit'] === $u ? 'selected' : '' ?>><?= e($u) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if (can('location')): ?>
      <div class="field">
        <label for="item-location">Lokasi rak</label>
        <input id="item-location" type="text" name="location" maxlength="60" list="item-racks" value="<?= e($item['location']) ?>" placeholder="Contoh: Rak 1">
        <datalist id="item-racks">
          <?php foreach (locations_list() as $rack): ?><option value="<?= e($rack) ?>"><?php endforeach; ?>
        </datalist>
        <p class="pick-muted">Pilih rak yang sudah ada atau ketik nama rak baru.</p>
      </div>
      <?php endif; ?>
      <div class="field"><label>Kode barang</label><input type="text" name="sku" value="<?= e($item['sku']) ?>"></div>
      <div class="field"><label>Batas stok menipis</label><input type="number" name="low_stock_threshold" min="0" value="<?= (int) $item['low_stock_threshold'] ?>"></div>
      <div class="field"><label>Catatan</label><input type="text" name="notes" value="<?= e($item['notes']) ?>"></div>
      <div class="field span-2">
        <label style="display:flex;gap:9px;align-items:center;color:var(--text);font-size:13px">
          <input type="checkbox" name="requires_expiry" <?= $item['requires_expiry'] ? 'checked' : '' ?> style="width:16px;height:16px;accent-color:var(--brand)">
          Wajib mencantumkan tanggal kedaluwarsa
        </label>
      </div>
      <div class="span-2 form-actions">
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan Perubahan</button>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>
<?php if (can('location') && !can('edit_item')): ?>
<section class="card">
  <div class="card-head"><h2>Lokasi penyimpanan</h2></div>
  <form class="card-body" method="post" action="?do=item.location" data-once>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
    <label class="field">Lokasi rak
      <input name="location" list="item-racks" maxlength="60" required value="<?= e($item['location']) ?>">
    </label>
    <datalist id="item-racks">
      <?php foreach (locations_list() as $rack): ?><option value="<?= e($rack) ?>"><?php endforeach; ?>
    </datalist>
    <div class="form-actions"><button class="btn btn-primary">Simpan lokasi</button></div>
  </form>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
