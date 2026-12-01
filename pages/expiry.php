<?php
$expSoon = setting_int('expiry_soon_days', 60);
$today = date('Y-m-d');
$soon = date('Y-m-d', strtotime("+{$expSoon} days"));

$pdo = db();
$st = $pdo->prepare("SELECT b.*, i.name, i.variant, i.unit, i.location FROM batches b JOIN items i ON i.id = b.item_id WHERE b.qty_remaining > 0 AND b.expiry_date IS NOT NULL ORDER BY b.expiry_date ASC");
$st->execute();
$batches = $st->fetchAll();
$sumQty = array_reduce($batches, fn($c, $b) => $c + (float) $b['qty_remaining'], 0.0);

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <h1>Kedaluwarsa</h1>
    <div class="sub">Kelompok stok yang perlu segera dipakai sebelum tanggal kedaluwarsanya.</div>
  </div>
  <div class="toolbar">
    <a class="btn btn-sm" href="<?= e(base_url('index.php?page=export')) ?>"><?= icon('download') ?> Export</a>
  </div>
</div>

<div class="stats">
  <div class="stat">
    <div class="label"><?= icon('clock') ?> Hampir Kedaluwarsa</div>
    <div class="value" data-stat="hampir">-</div>
    <div class="foot">Dalam <?= $expSoon ?> hari ke depan</div>
  </div>
  <div class="stat danger">
    <div class="label"><?= icon('alert') ?> Sudah Kedaluwarsa</div>
    <div class="value" data-stat="lewat">-</div>
    <div class="foot">Tidak dialokasikan untuk pengeluaran</div>
  </div>
  <div class="stat">
    <div class="label"><?= icon('box') ?> Total Kelompok</div>
    <div class="value"><?= fmt_num(count($batches)) ?></div>
    <div class="foot">Memiliki tanggal kedaluwarsa</div>
  </div>
  <div class="stat">
    <div class="label"><?= icon('list') ?> Total Unit</div>
    <div class="value"><?= fmt_num($sumQty) ?></div>
    <div class="foot">Masih tersimpan</div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div class="chips">
      <button class="chip active" type="button" data-filter="hampir">Hampir kedaluwarsa</button>
      <button class="chip" type="button" data-filter="lewat">Sudah kedaluwarsa</button>
      <button class="chip" type="button" data-filter="all">Semua</button>
    </div>
    <span class="pill-tag">Urut tanggal kedaluwarsa</span>
  </div>

  <?php if (!$batches): ?>
    <div class="empty"><div class="big">OK</div>Belum ada kelompok stok dengan tanggal kedaluwarsa.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Barang</th>
          <th>Lokasi</th>
          <th class="right">Sisa</th>
          <th>Kedaluwarsa</th>
          <th>Keterangan</th>
          <th class="right">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($batches as $b): ?>
        <?php
        $isExpired = $b['expiry_date'] < $today;
        $isSoon = !$isExpired && $b['expiry_date'] <= $soon;
        $bucket = $isExpired ? 'lewat' : ($isSoon ? 'hampir' : 'aman');
        ?>
        <tr data-bucket="<?= $bucket ?>">
          <td>
            <a class="cell-item" href="<?= e(base_url('index.php?page=item&id=' . $b['item_id'])) ?>">
              <span class="thumb"><?= icon('baby', 17) ?></span>
              <span>
                <b><?= e($b['name']) ?></b>
                <small><?= e($b['variant'] ?: '-') ?> - masuk <?= e(fmt_date($b['received_at'])) ?></small>
              </span>
            </a>
          </td>
          <td><span class="pill-tag"><?= e($b['location']) ?></span></td>
          <td class="right num"><?= fmt_num((float) $b['qty_remaining']) ?> <span style="color:var(--muted-2);font-weight:400"><?= e($b['unit']) ?></span></td>
          <td><?= e(fmt_date($b['expiry_date'])) ?></td>
          <td><span class="badge <?= $isExpired ? 'danger' : 'warn' ?>"><?= e(expiry_label($b['expiry_date'])) ?></span></td>
          <td class="right">
            <?php if (!$isExpired): ?>
              <a class="btn btn-sm" href="<?= e(base_url('index.php?page=out&item=' . $b['item_id'])) ?>">Keluarkan</a>
            <?php else: ?>
              <span style="color:var(--muted-2);font-size:12px">Tidak dialokasikan</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-body" style="color:var(--muted);font-size:13px;line-height:1.7">
    <b style="color:var(--text)">Cara kerja</b><br>
    Kelompok stok yang sudah melewati tanggal kedaluwarsa tidak pernah ditawarkan saat pengeluaran barang.
    Batas waspada berjalan saat ini <b><?= $expSoon ?> hari</b> dan dapat diubah di menu Pengaturan.
  </div>
</div>
<script>
(() => {
  const rows = Array.from(document.querySelectorAll('tr[data-bucket]'));
  const chips = document.querySelectorAll('[data-filter]');
  const show = (f) => {
    rows.forEach(r => { r.style.display = (f === 'all' || r.dataset.bucket === f) ? '' : 'none'; });
    chips.forEach(c => c.classList.toggle('active', c.dataset.filter === f));
  };
  const count = (f) => rows.filter(r => r.dataset.bucket === f).length;
  document.querySelector('[data-stat=hampir]').textContent = count('hampir');
  document.querySelector('[data-stat=lewat]').textContent = count('lewat');
  chips.forEach(c => c.addEventListener('click', () => show(c.dataset.filter)));
  show('hampir');
})();
</script>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
