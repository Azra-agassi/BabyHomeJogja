<?php
declare(strict_types=1);
/** Semua aksi POST: login ditangani index.php, sisanya di sini. */

$user = current_user();
if (!$user) {
    redirect('index.php?page=login');
}
$action = $_GET['do'] ?? ($_POST['do'] ?? '');
$isExport = ($_GET['page'] ?? '') === 'export';
if ($isExport) {
    $action = '';
    require_permission('export');
} else {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit;
    }
    verify_csrf();
}

if (is_string($action) && str_starts_with($action, 'donation.')) {
    require __DIR__ . '/app/donation_actions.php';
    exit;
}

$permission = match ($action) {
    'item.save' => 'create_item',
    'item.update', 'item.toggle' => 'edit_item',
    'item.location' => 'location',
    'item.delete' => 'delete_item',
    'in.save', 'receive.list' => 'receive',
    'out.save', 'take.quick', 'take.list' => 'take',
    'take.undo' => 'undo',
    'photo.save', 'photo.unit.save', 'photo.draft.save' => 'photo',
    'batch.delete', 'settings.save', 'user.save', 'user.delete', 'user.access' => 'admin',
    default => null,
};
if ($permission !== null) {
    require_permission($permission);
}

if (in_array($action, ['mode.change', 'receive.list', 'take.quick', 'take.undo', 'take.list', 'photo.save', 'photo.unit.save', 'photo.draft.save'], true)) {
    require __DIR__ . '/app/workflow_actions.php';
    exit;
}

switch ($action) {
    case 'practice.start':
        $_SESSION['practice_launch'] = time() + 120;
        redirect('training.php?launch=1');

    case 'tutorial.reply':
        $choice = input('choice');
        if (!in_array($choice, ['start', 'later'], true)) {
            redirect('index.php?page=tutorial-welcome');
        }
        db()->prepare('UPDATE users SET tutorial_prompt_choice=? WHERE id=? AND tutorial_prompt_choice IS NULL')
            ->execute([$choice, $user['id']]);
        if ($choice === 'start') {
            $_SESSION['practice_launch'] = time() + 120;
            redirect('training.php?launch=1');
        }
        redirect('index.php');

    // ================= BARANG =================
    case 'item.save':
    case 'item.update':
        $id = (int) input('id');
        $isUpdate = $action === 'item.update';
        if (!$isUpdate && ($_SESSION['mode'] ?? '') !== 'advanced') {
            flash('error', 'Beralih ke Mode Lanjutan untuk membuat barang baru.');
            redirect('index.php?page=in');
        }
        $name = input('name');
        $variant = input('variant');
        $category = input('category');
        $category = in_array($category, category_choices(), true) ? $category : 'Lainnya';
        $unit = input('unit') ?: 'pcs';
        $location = input('location') ?: 'Gudang Utama';
        $requiresExpiry = isset($_POST['requires_expiry']) ? 1 : 0;
        $low = (int) input_num('low_stock_threshold', 5);
        $notes = input('notes');
        $sku = input('sku');

        if ($name === '') {
            flash('error', 'Nama barang wajib diisi.');
            redirect('index.php?page=items');
        }
        $pdo = db();
        try {
            if ($isUpdate) {
                $fields = [$sku ?: next_sku($name), $name, $variant, $category, $unit, $requiresExpiry, max(0, $low), $notes];
                $locationSql = '';
                if (can('location')) {
                    $locationSql = ', location=?';
                    $fields[] = $location;
                }
                $st = $pdo->prepare('UPDATE items SET sku=?, name=?, variant=?, category=?, unit=?, requires_expiry=?, low_stock_threshold=?, notes=?' . $locationSql . ' WHERE id=?');
                $st->execute([...$fields, $id]);
                if (defined('PRACTICE_REQUEST') && $st->rowCount() > 0) {
                    practice_record('rack');
                }
                flash('success', 'Data barang <b>' . e($name) . '</b> diperbarui.');
                redirect('index.php?page=item&id=' . $id);
            }
            $st = $pdo->prepare('INSERT INTO items (sku, name, variant, category, unit, location, requires_expiry, low_stock_threshold, notes) VALUES (?,?,?,?,?,?,?,?,?)');
            $st->execute([$sku ?: next_sku($name), $name, $variant, $category, $unit, $location, $requiresExpiry, max(0, $low), $notes]);
            $newId = (int) $pdo->lastInsertId();
            if (defined('PRACTICE_REQUEST')) {
                practice_record('new');
            }
            flash('success', 'Barang <b>' . e($name) . '</b> ditambahkan. Lanjutkan dengan mencatat stok masuk.');
            redirect(can('receive') ? 'index.php?page=in&item=' . $newId : 'index.php?page=item&id=' . $newId);
        } catch (PDOException $e) {
            $msg = str_contains($e->getMessage(), 'Duplicate') ? 'Kode barang sudah dipakai. Gunakan kode lain.' : 'Gagal menyimpan barang.';
            flash('error', $msg);
            redirect('index.php?page=items');
        }

    case 'item.location':
        $id = (int) input('id');
        $location = input('location');
        if ($location === '' || workflow_length($location) > 60) {
            flash('error', 'Isi lokasi dengan maksimal 60 karakter.');
        } else {
            db()->prepare('UPDATE items SET location=? WHERE id=?')->execute([$location, $id]);
            flash('success', 'Lokasi barang diperbarui.');
        }
        redirect('index.php?page=item&id=' . $id);

    case 'item.delete':
        $id = filter_var(input('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            flash('error', 'Barang tidak ditemukan.');
            redirect('index.php?page=items');
        }

        try {
            $delete = db()->prepare('DELETE FROM items WHERE id=?');
            $delete->execute([$id]);
            if ($delete->rowCount() === 1) {
                flash('success', 'Barang dan riwayatnya sudah dihapus permanen.');
            } else {
                flash('error', 'Barang sudah dihapus atau tidak ditemukan.');
            }
        } catch (PDOException $error) {
            error_log($error->getMessage());
            flash('error', 'Barang belum berhasil dihapus. Coba lagi.');
        }
        redirect('index.php?page=items');

    case 'item.toggle':
        $id = (int) input('id');
        db()->prepare('UPDATE items SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        flash('success', 'Status barang diperbarui.');
        redirect('index.php?page=item&id=' . $id);

    // ================= BARANG MASUK =================
    case 'in.save':
        $itemId = (int) input('item_id');
        $newName = input('new_name');
        $qty = input_num('qty');
        $received = parse_date(input('received_at')) ?? date('Y-m-d');
        $expiryRaw = input('expiry_date');
        $expiry = parse_date($expiryRaw);
        $source = input('source') ?: 'Donasi';
        $note = input('note');
        $pdo = db();

        if ($newName !== '') {
            if (($_SESSION['mode'] ?? '') !== 'advanced') {
                flash('error', 'Beralih ke Mode Lanjutan untuk membuat barang baru.');
                redirect('index.php?page=in');
            }
            $variant = input('new_variant');
            $category = input('new_category');
            $category = in_array($category, category_choices(), true) ? $category : 'Lainnya';
            $unit = input('new_unit') ?: 'pcs';
            $location = input('new_location') ?: 'Gudang Utama';
            $st = $pdo->prepare('INSERT INTO items (sku, name, variant, category, unit, location, requires_expiry, low_stock_threshold) VALUES (?,?,?,?,?,?,?,?)');
            $st->execute([next_sku($newName), $newName, $variant, $category, $unit, $location, $expiry ? 1 : 0, DEFAULT_LOW_STOCK]);
            $itemId = (int) $pdo->lastInsertId();
        }

        if ($itemId <= 0) {
            flash('error', 'Pilih barang terlebih dahulu, atau isi nama barang baru.');
            redirect('index.php?page=in');
        }
        if ($qty <= 0) {
            flash('error', 'Jumlah masuk harus lebih dari 0.');
            redirect('index.php?page=in&item=' . $itemId);
        }
        if ($expiryRaw !== '' && $expiry === null) {
            flash('error', 'Format tanggal kedaluwarsa tidak valid.');
            redirect('index.php?page=in&item=' . $itemId);
        }
        if ($expiry !== null && $expiry < $received) {
            flash('error', 'Tanggal kedaluwarsa tidak boleh lebih awal dari tanggal terima.');
            redirect('index.php?page=in&item=' . $itemId);
        }
        if ($expiry !== null && $expiry < date('Y-m-d')) {
            flash('info', 'Catatan: barang yang baru dimasukkan sudah melewati tanggal kedaluwarsa. Batch akan ditandai kedaluwarsa.');
        }

        $st = $pdo->prepare('INSERT INTO batches (item_id, qty_in, qty_remaining, received_at, expiry_date, source, note, created_by) VALUES (?,?,?,?,?,?,?,?)');
        $st->execute([$itemId, $qty, $qty, $received, $expiry, $source, $note, $user['id']]);
        $row = stock_summary(['item_id' => $itemId])[0];
        flash('success', e(trim($row['name'].' '.$row['variant'])).' · '.fmt_num($qty).' '.e($row['unit']).' diterima.');
        redirect('index.php');

    // ================= BARANG KELUAR =================
    case 'out.save':
        $itemId = (int) input('item_id');
        $need = input_num('qty');
        $dest = input('dest') ?: 'Pengasuhan';
        $note = input('note');
        $q = input('q');
        $listUrl = 'index.php?page=out' . ($q !== '' ? '&q=' . rawurlencode($q) : '');

        $item = stock_summary(['item_id' => $itemId, 'only_active' => true])[0] ?? null;
        if (!$item) {
            flash('error', 'Pilih barang yang masih aktif.');
            redirect($listUrl);
        }
        $itemUrl = $listUrl . '&item=' . $itemId;
        $anchor = '#barang-' . $itemId;
        if (!is_finite($need) || $need <= 0 || round($need, 2) !== $need) {
            flash('error', 'Masukkan jumlah lebih dari 0, dengan maksimal dua angka desimal.');
            redirect($itemUrl . $anchor);
        }

        $reviewUrl = $itemUrl . '&need=' . rawurlencode((string) $need) . $anchor;
        if (input('preview') === '1' || (isset($_POST['preview_qty']) && input_num('preview_qty') !== $need)) {
            redirect($reviewUrl);
        }
        try {
            commit_out($itemId, $need, $dest, $note, (int) $user['id'], input('stock_version'));
        } catch (DomainException $error) {
            flash('error', e($error->getMessage()));
            redirect($reviewUrl);
        }

        $item = stock_summary(['item_id' => $itemId])[0];
        $unit = e($item['unit']);
        $name = e(trim($item['name'] . ' ' . $item['variant']));
        $balance = fmt_num((float) $item['usable']);
        flash('success', "$name · " . fmt_num($need) . " $unit tercatat. Sisa $balance $unit layak pakai.");
        redirect($listUrl);

    // ================= BATCH =================
    case 'batch.delete':
        if ($user['role'] !== 'admin') {
            flash('error', 'Hanya admin yang dapat menghapus batch.');
            redirect('index.php?page=items');
        }
        $batchId = (int) input('id');
        $st = db()->prepare('SELECT item_id FROM batches WHERE id = ?');
        $st->execute([$batchId]);
        $itemId = (int) ($st->fetchColumn() ?: 0);
        db()->prepare('DELETE FROM batches WHERE id = ?')->execute([$batchId]);
        flash('success', 'Batch dihapus.');
        redirect('index.php?page=item&id=' . $itemId);

    // ================= PENGATURAN =================
    case 'settings.save':
        set_setting('expiry_soon_days', (string) max(1, (int) input_num('expiry_soon_days', 60)));
        set_setting('org_name', input('org_name') ?: 'Jogja Baby Home');
        flash('success', 'Pengaturan disimpan.');
        redirect('index.php?page=settings');

    case 'user.save':
        $username = strtolower(input('username'));
        $name = input('name');
        $role = input('role') === 'admin' ? 'admin' : 'petugas';
        $pass = (string) ($_POST['password'] ?? '');
        if ($username === '' || $name === '' || strlen($pass) < 6) {
            flash('error', 'Nama, username, dan kata sandi minimal 6 karakter wajib diisi.');
            redirect('index.php?page=settings');
        }
        $pdo = db();
        $practice = defined('PRACTICE_REQUEST');
        try {
            if (!$practice) {
                $pdo->beginTransaction();
            }
            $st = $pdo->prepare('INSERT INTO users (name, username, password_hash, role) VALUES (?,?,?,?)');
            $st->execute([$name, $username, password_hash($pass, PASSWORD_DEFAULT), $role]);
            if ($practice) {
                practice_record('account');
            } else {
                if ($role === 'petugas') {
                    replace_user_permissions($pdo, (int) $pdo->lastInsertId(), permission_templates()['warehouse'][1]);
                }
                $pdo->commit();
            }
            flash('success', 'Akun <b>' . e($name) . '</b> dibuat.');
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', (string) $error->getCode() === '23000' ? 'Username sudah dipakai.' : 'Akun belum berhasil disimpan.');
        }
        redirect('index.php?page=settings');

    case 'user.access':
        if (defined('PRACTICE_REQUEST')) {
            http_response_code(403);
            exit('Pengelolaan akses tersedia di gudang utama.');
        }
        require __DIR__ . '/app/user_access_action.php';
        exit;

    case 'user.delete':
        if (!defined('PRACTICE_REQUEST')) {
            require __DIR__ . '/app/user_access_action.php';
            exit;
        }
        $id = (int) input('id');
        if ($id === (int) $user['id']) {
            flash('error', 'Tidak bisa menghapus akun yang sedang dipakai.');
            redirect('index.php?page=settings');
        }
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        flash('success', 'Akun dihapus.');
        redirect('index.php?page=settings');

    default:
        if (!$isExport) {
            http_response_code(400);
            exit('Aksi tidak dikenal.');
        }
}

// ================= EKSPOR STOK =================
if ($isExport) {
    require __DIR__ . '/app/stock_export.php';
    send_stock_export(stock_summary(['only_active' => true]), input('format', 'csv', $_GET));
}
