<div data-item-picker>
        <label data-receive-fallback>Barang
          <select data-receive-item <?= !empty($pickerWithRack) ? 'data-bulk-item' : '' ?> name="<?= e($pickerField) ?>" required>
            <option value="">Pilih barang</option>
            <?php foreach ($items as $item):
              $id = (int) $item['id'];
              $details = [$item['variant'], $item['unit']];
              if (!empty($pickerWithRack)) {
                  $details[] = $item['location'];
              }
            ?>
              <option value="<?= $id ?>" <?= $chosen === $id ? 'selected' : '' ?>
                data-name="<?= e($item['name']) ?>" data-details="<?= e(implode(' · ', array_filter($details))) ?>"
                data-version="<?= e($pickerVersions[$id] ?? '') ?>"
                data-photo="<?= isset($photos[$id]) ? e(base_url('index.php?page=photo&id=' . $id)) : '' ?>">
                <?= e(implode(' · ', array_filter([$item['name'], ...$details]))) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="receive-picker" data-receive-picker hidden>
          <div class="receive-picker-search" data-receive-search-panel>
            <div class="receive-picker-controls">
              <label>Cari barang <input type="search" data-item-search autocomplete="off" placeholder="Contoh: Pampers atau SGM 400 g"></label>
              <button class="btn" type="button" data-receive-browse aria-expanded="false">Lihat daftar barang</button>
            </div>
            <p class="receive-search-status" data-receive-status role="status"></p>
            <ul class="receive-results" data-receive-results aria-label="Pilihan barang"></ul>
            <?php if ($mode === 'easy'): ?><p class="receive-search-status">Barang belum terdaftar? Tambahkan melalui Mode Lanjutan.</p><?php endif; ?>
          </div>
          <div data-receive-selection hidden>
            <?php if ($mode === 'easy'): ?><span class="receive-selected-label">Barang</span><?php endif; ?>
            <div class="receive-selection">
              <div class="receive-item-label" data-receive-choice></div>
              <button class="btn btn-ghost" type="button" data-receive-change>Ganti</button>
            </div>
          </div>
        </div>
</div>
