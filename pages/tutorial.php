<?php
declare(strict_types=1);
$page = 'tutorial';
$title = 'Bantuan';
require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head"><h1>Bantuan Babyhome</h1></div>
<section class="card tutorial-welcome">
  <span class="tutorial-welcome-icon"><?= icon('help', 30) ?></span>
  <h2>Coba langsung di Mode Latihan</h2>
  <?php if (input('selesai', '', $_GET) === '1'): ?>
    <div class="flash flash-success" role="status">Latihan selesai. Data contoh sudah dihapus.</div>
  <?php endif; ?>
  <p>Ikuti petunjuk di layar untuk menerima barang, mengambil stok, atau memilih bab yang ingin dipelajari. Semua perubahan latihan disimpan selama sesi dan dihapus saat keluar.</p>
  <form method="post" action="<?= e(base_url('index.php?do=practice.start')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-primary" type="submit">Mulai tutorial</button>
  </form>
</section>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
