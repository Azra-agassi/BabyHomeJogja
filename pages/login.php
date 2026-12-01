<?php
declare(strict_types=1);
$title = 'Masuk';
$error ??= null;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk - Gudang Jogja Baby Home</title>
<link rel="stylesheet" href="<?= e(versioned_asset_url('app.css')) ?>">
<link rel="icon" type="image/png" href="<?= e(base_url('assets/jogja-baby-home.png')) ?>">
</head>
<body class="page-login">
<div class="auth">
  <div class="auth-card card">
    <div class="login-brand">
      <img src="<?= e(base_url('assets/jogja-baby-home.png')) ?>" width="100" height="80" alt="">
      <b>Jogja Baby Home</b>
      <span>Yayasan Rumah Bayi Yogyakarta</span>
    </div>
    <h1>Masuk ke Gudang</h1>
    <p class="sub">Masuk untuk mencatat dan mengecek stok.</p>

    <?php if ($error): ?><div class="flash flash-error" style="margin-bottom:14px"><?= e($error) ?></div><?php endif; ?>

    <?php if (current_user()): ?>
      <div class="flash flash-info" style="margin-bottom:14px">Kamu sudah masuk. <a href="<?= e(base_url('index.php')) ?>" style="color:var(--brand)">Buka dashboard</a></div>
    <?php endif; ?>

    <form method="post" action="<?= e(base_url('index.php?page=login')) ?>" data-once>
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Nama pengguna</label>
        <input id="username" type="text" name="username" autocomplete="username" required autofocus value="<?= e(old('username')) ?>">
      </div>
      <div class="field">
        <label for="password">Kata sandi</label>
        <div class="password-field">
          <input id="password" type="password" name="password" autocomplete="current-password" required>
          <button class="btn" type="button" data-password-toggle aria-controls="password" aria-label="Lihat kata sandi" hidden>Lihat</button>
        </div>
      </div>
      <button class="btn btn-primary btn-block" type="submit">Masuk</button>
    </form>
  </div>
</div>
<script src="<?= e(versioned_asset_url('app.js')) ?>"></script>
</body>
</html>
