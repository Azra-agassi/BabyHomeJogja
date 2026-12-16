<?php
declare(strict_types=1);

/** SQL used by the shared warehouse views and workflows on a private SQLite database. */
final class PracticeSqlite extends PDO
{
    public function __construct(string $path, private mixed $runLock = null)
    {
        parent::__construct('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        parent::exec('PRAGMA foreign_keys = ON');
        $this->sqliteCreateFunction('CURDATE', static fn(): string => date('Y-m-d'), 0);
        $this->sqliteCreateFunction('UNIX_TIMESTAMP', static fn(): int => time(), 0);
        $this->sqliteCreateFunction('BH_DATETIME', static fn(): string => date('Y-m-d H:i:s'), 0);
        $this->sqliteCreateFunction('CEIL', static fn($value): ?float => $value === null ? null : ceil((float) $value), 1);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare($this->adapt($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return parent::query($this->adapt($query), $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec($this->adapt($statement));
    }

    private function adapt(string $sql): string
    {
        // The request holds an exclusive lock on its practice database file.
        $sql = preg_replace('/ FOR UPDATE$/', '', $sql);
        $sql = str_replace([
            ' ON DUPLICATE KEY UPDATE id=id',
            ' ON DUPLICATE KEY UPDATE mime=VALUES(mime),image=VALUES(image)',
            ' ON DUPLICATE KEY UPDATE v = VALUES(v)',
            'b.expiry_date <=> ?',
            'DATE_ADD(CURDATE(), INTERVAL 6 DAY)',
            'DELETE FROM receipt_photo_drafts WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 100',
        ], [
            ' ON CONFLICT(id) DO NOTHING',
            ' ON CONFLICT DO UPDATE SET mime=excluded.mime,image=excluded.image,updated_at=BH_DATETIME()',
            ' ON CONFLICT(k) DO UPDATE SET v=excluded.v',
            'b.expiry_date IS ?',
            "DATE(CURDATE(), '+6 days')",
            'DELETE FROM receipt_photo_drafts WHERE token IN (SELECT token FROM receipt_photo_drafts WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 100)',
        ], $sql);
        return preg_replace(
            '/qty_remaining\s*=\s*qty_remaining\s*([+-])\s*\?/',
            'qty_remaining=ROUND(qty_remaining $1 ?, 2)',
            $sql
        );
    }
}

function practice_sqlite_time(string $schema): ?int
{
    return preg_match('/\Asqlite_([0-9]{10})_[a-f0-9]{24}\z/', $schema, $matches) ? (int) $matches[1] : null;
}

function practice_sqlite_directory(): string
{
    $temp = realpath(sys_get_temp_dir());
    $webRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: realpath(dirname(__DIR__));
    $inWebRoot = $temp && $webRoot && str_starts_with(
        strtolower(str_replace('\\', '/', $temp) . '/'),
        strtolower(str_replace('\\', '/', $webRoot) . '/')
    );
    if (!$temp || $inWebRoot) {
        throw new RuntimeException('Folder sementara privat untuk latihan tidak tersedia.');
    }
    $directory = $temp . '/babyhome-' . hash('sha256', __DIR__ . "\0" . DB_NAME);
    if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        throw new RuntimeException('Folder sementara latihan tidak dapat dibuat.');
    }
    if (is_link($directory)) {
        throw new RuntimeException('Folder sementara latihan tidak valid.');
    }
    return $directory;
}

function practice_sqlite_path(string $schema): string
{
    if (practice_sqlite_time($schema) === null) {
        throw new RuntimeException('Sesi latihan tidak tersedia.');
    }
    return practice_sqlite_directory() . '/' . $schema;
}

function practice_sqlite_open(string $schema): PDO
{
    $path = practice_sqlite_path($schema);
    $lock = @fopen($path . '/lock', 'r+');
    if (!$lock || !flock($lock, LOCK_EX) || !is_file($path . '/data.sqlite')) {
        throw new RuntimeException('Sesi latihan tidak tersedia.');
    }
    return new PracticeSqlite($path . '/data.sqlite', $lock);
}

function practice_sqlite_remove(string $schema, bool $wait = true): bool
{
    $path = practice_sqlite_path($schema);
    if (!is_dir($path)) {
        return false;
    }
    $lock = @fopen($path . '/lock', 'r+');
    if (!$lock) {
        // A partial launch can leave an empty directory.
        return @rmdir($path);
    }
    if (!flock($lock, LOCK_EX | ($wait ? 0 : LOCK_NB))) {
        fclose($lock);
        return false;
    }
    try {
        foreach (['data.sqlite', 'data.sqlite-journal'] as $file) {
            $target = $path . '/' . $file;
            if (is_file($target) && !unlink($target)) {
                throw new RuntimeException('Data latihan tidak dapat dihapus.');
            }
        }
    } finally {
        fclose($lock);
    }
    return unlink($path . '/lock') && rmdir($path);
}

function practice_sqlite_cleanup(int $now): int
{
    $removed = 0;
    foreach (new DirectoryIterator(practice_sqlite_directory()) as $entry) {
        $schema = $entry->getFilename();
        $created = practice_sqlite_time($schema);
        if ($entry->isDir() && !$entry->isLink() && $created !== null && $created + PRACTICE_DURATION <= $now &&
            practice_sqlite_remove($schema, false)) {
            $removed++;
        }
    }
    return $removed;
}

function practice_sqlite_create(array $user): string
{
    $schema = 'sqlite_' . time() . '_' . bin2hex(random_bytes(12));
    $path = practice_sqlite_path($schema);
    if (!mkdir($path, 0700)) {
        throw new RuntimeException('Folder sesi latihan tidak dapat dibuat.');
    }
    try {
        $lockFile = fopen($path . '/lock', 'x');
        if (!$lockFile) {
            throw new RuntimeException('Sesi latihan tidak dapat dikunci.');
        }
        fclose($lockFile);
        $connection = new PracticeSqlite($path . '/data.sqlite');
        practice_sqlite_schema($connection);
        practice_seed($connection, $user);
    } catch (Throwable $error) {
        unset($connection);
        practice_sqlite_remove($schema);
        throw $error;
    }
    return $schema;
}

function practice_sqlite_schema(PDO $db): void
{
    $db->exec(<<<'SQL'
        CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            username TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'petugas',
            tutorial_prompt_choice TEXT,
            created_at TEXT NOT NULL DEFAULT (BH_DATETIME())
        );
        CREATE TABLE settings (
            k TEXT PRIMARY KEY,
            v TEXT NOT NULL
        );
        CREATE TABLE items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sku TEXT NOT NULL UNIQUE COLLATE NOCASE,
            name TEXT NOT NULL COLLATE NOCASE,
            variant TEXT NOT NULL DEFAULT '',
            category TEXT NOT NULL DEFAULT 'Lainnya',
            unit TEXT NOT NULL DEFAULT 'pcs',
            location TEXT NOT NULL DEFAULT 'Gudang Utama',
            requires_expiry INTEGER NOT NULL DEFAULT 1,
            low_stock_threshold INTEGER NOT NULL DEFAULT 5,
            notes TEXT NOT NULL DEFAULT '',
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (BH_DATETIME())
        );
        CREATE TABLE batches (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            item_id INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
            qty_in NUMERIC NOT NULL,
            qty_remaining NUMERIC NOT NULL,
            received_at TEXT NOT NULL,
            expiry_date TEXT,
            source TEXT NOT NULL DEFAULT 'Donasi',
            note TEXT NOT NULL DEFAULT '',
            created_by INTEGER,
            created_at TEXT NOT NULL DEFAULT (BH_DATETIME())
        );
        CREATE TABLE stock_out (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            batch_id INTEGER NOT NULL REFERENCES batches(id) ON DELETE CASCADE,
            item_id INTEGER NOT NULL,
            qty NUMERIC NOT NULL,
            dest TEXT NOT NULL,
            note TEXT NOT NULL DEFAULT '',
            created_by INTEGER,
            operation_id TEXT,
            created_at TEXT NOT NULL DEFAULT (BH_DATETIME())
        );
        CREATE TABLE stock_operations (
            id TEXT PRIMARY KEY,
            user_id INTEGER NOT NULL,
            kind TEXT NOT NULL,
            request_hash TEXT NOT NULL,
            result TEXT,
            created_at INTEGER NOT NULL,
            reversed_at INTEGER
        );
        CREATE TABLE receipt_photo_drafts (
            token TEXT PRIMARY KEY,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            item_id INTEGER NOT NULL REFERENCES items(id) ON DELETE CASCADE,
            mime TEXT NOT NULL,
            image BLOB NOT NULL,
            expires_at INTEGER NOT NULL
        );
        CREATE TABLE item_photos (
            item_id INTEGER PRIMARY KEY REFERENCES items(id) ON DELETE CASCADE,
            mime TEXT NOT NULL,
            image BLOB NOT NULL,
            updated_at TEXT NOT NULL DEFAULT (BH_DATETIME())
        );
        CREATE TABLE batch_unit_photos (
            batch_id INTEGER NOT NULL REFERENCES batches(id) ON DELETE CASCADE,
            unit_number INTEGER NOT NULL,
            mime TEXT NOT NULL,
            image BLOB NOT NULL,
            updated_at TEXT NOT NULL DEFAULT (BH_DATETIME()),
            PRIMARY KEY (batch_id, unit_number)
        );
        SQL);
}
