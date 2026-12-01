<?php
declare(strict_types=1);
$page = 'in';
$title = 'Terima barang';
$items = stock_summary(['only_active' => true]);
$photos = item_photo_ids(array_column($items, 'id'));
$draft = $_SESSION['receive.list.draft'] ?? [];
unset($_SESSION['receive.list.draft']);
$preselect = input('item', '', $_GET);
$rows = ($draft['rows'] ?? []) ?: [['item' => $preselect]];

$renderRow = function ($index, $row) use ($items, $photos, $draft) {
    $row = is_array($row) ? $row : [];
    $value = fn($key, $default = '') => input($key, $default, $row);
    $field = fn($key) => 'rows[' . $index . '][' . $key . ']';
    $new = $value('item') === 'new';
    $undated = $value('undated') === '1';
    $chosen = (int) $value('item');
    ?>
    <fieldset class="card work-row" data-receive-row>
      <legend>Barang <span data-row-number><?= is_int($index) ? $index + 1 : '' ?></span></legend>
      <?php if (($draft['row'] ?? null) === $index): ?><p class="work-error"><?= e($draft['error']) ?></p><?php endif; ?>
      <div class="field">
        <label data-receive-fallback>Barang
          <select data-receive-item name="<?= $field('item') ?>" required>
            <option value="">Pilih barang</option>
            <option value="new" <?= $new ? 'selected' : '' ?>>Barang baru</option>
            <?php foreach ($items as $item): $id = (int) $item['id']; ?>
              <option value="<?= $id ?>" <?= $chosen === $id ? 'selected' : '' ?>
                data-name="<?= e($item['name']) ?>" data-details="<?= e(implode(' · ', array_filter([$item['variant'], $item['unit']]))) ?>"
                data-photo="<?= isset($photos[$id]) ? e(base_url('index.php?page=photo&id=' . $id)) : '' ?>">
                <?= e(trim($item['name'] . ' ' . $item['variant'])) ?> · <?= e($item['unit']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="receive-picker" data-receive-picker hidden>
          <div class="receive-picker-search" data-receive-search-panel>
            <label>Cari barang <input type="search" data-item-search autocomplete="off" placeholder="Contoh: Pampers atau SGM 400 g"></label>
            <p class="receive-search-status" data-receive-status role="status"></p>
            <ul class="receive-results" data-receive-results aria-label="Hasil pencarian barang"></ul>
            <button class="btn" type="button" data-receive-new><?= icon('plus', 16) ?> Barang baru</button>
          </div>
          <div class="receive-selection" data-receive-selection hidden>
            <div class="receive-item-label" data-receive-choice></div>
            <button class="btn btn-ghost" type="button" data-receive-change>Ganti</button>
          </div>
        </div>
      </div>
      <div class="work-grid" data-new-item>
        <div class="field"><label>Nama barang baru <input name="<?= $field('name') ?>" maxlength="120" value="<?= e($value('name')) ?>"></label></div>
        <div class="field"><label>Varian atau ukuran <input name="<?= $field('variant') ?>" maxlength="80" value="<?= e($value('variant')) ?>" placeholder="Contoh: 1+ · 400 g"></label></div>
        <div class="field"><label>Satuan
          <select name="<?= $field('unit') ?>">
            <?php foreach (['pcs','kaleng','pak','botol','kotak','sachet','kg','liter'] as $unit): ?>
              <option <?= $value('unit', 'pcs') === $unit ? 'selected' : '' ?>><?= e($unit) ?></option>
            <?php endforeach; ?>
          </select></label></div>
        <div class="field"><label>Rak <span class="pick-muted">(opsional)</span><input name="<?= $field('location') ?>" maxlength="60" value="<?= e($value('location')) ?>" list="receive-racks"></label></div>
      </div>
      <div class="work-grid">
        <div class="field"><label>Jumlah <input name="<?= $field('qty') ?>" inputmode="decimal" value="<?= e($value('qty')) ?>" placeholder="0" required></label></div>
        <div class="field"><label>Tanggal kedaluwarsa <input type="date" name="<?= $field('expiry') ?>" data-expiry value="<?= e($value('expiry')) ?>"></label>
          <label class="work-check"><input type="checkbox" name="<?= $field('undated') ?>" value="1" data-undated <?= $undated ? 'checked' : '' ?>> Tanpa tanggal kedaluwarsa</label>
        </div>
      </div>
      <details <?= $value('source') !== '' ? 'open' : '' ?>><summary>Sumber berbeda</summary>
        <div class="field"><label>Sumber untuk baris ini <input name="<?= $field('source') ?>" maxlength="80" value="<?= e($value('source')) ?>" placeholder="Sama dengan sumber daftar"></label></div>
      </details>
      <div class="work-actions">
        <button class="btn" type="button" data-copy-receive>Tambah tanggal lain</button>
        <button class="btn btn-ghost" type="button" data-remove-row>Hapus baris</button>
      </div>
    </fieldset>
    <?php
};
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head"><h1>Terima barang</h1></div>
<form class="work-flow" method="post" action="<?= e(base_url('index.php?do=receive.list')) ?>" data-receive data-once>
  <?= csrf_field() ?>
  <input type="hidden" name="operation" value="<?= operation_token() ?>">
  <div class="card card-body field"><label for="list-source">Sumber barang untuk daftar ini</label>
    <input id="list-source" name="source" maxlength="80" list="receive-sources" value="<?= e($draft['source'] ?? '') ?>" placeholder="Contoh: Donasi Bu Rani">
    <datalist id="receive-sources"><option value="Donasi"><option value="Pembelian"><option value="Lainnya"></datalist>
    <datalist id="receive-racks"><?php foreach (locations_list() as $rack): ?><option value="<?= e($rack) ?>"><?php endforeach; ?></datalist>
  </div>
  <div class="work-rows" data-work-rows><?php foreach ($rows as $i => $row) { $renderRow($i, $row); } ?></div>
  <template data-row-template><?php $renderRow('__row__', []); ?></template>
  <div class="work-actions">
    <button class="btn" type="button" data-add-row><?= icon('plus', 16) ?> Tambah barang</button>
    <button class="btn btn-primary" type="submit">Simpan semua</button>
  </div>
</form>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
