<?php
declare(strict_types=1);
/**
 * Autentikasi sederhana berbasis session + daftar akun.
 */

require_once __DIR__ . '/db.php';

function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $id = $_SESSION['uid'] ?? null;
    if (!$id) {
        return $cache = null;
    }
    $st = db()->prepare('SELECT id, name, username, role, tutorial_prompt_choice FROM users WHERE id = ?');
    $st->execute([$id]);
    return $cache = $st->fetch() ?: null;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('index.php?page=login');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        exit('Halaman ini hanya untuk admin.');
    }
    return $u;
}

function attempt_login(string $username, string $password): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([strtolower(trim($username))]);
    $u = $st->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) {
        return null;
    }
    session_regenerate_id(true);
    unset($_SESSION['mode'], $_SESSION['received_list'], $_SESSION['undo_take'], $_SESSION['quick_feedback'],
        $_SESSION['receive.list.draft'], $_SESSION['take.list.draft']);
    $_SESSION['uid'] = (int) $u['id'];
    return $u;
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
}
