<?php
declare(strict_types=1);
/**
 * Helper umum: escape HTML, redirect, flash message, CSRF token.
 */

if (!function_exists('e')) {
    function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function base_url(string $path = ''): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '/babyhome/index.php';
    $base = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($base === '' || $base === '.') {
        $base = '';
    }
    if (defined('PRACTICE_REQUEST') && preg_match('/^index\.php(?=[?#]|$)/', $path)) {
        $path = 'training.php' . substr($path, strlen('index.php'));
    }
    return $base . '/' . ltrim($path, '/');
}

/** Version local styles and scripts so a browser reload uses the matching code. */
function versioned_asset_url(string $filename): string
{
    $path = 'assets/' . $filename;
    $version = hash_file('sha256', __DIR__ . '/../' . $path);
    return base_url($path . '?v=' . substr($version, 0, 12));
}

function redirect(string $path): never
{
    header('Location: ' . base_url($path));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    $expected = $_SESSION['csrf'] ?? '';
    if (!is_string($sent) || !is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
        http_response_code(403);
        exit('Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

/** Ambil string dari $_POST/$_GET dengan trim. */
function input(string $key, string $default = '', ?array $src = null): string
{
    $src ??= $_POST;
    $v = $src[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

/** Ambil angka desimal dari input; mendukung koma sebagai desimal. */
function input_num(string $key, float $default = 0.0, ?array $src = null): float
{
    $src ??= $_POST;
    $v = $src[$key] ?? null;
    if ($v === null || $v === '') {
        return $default;
    }
    if (is_string($v)) {
        $v = trim($v);
        // "12,5" -> 12.5 ; pada pola 1.234,5 titik dianggap pemisah ribuan
        if (str_contains($v, ',')) {
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        }
    }
    return (float) $v;
}

/** Validasi tanggal format Y-m-d, kembalikan null jika kosong/invalid. */
function parse_date(?string $raw): ?string
{
    if ($raw === null || $raw === '') {
        return null;
    }
    $d = DateTime::createFromFormat('Y-m-d', $raw);
    if (!$d || $d->format('Y-m-d') !== $raw) {
        return null;
    }
    return $raw;
}

function old(string $key, ?array $src = null): string
{
    $src ??= $_POST;
    $v = $src[$key] ?? '';
    return is_string($v) ? $v : '';
}
