<?php
declare(strict_types=1);

if (defined('PRACTICE_REQUEST')) {
    http_response_code(404);
    exit;
}
$donationId = max(0, (int) input('donation_id'));
$userId = (int) $user['id'];
$detailUrl = 'index.php?page=donations&id=' . $donationId;
$receiveUrl = 'index.php?page=in&kind=donation' . ($donationId ? '&donation_id=' . $donationId : '');

try {
    switch ($action) {
        case 'donation.photo.stage':
            require_permission('donation_photo');
            [$mime, $image] = read_uploaded_photo($_FILES['photo'] ?? []);
            $pdo = db();
            $pdo->exec('DELETE FROM donation_photo_records WHERE expires_at<=UNIX_TIMESTAMP() AND donation_id IS NULL LIMIT 50');
            $token = operation_token();
            $pdo->prepare('INSERT INTO donation_photo_records (token,uploaded_by,mime,image,expires_at)
                VALUES (?,?,?,?,UNIX_TIMESTAMP()+3600)')->execute([$token,$userId,$mime,$image]);
            header('Content-Type: application/json');
            echo json_encode(['token' => $token]);
            exit;

        case 'donation.receive':
            require_permission($donationId ? 'donation_append' : 'donation_create');
            $rows = is_array($_POST['rows'] ?? null) ? array_values($_POST['rows']) : [];
            $donor = input('donor');
            $date = input('received_at');
            $tokens = donation_photo_tokens(input('donation_photos', '[]'));
            if ($tokens) {
                require_permission('donation_photo');
            }
            $saved = receive_donation(input('operation'), $userId, $donationId, $donor, $date, $rows, $tokens);
            flash('success', $donationId ? 'Barang tambahan sudah tercatat.' : 'Donasi dan stok sudah tersimpan.');
            redirect('index.php?page=donations&id=' . $saved);

        case 'donation.photo.save':
            require_permission('donation_photo');
            $tokens = donation_photo_tokens(input('donation_photos', '[]'));
            if (!$tokens) {
                throw new WorkflowError('Pilih foto yang ingin ditambahkan.');
            }
            record_operation(input('operation'), $userId, 'receive', ['donation-photo', $donationId, $tokens],
                function (PDO $pdo) use ($donationId, $userId, $tokens): array {
                    if (!find_donation($pdo, $donationId, true)) {
                        throw new WorkflowError('Kiriman donasi tidak ditemukan.');
                    }
                    attach_donation_photos($pdo, $donationId, $userId, $tokens);
                    return ['donation' => $donationId];
                });
            flash('success', 'Foto bukti ditambahkan.');
            redirect($detailUrl);

        case 'donation.legacy.link':
            require_admin();
            $submitted = $_POST['batches'] ?? [];
            $ids = is_array($submitted) ? array_values(array_unique(array_map('intval', array_filter($submitted, 'is_scalar')))) : [];
            sort($ids);
            if (!$ids || count($ids) > 100 || $ids[0] < 1) {
                throw new WorkflowError('Pilih 1 sampai 100 baris penerimaan lama.');
            }
            $name = input('donor');
            $saved = record_operation(input('operation'), $userId, 'receive', ['donation-legacy', $ids, $name],
                function (PDO $pdo) use ($ids, $name, $userId): array {
                    $find = $pdo->prepare("SELECT received_at,source FROM batches WHERE id=? FOR UPDATE");
                    $linked = $pdo->prepare('SELECT batch_id FROM donation_batches WHERE batch_id=? FOR UPDATE');
                    $first = null;
                    foreach ($ids as $id) {
                        $find->execute([$id]);
                        $row = $find->fetch();
                        $linked->execute([$id]);
                        if (!$row || $linked->fetchColumn() || !preg_match('/^donasi(?:\s|$)/iu', $row['source'])) {
                            throw new WorkflowError('Salah satu penerimaan sudah ditautkan atau sudah tidak tersedia.');
                        }
                        $first ??= $row;
                        if ($first['received_at'] !== $row['received_at'] || strcasecmp($first['source'], $row['source']) !== 0) {
                            throw new WorkflowError('Pilih baris dari sumber dan tanggal penerimaan yang sama.');
                        }
                    }
                    $id = create_donation($pdo, $name, $first['received_at'], $userId);
                    $insert = $pdo->prepare('INSERT INTO donation_batches (batch_id,donation_id) VALUES (?,?)');
                    foreach ($ids as $batchId) {
                        $insert->execute([$batchId,$id]);
                    }
                    return ['donation' => $id];
                });
            flash('success', 'Penerimaan lama ditautkan ke donasi.');
            redirect('index.php?page=donations&id=' . $saved['donation']);

        default:
            http_response_code(400);
            exit;
    }
} catch (WorkflowError | PDOException $error) {
    if ($error instanceof PDOException) {
        error_log($error->getMessage());
    }
    $message = $error instanceof WorkflowError ? $error->getMessage() : 'Donasi belum berhasil disimpan. Coba lagi.';
    if ($action === 'donation.photo.stage') {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode(['error' => $message]);
        exit;
    }
    if ($action === 'donation.receive') {
        $_SESSION['donation_receive_draft'] = [
            'id' => $donationId, 'rows' => $rows ?? [], 'donor' => $donor ?? '', 'received_at' => $date ?? '',
            'tokens' => $tokens ?? [], 'row' => $error instanceof WorkflowError ? $error->row : null, 'error' => $message,
        ];
        flash('error', e($message));
        redirect($receiveUrl);
    }
    flash('error', e($message));
    if ($action === 'donation.photo.save') {
        $_SESSION['donation_photo_draft'] = ['id' => $donationId, 'tokens' => $tokens ?? []];
        redirect($detailUrl);
    }
    redirect('index.php?page=donations&q=' . rawurlencode(input('q')));
}
