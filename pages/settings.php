<?php
declare(strict_types=1);
$page = 'settings';
$title = 'Pengaturan';

if ($user['role'] !== 'admin') {
    flash('error', 'Halaman pengaturan hanya untuk admin.');
    redirect('index.php');
}

$practice = defined('PRACTICE_REQUEST');
$accessFields = $practice ? '' : ', account_active, permissions_configured';
$users = db()->query('SELECT id, name, username, role, created_at' . $accessFields . ' FROM users ORDER BY id')->fetchAll();
$accessId = $practice ? 0 : (int) input('access', '', $_GET);
$expSoon = setting_int('expiry_soon_days', DEFAULT_EXPIRY_SOON_DAYS);
$org = setting('org_name', 'Jogja Baby Home');

require __DIR__ . '/../app/layout_top.php';
?>
<div class="page-head">
  <div>
    <h1>Pengaturan</h1>
    <div class="sub">Preferensi aplikasi dan akun pengguna.</div>
  </div>
</div>

<?php foreach ($users as $account): ?>
  <?php if ((int) $account['id'] === $accessId): ?>
    <?php require __DIR__ . '/../app/access_form.php'; ?>
  <?php endif; ?>
<?php endforeach; ?>

<?php if (!defined('PRACTICE_REQUEST')): ?>
<section class="card card-body tutorial-settings">
  <div>
    <h2>Tutorial Babyhome</h2>
    <p class="sub">Mulai sesi latihan baru dengan data contoh.</p>
  </div>
  <form method="post" action="<?= e(base_url('index.php?do=practice.start')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-primary" type="submit"><?= icon('help', 17) ?> Putar ulang tutorial</button>
  </form>
</section>
<?php endif; ?>

<div class="two-col">
  <div class="card">
    <div class="card-head"><div><h2>Preferensi Gudang</h2><div class="hint">Berlaku untuk semua pengguna.</div></div></div>
    <form class="card-body" method="post" action="<?= e(base_url('index.php?do=settings.save')) ?>" data-once>
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="field span-2">
          <label>Nama lembaga</label>
          <input type="text" name="org_name" value="<?= e($org) ?>">
        </div>
        <div class="field">
          <label>Batas waspada kedaluwarsa (hari)</label>
          <input type="number" name="expiry_soon_days" min="1" max="365" value="<?= $expSoon ?>">
        </div>
        <div class="field span-2">
          <div style="border-radius:10px;border:1px dashed var(--line);padding:12px;font-size:12.5px;color:var(--muted);line-height:1.7">
            Stok dengan tanggal kedaluwarsa dalam rentang ini akan ditandai <b style="color:var(--warn)">hampir kedaluwarsa</b>.
            Saat barang keluar, sistem tetap memilih tanggal kedaluwarsa paling awal terlepas dari batas ini.
          </div>
        </div>
        <div class="span-2 form-actions">
          <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan Pengaturan</button>
        </div>
      </div>
    </form>
  </div>

  <div class="card">
    <div class="card-head"><div><h2>Akun Pengguna</h2><div class="hint"><?= count($users) ?> akun terdaftar</div></div></div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:2px">
      <?php foreach ($users as $u): ?>
        <div class="plan-row">
          <span class="step" style="color:var(--brand);border-color:var(--line)"><?= e(strtoupper(substr($u['name'], 0, 1))) ?></span>
          <div class="grow">
            <b><?= e($u['name']) ?></b>
            <small>@<?= e($u['username']) ?> - <?= e(ucfirst($u['role'])) ?></small>
          </div>
          <?php if (!$practice): ?>
            <?php if (!$u['account_active']): ?><span class="pill-tag">Nonaktif</span><?php endif; ?>
            <a class="btn btn-sm" href="?page=settings&amp;access=<?= (int) $u['id'] ?>#hak-akses">Atur hak akses</a>
          <?php endif; ?>
          <?php if ((int) $u['id'] !== (int) $user['id']): ?>
          <form method="post" action="<?= e(base_url('index.php?do=user.delete')) ?>" data-confirm="Hapus akun ini?">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
            <button class="btn btn-sm btn-ghost" title="Hapus"><?= icon('trash', 15) ?></button>
          </form>
          <?php elseif ((int) $u['id'] === (int) $user['id']): ?>
            <span class="pill-tag">Anda</span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head"><div><h2>Tambah Akun</h2><div class="hint">Akun petugas baru mulai dengan pengaturan Petugas Gudang.</div></div></div>
  <form class="card-body" method="post" action="<?= e(base_url('index.php?do=user.save')) ?>" data-once autocomplete="off">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="field"><label>Nama lengkap <span class="req">*</span></label><input type="text" name="name" required></div>
      <div class="field"><label>Username <span class="req">*</span></label><input type="text" name="username" required placeholder="tanpa spasi"></div>
      <div class="field">
        <label for="new-account-password">Kata sandi <span class="req">*</span></label>
        <div class="password-field">
          <input id="new-account-password" type="password" name="password" autocomplete="new-password"
                 required minlength="6" placeholder="minimal 6 karakter">
          <button class="btn" type="button" data-password-toggle aria-controls="new-account-password"
                  aria-label="Lihat kata sandi" hidden>Lihat</button>
        </div>
      </div>
      <div class="field"><label>Peran</label>
        <select name="role">
          <option value="petugas">Petugas</option>
          <option value="admin">Admin</option>
        </select>
      </div>
      <div class="span-2 form-actions">
        <button class="btn btn-primary" type="submit"><?= icon('plus') ?> Buat Akun</button>
      </div>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../app/layout_bottom.php'; ?>
