<?php
declare(strict_types=1);
/**
 * Front controller Baby Home Inventory.
 * Semua halaman diakses lewat index.php?page=xxx
 * Form POST ditangani di actions.php lalu redirect (POST-Redirect-GET).
 */

require_once __DIR__ . '/app/security.php';
if (!defined('PRACTICE_REQUEST')) {
    security_headers();
    session_start(security_session_options());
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
    require_once __DIR__ . '/app/login_limit.php';
    header('Cache-Control: no-store');
    $error = null;
    $method = $_SERVER['REQUEST_METHOD'];
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
        header('Allow: GET, HEAD, POST');
        http_response_code(405);
        exit;
    }
    if ($method === 'POST') {
        verify_csrf();
        $username = input('username', '', $_POST);
        $password = $_POST['password'] ?? null;
        [$u, $retryAfter] = limited_login($username, static fn() =>
            is_string($password) && strlen($password) <= 4096 ? attempt_login($username, $password) : null
        );
        if ($u) {
            flash('success', 'Selamat datang, ' . e($u['name']) . '.');
            redirect($u['tutorial_prompt_choice'] === null ? 'index.php?page=tutorial-welcome' : 'index.php');
        }
        if ($retryAfter > 0) {
            http_response_code(429);
            header('Retry-After: ' . $retryAfter);
            $error = 'Terlalu banyak percobaan masuk. Coba lagi dalam ' . (int) ceil($retryAfter / 60) . ' menit.';
        } else {
            usleep(250000);
            $error = 'Username atau kata sandi salah.';
        }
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
