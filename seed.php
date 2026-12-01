<?php
declare(strict_types=1);
/**
 * Seed sekali jalan: membuat tabel + akun admin + contoh data.
 * Jalankan: http://localhost/babyhome/seed.php
 * Hapus file ini setelah dipakai di hosting.
 */

require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/stock.php';

$pdo = db();
run_schema($pdo);

$exists = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($exists === 0) {
    $st = $pdo->prepare('INSERT INTO users (name, username, password_hash, role) VALUES (?,?,?,?)');
    $st->execute(['Admin Gudang', 'admin', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);
}

set_setting('org_name', setting('org_name', 'Jogja Baby Home'));
set_setting('expiry_soon_days', setting('expiry_soon_days', (string) DEFAULT_EXPIRY_SOON_DAYS));

$withDemo = isset($_GET['demo']) && $_GET['demo'] === '1';
if ($withDemo && (int) $pdo->query('SELECT COUNT(*) FROM items')->fetchColumn() === 0) {
    // Data percobaan. Tanggal relatif terhadap hari ini supaya status tetap terlihat.
    $items = [
        ['SGM', 'Susu Formula SGM 1+', '1-3 tahun - 400 g', 'Susu Formula', 'kaleng', 'Rak A1', 6, [
            [30, '-2 days', '+20 days'], [20, '-30 days', '+7 months'], [10, '-10 days', '-3 days'],
        ]],
        ['DND', 'Susu Formula Dancow 1', '0-6 bulan - 150 g', 'Susu Formula', 'sachet', 'Rak A1', 8, [
            [25, '-10 days', '+45 days'],
        ]],
        ['BBLR', 'Susu BBLR Prebiotik', 'Berat lahir rendah - 400 g', 'Susu Formula', 'kaleng', 'Rak A2', 4, [
            [12, '-20 days', '+90 days'],
        ]],
        ['GAIN', 'Susu SGM Gain', 'Pertumbuhan kurang - 400 g', 'Susu Formula', 'kaleng', 'Rak A2', 4, [
            [9, '-8 days', '+105 days'],
        ]],
        ['PMP', 'Pampers Newborn', '0-5 kg - isi 30', 'Pampers', 'pack', 'Rak B1', 5, [
            [18, '-40 days', '+8 days'],
        ]],
        ['PMS', 'Pampers Midi', '4-8 kg - isi 40', 'Pampers', 'pack', 'Rak B1', 5, [
            [10, '-5 days', '-3 days'],
        ]],
        ['SBK', 'Sabun Bayi Cair', '500 ml', 'Sabun & Perawatan', 'botol', 'Rak C1', 4, [
            [14, '-14 days', 'no'],
        ]],
        ['BMI', 'Biskuit Bayi', '6-12 bulan - 100 g', 'Makanan Bayi', 'box', 'Rak D1', 6, [
            [24, '-3 days', '+5 months'],
        ]],
    ];
    $insItem = $pdo->prepare('INSERT INTO items (sku, name, variant, category, unit, location, requires_expiry, low_stock_threshold) VALUES (?,?,?,?,?,?,?,?)');
    $insBatch = $pdo->prepare('INSERT INTO batches (item_id, qty_in, qty_remaining, received_at, expiry_date, source, note) VALUES (?,?,?,?,?,?,?)');
    foreach ($items as $i => [$prefix, $name, $variant, $cat, $unit, $loc, $low, $batches]) {
        $insItem->execute([$prefix . '-' . str_pad((string) (11 + $i), 3, '0', STR_PAD_LEFT), $name, $variant, $cat, $unit, $loc, 1, $low]);
        $id = (int) $pdo->lastInsertId();
        foreach ($batches as [$qty, $received, $expiry]) {
            $insBatch->execute([
                $id, $qty, $qty,
                date('Y-m-d', strtotime($received)),
                $expiry === 'no' ? null : date('Y-m-d', strtotime($expiry)),
                'Donasi', '',
            ]);
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><title>Setup Baby Home Inventory</title>
<link rel="stylesheet" href="assets/app.css"></head>
<body>
<div class="auth">
  <div class="auth-card card">
    <div class="brand"><span class="brand-mark">B</span><span class="brand-text"><b>BABY HOME</b><small>INVENTORY</small></span></div>
    <h1>Setup selesai</h1>
    <p class="sub">Database dan tabel siap dipakai.</p>
    <div class="creds">
      Username: <b>admin</b><br>
      Kata sandi: <b>admin123</b><br>
      <?= $exists === 0 ? 'Akun admin baru dibuat.' : 'Akun sudah ada sebelumnya, tidak ditimpa.' ?><br>
      <?= $withDemo ? 'Data contoh berhasil dimasukkan.' : 'Belum ada data contoh. Tambahkan ?demo=1 di URL untuk mengisi data percobaan.' ?>
    </div>
    <div style="display:flex;gap:8px;margin-top:18px">
      <a class="btn btn-primary btn-block" href="index.php">Buka Aplikasi</a>
      <?php if (!$withDemo): ?><a class="btn btn-ghost" href="seed.php?demo=1">Isi Demo</a><?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
