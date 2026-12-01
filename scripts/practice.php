<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/practice.php';

try {
    $command = $argv[1] ?? 'cleanup';
    if ($command === 'setup-local') {
        $path = practice_config_path();
        if (file_exists($path) || !is_dir(dirname($path))) {
            throw new RuntimeException('File konfigurasi sudah ada atau foldernya belum tersedia.');
        }
        $admin = live_db();
        $username = practice_user();
        $password = bin2hex(random_bytes(24));
        $account = $admin->quote($username) . "@'127.0.0.1'";
        $scope = str_replace('_', '\\_', practice_prefix()) . '%';
        $admin->exec("CREATE USER $account IDENTIFIED BY " . $admin->quote($password));
        try {
            $admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES ON " . '`' . $scope . '`' . ".* TO $account");
            $payload = "<?php\nreturn " . var_export([$username, $password], true) . ";\n";
            if (file_put_contents($path, $payload, LOCK_EX) === false) {
                throw new RuntimeException('File konfigurasi tidak dapat disimpan.');
            }
            chmod($path, 0600);
        } catch (Throwable $error) {
            $admin->exec("DROP USER $account");
            throw $error;
        }
        echo "Koneksi latihan lokal siap.\n";
    } elseif ($command === 'cleanup') {
        echo practice_cleanup() . " basis data latihan kedaluwarsa dibersihkan.\n";
    } elseif ($command === 'scope') {
        echo str_replace('_', '\\_', practice_prefix()) . "%\n";
    } else {
        throw new RuntimeException('Gunakan setup-local, cleanup, atau scope.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
