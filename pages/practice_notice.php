<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($heading) ?> Â· Babyhome</title>
  <link rel="stylesheet" href="<?= e(versioned_asset_url('app.css')) ?>">
</head>
<body>
  <main class="card tutorial-welcome practice-notice">
    <h1><?= e($heading) ?></h1>
    <p><?= e($message) ?></p>
    <a class="btn btn-primary" href="<?= e(base_url('index.php?page=tutorial')) ?>">Kembali ke Bantuan</a>
  </main>
</body>
</html>
