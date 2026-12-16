<?php
declare(strict_types=1);
$page = 'items';
$title = 'Stok Barang';

$q = input('q', '', $_GET);
$cat = input('category', '', $_GET);
$status = input('status', '', $_GET);
$filter = input('filter', '', $_GET);

$rows = stock_summary(['q' => $q, 'category' => $cat, 'status' => $status]);
if ($filter === 'menipis') {
    $rows = array_values(array_filter($rows, fn($r) => in_array($r['status']['key'], ['menipis', 'kosong'], true)));
} elseif ($filter === 'hampir') {
    $rows = array_values(array_filter($rows, fn($r) => in_array($r['status']['key'], ['hampir', 'lewat'], true)));
}
$cats = categories_list();
$deleteId = filter_var(input('delete', '', $_GET), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$deleteItem = null;
if ($deleteId !== false) {
    require_permission('delete_item');
    $find = db()->prepare('SELECT id, sku, name FROM items WHERE id=?');
    $find->execute([$deleteId]);
    $deleteItem = $find->fetch();
}
$showForm = can('create_item') && $mode === 'advanced' && (isset($_GET['new']) || $filter === 'baru');

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <h1>Stok Barang</h1>
    <div class="sub"><?= fmt_num(count($rows)) ?> jenis barang tercatat</div>
  </div>
  <div class="toolbar">
    <?php require __DIR__ . '/../app/export_menu.php'; ?>
    <?php if ($mode === 'advanced' && can('create_item')): ?>
    <a class="btn btn-primary btn-sm" href="<?= e(base_url('index.php?page=items&new=1')) ?>"><?= icon('plus') ?> Tambah Barang</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($deleteId !== false): ?>
  <section class="card card-body daily-list" id="konfirmasi-hapus">
    <?php if ($deleteItem): ?>
      <h2>Hapus barang permanen?</h2>
      <p><strong><?= e($deleteItem['name']) ?></strong> · <?= e($deleteItem['sku']) ?></p>
      <p>Barang, foto, stok, dan riwayat terkait akan terhapus permanen.</p>
      <form class="toolbar" method="post" action="<?= e(base_url('index.php?do=item.delete')) ?>" data-once>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $deleteItem['id'] ?>">
        <a class="btn" href="<?= e(base_url('index.php?page=items')) ?>">Batal</a>
        <button class="btn btn-danger" type="submit">Hapus permanen</button>
      </form>
    <?php else: ?>
      <p>Barang sudah dihapus atau tidak ditemukan.</p>
      <a href="<?= e(base_url('index.php?page=items')) ?>">Kembali ke daftar barang</a>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($showForm): ?>
<div class="card">
  <div class="card-head">
    <div><h2>Barang Baru</h2><div class="hint">Data induk barang. Stok masuk dicatat terpisah.</div></div>
    <a class="btn btn-sm btn-ghost" href="<?= e(base_url('index.php?page=items')) ?>">Tutup</a>
  </div>
  <form class="card-body" method="post" action="<?= e(base_url('index.php?do=item.save')) ?>" data-once>
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="field">
        <label>Nama barang <span class="req">*</span></label>
        <input type="text" name="name" required placeholder="Contoh: Susu Formula SGM 1+" value="<?= e(old('name')) ?>">
      </div>
      <div class="field">
        <label>Varian / keterangan usia</label>
        <input type="text" name="variant" placeholder="Contoh: 0-6 bulan, 400 g" value="<?= e(old('variant')) ?>">
      </div>
      <div class="field">
        <label>Kategori</label>
        <select name="category">
          <?php foreach (category_choices() as $c): ?>
            <option <?= old('category') === $c ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Satuan</label>
        <select name="unit">
          <?php foreach (['kaleng', 'box', 'pcs', 'pack', 'botol', 'sachet'] as $u): ?>
            <option <?= old('unit', ['unit' => 'kaleng']) === $u ? 'selected' : '' ?>><?= e($u) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Lokasi penyimpanan</label>
        <input type="text" name="location" list="loc-list" placeholder="Contoh: Rak A1" value="<?= e(old('location')) ?>">
        <datalist id="loc-list">
          <?php foreach (locations_list() as $l): ?><option value="<?= e($l) ?>"><?php endforeach; ?>
        </datalist>
      </div>
      <div class="field">
        <label>Kode barang</label>
        <input type="text" name="sku" placeholder="Kosongkan untuk otomatis" value="<?= e(old('sku')) ?>">
      </div>
      <div class="field">
        <label>Batas stok menipis</label>
        <input type="number" name="low_stock_threshold" min="0" step="1" value="<?= e(old('low_stock_threshold', ['low_stock_threshold' => '5'])) ?>">
      </div>
      <div class="field">
        <label>Catatan</label>
        <input type="text" name="notes" placeholder="Opsional" value="<?= e(old('notes')) ?>">
      </div>
      <div class="field span-2">
        <label style="display:flex;gap:9px;align-items:center;color:var(--text);font-size:13px">
          <input type="checkbox" name="requires_expiry" checked style="width:16px;height:16px;accent-color:var(--brand)">
          Barang ini wajib mencantumkan tanggal kedaluwarsa
        </label>
      </div>
      <div class="span-2 form-actions">
        <a class="btn btn-ghost" href="<?= e(base_url('index.php?page=items')) ?>">Batal</a>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan Barang</button>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <form class="chips" method="get" action="<?= e(base_url('index.php')) ?>">
      <input type="hidden" name="page" value="items">
      <a class="chip <?= $status === '' && $filter === '' ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=items')) ?>">Semua</a>
      <a class="chip <?= $status === 'aman' ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=items&status=aman')) ?>">Aman</a>
      <a class="chip <?= $status === 'menipis' ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=items&status=menipis')) ?>">Menipis</a>
      <a class="chip <?= $status === 'hampir' ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=items&status=hampir')) ?>">Hampir kedaluwarsa</a>
      <a class="chip <?= $status === 'lewat' ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=items&status=lewat')) ?>">Kedaluwarsa</a>
      <a class="chip <?= $status === 'kosong' ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=items&status=kosong')) ?>">Habis</a>
    </form>
    <form class="toolbar" method="get" action="<?= e(base_url('index.php')) ?>">
      <input type="hidden" name="page" value="items">
      <input type="search" name="q" placeholder="Cari nama / kode" value="<?= e($q) ?>" style="width:190px">
      <select name="category" style="width:150px">
        <option value="">Semua kategori</option>
        <?php foreach ($cats as $c): ?>
          <option <?= $cat === $c ? 'selected' : '' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-sm" type="submit">Terapkan</button>
    </form>
  </div>

  <?php if (!$rows): ?>
    <div class="empty">
      <div class="big"></div>
      Belum ada barang yang cocok.<br>
    <?php if ($mode === 'advanced' && can('create_item')): ?>
      <a class="btn btn-primary btn-sm" style="margin-top:14px" href="<?= e(base_url('index.php?page=items&new=1')) ?>">Tambah barang pertama</a>
    <?php endif; ?>
    </div>
  <?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Nama Barang</th>
          <th>Kategori</th>
          <th class="right">Stok</th>
          <th>Lokasi</th>
          <th>Kedaluwarsa</th>
          <th>Status</th>
          <th class="right">Aksi</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['sku']) ?></td>
          <td>
            <a class="cell-item" href="<?= e(base_url('index.php?page=item&id=' . $r['id'])) ?>">
              <span class="thumb"><?= icon('baby', 17) ?></span>
              <span>
                <b><?= e($r['name']) ?></b>
                <small><?= e($r['variant'] ?: '-') ?> - <?= (int) $r['batch_count'] ?> batch</small>
              </span>
            </a>
          </td>
          <td><span class="pill-tag"><?= e($r['category']) ?></span></td>
          <td class="right num">
            <?= fmt_num($r['stock']) ?>
            <div style="font-size:11px;color:var(--muted-2);font-weight:400"><?= e($r['unit']) ?></div>
          </td>
          <td><?= e($r['location']) ?></td>
          <td>
            <?php if ($r['nearest_expiry']): ?>
              <?= e(fmt_date($r['nearest_expiry'])) ?>
              <div style="font-size:11px;color:<?= $r['status']['key'] === 'lewat' ? 'var(--danger)' : 'var(--muted-2)' ?>"><?= e(expiry_label($r['nearest_expiry'])) ?></div>
            <?php else: ?>
              <span style="color:var(--muted-2)">-</span>
            <?php endif; ?>
          </td>
          <td><span class="badge <?= e($r['status']['tone']) ?>"><?= e($r['status']['label']) ?></span></td>
          <td class="right">
            <?php if (can('take')): ?><a class="btn btn-sm btn-ghost" href="<?= e(base_url('index.php?page=out&item=' . $r['id'])) ?>" title="Ambil stok"><?= icon('minus', 15) ?></a><?php endif; ?>
            <?php if (can('receive')): ?><a class="btn btn-sm btn-ghost" href="<?= e(base_url('index.php?page=in&item=' . $r['id'])) ?>" title="Tambah stok"><?= icon('plus', 15) ?></a><?php endif; ?>
            <?php if (can('delete_item')): ?>
              <a class="btn btn-sm btn-danger" href="<?= e(base_url('index.php?page=items&delete=' . (int) $r['id'] . '#konfirmasi-hapus')) ?>">Hapus barang</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
