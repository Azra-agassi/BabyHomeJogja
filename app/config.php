<?php
declare(strict_types=1);

/**
 * Konfigurasi aplikasi.
 * Ubah DB_HOST / DB_NAME / DB_USER / DB_PASS sesuai hosting akhir.
 * Default di bawah ini cocok dengan XAMPP lokal.
 */

define('APP_NAME', 'Baby Home Inventory');
define('APP_SHORT', 'BH');

if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} else {
    define('DB_HOST', getenv('BH_DB_HOST') ?: '127.0.0.1');
    define('DB_PORT', getenv('BH_DB_PORT') ?: '3306');
    define('DB_NAME', getenv('BH_DB_NAME') ?: 'babyhome_inventory');
    define('DB_USER', getenv('BH_DB_USER') ?: 'root');
    define('DB_PASS', getenv('BH_DB_PASS') ?: '');
}

define('APP_TIMEZONE', 'Asia/Jakarta');

/** Batas hari dianggap "hampir kedaluwarsa". Bisa diubah lewat menu Pengaturan. */
define('DEFAULT_EXPIRY_SOON_DAYS', 60);

/** Batas stok dianggap menipis bila stok <= nilai ini. Bisa diubah lewat menu Pengaturan. */
define('DEFAULT_LOW_STOCK', 5);

date_default_timezone_set(APP_TIMEZONE);

/** Format tanggal untuk tampilan: 30 Nov 2026 */
function fmt_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '-';
    }
    $bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

/** Format tanggal+jam: 30 Nov 2026, 20:39 */
function fmt_datetime(?string $dt): string
{
    if ($dt === null || $dt === '') {
        return '-';
    }
    $ts = strtotime($dt);
    if ($ts === false) {
        return '-';
    }
    return fmt_date(date('Y-m-d', $ts)) . ', ' . date('H:i', $ts);
}

/** Angka dengan pemisah ribuan gaya Indonesia. */
function fmt_num(float|int|string|null $n, ?int $dec = null): string
{
    if ($n === null || $n === '') {
        return '0';
    }
    if ($dec === null) {
        return rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    }
    return number_format((float) $n, $dec, ',', '.');
}

/** Selisih hari dari hari ini (positif = masih di depan). */
function days_until(?string $date): ?int
{
    if ($date === null || $date === '') {
        return null;
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return null;
    }
    $today = strtotime(date('Y-m-d'));
    return (int) floor(($ts - $today) / 86400);
}


/** Nama relatif tanggal kedaluwarsa untuk ditampilkan ringkas. */
function expiry_label(?string $date): string
{
    $d = days_until($date);
    if ($d === null) {
        return '-';
    }
    if ($d < 0) {
        return 'Lewat ' . abs($d) . ' hari';
    }
    if ($d === 0) {
        return 'Hari ini';
    }
    if ($d === 1) {
        return 'Besok';
    }
    return $d . ' hari lagi';
}
