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
<title>Masuk - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(base_url('assets/app.css')) ?>">
</head>
<body>
<div class="auth">
  <div class="auth-card card">
    <div class="brand">
      <span class="brand-mark">B</span>
      <span class="brand-text"><b>BABY HOME</b><small>INVENTORY</small></span>
    </div>
    <h1>Masuk ke Gudang</h1>
    <p class="sub">Sistem pencatatan stok Jogja Baby Home</p>

    <?php if ($error): ?><div class="flash flash-error" style="margin-bottom:14px"><?= e($error) ?></div><?php endif; ?>

    <?php if (current_user()): ?>
      <div class="flash flash-info" style="margin-bottom:14px">Kamu sudah masuk. <a href="<?= e(base_url('index.php')) ?>" style="color:var(--green)">Buka dashboard</a></div>
    <?php endif; ?>

    <form method="post" action="<?= e(base_url('index.php?page=login')) ?>" data-once>
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Username</label>
        <input id="username" type="text" name="username" autocomplete="username" required autofocus value="<?= e(old('username')) ?>">
      </div>
      <div class="field">
        <label for="password">Kata sandi</label>
        <input id="password" type="password" name="password" autocomplete="current-password" required>
      </div>
      <button class="btn btn-primary btn-block" type="submit">Masuk</button>
    </form>
  </div>
</div>
</body>
</html>
