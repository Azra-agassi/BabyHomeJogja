<?php
declare(strict_types=1);

require_admin();
$id = (int) input('id');
$role = input('role') === 'admin' ? 'admin' : 'petugas';
$active = input('account_active') === '1';
$deleting = $action === 'user.delete';
$selection = $_POST['permissions'] ?? [];
$permissions = normalize_permissions(is_array($selection) ? $selection : []);
$pdo = db();

try {
    $pdo->beginTransaction();
    $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND account_active=1 ORDER BY id FOR UPDATE")
        ->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array((int) $user['id'], array_map('intval', $admins), true)) {
        throw new DomainException('Akun Anda sudah tidak memiliki akses admin.');
    }

    $lookup = $pdo->prepare('SELECT name, username, role, account_active, permissions_configured FROM users WHERE id=? FOR UPDATE');
    $lookup->execute([$id]);
    $target = $lookup->fetch();
    if (!$target) {
        throw new DomainException('Akun tidak ditemukan.');
    }
    if ($id === (int) $user['id'] && ($deleting || !$active || $role !== 'admin')) {
        throw new DomainException('Akun admin yang sedang digunakan harus tetap aktif.');
    }
    if ($deleting) {
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
        $pdo->commit();
        flash('success', 'Akun dihapus.');
        redirect('index.php?page=settings');
    }

    $previous = $target['role'] === 'admin' ? [] : ($target['permissions_configured']
        ? load_user_permissions($pdo, $id) : legacy_permissions());
    $next = $role === 'admin' ? [] : $permissions;
    $name = input('name', $target['name']);
    $username = strtolower(input('username', $target['username']));
    if ($name === '' || workflow_length($name) > 80 || $username === '' || workflow_length($username) > 40) {
        throw new DomainException('Isi nama dan username dalam batas karakter yang tersedia.');
    }
    $pdo->prepare('UPDATE users SET name=?, username=?, role=?, account_active=? WHERE id=?')
        ->execute([$name, $username, $role, (int) $active, $id]);
    replace_user_permissions($pdo, $id, $next);

    $changes = json_encode([
        'role_before' => $target['role'], 'role_after' => $role,
        'active_before' => (bool) $target['account_active'], 'active_after' => $active,
        'added' => array_values(array_diff($next, $previous)),
        'removed' => array_values(array_diff($previous, $next)),
    ], JSON_THROW_ON_ERROR);
    $pdo->prepare('INSERT INTO user_access_audit (user_id, admin_id, admin_name, change_summary) VALUES (?,?,?,?)')
        ->execute([$id, $user['id'], $user['name'], $changes]);
    $pdo->commit();
    flash('success', 'Hak akses akun ' . e($target['name']) . ' disimpan.');
} catch (DomainException | PDOException $error) {
    $pdo->rollBack();
    if ($error instanceof PDOException) {
        error_log($error->getMessage());
    }
    $message = $error instanceof DomainException ? e($error->getMessage()) : 'Perubahan akun belum berhasil disimpan.';
    if (!$deleting && $error instanceof PDOException && (string) $error->getCode() === '23000') {
        $message = 'Username sudah dipakai.';
    }
    flash('error', $message);
}
redirect($deleting ? 'index.php?page=settings' : 'index.php?page=settings&access=' . $id . '#hak-akses');
