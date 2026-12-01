<?php
declare(strict_types=1);
/**
 * Front controller Baby Home Inventory.
 * Semua halaman diakses lewat index.php?page=xxx
 * Form POST ditangani di actions.php lalu redirect (POST-Redirect-GET).
 */

if (!defined('PRACTICE_REQUEST')) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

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
            redirect($u['tutorial_prompt_choice'] === null ? 'index.php?page=tutorial-welcome' : 'index.php');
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

if ($page === 'receipt-photo-draft' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    serve_receipt_photo_draft(input('token', '', $_GET), (int) $user['id']);
}
if ($page === 'take-photos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    serve_take_photo_page(
        (int) input('item', '', $_GET),
        input('date', '', $_GET),
        (int) input('photo_page', '1', $_GET)
    );
}
if ($page === 'unit-photo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    serve_batch_unit_photo((int) input('batch', '', $_GET), (int) input('unit', '', $_GET));
}

if ($page === 'photo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    serve_item_photo((int) input('id', '', $_GET));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/actions.php';
    exit;
}

$allowed = ['dashboard', 'overview', 'check', 'items', 'in', 'out', 'expiry', 'history', 'settings', 'item', 'photos', 'tutorial', 'tutorial-welcome'];
if (!in_array($page, $allowed, true)) {
    $page = 'dashboard';
}

if ($page === 'in' && $mode === 'advanced' && input('mode', '', $_GET) === 'new') {
    redirect('index.php?page=items&new=1');
}

$view = match ($page) {
    'in' => 'receive',
    'tutorial-welcome' => 'tutorial_welcome',
    'out' => $mode === 'easy' ? 'out' : 'take_bulk',
    default => $page,
};
require __DIR__ . '/pages/' . $view . '.php';
