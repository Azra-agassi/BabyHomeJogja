<?php
declare(strict_types=1);
$page = 'in';
$title = 'Terima barang';
$donationId = defined('PRACTICE_REQUEST') ? 0 : max(0, (int) input('donation_id', '', $_GET));
$kind = input('kind', '', $_GET);
$isDonation = !defined('PRACTICE_REQUEST') && ($donationId || $kind === 'donation' || ($kind === '' && can('donation_create')));
$donation = null;
$donorNames = [];
if ($isDonation) {
    require_permission($donationId ? 'donation_append' : 'donation_create');
    if ($donationId) {
        $donation = find_donation(db(), $donationId);
        if (!$donation) {
            http_response_code(404);
            exit('Kiriman donasi tidak ditemukan.');
        }
    } else {
        $donorNames = db()->query('SELECT name FROM donors ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    }
}
$items = stock_summary(['only_active' => true]);
$photos = item_photo_ids(array_column($items, 'id'));
$draftKey = $isDonation ? 'donation_receive_draft' : 'receive.list.draft';
$draft = $_SESSION[$draftKey] ?? [];
if (!$isDonation || ($draft['id'] ?? null) === $donationId) {
    unset($_SESSION[$draftKey]);
} else {
    $draft = [];
}
$preselect = input('item', '', $_GET);
$today = date('Y-m-d');
$rows = ($draft['rows'] ?? []) ?: [['item' => $preselect]];

$renderRow = function ($index, $row) use ($items, $photos, $draft, $mode, $today, $isDonation) {
    $row = is_array($row) ? $row : [];
    $value = fn($key, $default = '') => input($key, $default, $row);
    $field = fn($key) => 'rows[' . $index . '][' . $key . ']';
    $undated = $value('undated') === '1';
    $chosen = (int) $value('item');
    ?>
    <fieldset class="card work-row receive-row" aria-labelledby="receive-row-<?= e((string) $index) ?>" data-receive-row>
      <div class="receive-card-head">
        <h2 id="receive-row-<?= e((string) $index) ?>">Barang <span data-row-number><?= is_int($index) ? $index + 1 : '' ?></span></h2>
        <?php if (!$isDonation): ?><div class="receive-date-corner">
          <label for="received-date-<?= e((string) $index) ?>">Tanggal terima</label>
          <input id="received-date-<?= e((string) $index) ?>" type="date" name="<?= $field('received_at') ?>" data-received-date required
                 value="<?= e($value('received_at', ($draft['received_at'] ?? '') ?: $today)) ?>">
        </div><?php endif; ?>
      </div>
      <div class="receive-card-body">
        <?php if (($draft['row'] ?? null) === $index): ?><p class="work-error"><?= e($draft['error']) ?></p><?php endif; ?>
        <div class="receive-main-fields">
          <div class="field">
            <?php $pickerField = $field('item'); require __DIR__ . '/../app/item_picker.php'; ?>
          </div>
          <div class="work-grid receive-stock-fields">
            <div class="field"><label>Jumlah <input name="<?= $field('qty') ?>" inputmode="decimal" value="<?= e($value('qty')) ?>" placeholder="0" required></label></div>
            <div class="field">
              <label>Tanggal kedaluwarsa <input type="date" name="<?= $field('expiry') ?>" data-expiry value="<?= e($value('expiry')) ?>"></label>
              <label class="work-check"><input type="checkbox" name="<?= $field('undated') ?>" value="1" data-undated <?= $undated ? 'checked' : '' ?>> Tanpa tanggal kedaluwarsa</label>
            </div>
          </div>
        </div>
        <div class="receive-card-actions">
          <?php if (!$isDonation): ?>
            <button class="btn btn-ghost receive-source-toggle" type="button" data-receive-source-toggle hidden
                    aria-controls="receive-source-<?= e((string) $index) ?>" aria-expanded="false"><span class="receive-source-indicator" aria-hidden="true"></span>Sumber berbeda (opsional)</button>
          <?php endif; ?>
          <button class="btn" type="button" data-copy-receive><?= icon('plus', 15) ?> Tambah tanggal lain</button>
          <?php if (!$isDonation && can('photo')): ?>
          <button class="btn btn-ghost receive-photo-toggle" type="button" data-receive-photo-toggle hidden
                  aria-controls="receive-photos-<?= e((string) $index) ?>" aria-expanded="false"><?= icon('camera', 16) ?> <span data-receive-photo-label>Tambah foto (opsional)</span></button>
          <?php endif; ?>
          <button class="btn btn-ghost receive-remove" type="button" data-remove-row><?= icon('trash', 15) ?> Hapus baris</button>
        </div>
        <?php if (!$isDonation): ?><div class="field receive-source-panel" id="receive-source-<?= e((string) $index) ?>" data-receive-source-panel>
          <label>Sumber untuk baris ini (opsional) <input name="<?= $field('source') ?>" maxlength="80" value="<?= e($value('source')) ?>" placeholder="Contoh: Pembelian"></label>
          <p class="pick-muted">Isi hanya jika sumber barang ini berbeda dari sumber daftar di atas.</p>
        </div><?php endif; ?>
        <?php if ($mode === 'advanced'): ?>
          <details class="receive-source-panel receive-note" <?= $value('note') !== '' ? 'open' : '' ?>>
            <summary>Catatan penerimaan (opsional)</summary>
            <div class="field">
              <label for="receive-note-<?= e((string) $index) ?>">Catatan untuk baris ini</label>
              <textarea id="receive-note-<?= e((string) $index) ?>" name="<?= $field('note') ?>" maxlength="255"
                        placeholder="Contoh: nomor surat atau kondisi kemasan"><?= e($value('note')) ?></textarea>
            </div>
          </details>
        <?php endif; ?>
        <?php if (!$isDonation): ?>
        <input type="hidden" name="<?= $field('photos') ?>" data-receive-photo-values value="<?= e(can('photo') ? $value('photos', '[]') : '[]') ?>">
        <div class="receive-photo-panel" id="receive-photos-<?= e((string) $index) ?>" data-receive-photo-panel hidden>
          <p class="pick-muted" data-receive-photo-count aria-live="polite"></p>
          <div class="unit-photo-grid" data-receive-photo-grid></div>
          <button class="btn btn-ghost" type="button" data-receive-photo-more hidden>Tampilkan satuan berikutnya</button>
        </div>
        <?php endif; ?>
      </div>
    </fieldset>
    <?php
};
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div><h1><?= $donation ? 'Tambah barang donasi' : 'Terima barang' ?></h1>
    <p class="sub">Tambahkan barang yang datang, lalu simpan daftarnya.</p>
  </div>
  <?php if ($mode === 'advanced' && can('create_item')): ?>
    <a class="btn" href="<?= e(base_url('index.php?page=items&new=1')) ?>"><?= icon('plus', 16) ?> Barang Baru</a>
  <?php endif; ?>
</div>
<?php if (!$donation && !defined('PRACTICE_REQUEST') && can('donation_create')): ?>
<nav class="toolbar" aria-label="Jenis penerimaan">
  <a class="btn <?= $isDonation ? 'btn-primary' : '' ?>" href="?page=in&amp;kind=donation<?= $preselect !== '' ? '&amp;item=' . e(rawurlencode($preselect)) : '' ?>" <?= $isDonation ? 'aria-current="page"' : '' ?>>Donasi</a>
  <a class="btn <?= !$isDonation ? 'btn-primary' : '' ?>" href="?page=in&amp;kind=other<?= $preselect !== '' ? '&amp;item=' . e(rawurlencode($preselect)) : '' ?>" <?= !$isDonation ? 'aria-current="page"' : '' ?>>Pembelian atau sumber lain</a>
</nav>
<?php endif; ?>
<form class="work-flow receive-work" method="post" action="<?= e(base_url('index.php?do=' . ($isDonation ? 'donation.receive' : 'receive.list'))) ?>" data-receive data-photo-stage="<?= e(base_url('index.php?do=photo.draft.save')) ?>"
      data-photo-preview-url="<?= e(base_url('index.php?page=receipt-photo-draft')) ?>" data-receive-timezone="<?= e(APP_TIMEZONE) ?>" data-once>
  <?= csrf_field() ?>
  <input type="hidden" name="operation" value="<?= operation_token() ?>">
  <?php if ($isDonation): ?>
  <input type="hidden" name="donation_id" value="<?= $donationId ?>">
  <div class="card card-body receive-source">
    <?php if ($donation): ?>
      <h2>Donasi <?= e($donation['donor']) ?></h2>
      <p class="sub"><?= e(donation_code($donationId)) ?> · <?= e(fmt_date($donation['received_at'])) ?></p>
      <a href="?page=donations&amp;id=<?= $donationId ?>">Kembali ke detail kiriman</a>
    <?php else: ?>
      <div class="form-grid">
        <label class="field">Nama donatur
          <input name="donor" maxlength="73" required list="donor-options" placeholder="Contoh: Bu Reni" value="<?= e($draft['donor'] ?? '') ?>">
        </label>
        <datalist id="donor-options">
          <?php foreach ($donorNames as $name): ?><option value="<?= e($name) ?>"><?php endforeach; ?>
        </datalist>
        <label class="field">Tanggal terima
          <input name="received_at" type="date" required value="<?= e(($draft['received_at'] ?? '') ?: $today) ?>">
        </label>
      </div>
      <?php if (can('donation_photo')): ?>
        <?php $photoTokens = $draft['tokens'] ?? []; require __DIR__ . '/../app/donation_photo_input.php'; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <div class="card card-body receive-source">
    <div class="field">
      <label for="list-source">Sumber barang untuk daftar ini</label>
      <p class="pick-muted">Dipakai untuk semua barang, kecuali pada baris yang sumbernya berbeda.</p>
      <input id="list-source" name="source" maxlength="80" list="receive-sources" value="<?= e($draft['source'] ?? '') ?>" placeholder="<?= defined('PRACTICE_REQUEST') ? 'Contoh: Donasi Bu Rani' : 'Contoh: Pembelian' ?>">
      <datalist id="receive-sources"><?php if (defined('PRACTICE_REQUEST') || !can('donation_create')): ?><option value="Donasi"><?php endif; ?><option value="Pembelian"><option value="Lainnya"></datalist>
    </div>
  </div>
  <?php endif; ?>
  <div class="work-rows" data-work-rows><?php foreach ($rows as $i => $row) { $renderRow($i, $row); } ?></div>
  <template data-row-template><?php $renderRow('__row__', []); ?></template>
  <template data-receive-photo-template>
    <div class="unit-photo-card">
      <h3 data-receive-unit-label></h3>
      <img class="unit-photo-image" data-receive-unit-preview alt="Pratinjau foto satuan" hidden>
      <div class="unit-photo-controls">
        <label class="btn btn-primary photo-input-button">
          <input type="file" data-receive-unit-file accept="image/*" capture="environment">
          <?= icon('camera', 17) ?> Ambil foto
        </label>
        <label class="btn photo-input-button">
          <input type="file" data-receive-unit-file accept="image/jpeg,image/png,image/webp">
          <?= icon('photo', 17) ?> Pilih dari galeri
        </label>
      </div>
      <p class="pick-muted" data-receive-unit-status aria-live="polite"></p>
      <button class="btn btn-ghost" type="button" data-receive-unit-remove hidden>Hapus foto</button>
    </div>
  </template>
  <div class="work-actions work-submit">
    <button class="btn" type="button" data-add-row><?= icon('plus', 16) ?> Tambah barang</button>
    <button class="btn btn-primary" type="submit"><?= $donation ? 'Simpan tambahan' : 'Simpan semua' ?></button>
  </div>
</form>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
