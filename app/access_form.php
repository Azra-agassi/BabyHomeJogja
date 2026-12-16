<?php
$accountId = (int) $account['id'];
$ownAccount = $accountId === (int) $user['id'];
$permissions = $account['role'] === 'admin' ? permission_templates()['warehouse'][1] : (
    $account['permissions_configured'] ? load_user_permissions(db(), $accountId) : legacy_permissions()
);
$templates = permission_templates();
$auditQuery = db()->prepare('SELECT admin_name, change_summary, created_at FROM user_access_audit WHERE user_id=? ORDER BY id DESC LIMIT 10');
$auditQuery->execute([$accountId]);
$changes = $auditQuery->fetchAll();
$permissionLabels = array_merge(...array_values(permission_groups()));
?>
<section class="card" id="hak-akses">
  <div class="card-head">
    <div><h2>Hak akses <?= e($account['name']) ?></h2><p class="hint">@<?= e($account['username']) ?></p></div>
  </div>
  <?php if ($ownAccount): ?>
    <p class="card-body">Akun admin Anda aktif dan memiliki akses penuh.</p>
  <?php else: ?>
  <form class="card-body" method="post" action="?do=user.access" data-once data-access-form
        data-templates="<?= e(json_encode(array_column($templates, 1, 0))) ?>"
        data-dependencies="<?= e(json_encode(permission_dependencies())) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $accountId ?>">
    <div class="form-grid">
      <label class="field">Nama lengkap
        <input name="name" required maxlength="80" value="<?= e($account['name']) ?>">
      </label>
      <label class="field">Username
        <input name="username" required maxlength="40" value="<?= e($account['username']) ?>">
      </label>
      <label class="field">Peran
        <select name="role">
          <option value="petugas" <?= $account['role'] === 'petugas' ? 'selected' : '' ?>>Petugas</option>
          <option value="admin" <?= $account['role'] === 'admin' ? 'selected' : '' ?>>Admin (akses penuh)</option>
        </select>
      </label>
      <label class="field">Status akun
        <select name="account_active">
          <option value="1" <?= $account['account_active'] ? 'selected' : '' ?>>Aktif</option>
          <option value="0" <?= !$account['account_active'] ? 'selected' : '' ?>>Nonaktif</option>
        </select>
      </label>
      <label class="field span-2" data-access-options>Pengaturan cepat
        <select data-access-template>
          <option value="">Kustom</option>
          <?php foreach ($templates as [$label]): ?><option value="<?= e($label) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </label>
    </div>
    <div class="permission-groups" data-access-options>
      <?php foreach (permission_groups() as $group => $choices): ?>
        <fieldset>
          <legend><?= e($group) ?></legend>
          <?php foreach ($choices as $key => $label): ?>
            <label><input type="checkbox" name="permissions[]" value="<?= e($key) ?>"
                <?= in_array($key, $permissions, true) ? 'checked' : '' ?>> <?= e($label) ?></label>
          <?php endforeach; ?>
        </fieldset>
      <?php endforeach; ?>
    </div>
    <p class="hint" data-access-feedback role="status"></p>
    <div class="form-actions">
      <button class="btn" type="reset" data-access-options>Kembalikan pilihan</button>
      <button class="btn btn-primary" type="submit">Simpan akses</button>
    </div>
  </form>
  <?php endif; ?>
  <?php if ($changes): ?>
    <div class="card-body">
      <h3>Perubahan terakhir</h3>
      <ul>
      <?php foreach ($changes as $entry):
        $change = json_decode($entry['change_summary'], true, 512, JSON_THROW_ON_ERROR);
        $added = array_intersect_key($permissionLabels, array_flip($change['added']));
        $removed = array_intersect_key($permissionLabels, array_flip($change['removed']));
      ?>
        <li>
          <b><?= e($entry['admin_name']) ?></b> · <?= e(fmt_datetime($entry['created_at'])) ?>
          <?php if ($change['role_before'] !== $change['role_after']): ?>
            <div>Peran menjadi <?= e(ucfirst($change['role_after'])) ?>.</div>
          <?php endif; ?>
          <?php if ($change['active_before'] !== $change['active_after']): ?>
            <div>Akun <?= $change['active_after'] ? 'diaktifkan' : 'dinonaktifkan' ?>.</div>
          <?php endif; ?>
          <?php if ($added): ?><div>Izin ditambahkan — <?= e(implode(', ', $added)) ?></div><?php endif; ?>
          <?php if ($removed): ?><div>Izin dicabut — <?= e(implode(', ', $removed)) ?></div><?php endif; ?>
        </li>
      <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
</section>
