<?php
declare(strict_types=1);

$userId = (int) $user['id'];
$token = input('operation');
$rows = isset($_POST['rows']) && is_array($_POST['rows']) ? array_values($_POST['rows']) : [];
$source = input('source');
$dest = input('dest') ?: 'Ruang Pengasuhan';
$note = input('note');
$q = input('q');
$listUrl = 'index.php?page=out' . ($q !== '' ? '&q=' . rawurlencode($q) : '');
$itemId = (int) input('item_id');
$anchor = $itemId > 0 ? '#barang-' . $itemId : '';

try {
    switch ($action) {
        case 'mode.change':
            $next = input('mode') === 'advanced' ? 'advanced' : 'easy';
            $_SESSION['mode'] = $next;
            $page = input('page');
            if (!in_array($page, ['in', 'out', 'check'], true)) {
                $page = $next === 'advanced' ? 'overview' : 'dashboard';
            }
            redirect('index.php?page=' . $page);

        case 'receive.list':
            $result = receive_list($token, $userId, $rows, $source);
            $_SESSION['received_list'] = $result;
            redirect('index.php?page=photos');

        case 'take.quick':
            $result = take_list($token, $userId, [[
                'item' => (string) $itemId, 'date' => input('date'), 'version' => input('version'),
            ]], true, $replayed)[0];
            $st = db()->prepare('SELECT created_at, reversed_at FROM stock_operations WHERE id=?');
            $st->execute([$token]);
            $operation = $st->fetch();
            if (!$replayed && $operation['reversed_at'] === null && (int) $operation['created_at'] + 30 > time()) {
                $_SESSION['undo_take'] = ['token' => $token, 'id' => $result['id'], 'until' => (int) $operation['created_at'] + 30];
            }
            $_SESSION['quick_feedback'] = [
                'id' => $itemId, 'style' => 'success',
                'message' => $replayed ? 'Pengambilan ini sudah tercatat.' : '1 ' . $result['unit'] .
                    ' tercatat. Sisa ' . fmt_num($result['left']) . ' ' . $result['unit'] . ' untuk tanggal ini.',
            ];
            redirect($listUrl . $anchor);

        case 'take.undo':
            if ($token !== ($_SESSION['undo_take']['token'] ?? null)) {
                throw new WorkflowError('Hanya pengambilan terakhir yang bisa diurungkan.');
            }
            undo_quick_take($token, $userId);
            unset($_SESSION['undo_take']);
            $_SESSION['quick_feedback'] = ['id' => $itemId, 'style' => 'success', 'message' => 'Pengambilan diurungkan. Stok dikembalikan.'];
            redirect($listUrl . $anchor);

        case 'take.list':
            $result = take_list($token, $userId, $rows, false, $replayed, $dest, $note);
            flash('success', count($result) . ' jenis barang tercatat diambil.');
            redirect('index.php?page=out');

        case 'photo.save':
            $file = ($_FILES['camera']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $_FILES['camera'] : ($_FILES['photo'] ?? []);
            save_item_photo($itemId, is_array($file) ? $file : []);
            flash('success', 'Foto barang tersimpan.');
            redirect('index.php?page=photos');
    }
} catch (WorkflowError | PDOException $error) {
    if ($error instanceof PDOException) {
        error_log($error->getMessage());
    }
    $message = $error instanceof WorkflowError ? $error->getMessage() : 'Penyimpanan belum berhasil. Coba lagi.';
    if ($action === 'receive.list' || $action === 'take.list') {
        $_SESSION[$action . '.draft'] = [
            'rows' => $rows, 'source' => $source, 'dest' => $dest, 'note' => $note, 'error' => $message,
            'row' => $error instanceof WorkflowError ? $error->row : null,
        ];
    }
    if (($action === 'take.quick' || $action === 'take.undo') && $itemId > 0) {
        $_SESSION['quick_feedback'] = ['id' => $itemId, 'style' => 'error', 'message' => $message];
    } else {
        flash('error', e($message));
    }
    $target = match ($action) {
        'receive.list' => 'index.php?page=in',
        'photo.save' => 'index.php?page=photos',
        default => $listUrl . $anchor,
    };
    redirect($target);
}
