<?php
declare(strict_types=1);

$userId = (int) $user['id'];
$token = input('operation');
$rows = isset($_POST['rows']) && is_array($_POST['rows']) ? array_values($_POST['rows']) : [];
$source = input('source');
$receivedDate = input('received_at');
$dest = input('dest') ?: 'Ruang Pengasuhan';
$note = input('note');
$q = input('q');
$listUrl = 'index.php?page=out' . ($q !== '' ? '&q=' . rawurlencode($q) : '');
$itemId = (int) input('item_id');
$anchor = $itemId > 0 ? '#barang-' . $itemId : '';
$batchId = (int) input('batch_id');
$unitNumber = (int) input('unit_number');
$photoPage = 'index.php?page=photos&batch=' . $batchId . '&unit_page=' . max(1, (int) input('unit_page', '1')) . '#kiriman-' . $batchId;

try {
    switch ($action) {
        case 'mode.change':
            $next = input('mode') === 'advanced' ? 'advanced' : 'easy';
            if ($next === 'advanced') {
                require_permission('advanced');
            }
            $_SESSION['mode'] = $next;
            $page = input('page');
            if (!in_array($page, ['in', 'out', 'check'], true)) {
                $page = $next === 'advanced' ? 'overview' : 'dashboard';
            }
            redirect(can_open_page($page) ? 'index.php?page=' . $page : 'index.php');

        case 'receive.list':
            if (!can('photo')) {
                foreach ($rows as $row) {
                    if (is_array($row) && input('photos', '[]', $row) !== '[]') {
                        require_permission('photo');
                    }
                }
            }
            $result = receive_list($token, $userId, $rows, $source, $receivedDate);
            $_SESSION['received_list'] = $result;
            if (defined('PRACTICE_REQUEST')) {
                practice_record('receive');
            }
            redirect('index.php?page=photos');

        case 'take.quick':
            $method = input('method', 'one');
            if (!in_array($method, ['one', 'quantity', 'all'], true)) {
                throw new WorkflowError('Pilih cara mengambil barang.');
            }
            $result = take_list($token, $userId, [[
                'item' => (string) $itemId, 'date' => input('date'), 'version' => input('version'), 'qty' => input('qty'),
            ]], true, $replayed, method: $method)[0];
            $st = db()->prepare('SELECT created_at, reversed_at FROM stock_operations WHERE id=?');
            $st->execute([$token]);
            $operation = $st->fetch();
            if (can('undo') && !$replayed && $operation['reversed_at'] === null && (int) $operation['created_at'] + 30 > time()) {
                $_SESSION['undo_take'] = ['token' => $token, 'id' => $result['id'], 'until' => (int) $operation['created_at'] + 30];
            }
            $_SESSION['quick_feedback'] = [
                'id' => $itemId, 'style' => 'success',
                'message' => $replayed ? 'Pengambilan ini sudah tercatat.' : fmt_num($result['qty']) . ' ' . $result['unit'] .
                    ' tercatat. Sisa ' . fmt_num($result['left']) . ' ' . $result['unit'] . ' untuk tanggal ini.',
            ];
            if (defined('PRACTICE_REQUEST')) {
                practice_record('take');
            }
            redirect($listUrl . $anchor);

        case 'take.undo':
            if ($token !== ($_SESSION['undo_take']['token'] ?? null)) {
                throw new WorkflowError('Hanya pengambilan terakhir yang bisa diurungkan.');
            }
            undo_quick_take($token, $userId);
            unset($_SESSION['undo_take']);
            if (defined('PRACTICE_REQUEST')) {
                practice_record('undo');
            }
            $_SESSION['quick_feedback'] = ['id' => $itemId, 'style' => 'success', 'message' => 'Pengambilan diurungkan. Stok dikembalikan.'];
            redirect($listUrl . $anchor);

        case 'take.list':
            $result = take_list($token, $userId, $rows, false, $replayed, $dest, $note);
            if (defined('PRACTICE_REQUEST')) {
                practice_record('bulk');
            }
            flash('success', count($result) . ' jenis barang tercatat diambil.');
            redirect('index.php?page=out');

        case 'photo.draft.save':
            header('Content-Type: application/json; charset=UTF-8');
            try {
                $file = $_FILES['photo'] ?? [];
                $draftToken = stage_receipt_photo($userId, $itemId, is_array($file) ? $file : []);
                if (defined('PRACTICE_REQUEST')) {
                    practice_record('photo');
                }
                echo json_encode(['token' => $draftToken]);
            } catch (WorkflowError | PDOException $error) {
                if ($error instanceof PDOException) {
                    error_log($error->getMessage());
                }
                http_response_code(422);
                echo json_encode(['error' => $error instanceof WorkflowError ? $error->getMessage() : 'Foto belum bisa disiapkan. Coba lagi.']);
            }
            exit;

        case 'photo.unit.save':
            if (!in_array($batchId, $_SESSION['received_list']['batches'] ?? [], true)) {
                throw new WorkflowError('Buka foto dari konfirmasi penerimaan terbaru.');
            }
            $file = ($_FILES['camera']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? $_FILES['camera'] : ($_FILES['photo'] ?? []);
            save_batch_unit_photo($batchId, $unitNumber, is_array($file) ? $file : []);
            flash('success', 'Foto satuan tersimpan.');
            redirect($photoPage);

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
            'rows' => $rows, 'source' => $source, 'received_at' => $receivedDate, 'dest' => $dest, 'note' => $note, 'error' => $message,
            'row' => $error instanceof WorkflowError ? $error->row : null,
        ];
    }
    if (($action === 'take.quick' || $action === 'take.undo') && $itemId > 0) {
        $_SESSION['quick_feedback'] = ['id' => $itemId, 'style' => 'error', 'message' => $message];
    } else {
        flash('error', e($message));
    }
    $target = match ($action) {
        'receive.list' => 'index.php?page=in&kind=other',
        'photo.save' => 'index.php?page=photos',
        'photo.unit.save' => $photoPage,
        default => $listUrl . $anchor,
    };
    redirect($target);
}
