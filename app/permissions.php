<?php
declare(strict_types=1);

function permission_groups(): array
{
    return [
        'Gudang' => [
            'stock' => 'Melihat stok', 'receive' => 'Menerima barang', 'take' => 'Mengambil barang',
            'undo' => 'Mengurungkan pengambilan sendiri',
        ],
        'Barang' => [
            'create_item' => 'Menambahkan barang', 'edit_item' => 'Mengedit dan mengarsipkan barang',
            'location' => 'Mengubah lokasi barang', 'delete_item' => 'Menghapus barang permanen',
            'photo' => 'Menambahkan foto penerimaan',
        ],
        'Donasi' => [
            'donation_view' => 'Melihat daftar dan foto donasi',
            'donation_create' => 'Mencatat donasi baru',
            'donation_append' => 'Menambahkan barang ke donasi',
            'donation_photo' => 'Menambahkan foto bukti donasi',
        ],
        'Laporan dan tampilan' => [
            'summary' => 'Melihat ringkasan gudang', 'history' => 'Melihat riwayat',
            'export' => 'Mengunduh Excel dan CSV', 'advanced' => 'Mengakses Mode Lanjutan',
        ],
    ];
}

function permission_templates(): array
{
    return [
        'observer' => ['Pengamat', ['stock', 'summary']],
        'warehouse' => ['Petugas Gudang', ['stock', 'receive', 'take', 'history', 'advanced', 'donation_view', 'donation_create']],
        'donation' => ['Petugas Donasi', ['stock', 'receive', 'photo', 'donation_view', 'donation_create', 'donation_append', 'donation_photo']],
        'coordinator' => ['Koordinator Gudang', [
            'stock', 'receive', 'take', 'undo', 'create_item', 'edit_item', 'location',
            'photo', 'summary', 'history', 'export', 'advanced',
            'donation_view', 'donation_create', 'donation_append', 'donation_photo',
        ]],
    ];
}

function permission_dependencies(): array
{
    return [
        'take' => ['stock'], 'undo' => ['take', 'stock'], 'photo' => ['receive'],
        'create_item' => ['stock', 'advanced'], 'edit_item' => ['stock'], 'location' => ['stock'],
        'delete_item' => ['stock'],
        'donation_create' => ['donation_view', 'receive'],
        'donation_append' => ['donation_view', 'receive'],
        'donation_photo' => ['donation_view'],
    ];
}

function normalize_permissions(array $submitted): array
{
    $known = array_merge(...array_values(permission_groups()));
    $selected = array_values(array_intersect(array_keys($known), array_filter($submitted, 'is_string')));
    foreach (permission_dependencies() as $permission => $dependencies) {
        if (array_diff($dependencies, $selected)) {
            $selected = array_values(array_diff($selected, [$permission]));
        }
    }
    return $selected;
}

function legacy_permissions(): array
{
    return ['stock', 'receive', 'take', 'undo', 'create_item', 'photo', 'summary', 'history', 'export', 'advanced',
        'donation_view', 'donation_create', 'donation_photo'];
}

function load_user_permissions(PDO $pdo, int $id): array
{
    $query = $pdo->prepare('SELECT permission FROM user_permissions WHERE user_id=? ORDER BY permission');
    $query->execute([$id]);
    return $query->fetchAll(PDO::FETCH_COLUMN);
}

function replace_user_permissions(PDO $pdo, int $id, array $permissions): void
{
    $pdo->prepare('DELETE FROM user_permissions WHERE user_id=?')->execute([$id]);
    $insert = $pdo->prepare('INSERT INTO user_permissions (user_id, permission) VALUES (?,?)');
    foreach ($permissions as $permission) {
        $insert->execute([$id, $permission]);
    }
    $pdo->prepare('UPDATE users SET permissions_configured=1 WHERE id=?')->execute([$id]);
}

function can(string $permission): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    return $user['role'] === 'admin' || in_array($permission, $user['permissions'], true);
}

function require_permission(string $permission): void
{
    require_login();
    if (!can($permission)) {
        http_response_code(403);
        exit('Akun ini tidak memiliki izin untuk fitur tersebut.');
    }
}

function page_permission(string $page): ?string
{
    return match ($page) {
        'check', 'items', 'item', 'expiry', 'photo' => 'stock',
        'in', 'receipt-photo-draft' => 'receive',
        'out', 'take-photos' => 'take',
        'overview' => 'summary',
        'history' => 'history',
        'donations', 'donation-photo' => 'donation_view',
        'settings' => 'admin',
        default => null,
    };
}

function can_open_page(string $page): bool
{
    $permission = page_permission($page);
    return $permission === null || can($permission);
}

function migrate_permissions(PDO $pdo): void
{
    foreach (['account_active' => 1, 'permissions_configured' => 0] as $column => $default) {
        if (!$pdo->query("SHOW COLUMNS FROM users LIKE '$column'")->fetch()) {
            try {
                $pdo->exec("ALTER TABLE users ADD $column TINYINT NOT NULL DEFAULT $default");
            } catch (PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1060) {
                    throw $error;
                }
            }
        }
    }
    if (!$pdo->query("SHOW TABLES LIKE 'user_permissions'")->fetch()) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS user_permissions (
            user_id INT UNSIGNED NOT NULL, permission VARCHAR(40) NOT NULL,
            PRIMARY KEY (user_id, permission), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB');
    }
    if (!$pdo->query("SHOW TABLES LIKE 'user_access_audit'")->fetch()) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS user_access_audit (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
            admin_id INT UNSIGNED NOT NULL, admin_name VARCHAR(120) NOT NULL,
            change_summary TEXT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }
}
