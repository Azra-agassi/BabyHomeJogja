<?php
declare(strict_types=1);
if ($user['tutorial_prompt_choice'] !== null) {
    redirect('index.php');
}
$page = 'tutorial-welcome';
$title = 'Mulai tutorial';
require __DIR__ . '/../app/layout_top.php';
?>
<section class="card tutorial-welcome">
  <span class="tutorial-welcome-icon"><?= icon('help', 30) ?></span>
  <h1>Mau lihat cara pakai Babyhome?</h1>
  <p>Coba menerima, mengambil, dan mengecek barang langsung di web dengan data contoh.</p>
  <p>Kamu bisa membukanya lagi kapan saja dari menu <strong>Bantuan</strong>.</p>
  <form class="work-actions" method="post" action="<?= e(base_url('index.php?do=tutorial.reply')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-primary" type="submit" name="choice" value="start">Mulai tutorial</button>
    <button class="btn" type="submit" name="choice" value="later">Nanti saja</button>
  </form>
</section>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
