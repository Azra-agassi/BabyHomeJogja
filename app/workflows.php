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

function receive_list(string $token, int $userId, array $rows, string $commonSource, string $receivedDate = ''): array
{
    if (!$rows || count($rows) > 100) {
        throw new WorkflowError('Tambahkan 1 sampai 100 baris barang.');
    }

    $defaultReceived = $receivedDate === '' ? date('Y-m-d') : parse_date($receivedDate);
    if ($defaultReceived === null) {
        throw new WorkflowError('Isi tanggal terima yang valid.');
    }
    $request = $receivedDate === '' ? [$rows, $commonSource] : [$rows, $commonSource, $defaultReceived];
    return record_operation($token, $userId, 'receive', $request, function ($pdo) use ($rows, $commonSource, $userId, $defaultReceived) {
        return insert_received_batches($pdo, $userId, $rows, $commonSource, $defaultReceived);
    });
}

function insert_received_batches(PDO $pdo, int $userId, array $rows, string $commonSource, string $defaultReceived): array
{
    $byId = $pdo->prepare('SELECT id FROM items WHERE id=? AND is_active=1 FOR UPDATE');
    $addBatch = $pdo->prepare('INSERT INTO batches (item_id,qty_in,qty_remaining,received_at,expiry_date,source,note,created_by) VALUES (?,?,?,?,?,?,?,?)');
    $receivedBatches = [];
    foreach ($rows as $index => $row) {
        if (!is_array($row)) {
            throw new WorkflowError('Isi rincian barang pada baris ini.', $index);
        }
        $received = array_key_exists('received_at', $row)
            ? parse_date(input('received_at', '', $row))
            : $defaultReceived;
        if ($received === null) {
            throw new WorkflowError('Isi tanggal terima yang valid pada baris ini.', $index);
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
        $note = input('note', '', $row);
        if (workflow_length($note) > 255) {
            throw new WorkflowError('Catatan penerimaan maksimal 255 karakter.', $index);
        }
        $itemId = filter_var(input('item', '', $row), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($itemId === false) {
            throw new WorkflowError('Pilih barang yang sudah terdaftar. Barang baru dibuat di Mode Lanjutan.', $index);
        }
        $byId->execute([$itemId]);
        if (!$byId->fetchColumn()) {
            throw new WorkflowError('Pilih barang yang masih aktif.', $index);
        }
        $addBatch->execute([$itemId, $qty, $qty, $received, $expiry, $source, $note, $userId]);
        $batchId = (int) $pdo->lastInsertId();
        $photoList = input('photos', '[]', $row);
        $photos = json_decode($photoList, true);
        if (isset($row['photos']) && !is_string($row['photos'])) {
            $photos = null;
        }
        attach_receipt_photos($pdo, $batchId, $itemId, $userId, (int) ceil($qty), $photos, $index);
        $receivedBatches[] = $batchId;
    }
    return ['batches' => $receivedBatches, 'count' => count($rows), 'inline_photos' => true];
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

function take_list(string $token, int $userId, array $rows, bool $quick, ?bool &$replayed = null, string $dest = 'Ruang Pengasuhan', string $note = '', string $method = 'one'): array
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
        $all = $quick && $method === 'all';
        $qty = $all ? null : ($quick && $method === 'one' ? 1.0 : workflow_quantity($row));
        if ($id <= 0 || (!$all && $qty === null) || ($date !== 'undated' && parse_date($date) === null)) {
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
            $quantity = $choice['qty'] ?? ($group['qty'] / 100);
            $remaining = (int) round($quantity * 100);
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
                'qty' => $quantity,
                'date' => $choice['date'],
                'left' => ($group['qty'] / 100) - $quantity,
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
            $result = json_decode($operation['result'] ?? '[]', true);
            $quantity = (float) ($result[0]['qty'] ?? 0);
            if (!$parts || $quantity <= 0 || abs(array_sum(array_column($parts, 'qty')) - $quantity) > 0.0001) {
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

function read_uploaded_photo(array $file): array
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
    return [$mime, $payload];
}

function save_item_photo(int $itemId, array $file): void
{
    [$mime, $payload] = read_uploaded_photo($file);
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
    send_photo_response($photo);
}

function save_batch_unit_photo(int $batchId, int $unit, array $file): void
{
    $check = db()->prepare('SELECT CEIL(qty_in) FROM batches WHERE id=?');
    $check->execute([$batchId]);
    if ($unit < 1 || $unit > (int) $check->fetchColumn()) {
        throw new WorkflowError('Satuan barang ini tidak ditemukan.');
    }
    [$mime, $payload] = read_uploaded_photo($file);
    $save = db()->prepare('INSERT INTO batch_unit_photos (batch_id,unit_number,mime,image)
        VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE mime=VALUES(mime),image=VALUES(image)');
    $save->execute([$batchId, $unit, $mime, $payload]);
}

function serve_batch_unit_photo(int $batchId, int $unit): never
{
    $find = db()->prepare('SELECT mime,image FROM batch_unit_photos WHERE batch_id=? AND unit_number=?');
    $find->execute([$batchId, $unit]);
    send_photo_response($find->fetch());
}

/** Counts only photos from the receiving batches shown on the take screen. */
function take_photo_counts(): array
{
    $sql = "SELECT b.item_id, b.expiry_date, COUNT(*) AS photo_count
            FROM batches b JOIN items i ON i.id=b.item_id
            JOIN batch_unit_photos p ON p.batch_id=b.id
            WHERE b.qty_remaining>0 AND i.is_active=1
            GROUP BY b.item_id, b.expiry_date";
    $counts = [];
    foreach (db()->query($sql) as $row) {
        $counts[(int) $row['item_id']][$row['expiry_date'] ?? 'undated'] = (int) $row['photo_count'];
    }
    return $counts;
}

function serve_take_photo_page(int $itemId, string $date, int $page): never
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    $expiry = $date === 'undated' ? null : parse_date($date);
    if ($itemId < 1 || ($date !== 'undated' && $expiry === null) || $page < 1 || $page > intdiv(PHP_INT_MAX, 6)) {
        http_response_code(400);
        echo json_encode(['error' => 'Pilihan foto tidak valid.']);
        exit;
    }

    $limit = 6;
    $find = db()->prepare('SELECT b.id, b.received_at, p.unit_number
        FROM batches b JOIN items i ON i.id=b.item_id
        JOIN batch_unit_photos p ON p.batch_id=b.id
        WHERE b.item_id=? AND b.expiry_date <=> ? AND b.qty_remaining>0 AND i.is_active=1
        ORDER BY b.received_at, b.id, p.unit_number LIMIT ? OFFSET ?');
    $find->bindValue(1, $itemId, PDO::PARAM_INT);
    $find->bindValue(2, $expiry, $expiry === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $find->bindValue(3, $limit + 1, PDO::PARAM_INT);
    $find->bindValue(4, ($page - 1) * $limit, PDO::PARAM_INT);
    $find->execute();
    $rows = $find->fetchAll();

    $photos = [];
    foreach (array_slice($rows, 0, $limit) as $row) {
        $photos[] = [
            'url' => base_url('index.php?page=unit-photo&batch=' . (int) $row['id'] . '&unit=' . (int) $row['unit_number']),
            'label' => 'Satuan ' . (int) $row['unit_number'] . ' · Masuk ' . fmt_date($row['received_at']),
        ];
    }
    echo json_encode(['photos' => $photos, 'has_more' => count($rows) > $limit]);
    exit;
}

function send_photo_response(array|false $photo): never
{
    if (!$photo) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $photo['mime']);
    header('X-Content-Type-Options: nosniff');
    header(defined('PRACTICE_REQUEST') ? 'Cache-Control: private, no-store' : 'Cache-Control: private, no-cache');
    echo $photo['image'];
    exit;
}

function stage_receipt_photo(int $userId, int $itemId, array $file): string
{
    [$mime, $payload] = read_uploaded_photo($file);
    $pdo = db();
    $pdo->exec('DELETE FROM receipt_photo_drafts WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 100');
    $token = operation_token();
    $stage = $pdo->prepare('INSERT INTO receipt_photo_drafts (token,user_id,item_id,mime,image,expires_at)
        SELECT ?,?,id,?,?,UNIX_TIMESTAMP()+86400 FROM items WHERE id=? AND is_active=1');
    $stage->execute([$token, $userId, $mime, $payload, $itemId]);
    if ($stage->rowCount() !== 1) {
        throw new WorkflowError('Pilih barang yang masih aktif sebelum menambah foto.');
    }
    return $token;
}

function serve_receipt_photo_draft(string $token, int $userId): never
{
    $read = db()->prepare('SELECT mime,image FROM receipt_photo_drafts WHERE token=? AND user_id=? AND expires_at>UNIX_TIMESTAMP()');
    $read->execute([$token, $userId]);
    send_photo_response($read->fetch());
}

/** Promote draft photos inside the same transaction that adds the stock. */
function attach_receipt_photos(PDO $pdo, int $batchId, int $itemId, int $userId, int $slots, mixed $photos, int $rowIndex): void
{
    if ($photos === []) {
        return;
    }
    if (!is_array($photos) || count($photos) > $slots) {
        throw new WorkflowError('Jumlah foto melebihi jumlah satuan pada baris ini.', $rowIndex);
    }

    $claim = $pdo->prepare('SELECT token FROM receipt_photo_drafts WHERE token=? AND item_id=? AND user_id=? AND expires_at>UNIX_TIMESTAMP() FOR UPDATE');
    $attach = $pdo->prepare('INSERT INTO batch_unit_photos (batch_id,unit_number,mime,image)
        SELECT ?,?,mime,image FROM receipt_photo_drafts WHERE token=?');
    $remove = $pdo->prepare('DELETE FROM receipt_photo_drafts WHERE token=?');
    foreach ($photos as $unit => $token) {
        if (!is_int($unit) || $unit < 1 || $unit > $slots || !is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
            throw new WorkflowError('Periksa kembali foto satuan pada baris ini.', $rowIndex);
        }
        $claim->execute([$token, $itemId, $userId]);
        if (!$claim->fetchColumn()) {
            throw new WorkflowError('Salah satu foto sudah kedaluwarsa. Hapus foto itu atau pilih ulang.', $rowIndex);
        }
        $attach->execute([$batchId, $unit, $token]);
        $remove->execute([$token]);
    }
}
