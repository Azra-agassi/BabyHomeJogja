<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/practice_sqlite.php';

const PRACTICE_DURATION = 7200;

function practice_prefix(): string
{
    return 'bh_practice_' . substr(hash('sha256', DB_NAME), 0, 8) . '_';
}

function practice_config_path(): string
{
    return getenv('BH_PRACTICE_CONFIG') ?: dirname(__DIR__, 3) . '/babyhome-practice.php';
}

function practice_user(): string
{
    return 'bhp_' . substr(hash('sha256', DB_NAME), 0, 8);
}

function practice_uses_sqlite(): bool
{
    return !getenv('BH_PRACTICE_USER') && !is_readable(practice_config_path());
}

function practice_connection(): PDO
{
    static $connection;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $username = getenv('BH_PRACTICE_USER');
    $password = getenv('BH_PRACTICE_PASS');
    $file = practice_config_path();
    if (!$username && is_readable($file)) {
        [$username, $password] = require $file;
    }
    if (!$username || !$password || strcasecmp($username, DB_USER) === 0) {
        throw new RuntimeException('Koneksi Mode Latihan belum dikonfigurasi.');
    }

    $candidate = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT),
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    try {
        $candidate->exec('USE ' . '`' . str_replace('`', '``', DB_NAME) . '`');
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1044) {
            throw $error;
        }
        return $connection = $candidate;
    }
    throw new RuntimeException('Koneksi latihan masih punya akses ke basis data gudang.');
}

function practice_schema_time(string $schema): ?int
{
    if (str_starts_with($schema, 'sqlite_')) {
        return practice_sqlite_time($schema);
    }
    $pattern = '/\A' . practice_prefix() . '([0-9]{10})_[a-f0-9]{24}\z/';
    if (strcasecmp($schema, DB_NAME) === 0 || !preg_match($pattern, $schema, $matches)) {
        return null;
    }
    return (int) $matches[1];
}

function practice_lock(string $schema, int $timeout = 5): bool
{
    $statement = practice_connection()->prepare('SELECT GET_LOCK(?, ?)');
    $statement->execute([$schema, $timeout]);
    return (int) $statement->fetchColumn() === 1;
}

function practice_unlock(string $schema): void
{
    $statement = practice_connection()->prepare('SELECT RELEASE_LOCK(?)');
    $statement->execute([$schema]);
}

function practice_remove(string $schema): void
{
    if (str_starts_with($schema, 'sqlite_')) {
        practice_sqlite_remove($schema);
        return;
    }
    if (practice_schema_time($schema) === null || !practice_lock($schema)) {
        throw new RuntimeException('Basis data latihan tidak dapat dibersihkan.');
    }
    try {
        practice_connection()->exec("DROP DATABASE IF EXISTS " . '`' . $schema . '`');
    } finally {
        practice_unlock($schema);
    }
}

function practice_cleanup(?int $now = null): int
{
    $now ??= time();
    if (practice_uses_sqlite()) {
        return practice_sqlite_cleanup($now);
    }
    $connection = practice_connection();
    $schemas = $connection->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
    $removed = 0;
    foreach ($schemas as $schema) {
        $created = practice_schema_time($schema);
        if ($created === null || $created + PRACTICE_DURATION > $now || !practice_lock($schema, 0)) {
            continue;
        }
        try {
            $connection->exec("DROP DATABASE IF EXISTS " . '`' . $schema . '`');
            $removed++;
        } finally {
            practice_unlock($schema);
        }
    }
    return $removed;
}

function practice_open(string $schema): PDO
{
    if (str_starts_with($schema, 'sqlite_')) {
        return practice_sqlite_open($schema);
    }
    if (practice_schema_time($schema) === null || !practice_lock($schema)) {
        throw new RuntimeException('Sesi latihan tidak tersedia.');
    }
    $connection = practice_connection();
    try {
        $connection->exec('USE ' . '`' . $schema . '`');
    } catch (Throwable $error) {
        practice_unlock($schema);
        throw $error;
    }
    return $connection;
}

function practice_db(): PDO
{
    // The training entry point must select a practice database before dispatch.
    return $GLOBALS['practice_database'] ?? throw new LogicException('Sesi latihan belum dibuka.');
}

function practice_create(array $user): string
{
    if (practice_uses_sqlite()) {
        return practice_sqlite_create($user);
    }
    $schema = practice_prefix() . time() . '_' . bin2hex(random_bytes(12));
    $db = practice_connection();
    if (!practice_lock($schema)) {
        throw new RuntimeException('Sesi latihan tidak dapat dibuat.');
    }
    $created = false;
    $quoted = '`' . $schema . '`';
    try {
        $db->exec("CREATE DATABASE $quoted CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $created = true;
        $db->exec("USE $quoted");
        run_schema($db);
        migrate_workflows($db);
        practice_seed($db, $user);
    } catch (Throwable $error) {
        if ($created) {
            $db->exec("DROP DATABASE $quoted");
        }
        throw $error;
    } finally {
        practice_unlock($schema);
    }
    return $schema;
}

function practice_seed(PDO $db, array $user): void
{
    $db->prepare('INSERT INTO users (id,name,username,password_hash,role,tutorial_prompt_choice) VALUES (?,?,?,?,?,?)')
        ->execute([(int) $user['id'], $user['role'] === 'admin' ? 'Admin Latihan' : 'Petugas Latihan', 'pengguna-latihan', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $user['role'], 'start']);
    $item = $db->prepare('INSERT INTO items (sku,name,variant,category,unit,location,requires_expiry) VALUES (?,?,?,?,?,?,?)');
    $item->execute(['LAT-SUSU', 'Susu Contoh 400 g', '1–3 tahun', 'Susu Formula', 'kaleng', 'Rak Contoh 1', 1]);
    $milk = (int) $db->lastInsertId();
    $item->execute(['LAT-POPOK', 'Popok Contoh', 'Ukuran M', 'Pampers', 'pack', 'Rak Contoh 2', 0]);
    $diapers = (int) $db->lastInsertId();

    $today = new DateTimeImmutable('today');
    $batch = $db->prepare('INSERT INTO batches (item_id, qty_in, qty_remaining, received_at, expiry_date, source, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $batch->execute([$milk, 2, 2, $today->modify('-14 days')->format('Y-m-d'), $today->modify('-1 day')->format('Y-m-d'), 'Donasi Latihan', $user['id']]);
    $batch->execute([$milk, 4, 4, $today->modify('-2 days')->format('Y-m-d'), $today->modify('+30 days')->format('Y-m-d'), 'Donasi Latihan', $user['id']]);
    $withPhoto = (int) $db->lastInsertId();
    $batch->execute([$milk, 5, 5, $today->modify('-1 day')->format('Y-m-d'), $today->modify('+90 days')->format('Y-m-d'), 'Donasi Latihan', $user['id']]);
    $batch->execute([$diapers, 6, 6, $today->format('Y-m-d'), null, 'Donasi Latihan', $user['id']]);
    $sample = file_get_contents(__DIR__ . '/../assets/practice-sample.png');
    if ($sample === false) {
        throw new RuntimeException('Foto latihan tidak tersedia.');
    }
    $db->prepare("INSERT INTO batch_unit_photos (batch_id,unit_number,mime,image) VALUES (?,1,'image/png',?)")
        ->execute([$withPhoto, $sample]);
}

function practice_record(string $event): void
{
    $_SESSION['practice_events'][$event] = true;
}
