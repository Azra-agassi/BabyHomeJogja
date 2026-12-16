<?php
declare(strict_types=1);
$page = 'donations';
$title = 'Donasi';
$pdo = db();
$id = max(0, (int) input('id', '', $_GET));
$donation = $id ? find_donation($pdo, $id) : null;
if ($id && !$donation) {
    http_response_code(404);
    exit('Kiriman donasi tidak ditemukan.');
}

if ($donation) {
    $query = $pdo->prepare('SELECT b.*, i.name, i.variant, i.unit, u.name AS recorder,
        l.linked_at, EXISTS(SELECT 1 FROM batch_unit_photos p WHERE p.batch_id=b.id) AS has_unit_photos
        FROM donation_batches l JOIN batches b ON b.id=l.batch_id JOIN items i ON i.id=b.item_id
        LEFT JOIN users u ON u.id=b.created_by WHERE l.donation_id=? ORDER BY l.linked_at,b.id');
    $query->execute([$id]);
    $batches = $query->fetchAll();
    $findPhotos = $pdo->prepare('SELECT token FROM donation_photo_records WHERE donation_id=? ORDER BY expires_at,token');
    $findPhotos->execute([$id]);
    $photos = $findPhotos->fetchAll(PDO::FETCH_COLUMN);
    $storedPhotoCount = count($photos);
    $photoDraft = $_SESSION['donation_photo_draft'] ?? [];
    if (($photoDraft['id'] ?? null) === $id) {
        $photoTokens = $photoDraft['tokens'];
        unset($_SESSION['donation_photo_draft']);
    }
} else {
    $q = input('q', '', $_GET);
    $donorId = max(0, (int) input('donor_id', '', $_GET));
    $listPage = min(10000, max(1, (int) input('p', '1', $_GET)));
    $offset = ($listPage - 1) * 50;
    $term = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $search = $pdo->prepare("SELECT d.id,d.received_at,n.name,
        (SELECT COUNT(DISTINCT b.item_id) FROM donation_batches l JOIN batches b ON b.id=l.batch_id WHERE l.donation_id=d.id) AS kinds,
        (SELECT COUNT(*) FROM donation_photo_records p WHERE p.donation_id=d.id) AS photos
        FROM donations d JOIN donors n ON n.id=d.donor_id
        WHERE (?=0 OR n.id=?) AND (CONCAT('Donasi ',n.name) LIKE ? ESCAPE '!'
          OR CONCAT('DON-',LPAD(d.id,GREATEST(4,CHAR_LENGTH(d.id)),'0')) LIKE ? ESCAPE '!')
        ORDER BY d.received_at DESC,d.id DESC LIMIT 51 OFFSET $offset");
    $search->execute([$donorId,$donorId,$term,$term]);
    $donations = $search->fetchAll();
    $legacyQuery = $pdo->prepare("SELECT b.id,b.source,b.received_at,b.expiry_date,b.qty_in,i.name,i.unit,
        EXISTS(SELECT 1 FROM batch_unit_photos p WHERE p.batch_id=b.id) AS has_unit_photos
        FROM batches b JOIN items i ON i.id=b.item_id LEFT JOIN donation_batches l ON l.batch_id=b.id
        WHERE l.batch_id IS NULL AND (b.source='Donasi' OR b.source LIKE 'Donasi %')
          AND b.source LIKE ? ESCAPE '!' ORDER BY b.received_at DESC,b.id DESC LIMIT 51 OFFSET $offset");
    $legacyName = $q;
    if ($donorId) {
        $findDonor = $pdo->prepare('SELECT name FROM donors WHERE id=?');
        $findDonor->execute([$donorId]);
        $legacyName = $findDonor->fetchColumn();
        if ($legacyName === false) {
            http_response_code(404);
            exit('Donatur tidak ditemukan.');
        }
    }
    $legacyQuery->execute(['%' . strtr($legacyName, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%']);
    $legacy = $legacyQuery->fetchAll();
    $more = count($donations) > 50 || count($legacy) > 50;
    $pageUrl = 'index.php?page=donations&donor_id=' . $donorId . '&q=' . rawurlencode($q) . '&p=';
}
require __DIR__ . '/../app/layout_top.php';
?>
<?php if ($donation): ?>
<div class="page-head">
  <div>
    <a href="?page=donations">← Kembali ke daftar</a>
    <h1>Donasi <?= e($donation['donor']) ?></h1>
    <p class="sub"><?= e(donation_code($id)) ?> · <?= e(fmt_date($donation['received_at'])) ?></p>
  </div>
  <div class="toolbar">
    <a class="btn" href="?page=donations&amp;donor_id=<?= (int) $donation['donor_id'] ?>">Lihat semua donasi <?= e($donation['donor']) ?></a>
    <?php if (can('donation_append')): ?>
      <a class="btn btn-primary" href="?page=in&amp;kind=donation&amp;donation_id=<?= $id ?>">Tambah barang</a>
    <?php endif; ?>
  </div>
</div>
<section class="card">
  <div class="card-head"><h2>Foto bukti donasi</h2></div>
  <div class="card-body">
    <?php if (!$photos): ?><p>Belum ada foto bukti.</p><?php endif; ?>
    <div class="donation-gallery">
      <?php foreach ($photos as $index => $token):
          $url = base_url('index.php?page=donation-photo&token=' . $token); ?>
        <a href="<?= e($url) ?>"><img src="<?= e($url) ?>" alt="Foto bukti <?= $index + 1 ?>" loading="lazy"></a>
      <?php endforeach; ?>
    </div>
    <?php if (can('donation_photo') && $storedPhotoCount < DONATION_PHOTO_LIMIT): ?>
    <form method="post" action="?do=donation.photo.save" data-once>
      <?= csrf_field() ?>
      <input type="hidden" name="donation_id" value="<?= $id ?>">
      <input type="hidden" name="operation" value="<?= operation_token() ?>">
      <?php require __DIR__ . '/../app/donation_photo_input.php'; ?>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Simpan foto tambahan</button></div>
    </form>
    <?php endif; ?>
  </div>
</section>
<section class="card">
  <div class="card-head"><h2>Barang dalam kiriman</h2></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Barang</th><th>Jumlah diterima</th><th>Kedaluwarsa</th><th>Pencatatan</th></tr></thead>
      <tbody>
      <?php foreach ($batches as $batch): ?>
        <tr>
          <td><b><?= e($batch['name']) ?></b> <?= e($batch['variant']) ?>
            <?php if ($batch['note']): ?><div class="hint"><?= e($batch['note']) ?></div><?php endif; ?>
          </td>
          <td><?= fmt_num($batch['qty_in']) ?> <?= e($batch['unit']) ?></td>
          <td><?= e($batch['expiry_date'] ? fmt_date($batch['expiry_date']) : 'Tanpa tanggal') ?></td>
          <td><?= e(fmt_datetime($batch['created_at'])) ?> · <?= e($batch['recorder'] ?? 'Petugas') ?>
            <?php if ($batch['has_unit_photos'] && can('history')): ?>
              <div><a href="?page=photos&amp;view_batch=<?= (int) $batch['id'] ?>">Lihat foto satuan</a></div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (!$batches): ?><p class="card-body">Tidak ada barang tercatat pada kiriman ini.</p><?php endif; ?>
</section>
<?php else: ?>
<div class="page-head">
  <div><h1><?= $donorId ? 'Donasi ' . e($legacyName) : 'Donasi' ?></h1></div>
  <?php if (can('donation_create')): ?><a class="btn btn-primary" href="?page=in&amp;kind=donation">Donasi baru</a><?php endif; ?>
</div>
<form class="card card-body toolbar" method="get">
  <input type="hidden" name="page" value="donations">
  <input type="hidden" name="donor_id" value="<?= $donorId ?>">
  <label class="field">Cari donatur atau kode kiriman
    <input name="q" type="search" maxlength="100" value="<?= e($q) ?>" placeholder="Bu Reni atau DON-0001">
  </label>
  <button class="btn" type="submit">Cari</button>
  <?php if ($donorId || $q !== ''): ?><a class="btn btn-ghost" href="?page=donations">Semua donasi</a><?php endif; ?>
</form>
<div class="donation-list">
  <?php foreach (array_slice($donations, 0, 50) as $entry): ?>
    <article class="card card-body">
      <h2>Donasi <?= e($entry['name']) ?></h2>
      <p class="sub"><?= e(donation_code((int) $entry['id'])) ?> · <?= e(fmt_date($entry['received_at'])) ?></p>
      <p><?= (int) $entry['kinds'] ?> jenis barang · <?= (int) $entry['photos'] ?> foto</p>
      <a class="btn" href="?page=donations&amp;id=<?= (int) $entry['id'] ?>">Lihat detail</a>
    </article>
  <?php endforeach; ?>
</div>
<?php if (!$donations && !$legacy): ?><p>Belum ada donasi yang cocok.</p><?php endif; ?>
<?php if ($legacy): ?>
<section class="card">
  <div class="card-head"><h2>Penerimaan lama</h2></div>
  <form method="post" action="?do=donation.legacy.link" data-once>
    <?php if (can('admin')): ?>
      <?= csrf_field() ?>
      <input type="hidden" name="operation" value="<?= operation_token() ?>">
      <input type="hidden" name="q" value="<?= e($q) ?>">
    <?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Sumber dan tanggal terima</th><th>Barang</th><th>Jumlah</th><th>Kedaluwarsa</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($legacy, 0, 50) as $row): ?>
          <tr>
            <td><label>
              <?php if (can('admin')): ?><input type="checkbox" name="batches[]" value="<?= (int) $row['id'] ?>"><?php endif; ?>
              <?= e($row['source']) ?> · <?= e(fmt_date($row['received_at'])) ?>
            </label></td>
            <td><?= e($row['name']) ?>
              <?php if ($row['has_unit_photos'] && can('history')): ?>
                <div><a href="?page=photos&amp;view_batch=<?= (int) $row['id'] ?>">Lihat foto satuan</a></div>
              <?php endif; ?>
            </td>
            <td><?= fmt_num($row['qty_in']) ?> <?= e($row['unit']) ?></td>
            <td><?= e(fmt_date($row['expiry_date'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if (can('admin')): ?>
      <div class="card-body toolbar">
        <label class="field">Nama donatur<input name="donor" required maxlength="73" value="<?= $donorId ? e($legacyName) : '' ?>"></label>
        <button class="btn" type="submit">Tautkan baris terpilih</button>
        <p class="hint">Pilih barang dari kiriman yang sama. Stok tidak akan ditambahkan ulang.</p>
      </div>
    <?php endif; ?>
  </form>
</section>
<?php endif; ?>
<?php if ($more || $listPage > 1): ?>
  <nav class="toolbar" aria-label="Halaman donasi">
    <?php if ($listPage > 1): ?><a class="btn" href="<?= e($pageUrl . ($listPage - 1)) ?>">Sebelumnya</a><?php endif; ?>
    <?php if ($more): ?><a class="btn" href="<?= e($pageUrl . ($listPage + 1)) ?>">Berikutnya</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
