<?php
declare(strict_types=1);
$page = 'out';
$title = 'Ambil beberapa barang';
$items = stock_summary(['only_active' => true]);
$batchesByItem = fefo_batches_by_item(array_column($items, 'id'));
$choices = [];
foreach ($items as $item) {
    $id = (int) $item['id'];
    $batches = $batchesByItem[$id] ?? [];
    $groups = array_filter(package_groups($batches), fn($group) => !$group['expired']);
    if ($groups) {
        $choices[$id] = ['item' => $item, 'groups' => $groups, 'version' => stock_version($batches)];
    }
}
$draft = $_SESSION['take.list.draft'] ?? [];
unset($_SESSION['take.list.draft']);
$selected = input('item', '', $_GET);
$rows = ($draft['rows'] ?? []) ?: [['item' => $selected]];
$renderRow = function ($index, $row) use ($choices, $draft) {
    $row = is_array($row) ? $row : [];
    $itemId = (int) input('item', '', $row);
    $previous = input('date', '', $row);
    $field = fn($key) => 'rows[' . $index . '][' . $key . ']';
    ?>
    <fieldset class="card work-row" data-bulk-row>
      <legend>Barang <span data-row-number><?= is_int($index) ? $index + 1 : '' ?></span></legend>
      <?php if (($draft['row'] ?? null) === $index): ?><p class="work-error"><?= e($draft['error']) ?></p><?php endif; ?>
      <div class="field"><label>Barang
        <select data-bulk-item name="<?= $field('item') ?>" required>
          <option value="">Pilih barang</option>
          <?php foreach ($choices as $id => $choice): $item = $choice['item']; ?>
            <option value="<?= $id ?>" data-version="<?= e($choice['version']) ?>" <?= $id === $itemId ? 'selected' : '' ?>>
              <?= e(trim($item['name'] . ' ' . $item['variant'])) ?> · <?= e($item['location']) ?>
            </option>
          <?php endforeach; ?>
        </select></label></div>
      <div class="work-grid">
        <div class="field"><label>Pilih tanggal pada kemasan
          <select data-bulk-date name="<?= $field('date') ?>" required><option value="">Pilih tanggal</option></select>
        </label></div>
        <div class="field"><label>Jumlah <input type="number" min="0.01" step="0.01" data-bulk-qty name="<?= $field('qty') ?>" value="<?= e(input('qty', '', $row)) ?>" required></label></div>
      </div>
      <p class="work-error" data-bulk-shortage hidden></p>
      <input type="hidden" data-bulk-version name="<?= $field('version') ?>">
      <span data-previous-date="<?= e($previous) ?>" hidden></span>
      <button class="btn btn-ghost" type="button" data-remove-row>Hapus baris</button>
    </fieldset>
    <?php
};
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head"><h1>Ambil beberapa barang</h1></div>
<?php if (!$choices): ?>
  <div class="card card-body">Stok layak pakai habis.</div>
<?php else: ?>
<form class="work-flow" method="post" action="<?= e(base_url('index.php?do=take.list')) ?>" data-bulk data-once>
  <?= csrf_field() ?>
  <input type="hidden" name="operation" value="<?= operation_token() ?>">
  <div class="work-rows" data-work-rows><?php foreach ($rows as $i => $row) { $renderRow($i, $row); } ?></div>
  <template data-row-template><?php $renderRow('__row__', []); ?></template>
  <template data-date-options>
    <?php foreach ($choices as $id => $choice): foreach ($choice['groups'] as $date => $group): ?>
      <option value="<?= e($date) ?>" data-item="<?= $id ?>" data-maximum="<?= $group['qty'] / 100 ?>"
        data-amount="<?= e(fmt_num($group['qty'] / 100) . ' ' . $choice['item']['unit']) ?>">
        <?= e(package_label($date)) ?> · <?= fmt_num($group['qty'] / 100) ?> <?= e($choice['item']['unit']) ?>
      </option>
    <?php endforeach; endforeach; ?>
  </template>
  <details class="card card-body" <?= !empty($draft['note']) ? 'open' : '' ?>>
    <summary>Tujuan dan catatan</summary>
    <div class="work-grid">
      <div class="field"><label>Tujuan <input name="dest" maxlength="80" value="<?= e($draft['dest'] ?? 'Ruang Pengasuhan') ?>"></label></div>
      <div class="field"><label>Catatan <input name="note" maxlength="255" value="<?= e($draft['note'] ?? '') ?>"></label></div>
    </div>
  </details>
  <div class="work-actions">
    <button class="btn" type="button" data-add-row><?= icon('plus', 16) ?> Tambah barang</button>
    <button class="btn btn-primary" type="submit">Simpan semua</button>
  </div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
