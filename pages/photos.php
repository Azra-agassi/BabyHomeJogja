<?php
declare(strict_types=1);
$page = 'photos';
$title = 'Foto barang';
$result = $_SESSION['received_list'] ?? null;
if (!$result) {
    redirect('index.php?page=in');
}
$items = $result['items'];
$photoIds = item_photo_ids($items);
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head"><h1><?= (int) $result['count'] ?> baris barang tersimpan</h1></div>
<div class="work-flow">
  <?php foreach ($items as $id): ?>
    <?php $item = stock_summary(['item_id' => $id])[0] ?? null; if (!$item) continue; ?>
    <article class="card card-body work-photo">
      <?php if (isset($photoIds[$id])): ?>
        <img class="work-thumb" loading="lazy" src="<?= e(base_url('index.php?page=photo&id=' . $id)) ?>" alt="Foto barang">
      <?php endif; ?>
      <h2><?= e(trim($item['name'] . ' ' . $item['variant'])) ?></h2>
      <?php if (!isset($photoIds[$id])): ?>
        <form class="work-photo" method="post" enctype="multipart/form-data" action="<?= e(base_url('index.php?do=photo.save')) ?>" data-once data-photo-upload>
          <?= csrf_field() ?>
          <input type="hidden" name="item_id" value="<?= $id ?>">
          <label>Ambil foto <input type="file" name="camera" accept="image/*" capture="environment"></label>
          <label>Pilih dari galeri <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
          <p data-photo-status aria-live="polite"></p>
          <button class="btn" type="submit">Simpan foto</button>
        </form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  <div class="work-actions"><a class="btn btn-primary" href="?page=in">Terima barang lagi</a><a class="btn" href="?page=check">Cek stok</a></div>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
