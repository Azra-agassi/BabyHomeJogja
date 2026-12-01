<?php
declare(strict_types=1);
$page = 'in';
$title = 'Terima barang';

$preselect = (int) input('item', '', $_GET);
$isNew = input('mode', '', $_GET) === 'new';
$allItems = stock_summary(['only_active' => true]);

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <h1>Terima barang</h1>

  </div>
  <div class="toolbar">
    <a class="btn btn-sm <?= !$isNew ? 'btn-primary' : '' ?>" href="<?= e(base_url('index.php?page=in')) ?>">Barang Sudah Terdaftar</a>
    <a class="btn btn-sm <?= $isNew ? 'btn-primary' : '' ?>" href="<?= e(base_url('index.php?page=in&mode=new')) ?>">Barang Baru</a>
  </div>
</div>

<div class="daily-form">
  <div class="card">
    <div class="card-head">
      <div><h2><?= $isNew ? 'Barang Belum Terdaftar' : 'Penerimaan Barang' ?></h2>
        <div class="hint">Satu kiriman = satu kelompok dengan tanggal kedaluwarsa sendiri.</div>
      </div>
    </div>
    <form class="card-body" method="post" action="<?= e(base_url('index.php?do=in.save')) ?>" data-once>
      <?= csrf_field() ?>
      <div class="form-grid">
        <?php if ($isNew): ?>
          <div class="field span-2">
            <label>Nama barang <span class="req">*</span></label>
            <input type="text" name="new_name" required placeholder="Contoh: Susu Formula Bebelac 1" value="<?= e(old('new_name')) ?>">
          </div>
          <div class="field">
            <label>Varian / keterangan</label>
            <input type="text" name="new_variant" placeholder="0-6 bulan - 400 g" value="<?= e(old('new_variant')) ?>">
          </div>
          <div class="field">
            <label>Kategori</label>
            <select name="new_category">
              <?php foreach (['Susu Formula', 'Pampers', 'Makanan Bayi', 'Sabun & Perawatan', 'Alat Kesehatan', 'Lainnya'] as $c): ?>
                <option><?= e($c) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Satuan</label>
            <select name="new_unit">
              <?php foreach (['kaleng', 'box', 'pcs', 'pack', 'botol', 'sachet'] as $u): ?><option><?= e($u) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label>Lokasi penyimpanan</label>
            <input type="text" name="new_location" placeholder="Rak A1" value="<?= e(old('new_location')) ?>">
          </div>
        <?php else: ?>
          <div class="field span-2">
            <label>Barang <span class="req">*</span></label>
            <input type="search" data-find-item aria-label="Cari barang" placeholder="Cari nama atau varian…" hidden>
            <select name="item_id" required>
              <option value="">- Pilih barang -</option>
              <?php foreach ($allItems as $it): ?>
                <option value="<?= (int) $it['id'] ?>" <?= $preselect === (int) $it['id'] ? 'selected' : '' ?>>
                  <?= e($it['name']) ?><?= $it['variant'] ? ' - ' . e($it['variant']) : '' ?> · <?= e($it['unit']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>

        <div class="field">
          <label>Jumlah masuk <span class="req">*</span></label>
          <input type="number" name="qty" min="0.01" step="0.01" required placeholder="0" value="<?= e(old('qty')) ?>">
        </div>
        <div class="field">
          <label>Tanggal terima</label>
          <input type="date" name="received_at" value="<?= e(old('received_at', ['received_at' => date('Y-m-d')])) ?>">
        </div>
        <div class="field">
          <label>Tanggal kedaluwarsa</label>
          <input type="date" name="expiry_date" value="<?= e(old('expiry_date')) ?>">
        </div>
        <div class="field">
          <label>Sumber / donatur</label>
          <input type="text" name="source" list="src-list" placeholder="Donasi" value="<?= e(old('source', ['source' => 'Donasi'])) ?>">
          <datalist id="src-list">
            <option value="Donasi"><option value="Pengadaan"><option value="Kementerian Sosial"><option value="Relawan">
          </datalist>
        </div>
        <details class="span-2"><summary>Tambahkan catatan</summary><div class="field">
          <label>Catatan</label>
          <textarea name="note" placeholder="Nomor surat, kondisi barang, dsb."><?= e(old('note')) ?></textarea>
        </div></details>
        <div class="span-2 form-actions">
          <a class="btn btn-ghost" href="<?= e(base_url('index.php?page=items')) ?>">Batal</a>
          <button class="btn btn-primary" type="submit"><?= icon('in') ?> Simpan penerimaan</button>
        </div>
      </div>
    </form>
  </div>

</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
