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
$pickerItems = array_column($choices, 'item');
$pickerVersions = array_map(fn($choice) => $choice['version'], $choices);
$photos = item_photo_ids(array_keys($choices));
$unitPhotoCounts = $choices ? take_photo_counts() : [];
$draft = $_SESSION['take.list.draft'] ?? [];
unset($_SESSION['take.list.draft']);
$selected = input('item', '', $_GET);
$rows = ($draft['rows'] ?? []) ?: [['item' => $selected]];
$renderRow = function ($index, $row) use ($pickerItems, $pickerVersions, $photos, $draft, $mode) {
    $row = is_array($row) ? $row : [];
    $chosen = (int) input('item', '', $row);
    $items = $pickerItems;
    $pickerWithRack = true;
    $previous = input('date', '', $row);
    $field = fn($key) => 'rows[' . $index . '][' . $key . ']';
    ?>
    <fieldset class="card work-row" data-bulk-row>
      <legend>Barang <span data-row-number><?= is_int($index) ? $index + 1 : '' ?></span></legend>
      <?php if (($draft['row'] ?? null) === $index): ?><p class="work-error"><?= e($draft['error']) ?></p><?php endif; ?>
      <details class="bulk-card-details" data-bulk-details open>
        <summary data-bulk-summary>Rincian barang</summary>
        <div class="bulk-card-fields">
          <div class="field">
            <?php $pickerField = $field('item'); require __DIR__ . '/../app/item_picker.php'; ?>
          </div>
      <div class="work-grid">
        <div class="field"><label>Pilih tanggal pada kemasan
          <select data-bulk-date name="<?= $field('date') ?>" required><option value="">Pilih tanggal</option></select>
        </label></div>
        <div class="field"><label>Jumlah <input type="number" min="0.01" step="0.01" data-bulk-qty name="<?= $field('qty') ?>" value="<?= e(input('qty', '', $row)) ?>" required></label></div>
      </div>
          <p class="work-error" data-bulk-shortage hidden></p>
          <div class="work-actions bulk-date-options" data-bulk-actions hidden>
            <button class="btn" type="button" data-bulk-one>Ambil 1</button>
            <button class="btn" type="button" data-bulk-all>Ambil semua untuk tanggal ini</button>
            <button class="btn btn-ghost take-photo-toggle" type="button" data-take-photo-toggle data-bulk-photo-toggle hidden
                    aria-controls="foto-bulk-<?= e((string) $index) ?>" aria-expanded="false">
              <?= icon('camera', 15) ?> <span data-take-photo-label>Lihat foto</span>
            </button>
            <span class="take-photo-empty" data-bulk-no-photo hidden>Belum ada foto</span>
          </div>
          <section class="take-photo-gallery" id="foto-bulk-<?= e((string) $index) ?>" data-take-photo-gallery="" hidden>
            <h3>Foto penerimaan</h3>
            <div class="take-photo-grid" data-take-photo-grid></div>
            <p class="take-photo-message" data-take-photo-message role="status"></p>
            <button class="btn btn-sm" type="button" data-take-photo-more hidden>Tampilkan lagi</button>
          </section>
        </div>
      </details>
      <input type="hidden" data-bulk-version name="<?= $field('version') ?>">
      <span data-previous-date="<?= e($previous) ?>" hidden></span>
      <button class="btn btn-ghost" type="button" data-remove-row>Hapus baris</button>
    </fieldset>
    <?php
};
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div><h1>Ambil beberapa barang</h1><p class="sub">Pilih barang, tanggal pada kemasan, dan jumlah. Stok berkurang saat kamu menekan Simpan semua.</p></div>
</div>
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
        data-amount="<?= e(fmt_num($group['qty'] / 100) . ' ' . $choice['item']['unit']) ?>"
        data-photo-count="<?= $unitPhotoCounts[$id][$date] ?? 0 ?>"
        data-photo-url="<?= e(base_url('index.php?page=take-photos&item=' . $id . '&date=' . rawurlencode($date))) ?>">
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
  <div class="work-actions work-submit">
    <button class="btn" type="button" data-add-row><?= icon('plus', 16) ?> Tambah barang</button>
    <button class="btn btn-primary" type="submit">Simpan semua</button>
  </div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
