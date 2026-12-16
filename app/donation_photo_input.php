<?php
$photoSlots = max(0, DONATION_PHOTO_LIMIT - ($storedPhotoCount ?? 0));
?>
<?php if ($photoSlots > 0): ?>
<fieldset class="donation-photo-input" data-donation-photos data-limit="<?= $photoSlots ?>"
          data-stage="<?= e(base_url('index.php?do=donation.photo.stage')) ?>"
          data-preview="<?= e(base_url('index.php?page=donation-photo-draft&token=')) ?>">
  <legend>Foto bukti donasi (opsional)</legend>
  <input type="hidden" name="donation_photos" value="<?= e(json_encode(array_slice($photoTokens ?? [], 0, $photoSlots))) ?>">
  <div class="toolbar">
    <label class="btn photo-input-button">
      <input type="file" accept="image/*" capture="environment" data-donation-file>
      <?= icon('camera', 16) ?> Ambil foto
    </label>
    <label class="btn photo-input-button">
      <input type="file" accept="image/jpeg,image/png,image/webp" multiple data-donation-file>
      <?= icon('photo', 16) ?> Pilih dari galeri
    </label>
  </div>
  <p class="hint">Maksimal <?= DONATION_PHOTO_LIMIT ?> foto per kiriman, 2 MB per foto.</p>
  <p class="hint" data-donation-status role="status"></p>
  <div class="donation-gallery" data-donation-previews></div>
</fieldset>
<?php endif; ?>
