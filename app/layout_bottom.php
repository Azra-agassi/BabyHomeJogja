    </div>
    <footer class="foot">Gudang Jogja Baby Home · Yayasan Rumah Bayi Yogyakarta</footer>
  </main>
</div>
<nav class="mobile-nav" aria-label="Navigasi cepat">
  <?php foreach ([$home => ['Beranda', 'grid'], 'in' => ['Terima', 'in'], 'out' => ['Ambil', 'out'], 'check' => ['Stok', 'box']] as $key => [$label, $symbol]): ?>
    <?php if (!can_open_page($key)) continue; ?>
    <?php $current = $activePage === $key || ($key === 'check' && $activePage === 'items'); ?>
    <a class="<?= $current ? 'active' : '' ?>" href="<?= e(base_url('index.php?page=' . $key)) ?>" <?= $current ? 'aria-current="page"' : '' ?>>
      <?= icon($symbol, 20) ?><span><?= e($label) ?></span>
    </a>
  <?php endforeach; ?>
</nav>
<?php if (defined('PRACTICE_REQUEST')) { require __DIR__ . '/practice_panel.php'; } ?>
<script src="<?= e(versioned_asset_url('app.js')) ?>"></script>
<script src="<?= e(versioned_asset_url('workflows.js')) ?>"></script>
<?php if (defined('PRACTICE_REQUEST')): ?>
<script src="<?= e(versioned_asset_url('practice.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
