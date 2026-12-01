<?php
declare(strict_types=1);

final class WorkflowError extends DomainException
{
    public function __construct(string $message, public readonly ?int $row = null)
    {
        parent::__construct($message);
    }
}

function operation_token(): string
{
    return bin2hex(random_bytes(16));
}

/** A successful retry returns the original result. Failed attempts leave no stock changes. */
function record_operation(string $token, int $userId, string $kind, array $request, callable $apply, ?bool &$replayed = null): array
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
        throw new WorkflowError('Muat ulang halaman sebelum menyimpan.');
    }
    $hash = hash('sha256', serialize($request));
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO stock_operations (id,user_id,kind,request_hash,created_at)
                       VALUES (?,?,?,?,UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE id=id')
            ->execute([$token, $userId, $kind, $hash]);
        $read = $pdo->prepare('SELECT * FROM stock_operations WHERE id=? FOR UPDATE');
        $read->execute([$token]);
        $operation = $read->fetch();
        if ((int) $operation['user_id'] !== $userId || $operation['kind'] !== $kind || $operation['request_hash'] !== $hash) {
            throw new WorkflowError('Muat ulang halaman sebelum mencatat transaksi baru.');
        }
        $replayed = $operation['result'] !== null;
        if ($replayed) {
            $result = json_decode($operation['result'], true, 512, JSON_THROW_ON_ERROR);
        } else {
            $result = $apply($pdo);
            $pdo->prepare('UPDATE stock_operations SET result=? WHERE id=?')
                ->execute([json_encode($result, JSON_THROW_ON_ERROR), $token]);
        }
        $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function workflow_quantity(array $row): ?float
{
    $raw = str_replace(',', '.', input('qty', '', $row));
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw) || (float) $raw <= 0) {
        return null;
    }
    return (float) $raw;
}

function workflow_length(string $text): int
{
    return preg_match_all('/./us', $text) ?: strlen($text);
}

function receive_list(string $token, int $userId, array $rows, string $commonSource): array
{
    if (!$rows || count($rows) > 100) {
        throw new WorkflowError('Tambahkan 1 sampai 100 baris barang.');
    }

    return record_operation($token, $userId, 'receive', [$rows, $commonSource], function ($pdo) use ($rows, $commonSource, $userId) {
        $find = $pdo->prepare('SELECT id FROM items WHERE is_active=1 AND name=? AND variant=? AND unit=? ORDER BY id LIMIT 1 FOR UPDATE');
        $byId = $pdo->prepare('SELECT id FROM items WHERE id=? AND is_active=1 FOR UPDATE');
        $addItem = $pdo->prepare('INSERT INTO items (sku,name,variant,unit,location,requires_expiry,low_stock_threshold) VALUES (?,?,?,?,?,?,?)');
        $addBatch = $pdo->prepare('INSERT INTO batches (item_id,qty_in,qty_remaining,received_at,expiry_date,source,created_by) VALUES (?,?,?,?,?,?,?)');
        $today = date('Y-m-d');
        $receivedItems = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new WorkflowError('Isi rincian barang pada baris ini.', $index);
            }
            $qty = workflow_quantity($row);
            if ($qty === null) {
                throw new WorkflowError('Masukkan jumlah lebih dari 0.', $index);
            }
            $expiry = null;
            if (input('undated', '', $row) !== '1') {
                $expiry = parse_date(input('expiry', '', $row));
                if ($expiry === null) {
                    throw new WorkflowError('Isi tanggal atau pilih Tanpa tanggal kedaluwarsa.', $index);
                }
            }
            $source = input('source', '', $row) ?: $commonSource;
            if ($source === '' || workflow_length($source) > 80) {
                throw new WorkflowError('Isi sumber barang dengan maksimal 80 karakter.', $index);
            }
            $itemKey = input('item', '', $row);
            if ($itemKey === 'new') {
                $name = input('name', '', $row);
                $variant = input('variant', '', $row);
                $unit = input('unit', '', $row);
                $location = input('location', '', $row) ?: 'Gudang Utama';
                if ($name === '' || $unit === '') {
                    throw new WorkflowError('Masukkan nama dan satuan barang baru.', $index);
                }
                if (workflow_length($name) > 120 || workflow_length($variant) > 80 || workflow_length($unit) > 20 || workflow_length($location) > 60) {
                    throw new WorkflowError('Nama, varian, satuan, atau rak terlalu panjang.', $index);
                }
                $find->execute([$name, $variant, $unit]);
                $itemId = (int) $find->fetchColumn();
                if (!$itemId) {
                    $addItem->execute([next_sku($name), $name, $variant, $unit, $location, $expiry !== null ? 1 : 0, DEFAULT_LOW_STOCK]);
                    $itemId = (int) $pdo->lastInsertId();
                }
            } else {
                $byId->execute([(int) $itemKey]);
                $itemId = (int) $byId->fetchColumn();
                if (!$itemId) {
                    throw new WorkflowError('Pilih barang yang masih aktif atau pilih Barang baru.', $index);
                }
            }
            $addBatch->execute([$itemId, $qty, $qty, $today, $expiry, $source, $userId]);
            $receivedItems[$itemId] = $itemId;
        }
        return ['items' => array_values($receivedItems), 'count' => count($rows)];
    });
}

/** Group physical stock by the date printed on the package. */
function package_groups(array $batches): array
{
    $groups = [];
    foreach ($batches as $batch) {
        $date = $batch['expiry_date'] ?? 'undated';
        $groups[$date] ??= ['qty' => 0, 'expired' => $batch['is_expired']];
        $groups[$date]['qty'] += (int) round((float) $batch['qty_remaining'] * 100);
    }
    uasort($groups, fn($left, $right) => $right['expired'] <=> $left['expired']);
    return $groups;
}

function package_label(string $date): string
{
    return $date === 'undated' ? 'Tanpa tanggal kedaluwarsa' : 'Kedaluwarsa ' . fmt_date($date);
}

function take_list(string $token, int $userId, array $rows, bool $quick, ?bool &$replayed = null, string $dest = 'Ruang Pengasuhan', string $note = ''): array
{
    if (!$rows || count($rows) > 100 || ($quick && count($rows) !== 1)) {
        throw new WorkflowError('Pilih barang yang akan diambil.');
    }
    if (workflow_length($dest) > 80 || workflow_length($note) > 255) {
        throw new WorkflowError('Tujuan atau catatan terlalu panjang.');
    }
    $choices = [];
    foreach ($rows as $index => $row) {
        if (!is_array($row)) {
            throw new WorkflowError('Isi pilihan barang pada baris ini.', $index);
        }
        $id = (int) input('item', '', $row);
        $date = input('date', '', $row);
        $qty = $quick ? 1.0 : workflow_quantity($row);
        if ($id <= 0 || $qty === null || ($date !== 'undated' && parse_date($date) === null)) {
            throw new WorkflowError('Pilih barang, tanggal, dan jumlah yang akan diambil.', $index);
        }
        if (isset($choices[$id])) {
            throw new WorkflowError('Pilih satu tanggal untuk setiap jenis barang.', $index);
        }
        $choices[$id] = ['date' => $date, 'qty' => $qty, 'index' => $index, 'version' => input('version', '', $row)];
    }
    ksort($choices);

    return record_operation($token, $userId, $quick ? 'quick' : 'take', [$choices, $dest, $note], function ($pdo) use ($choices, $userId, $token, $dest, $note) {
        $itemQuery = $pdo->prepare('SELECT name,variant,unit FROM items WHERE id=? AND is_active=1 FOR UPDATE');
        $batchQuery = $pdo->prepare('SELECT * FROM batches WHERE item_id=? AND qty_remaining>0 FOR UPDATE');
        $reduce = $pdo->prepare('UPDATE batches SET qty_remaining=qty_remaining-? WHERE id=?');
        $movement = $pdo->prepare('INSERT INTO stock_out (item_id,batch_id,qty,dest,note,created_by,operation_id) VALUES (?,?,?,?,?,?,?)');
        $result = [];
        foreach ($choices as $id => $choice) {
            $itemQuery->execute([$id]);
            $item = $itemQuery->fetch();
            if (!$item) {
                throw new WorkflowError('Barang ini sudah tidak aktif.', $choice['index']);
            }
            $batchQuery->execute([$id]);
            $batches = sort_fefo_batches($batchQuery->fetchAll());
            if ($choice['version'] === '' || $choice['version'] !== stock_version($batches)) {
                throw new WorkflowError('Stok berubah. Periksa jumlah terbaru sebelum mengambil.', $choice['index']);
            }
            $groups = package_groups($batches);
            $group = $groups[$choice['date']] ?? null;
            if (!$group || $group['expired']) {
                throw new WorkflowError('Pilihan tanggal ini sudah habis atau kedaluwarsa.', $choice['index']);
            }
            $remaining = (int) round($choice['qty'] * 100);
            if ($remaining > $group['qty']) {
                throw new WorkflowError('Tersedia ' . fmt_num($group['qty'] / 100) . ' ' . $item['unit'] . ' untuk tanggal ini.', $choice['index']);
            }

            foreach ($batches as $batch) {
                if (($batch['expiry_date'] ?? 'undated') !== $choice['date'] || $remaining === 0) {
                    continue;
                }
                $take = min($remaining, (int) round((float) $batch['qty_remaining'] * 100));
                $reduce->execute([$take / 100, $batch['id']]);
                $movement->execute([$id, $batch['id'], $take / 100, $dest, $note, $userId, $token]);
                $remaining -= $take;
            }
            $result[] = [
                'id' => $id,
                'name' => trim($item['name'] . ' ' . $item['variant']),
                'unit' => $item['unit'],
                'qty' => $choice['qty'],
                'date' => $choice['date'],
                'left' => ($group['qty'] / 100) - $choice['qty'],
            ];
        }
        return $result;
    }, $replayed);
}

function undo_quick_take(string $token, int $userId): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $read = $pdo->prepare("SELECT *, UNIX_TIMESTAMP() AS now FROM stock_operations WHERE id=? AND user_id=? AND kind='quick' FOR UPDATE");
        $read->execute([$token, $userId]);
        $operation = $read->fetch();
        if (!$operation || $operation['now'] - $operation['created_at'] >= 30) {
            throw new WorkflowError('Waktu untuk mengurungkan pengambilan sudah habis.');
        }
        if ($operation['reversed_at'] === null) {
            $rows = $pdo->prepare('SELECT batch_id,qty FROM stock_out WHERE operation_id=? ORDER BY batch_id FOR UPDATE');
            $rows->execute([$token]);
            $parts = $rows->fetchAll();
            if (!$parts || abs(array_sum(array_column($parts, 'qty')) - 1) > 0.0001) {
                throw new WorkflowError('Kiriman asal sudah berubah. Pengambilan tidak bisa diurungkan.');
            }
            $restore = $pdo->prepare('UPDATE batches SET qty_remaining=qty_remaining+? WHERE id=?');
            foreach ($parts as $part) {
                $restore->execute([$part['qty'], $part['batch_id']]);
            }
            $pdo->prepare('UPDATE stock_operations SET reversed_at=UNIX_TIMESTAMP() WHERE id=?')->execute([$token]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function item_photo_ids(array $itemIds): array
{
    if (!$itemIds) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($itemIds), '?'));
    $st = db()->prepare("SELECT item_id FROM item_photos WHERE item_id IN ($marks)");
    $st->execute($itemIds);
    return array_fill_keys($st->fetchAll(PDO::FETCH_COLUMN), true);
}

function save_item_photo(int $itemId, array $file): void
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new WorkflowError('Pilih foto berukuran maksimal 2 MB.');
    }
    $tmp = $file['tmp_name'];
    $info = is_uploaded_file($tmp) ? @getimagesize($tmp) : false;
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new WorkflowError('Pilih foto JPG, PNG, atau WebP.');
    }
    $payload = file_get_contents($tmp);
    if ($payload === false) {
        throw new WorkflowError('Foto belum terbaca. Pilih ulang fotonya.');
    }
    $st = db()->prepare('INSERT INTO item_photos (item_id,mime,image)
        SELECT id,?,? FROM items WHERE id=? AND is_active=1
        ON DUPLICATE KEY UPDATE mime=VALUES(mime),image=VALUES(image)');
    $st->execute([$mime, $payload, $itemId]);
}

function serve_item_photo(int $itemId): never
{
    $st = db()->prepare('SELECT mime,image FROM item_photos WHERE item_id=?');
    $st->execute([$itemId]);
    $photo = $st->fetch();
    if (!$photo) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $photo['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-cache');
    echo $photo['image'];
    exit;
}
