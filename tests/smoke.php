<?php
/**
 * Smoke test end-to-end: login, halaman, FEFO/FIFO, pengeluaran, export, proteksi.
 * Jalankan: C:\xampp\php\php.exe tests\smoke.php
 * Test membuat barang percobaan lalu menghapusnya kembali.
 */
declare(strict_types=1);

require_once __DIR__ . '/../app/db.php';

$base = 'http://localhost/babyhome';
$jar = tempnam(sys_get_temp_dir(), 'bh_cookie_');
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_COOKIEJAR => $jar,
    CURLOPT_COOKIEFILE => $jar,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 5,
    CURLOPT_TIMEOUT => 20,
]);
$errors = [];

function req(string $url, ?array $post = null): array
{
    global $base, $ch;
    curl_setopt($ch, CURLOPT_URL, $base . $url);
    if ($post === null) {
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body];
}

function token(string $html): string
{
    return preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
}

function check(bool $ok, string $label): void
{
    global $errors;
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;
    if (!$ok) {
        $errors[] = $label;
    }
}

echo "Smoke test Baby Home Inventory\n";

// ---------- 1. Autentikasi ----------
[, $login] = req('/index.php?page=login');
check(str_contains($login, 'Masuk ke Gudang'), 'Halaman login tampil');

[$code, $home] = req('/index.php?page=login', ['csrf' => token($login), 'username' => 'admin', 'password' => 'admin123']);
if (str_contains($home, 'Mau lihat cara pakai Babyhome?')) {
    [$code, $home] = req('/index.php?do=tutorial.reply', ['csrf' => token($home), 'choice' => 'later']);
}
check($code === 200 && str_contains($home, 'Gudang Baby Home'), 'Login admin berhasil');

// ---------- 2. Semua halaman ----------
foreach (['dashboard', 'overview', 'check', 'items', 'in', 'out', 'expiry', 'history', 'settings'] as $p) {
    [$code, $html] = req('/index.php?page=' . $p);
    $hasError = (bool) preg_match('/(Fatal error|Uncaught|Warning:)/', $html);
    check($code === 200 && !$hasError, "Halaman $p bersih (kode $code)");
}

// ---------- 3. Buat barang uji ----------
$name = 'UJI FEFO ' . date('His');
req('/index.php?do=mode.change', ['csrf' => token($home), 'mode' => 'advanced']);
[, $itemsPage] = req('/index.php?page=items&new=1');
[$code, $afterCreate] = req('/index.php?do=item.save', [
    'csrf' => token($itemsPage),
    'name' => $name,
    'variant' => 'test',
    'category' => 'Lainnya',
    'unit' => 'kaleng',
    'location' => 'Rak Uji',
    'low_stock_threshold' => 5,
    'requires_expiry' => 'on',
]);
$st = db()->prepare('SELECT id FROM items WHERE name = ?');
$st->execute([$name]);
$itemId = (int) ($st->fetchColumn() ?: 0);
check($itemId > 0, 'Barang uji dibuat (id ' . $itemId . ')');

if ($itemId === 0) {
    echo PHP_EOL . 'Tidak bisa lanjut tanpa barang uji.' . PHP_EOL;
    exit(1);
}

req('/index.php?do=mode.change', ['csrf' => token($afterCreate), 'mode' => 'easy']);

// ---------- 4. Dua batch: yang datang terakhir justru kedaluwarsa lebih dulu ----------
[, $inPage] = req('/index.php?page=in&item=' . $itemId);
$t = token($inPage);
req('/index.php?do=in.save', [
    'csrf' => $t, 'item_id' => $itemId, 'qty' => 10,
    'received_at' => date('Y-m-d', strtotime('-10 days')),
    'expiry_date' => date('Y-m-d', strtotime('+90 days')),
    'source' => 'Donasi', 'note' => 'batch A (datang awal, exp lama)',
]);
req('/index.php?do=in.save', [
    'csrf' => $t, 'item_id' => $itemId, 'qty' => 10,
    'received_at' => date('Y-m-d', strtotime('-1 day')),
    'expiry_date' => date('Y-m-d', strtotime('+10 days')),
    'source' => 'Donasi', 'note' => 'batch B (datang akhir, exp dekat)',
]);
$total = (float) db()->query("SELECT COALESCE(SUM(qty_remaining),0) FROM batches WHERE item_id = $itemId")->fetchColumn();
check(abs($total - 20) < 0.01, 'Dua batch tercatat, total 20');

// ---------- 5. FEFO: batch B diambil lebih dulu ----------
[$code, $outPage] = req('/index.php?page=out&item=' . $itemId . '&need=15');
check(str_contains($outPage, 'Stok per tanggal'), 'Halaman pengeluaran menampilkan stok per tanggal');
$posB = strpos($outPage, fmt_date(date('Y-m-d', strtotime('+10 days'))));
$posA = strpos($outPage, fmt_date(date('Y-m-d', strtotime('+90 days'))));
check($posB !== false && $posA !== false && $posB < $posA, 'Batch kedaluwarsa lebih dekat tampil lebih dulu');

req('/index.php?do=out.save', [
    'csrf' => token($outPage), 'item_id' => $itemId,
    'qty' => 15, 'dest' => 'Ruang Pengasuhan', 'note' => 'uji FEFO',
]);
$rows = db()->query("SELECT note, qty_remaining FROM batches WHERE item_id = $itemId ORDER BY id")->fetchAll();
$a = (float) $rows[0]['qty_remaining'];
$b = (float) $rows[1]['qty_remaining'];
check(abs($b - 0) < 0.01 && abs($a - 5) < 0.01, "Batch B habis dulu, batch A sisa 5 (A=$a, B=$b)");

// ---------- 6. Stok kedaluwarsa tidak dialokasikan ----------
req('/index.php?do=in.save', [
    'csrf' => $t, 'item_id' => $itemId, 'qty' => 7,
    'received_at' => date('Y-m-d', strtotime('-60 days')),
    'expiry_date' => date('Y-m-d', strtotime('-5 days')),
    'source' => 'Donasi', 'note' => 'batch kedaluwarsa',
]);
$st = db()->prepare("SELECT id FROM batches WHERE item_id = ? AND note = 'batch kedaluwarsa'");
$st->execute([$itemId]);
$expiredId = (int) $st->fetchColumn();
req('/index.php?do=out.save', [
    'csrf' => $t, 'item_id' => $itemId, 'qty' => 3, 'dest' => 'Ruang Bayi', 'note' => 'uji expired',
]);
$expLeft = (float) db()->query("SELECT qty_remaining FROM batches WHERE id = $expiredId")->fetchColumn();
$outFromExpired = (int) db()->query("SELECT COUNT(*) FROM stock_out WHERE batch_id = $expiredId")->fetchColumn();
check(abs($expLeft - 7) < 0.01 && $outFromExpired === 0, 'Stok kedaluwarsa tidak terpakai');

// ---------- 7. Pengeluaran melebihi stok layak pakai ----------
[$code, $page] = req('/index.php?page=out&item=' . $itemId . '&need=99');
check($code === 200 && !preg_match('/(Fatal error|Uncaught)/', $page), 'Permintaan melebihi stok tidak crash');

// ---------- 8. Export CSV ----------
[$code, $csv] = req('/index.php?page=export');
check($code === 200 && str_contains($csv, 'Kode') && str_contains($csv, 'Nama Barang'), 'Export CSV berjalan');

// ---------- 9. Proteksi tanpa login ----------
$jar2 = tempnam(sys_get_temp_dir(), 'bh_anon_');
$anon = curl_init();
curl_setopt_array($anon, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEJAR => $jar2, CURLOPT_URL => $base . '/index.php?page=items']);
$body = (string) curl_exec($anon);
curl_close($anon);
check(str_contains($body, 'Masuk ke Gudang'), 'Halaman stok terlindungi tanpa login');

// ---------- 10. Bersihkan barang uji ----------
db()->exec("DELETE FROM items WHERE id = $itemId");
$left = (int) db()->query("SELECT COUNT(*) FROM batches WHERE item_id = $itemId")->fetchColumn();
check($left === 0, 'Barang uji dan batch-nya terhapus (cascade)');

echo PHP_EOL . (count($errors) ? count($errors) . ' TEST GAGAL' : 'SEMUA TEST LULUS') . PHP_EOL;
exit(count($errors) ? 1 : 0);
