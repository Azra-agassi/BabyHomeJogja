<?php
declare(strict_types=1);
/**
 * Koneksi database + utilitas skema.
 * Cukup jalankan seed.php sekali (atau buka /install.php) untuk membuat tabel.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/donations.php';

function db(): PDO
{
    return defined('PRACTICE_REQUEST') ? practice_db() : live_db();
}

function live_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException) {
        // Database belum ada: coba konek ke server lalu buat database.
        try {
            $root = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT), DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $root->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (PDOException $e) {
            http_response_code(500);
            exit('Gagal koneksi ke database MySQL. Pastikan MySQL di XAMPP sudah di-Start.<br>Detail: ' . e($e->getMessage()));
        }
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    ensure_schema($pdo);
    return $pdo;
}

/** Buat tabel bila belum ada. Idempoten, aman dipanggil tiap request (hanya cek cepat). */
function ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $exists = $pdo->query("SHOW TABLES LIKE 'items'")->fetch();
    if (!$exists) {
        run_schema($pdo);
    }
    migrate_workflows($pdo);
    migrate_permissions($pdo);
    migrate_donations($pdo);
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'tutorial_prompt_choice'")->fetch()) {
        try {
            $pdo->exec("ALTER TABLE users ADD tutorial_prompt_choice ENUM('start','later') NULL DEFAULT NULL");
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1060) {
                throw $error;
            }
        }
    }
    $done = true;
}

function run_schema(PDO $pdo): void
{
    $sql = <<<SQL
    CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        username VARCHAR(40) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role ENUM('admin','petugas') NOT NULL DEFAULT 'petugas',
        tutorial_prompt_choice ENUM('start','later') NULL DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    CREATE TABLE IF NOT EXISTS categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    CREATE TABLE IF NOT EXISTS locations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    CREATE TABLE IF NOT EXISTS items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        sku VARCHAR(24) NOT NULL UNIQUE,
        name VARCHAR(120) NOT NULL,
        variant VARCHAR(80) NOT NULL DEFAULT '',
        category VARCHAR(40) NOT NULL DEFAULT 'Lainnya',
        unit VARCHAR(20) NOT NULL DEFAULT 'pcs',
        location VARCHAR(60) NOT NULL DEFAULT 'Gudang Utama',
        requires_expiry TINYINT(1) NOT NULL DEFAULT 1,
        low_stock_threshold INT NOT NULL DEFAULT 5,
        notes VARCHAR(255) NOT NULL DEFAULT '',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        , INDEX idx_items_name (name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    CREATE TABLE IF NOT EXISTS batches (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        item_id INT UNSIGNED NOT NULL,
        qty_in DECIMAL(12,2) NOT NULL,
        qty_remaining DECIMAL(12,2) NOT NULL,
        received_at DATE NOT NULL,
        expiry_date DATE NULL,
        source VARCHAR(80) NOT NULL DEFAULT 'Donasi',
        note VARCHAR(255) NOT NULL DEFAULT '',
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_batches_item (item_id),
        INDEX idx_batches_exp (expiry_date),
        CONSTRAINT fk_batches_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    CREATE TABLE IF NOT EXISTS stock_out (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        batch_id INT UNSIGNED NOT NULL,
        item_id INT UNSIGNED NOT NULL,
        qty DECIMAL(12,2) NOT NULL,
        dest VARCHAR(80) NOT NULL,
        note VARCHAR(255) NOT NULL DEFAULT '',
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_out_item (item_id),
        CONSTRAINT fk_out_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

    CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(40) PRIMARY KEY,
        v VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    SQL;

    foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt !== '') {
            $pdo->exec($stmt);
        }
    }
}

/** Upgrade existing installations without rebuilding their inventory. */
function migrate_workflows(PDO $pdo): void
{
    if (!$pdo->query("SHOW TABLES LIKE 'receipt_photo_drafts'")->fetch()) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS receipt_photo_drafts (
            token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            mime VARCHAR(24) NOT NULL,
            image MEDIUMBLOB NOT NULL,
            expires_at BIGINT UNSIGNED NOT NULL,
            INDEX idx_receipt_photo_expiry (expires_at),
            FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }
    if (!$pdo->query("SHOW TABLES LIKE 'batch_unit_photos'")->fetch()) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS batch_unit_photos (
            batch_id INT UNSIGNED NOT NULL,
            unit_number BIGINT UNSIGNED NOT NULL,
            mime VARCHAR(24) NOT NULL,
            image MEDIUMBLOB NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (batch_id, unit_number),
            FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE
        ) ENGINE=InnoDB");
    }
    if ($pdo->query("SHOW TABLES LIKE 'stock_operations'")->fetch()
        && $pdo->query("SHOW COLUMNS FROM stock_out LIKE 'operation_id'")->fetch()) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS item_photos (
        item_id INT UNSIGNED PRIMARY KEY,
        mime VARCHAR(24) NOT NULL,
        image MEDIUMBLOB NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS stock_operations (
        id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        kind VARCHAR(16) NOT NULL,
        request_hash CHAR(64) NOT NULL,
        result TEXT NULL,
        created_at BIGINT UNSIGNED NOT NULL,
        reversed_at BIGINT UNSIGNED NULL
    ) ENGINE=InnoDB");
    if (!$pdo->query("SHOW COLUMNS FROM stock_out LIKE 'operation_id'")->fetch()) {
        try {
            $pdo->exec("ALTER TABLE stock_out ADD operation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL, ADD INDEX idx_out_operation (operation_id)");
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1060) {
                throw $error;
            }
        }
    }
}
