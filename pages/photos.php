<?php
declare(strict_types=1);
$page = 'photos';
$result = $_SESSION['received_list'] ?? null;
$viewBatch = (int) input('view_batch', '', $_GET);
$readOnly = $viewBatch > 0;
if (!$readOnly && !$result) {
    redirect('index.php?page=in');
}
$title = $readOnly ? 'Dokumentasi penerimaan' : 'Foto satuan barang';
$batchIds = $readOnly ? [$viewBatch] : ($result['batches'] ?? []);
$reviewOnly = $readOnly || !can('photo') || !empty($result['inline_photos']);
$batches = [];
if ($batchIds) {
    $marks = implode(',', array_fill(0, count($batchIds), '?'));
    $find = db()->prepare("SELECT b.id,b.qty_in,b.expiry_date,b.received_at,i.name,i.variant,i.unit,
        (SELECT COUNT(*) FROM batch_unit_photos p WHERE p.batch_id=b.id) AS photo_count
        FROM batches b JOIN items i ON i.id=b.item_id WHERE b.id IN ($marks)");
    $find->execute($batchIds);
    foreach ($find->fetchAll() as $batch) {
        $batches[$batch['id']] = $batch;
    }
}
if ($readOnly && !$batches) {
    http_response_code(404);
}
if ($readOnly && $batches && defined('PRACTICE_REQUEST')) {
    practice_record('history');
}
$focusBatch = (int) input('batch', '', $_GET);
$requestedPage = max(1, (int) input('unit_page', '', $_GET));
$pageSize = 6;

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <?php if ($readOnly): ?><h1>Dokumentasi penerimaan</h1>
    <?php else: ?>
      <h1><?= (int) $result['count'] ?> baris barang tersimpan</h1>
      <p class="sub"><?= $reviewOnly ? 'Stok dan foto yang dipilih sudah tersimpan.' : 'Stok sudah tercatat. Kamu bisa menambahkan foto untuk setiap satuan barang.' ?></p>
    <?php endif; ?>
  </div>
  <a class="btn btn-primary" href="<?= e(base_url($readOnly ? 'index.php?page=history&kind=in' : 'index.php')) ?>">
    <?= $readOnly ? 'Kembali ke riwayat' : (defined('PRACTICE_REQUEST') ? 'Tutup hasil penerimaan' : 'Selesai') ?>
  </a>
</div>
<?php if (!$batches): ?>
  <p class="card card-body"><?= $readOnly ? 'Penerimaan tidak ditemukan.' : 'Rincian satuan untuk penerimaan ini tidak tersedia.' ?></p>
<?php endif; ?>
<div class="work-flow">
  <?php foreach ($batchIds as $id): if (!isset($batches[$id])) continue;
    $batch = $batches[$id];
    $quantity = (int) round((float) $batch['qty_in'] * 100);
    $slots = intdiv($quantity + 99, 100);
    $totalPages = max(1, (int) ceil(($reviewOnly ? (int) $batch['photo_count'] : $slots) / $pageSize));
    $currentPage = $readOnly || $focusBatch === $id ? min($requestedPage, $totalPages) : 1;
    $offset = ($currentPage - 1) * $pageSize;
    if ($reviewOnly) {
        $find = db()->prepare('SELECT unit_number FROM batch_unit_photos WHERE batch_id=? ORDER BY unit_number LIMIT ? OFFSET ?');
        $find->bindValue(1, $id, PDO::PARAM_INT);
        $find->bindValue(2, $pageSize, PDO::PARAM_INT);
        $find->bindValue(3, $offset, PDO::PARAM_INT);
        $find->execute();
        $units = array_map('intval', $find->fetchAll(PDO::FETCH_COLUMN));
        $saved = array_fill_keys($units, true);
    } else {
        $lastUnit = min($slots, $offset + $pageSize);
        $units = $lastUnit > $offset ? range($offset + 1, $lastUnit) : [];
        $find = db()->prepare('SELECT unit_number FROM batch_unit_photos WHERE batch_id=? AND unit_number BETWEEN ? AND ?');
        $find->execute([$id, $offset + 1, $lastUnit]);
        $saved = array_fill_keys($find->fetchAll(PDO::FETCH_COLUMN), true);
    }
    $pageUrl = 'index.php?page=photos' . ($readOnly ? '&view_batch=' : '&batch=') . $id . '&unit_page=';
  ?>
    <section class="card card-body unit-gallery" id="kiriman-<?= $id ?>">
      <div class="unit-gallery-heading">
        <div>
          <h2><?= e(trim($batch['name'] . ' ' . $batch['variant'])) ?></h2>
          <p class="pick-muted"><?= e(package_label($batch['expiry_date'] ?? 'undated')) ?> · Diterima <?= e(fmt_date($batch['received_at'])) ?></p>
        </div>
        <span class="pill-tag"><?= (int) $batch['photo_count'] ?> dari <?= $slots ?> foto</span>
      </div>
      <?php if ($reviewOnly && !$units): ?><p>Belum ada foto untuk penerimaan ini.</p><?php endif; ?>
      <div class="unit-photo-grid">
        <?php foreach ($units as $unit):
          $part = min(100, $quantity - (($unit - 1) * 100));
          $unitLabel = ucfirst($batch['unit']) . ' ' . $unit;
          $hasPhoto = isset($saved[$unit]);
        ?>
          <article class="unit-photo-card">
            <h3><?= e($unitLabel) ?><?= $part !== 100 ? ' · ' . fmt_num($part / 100) . ' ' . e($batch['unit']) : '' ?></h3>
            <?php if ($hasPhoto):
              $photoUrl = base_url('index.php?page=unit-photo&batch=' . $id . '&unit=' . $unit);
            ?>
              <a href="<?= e($photoUrl) ?>">
                <img class="unit-photo-image" loading="lazy" src="<?= e($photoUrl) ?>" alt="<?= e('Foto ' . $batch['name'] . ' · ' . $unitLabel) ?>">
              </a>
              <p class="unit-photo-saved"><?= icon('check', 15) ?> Foto tersimpan</p>
            <?php endif; ?>
            <?php if (!$reviewOnly): ?>
              <form method="post" enctype="multipart/form-data" action="<?= e(base_url('index.php?do=photo.unit.save')) ?>"
                    class="unit-photo-form" data-once data-photo-upload>
                <?= csrf_field() ?>
                <input type="hidden" name="batch_id" value="<?= $id ?>">
                <input type="hidden" name="unit_number" value="<?= $unit ?>">
                <input type="hidden" name="unit_page" value="<?= $currentPage ?>">
                <div class="unit-photo-controls">
                  <label class="btn btn-primary photo-input-button">
                    <input type="file" name="camera" accept="image/*" capture="environment">
                    <?= icon('camera', 17) ?> Ambil foto
                  </label>
                  <label class="btn photo-input-button">
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                    <?= icon('photo', 17) ?> Pilih dari galeri
                  </label>
                </div>
                <img class="unit-photo-image" data-photo-preview hidden alt="Pratinjau foto yang dipilih">
                <p data-photo-status class="pick-muted" aria-live="polite"></p>
                <button class="btn" type="submit">Simpan foto</button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
      <?php if ($totalPages > 1): ?>
        <nav class="work-actions unit-photo-pager" aria-label="Halaman foto penerimaan">
          <?php if ($currentPage > 1): ?><a class="btn" href="<?= e(base_url($pageUrl . ($currentPage - 1) . '#kiriman-' . $id)) ?>">Sebelumnya</a><?php endif; ?>
          <span>Halaman <?= $currentPage ?> dari <?= $totalPages ?></span>
          <?php if ($currentPage < $totalPages): ?><a class="btn" href="<?= e(base_url($pageUrl . ($currentPage + 1) . '#kiriman-' . $id)) ?>">Berikutnya</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
