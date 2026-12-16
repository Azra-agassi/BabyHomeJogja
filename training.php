<?php
declare(strict_types=1);

require_once __DIR__ . '/app/practice.php';
require_once __DIR__ . '/app/practice_guide.php';
require_once __DIR__ . '/app/security.php';

$sessionOptions = security_session_options();
security_headers();
session_start($sessionOptions);
$liveId = (int) ($_SESSION['uid'] ?? 0);
$launch = $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['launch']) && ($_SESSION['practice_launch'] ?? 0) >= time();
if ($launch) {
    unset($_SESSION['practice_launch']);
}
session_write_close();

$owner = null;
if ($liveId > 0) {
    $find = live_db()->prepare('SELECT id, role FROM users WHERE id=? AND account_active=1');
    $find->execute([$liveId]);
    $owner = $find->fetch() ?: null;
}

session_name('BABYHOMEPRACTICE');
$practiceCookie = $_COOKIE[session_name()] ?? '';
session_id(is_string($practiceCookie) && preg_match('/\A[a-zA-Z0-9,-]{16,128}\z/', $practiceCookie) ? $practiceCookie : '');
session_start($sessionOptions);
header('Cache-Control: no-store');

function practice_notice(string $heading, string $message, int $status): never
{
    http_response_code($status);
    require __DIR__ . '/pages/practice_notice.php';
    exit;
}

$run = $_SESSION['practice_run'] ?? [];
try {
    if ($run && (!$owner || $run['owner'] !== $liveId || $run['role'] !== $owner['role'])) {
        practice_remove($run['schema']);
        $_SESSION = [];
        $run = [];
    }

    if (!$owner) {
        practice_notice('Sesi latihan berakhir', 'Masuk kembali ke Babyhome untuk membuka latihan.', 401);
    }

    if ($launch) {
        if ($run) {
            practice_remove($run['schema']);
        }
        $_SESSION = [];
        session_regenerate_id(true);
        practice_cleanup();
        $schema = practice_create($owner);
        $_SESSION['practice_run'] = ['schema' => $schema, 'owner' => $liveId, 'role' => $owner['role']];
        $_SESSION['uid'] = $liveId;
        $_SESSION['mode'] = 'easy';
        session_write_close();
        redirect('training.php?guide=pick');
    }

    $created = $run ? practice_schema_time($run['schema']) : null;
    if ($created === null || $created + PRACTICE_DURATION <= time()) {
        if ($created !== null) {
            practice_remove($run['schema']);
        }
        $_SESSION = [];
        practice_notice('Sesi latihan berakhir', 'Buka Bantuan untuk memulai lagi dengan data contoh baru.', 410);
    }

    $page = input('page', '', $_GET);
    $action = array_key_exists('do', $_GET) ? input('do', '', $_GET) : input('do');
    if ($action === 'practice.end' || $page === 'logout') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        verify_csrf();
        practice_remove($run['schema']);
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('index.php?page=tutorial&selesai=1');
    }
    if (in_array($page, ['login', 'export', 'tutorial', 'tutorial-welcome'], true) ||
        in_array($action, ['tutorial.reply', 'practice.start'], true)) {
        http_response_code(404);
        exit;
    }

    $GLOBALS['practice_database'] = practice_open($run['schema']);
} catch (PDOException | RuntimeException $error) {
    error_log('Babyhome practice: ' . $error->getMessage());
    practice_notice('Mode Latihan belum tersedia', 'Kembali ke Bantuan dan coba buka latihan lagi.', 503);
}

define('PRACTICE_REQUEST', true);
$guide = practice_guide($owner['role']);
if ($action === 'practice.step') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit;
    }
    verify_csrf();
    $from = $guide[$_SESSION['practice_step'] ?? 'pick'];
    $next = input('step');
    if (!isset($guide[$next]) || $guide[$next]['page'] !== $from['page'] || $guide[$next]['mode'] !== $from['mode']) {
        http_response_code(400);
        exit;
    }
    $_SESSION['practice_step'] = $next;
    header('Content-Type: application/json');
    echo json_encode(['events' => $_SESSION['practice_events'] ?? []]);
    exit;
}

$step = input('guide', '', $_GET);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($guide[$step])) {
    $_SESSION['practice_step'] = $step;
    $_SESSION['mode'] = $guide[$step]['mode'];
    redirect('index.php?' . $guide[$step]['query']);
}

require __DIR__ . '/index.php';
