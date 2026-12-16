<?php if (!defined('PRACTICE_REQUEST') && can('export')): ?>
<details class="export-menu">
  <summary class="btn"><?= icon('download', 16) ?> Ekspor</summary>
  <div class="export-menu-options">
    <a class="btn" href="<?= e(base_url('index.php?page=export&format=xlsx')) ?>">Unduh Excel (.xlsx)</a>
    <a class="btn" href="<?= e(base_url('index.php?page=export&format=csv')) ?>">Unduh CSV (.csv)</a>
  </div>
</details>
<?php endif; ?>
