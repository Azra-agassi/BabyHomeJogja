<?php
declare(strict_types=1);
/**
 * Front controller Baby Home Inventory.
 * Semua halaman diakses lewat index.php?page=xxx
 * Form POST ditangani di actions.php lalu redirect (POST-Redirect-GET).
 */

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/stock.php';
require_once __DIR__ . '/app/auth.php';
require_once __DIR__ . '/app/workflows.php';

$page = $_GET['page'] ?? 'dashboard';

if ($page === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        logout();
    }
    redirect('index.php?page=login');
}

if ($page === 'login') {
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $u = attempt_login(input('username'), (string) ($_POST['password'] ?? ''));
        if ($u) {
            flash('success', 'Selamat datang, ' . e($u['name']) . '.');
            redirect('index.php');
        }
        $error = 'Username atau kata sandi salah.';
    }
    require __DIR__ . '/pages/login.php';
    exit;
}

if ($page === 'export') {
    require __DIR__ . '/actions.php';
    exit;
}

$user = require_login();
$mode = ($_SESSION['mode'] ?? '') === 'advanced' ? 'advanced' : 'easy';

if ($page === 'photo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    serve_item_photo((int) input('id', '', $_GET));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/actions.php';
    exit;
}

$allowed = ['dashboard', 'overview', 'check', 'items', 'in', 'out', 'expiry', 'history', 'settings', 'item', 'photos'];
if (!in_array($page, $allowed, true)) {
    $page = 'dashboard';
}

$view = match ($page) {
    'in' => $mode === 'easy' ? 'receive' : 'in',
    'out' => $mode === 'easy' ? 'out' : 'take_bulk',
    default => $page,
};
require __DIR__ . '/pages/' . $view . '.php';
