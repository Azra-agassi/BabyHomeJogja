<?php
declare(strict_types=1);
/**
 * Logika inti stok: agregasi stok, FEFO, dan pengeluaran stok.
 */

require_once __DIR__ . '/db.php';

function setting(string $key, string $default = ''): string
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (db()->query('SELECT k, v FROM settings') as $r) {
            $all[$r['k']] = $r['v'];
        }
    }
    return $all[$key] ?? $default;
}

function setting_int(string $key, int $default): int
{
    $v = setting($key, (string) $default);
    return is_numeric($v) ? (int) $v : $default;
}

function set_setting(string $key, string $value): void
{
    $st = db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
    $st->execute([$key, $value]);
}

/**
 * Daftar ringkasan stok per barang.
 * Filter: q, category, status (aman|menipis|hampir|lewat|kosong), only_active
 */
function stock_summary(array $f = []): array
{
    $expSoon = setting_int('expiry_soon_days', DEFAULT_EXPIRY_SOON_DAYS);
    $today   = date('Y-m-d');
    $soon    = date('Y-m-d', strtotime("+{$expSoon} days"));

    $sql = "SELECT i.*,
                   COALESCE(SUM(b.qty_remaining), 0) AS stock,
                   COALESCE(SUM(CASE WHEN b.expiry_date IS NULL OR b.expiry_date >= ? THEN b.qty_remaining ELSE 0 END),0) AS usable,
                   MIN(CASE WHEN b.qty_remaining > 0 AND b.expiry_date >= ? THEN b.expiry_date END) AS usable_expiry,
                   COUNT(CASE WHEN b.qty_remaining > 0 THEN 1 END) AS batch_count,
                   MIN(CASE WHEN b.qty_remaining > 0 THEN b.expiry_date END) AS nearest_expiry,
                   MIN(CASE WHEN b.qty_remaining > 0 THEN b.received_at END) AS oldest_received,
                   MIN(CASE WHEN b.qty_remaining > 0 AND b.expiry_date IS NOT NULL AND b.expiry_date < ? THEN b.expiry_date END) AS overdue_expiry
            FROM items i
            LEFT JOIN batches b ON b.item_id = i.id
            WHERE 1 = 1";

    $params = [$today, $today, $today];
    if (!empty($f['only_active'])) {
        $sql .= ' AND i.is_active = 1';
    }
    if (!empty($f['q'])) {
        $includeLocation = !empty($f['search_location']);
        $terms = $includeLocation ? preg_split('/\s+/', $f['q']) : [$f['q']];
        foreach ($terms as $term) {
            $like = '%' . $term . '%';
            $sql .= ' AND (i.name LIKE ? OR i.sku LIKE ? OR i.variant LIKE ?';
            array_push($params, $like, $like, $like);
            if ($includeLocation) {
                $sql .= ' OR i.location LIKE ?';
                $params[] = $like;
            }
            $sql .= ')';
        }
    }
    if (!empty($f['category'])) {
        $sql .= ' AND i.category = ?';
        $params[] = $f['category'];
    }
    if (isset($f['item_id'])) {
        $sql .= ' AND i.id = ?';
        $params[] = (int) $f['item_id'];
    }

    $sql .= ' GROUP BY i.id ORDER BY i.name ASC';

    $st = db()->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    foreach ($rows as &$r) {
        $r['stock'] = (float) $r['stock'];
        $r['status'] = item_status($r, $today, $soon, $expSoon);
    }
    unset($r);

    if (!empty($f['status'])) {
        $rows = array_values(array_filter($rows, fn($r) => $r['status']['key'] === $f['status']));
    }

    usort($rows, function ($a, $b) {
        $order = ['lewat' => 0, 'hampir' => 1, 'kosong' => 2, 'menipis' => 3, 'aman' => 4];
        $pa = $order[$a['status']['key']] ?? 9;
        $pb = $order[$b['status']['key']] ?? 9;
        return $pa <=> $pb ?: strcmp($a['name'], $b['name']);
    });

    return $rows;
}

function item_status(array $r, ?string $today = null, ?string $soon = null, ?int $expSoon = null): array
{
    $today ??= date('Y-m-d');
    $expSoon ??= setting_int('expiry_soon_days', DEFAULT_EXPIRY_SOON_DAYS);
    $soon ??= date('Y-m-d', strtotime("+{$expSoon} days"));

    $stock = (float) $r['stock'];
    $low = (int) $r['low_stock_threshold'];

    if (!empty($r['overdue_expiry'])) {
        return ['key' => 'lewat', 'label' => 'Ada yang kedaluwarsa', 'tone' => 'danger'];
    }
    if ($stock <= 0) {
        return ['key' => 'kosong', 'label' => 'Stok habis', 'tone' => 'muted'];
    }
    if (!empty($r['nearest_expiry']) && $r['nearest_expiry'] <= $soon) {
        return ['key' => 'hampir', 'label' => 'Hampir kedaluwarsa', 'tone' => 'warn'];
    }
    if ($stock <= $low) {
        return ['key' => 'menipis', 'label' => 'Stok menipis', 'tone' => 'warn'];
    }
    return ['key' => 'aman', 'label' => 'Aman', 'tone' => 'ok'];
}

/** Detail barang + semua batchnya, urut FEFO */
function item_with_batches(int $itemId): ?array
{
    $st = db()->prepare('SELECT * FROM items WHERE id = ?');
    $st->execute([$itemId]);
    $item = $st->fetch();
    if (!$item) {
        return null;
    }
    $item['batches'] = fefo_batches($itemId);
    $stock = 0.0;
    foreach ($item['batches'] as $b) {
        $stock += (float) $b['qty_remaining'];
    }
    $item['stock'] = $stock;
    return $item;
}

/**
 * Batch layak pakai, diurutkan sesuai aturan:
 *  1. Yang masih punya sisa stok
 *  2. Kedaluwarsa terdekat lebih dulu (FEFO)
 *  3. Bila kedaluwarsa sama / tidak ada, yang paling lama diterima lebih dulu (FIFO)
 *  4. Batch yang sudah lewat kedaluwarsa selalu di paling bawah
 */
function fefo_batches(int $itemId): array
{
    return fefo_batches_by_item([$itemId])[$itemId] ?? [];
}

/** Ambil semua batch yang masih bersisa untuk barang yang sedang ditampilkan. */
function fefo_batches_by_item(array $itemIds): array
{
    if (!$itemIds) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
    $st = db()->prepare("SELECT * FROM batches WHERE item_id IN ($placeholders) AND qty_remaining > 0");
    $st->execute($itemIds);

    $byItem = [];
    foreach ($st->fetchAll() as $row) {
        $byItem[(int) $row['item_id']][] = $row;
    }
    foreach ($byItem as &$rows) {
        $rows = sort_fefo_batches($rows);
    }
    unset($rows);
    return $byItem;
}

function sort_fefo_batches(array $rows): array
{
    $today = date('Y-m-d');

    foreach ($rows as &$r) {
        $r['is_expired'] = $r['expiry_date'] !== null && $r['expiry_date'] < $today;
    }
    unset($r);

    usort($rows, function ($a, $b) {
        if ($a['is_expired'] !== $b['is_expired']) {
            return $a['is_expired'] ? 1 : -1;
        }
        $ea = $a['expiry_date'] ?? '9999-12-31';
        $eb = $b['expiry_date'] ?? '9999-12-31';
        if ($ea !== $eb) {
            return strcmp($ea, $eb);
        }
        if ($a['received_at'] !== $b['received_at']) {
            return strcmp($a['received_at'], $b['received_at']);
        }
        return (int) $a['id'] <=> (int) $b['id'];
    });

    return $rows;
}

/**
 * Rencana pengambilan stok untuk sejumlah kebutuhan pada satu barang.
 * Mengembalikan ['take' => [[batch, qty], ...], 'short' => sisa yang tidak terpenuhi]
 */
function plan_take(int $itemId, float $need): array
{
    $take = [];
    $remaining = $need;
    foreach (fefo_batches($itemId) as $b) {
        if ($remaining <= 0) {
            break;
        }
        if ($b['is_expired']) {
            continue; // stok kedaluwarsa tidak dialokasikan
        }
        $avail = (float) $b['qty_remaining'];
        $qty = min($avail, $remaining);
        if ($qty > 0) {
            $take[] = ['batch' => $b, 'qty' => $qty];
            $remaining -= $qty;
        }
    }
    return ['take' => $take, 'short' => max(0.0, $remaining)];
}

/**
 * Eksekusi pengeluaran stok. Semua pergerakan dicatat dalam satu transaksi.
 * Mengembalikan jumlah yang tidak bisa dipenuhi.
 */
function stock_version(array $rows): string
{
    $state = [];
    foreach ($rows as $row) {
        if (!$row['is_expired']) {
            $state[(int)$row['id']] = [$row['qty_remaining'], $row['expiry_date'], $row['received_at']];
        }
    }
    ksort($state);
    return hash('sha256', serialize($state));
}

function commit_out(int $itemId, float $need, string $dest, string $note, ?int $userId, string $version = ''): float
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock baris batch agar dua user tidak mengambil stok yang sama bersamaan.
        $st = $pdo->prepare('SELECT * FROM batches WHERE item_id = ? AND qty_remaining > 0 FOR UPDATE');
        $st->execute([$itemId]);
        $rows = sort_fefo_batches($st->fetchAll());

        if ($version !== '' && $version !== stock_version($rows)) {
            throw new DomainException('Stok berubah. Cocokkan kembali jumlah dan tanggal pada kemasan.');
        }
        $remaining = $need;
        $ins = $pdo->prepare('INSERT INTO stock_out (batch_id, item_id, qty, dest, note, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $upd = $pdo->prepare('UPDATE batches SET qty_remaining = qty_remaining - ? WHERE id = ?');

        foreach ($rows as $b) {
            if ($remaining <= 0) {
                break;
            }
            if ($b['is_expired']) {
                continue;
            }
            $qty = min((float) $b['qty_remaining'], $remaining);
            if ($qty <= 0) {
                continue;
            }
            $upd->execute([$qty, $b['id']]);
            $ins->execute([$b['id'], $itemId, $qty, $dest, $note, $userId]);
            $remaining -= $qty;
        }

        if (round($remaining, 2) > 0) {
            throw new DomainException('Jumlah melebihi stok layak pakai. Periksa jumlah yang akan diambil.');
        }
        $pdo->commit();
        return max(0.0, $remaining);
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Statistik untuk dashboard */
function dashboard_stats(): array
{
    $expSoon = setting_int('expiry_soon_days', DEFAULT_EXPIRY_SOON_DAYS);
    $rows = stock_summary(['only_active' => true]);

    $stats = [
        'items' => count($rows),
        'units' => 0.0,
        'low' => 0,
        'expiring' => 0,
        'expired' => 0,
        'out_today' => 0.0,
        'in_today' => 0.0,
    ];
    foreach ($rows as $r) {
        $stats['units'] += $r['stock'];
        $k = $r['status']['key'];
        if ($k === 'menipis' || $k === 'kosong') {
            $stats['low']++;
        }
        if ($k === 'hampir') {
            $stats['expiring']++;
        }
        if ($k === 'lewat') {
            $stats['expired']++;
        }
    }

    $pdo = db();
    $stats['out_today'] = (float) $pdo->query("SELECT COALESCE(SUM(qty),0) FROM stock_out o LEFT JOIN stock_operations op ON op.id=o.operation_id WHERE op.reversed_at IS NULL AND DATE(o.created_at) = CURDATE()")->fetchColumn();
    $stats['in_today'] = (float) $pdo->query("SELECT COALESCE(SUM(qty_in),0) FROM batches WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    return $stats;
}

/** Aktivitas terbaru: pengeluaran + penerimaan */
function recent_activity(int $limit = 8): array
{
    $pdo = db();
    $out = $pdo->query("SELECT o.created_at AS at, 'out' AS kind, i.name, i.variant, i.unit, o.qty AS qty, o.dest AS info
                        FROM stock_out o JOIN items i ON i.id = o.item_id LEFT JOIN stock_operations op ON op.id=o.operation_id
                        WHERE op.reversed_at IS NULL ORDER BY o.created_at DESC, o.id DESC LIMIT {$limit}")->fetchAll();
    $in = $pdo->query("SELECT b.created_at AS at, 'in' AS kind, i.name, i.variant, i.unit, b.qty_in AS qty, b.source AS info
                       FROM batches b JOIN items i ON i.id = b.item_id
                       ORDER BY b.created_at DESC, b.id DESC LIMIT {$limit}")->fetchAll();
    $all = array_merge($out, $in);
    usort($all, fn($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
    return array_slice($all, 0, $limit);
}

function next_sku(string $name): string
{
    $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?: 'BRG', 0, 3));
    $pdo = db();
    $st = $pdo->prepare('SELECT COUNT(*) FROM items WHERE sku LIKE ?');
    $st->execute([$prefix . '-%']);
    $n = (int) $st->fetchColumn() + 1;
    do {
        $sku = $prefix . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare('SELECT 1 FROM items WHERE sku = ?');
        $chk->execute([$sku]);
        $n++;
    } while ($chk->fetch());
    return $sku;
}

function categories_list(): array
{
    return db()->query('SELECT DISTINCT category FROM items ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
}

function locations_list(): array
{
    return db()->query('SELECT DISTINCT location FROM items ORDER BY location')->fetchAll(PDO::FETCH_COLUMN);
}

function category_choices(): array
{
    $defaults = ['Susu Formula', 'Pampers', 'Makanan Bayi', 'Sabun & Perawatan', 'Alat Kesehatan', 'Lainnya'];
    return array_values(array_unique(array_merge($defaults, categories_list())));
}
