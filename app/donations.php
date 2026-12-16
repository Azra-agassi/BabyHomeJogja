<?php
declare(strict_types=1);

const DONATION_PHOTO_LIMIT = 10;

function migrate_donations(PDO $pdo): void
{
    if ($pdo->query("SHOW TABLES LIKE 'donation_photo_records'")->fetchColumn()) {
        return;
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS donors (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(73) NOT NULL UNIQUE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS donations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, donor_id INT UNSIGNED NOT NULL,
        received_at DATE NOT NULL, created_by INT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (donor_id) REFERENCES donors(id), INDEX (received_at,id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $pdo->exec('CREATE TABLE IF NOT EXISTS donation_batches (
        batch_id INT UNSIGNED PRIMARY KEY, donation_id INT UNSIGNED NOT NULL,
        linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
        FOREIGN KEY (donation_id) REFERENCES donations(id)
    ) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE IF NOT EXISTS donation_photo_records (
        token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
        donation_id INT UNSIGNED NULL, uploaded_by INT UNSIGNED NOT NULL,
        mime VARCHAR(30) NOT NULL, image MEDIUMBLOB NOT NULL, expires_at BIGINT UNSIGNED NOT NULL,
        INDEX (donation_id), INDEX (expires_at),
        FOREIGN KEY (donation_id) REFERENCES donations(id)
    ) ENGINE=InnoDB');
}

function donation_code(int $id): string
{
    return 'DON-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

function find_donation(PDO $pdo, int $id, bool $lock = false): ?array
{
    $query = $pdo->prepare('SELECT d.*, n.name AS donor FROM donations d JOIN donors n ON n.id=d.donor_id WHERE d.id=?'
        . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

function create_donation(PDO $pdo, string $name, string $date, int $userId): int
{
    $name = trim((string) preg_replace('/\s+/u', ' ', $name));
    if ($name === '' || workflow_length($name) > 73) {
        throw new WorkflowError('Isi nama donatur dengan maksimal 73 karakter.');
    }
    $pdo->prepare('INSERT INTO donors (name) VALUES (?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$name]);
    $donorId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO donations (donor_id,received_at,created_by) VALUES (?,?,?)')->execute([$donorId,$date,$userId]);
    return (int) $pdo->lastInsertId();
}

function donation_photo_tokens(string $json): array
{
    $tokens = json_decode($json, true);
    if (!is_array($tokens) || !array_is_list($tokens) || count($tokens) > DONATION_PHOTO_LIMIT) {
        throw new WorkflowError('Pilih maksimal 10 foto untuk satu kiriman.');
    }
    foreach ($tokens as $token) {
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) {
            throw new WorkflowError('Ada foto yang belum siap. Pilih ulang fotonya.');
        }
    }
    return array_values(array_unique($tokens));
}

function attach_donation_photos(PDO $pdo, int $donationId, int $userId, array $tokens): void
{
    if (!$tokens) {
        return;
    }
    $count = $pdo->prepare('SELECT COUNT(*) FROM donation_photo_records WHERE donation_id=?');
    $count->execute([$donationId]);
    if ((int) $count->fetchColumn() + count($tokens) > DONATION_PHOTO_LIMIT) {
        throw new WorkflowError('Satu kiriman dapat menyimpan maksimal 10 foto.');
    }
    $claim = $pdo->prepare('UPDATE donation_photo_records SET donation_id=?
        WHERE token=? AND uploaded_by=? AND donation_id IS NULL AND expires_at>UNIX_TIMESTAMP()');
    foreach ($tokens as $token) {
        $claim->execute([$donationId,$token,$userId]);
        if ($claim->rowCount() !== 1) {
            throw new WorkflowError('Foto sementara sudah tidak tersedia. Pilih ulang fotonya.');
        }
    }
}

function receive_donation(string $operation, int $userId, int $id, string $donor, string $date, array $rows, array $tokens): int
{
    if (!$rows || count($rows) > 100) {
        throw new WorkflowError('Tambahkan 1 sampai 100 baris barang.');
    }
    $result = record_operation($operation, $userId, 'receive', ['donation', $id, $donor, $date, $rows, $tokens],
        function (PDO $pdo) use ($userId, $id, $donor, $date, $rows, $tokens): array {
            if ($id === 0) {
                $received = parse_date($date);
                if (!$received) {
                    throw new WorkflowError('Isi tanggal terima yang valid.');
                }
                $id = create_donation($pdo, $donor, $received, $userId);
            }
            $donation = find_donation($pdo, $id, true);
            if (!$donation) {
                throw new WorkflowError('Kiriman donasi tidak ditemukan.');
            }
            foreach ($rows as &$row) {
                if (is_array($row)) {
                    unset($row['source'], $row['received_at'], $row['photos']);
                }
            }
            unset($row);
            $saved = insert_received_batches($pdo, $userId, $rows, 'Donasi ' . $donation['donor'], $donation['received_at']);
            $link = $pdo->prepare('INSERT INTO donation_batches (batch_id,donation_id) VALUES (?,?)');
            foreach ($saved['batches'] as $batchId) {
                $link->execute([$batchId,$id]);
            }
            attach_donation_photos($pdo, $id, $userId, $tokens);
            return ['donation' => $id];
        });
    return $result['donation'];
}

function serve_donation_photo(string $token, bool $draft, int $userId): never
{
    $scope = $draft ? 'uploaded_by=? AND donation_id IS NULL AND expires_at>UNIX_TIMESTAMP()' : 'donation_id IS NOT NULL';
    $photo = db()->prepare("SELECT mime,image FROM donation_photo_records WHERE token=? AND $scope");
    $photo->execute($draft ? [$token,$userId] : [$token]);
    send_photo_response($photo->fetch());
}
