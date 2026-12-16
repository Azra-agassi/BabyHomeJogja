(() => {
  const searchText = (text) => text.toLocaleLowerCase('id').trim()
    .replace(/\bs\s+game\b|\bs\s+g\s+m\b/g, 'sgm')
    .replace(/(\d)\s*(?=(?:kg|g|ml|l)\b)/g, '$1 ');

  function itemLabel(option) {
    const fragment = document.createDocumentFragment();
    if (option.dataset.photo) {
      const image = document.createElement('img');
      image.src = option.dataset.photo;
      image.alt = '';
      image.loading = 'lazy';
      image.className = 'receive-result-photo';
      fragment.append(image);
    }

    const text = document.createElement('span');
    const name = document.createElement('strong');
    name.textContent = option.dataset.name || option.text;
    text.append(name);
    if (option.dataset.details) {
      const details = document.createElement('small');
      details.textContent = option.dataset.details;
      text.append(details);
    }
    fragment.append(text);
    return fragment;
  }

  function wireItemPicker(picker, {focusTarget, presetQuantity = true} = {}) {
    const item = picker.querySelector('[data-receive-item]');
    const search = picker.querySelector('[data-item-search]');
    const searchPanel = picker.querySelector('[data-receive-search-panel]');
    const results = picker.querySelector('[data-receive-results]');
    const browse = picker.querySelector('[data-receive-browse]');
    let browsing = false;
    const status = picker.querySelector('[data-receive-status]');
    const selection = picker.querySelector('[data-receive-selection]');
    const picked = picker.querySelector('[data-receive-choice]');
    const options = Array.from(item.options)
      .filter(option => option.dataset.name)
      .map(option => ({option, key: searchText(option.text)}))
      .sort((left, right) => left.option.dataset.name.localeCompare(right.option.dataset.name, 'id', {numeric: true}));

    function updateItem() {
      const selected = item.selectedOptions[0];
      const chosen = item.value !== '';
      searchPanel.hidden = chosen;
      selection.hidden = !chosen;
      search.setCustomValidity(chosen ? '' : 'Pilih barang dari hasil pencarian atau daftar.');
      picked.replaceChildren(...(chosen ? [itemLabel(selected)] : []));
    }

    function choose(value) {
      item.value = value;
      if (presetQuantity && focusTarget && focusTarget.value.trim() === '') {
        focusTarget.value = '1';
      }
      item.dispatchEvent(new Event('change'));
      focusTarget?.focus();
    }

    function renderResults() {
      const query = searchText(search.value);
      const terms = query ? query.split(/\s+/) : [];
      const matching = browsing ? options : terms.length
        ? options.filter(({key}) => terms.every(term => key.includes(term)))
        : [];
      browse.setAttribute('aria-expanded', String(browsing));
      browse.textContent = browsing ? 'Tutup daftar barang' : 'Lihat daftar barang';
      results.replaceChildren(...matching.map(({option}) => {
        const entry = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'receive-result receive-item-label';
        button.append(itemLabel(option));
        button.addEventListener('click', () => choose(option.value));
        entry.append(button);
        return entry;
      }));
      status.textContent = !browsing && !query ? '' : matching.length
        ? matching.length + ' barang ditemukan.'
        : 'Barang belum ditemukan.';
    }

    item.required = false;
    picker.querySelector('[data-receive-fallback]').hidden = true;
    picker.querySelector('[data-receive-picker]').hidden = false;
    item.addEventListener('change', updateItem);
    browse.addEventListener('click', () => {
      browsing = !browsing;
      if (browsing) search.value = '';
      renderResults();
    });
    search.addEventListener('input', () => {
      browsing = false;
      renderResults();
    });
    search.addEventListener('keydown', (event) => {
      if (event.isComposing || (event.key !== 'Enter' && event.key !== 'ArrowDown')) return;
      event.preventDefault();
      const first = results.querySelector('button');
      if (event.key === 'Enter' && results.children.length === 1) first.click();
      else first?.focus();
    });
    picker.querySelector('[data-receive-change]').addEventListener('click', () => {
      item.value = '';
      search.value = '';
      browsing = false;
      item.dispatchEvent(new Event('change'));
      renderResults();
      search.focus();
    });
    updateItem();
  }

  for (const picker of document.querySelectorAll('.daily-form [data-item-picker]')) {
    wireItemPicker(picker, {focusTarget: picker.closest('form').elements.qty});
  }

  async function preparePhoto(file) {
    const maxBytes = 2 * 1024 * 1024;
    if (file.size <= maxBytes && ['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return file;
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, 1200 / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
    canvas.height = Math.max(1, Math.round(bitmap.height * scale));
    const drawing = canvas.getContext('2d');
    drawing.fillStyle = '#fff';
    drawing.fillRect(0, 0, canvas.width, canvas.height);
    drawing.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    const image = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.82));
    if (!image || image.size > maxBytes) throw new Error('Pilih foto JPG, PNG, atau WebP maksimal 2 MB.');
    return new File([image], 'barang.jpg', {type: 'image/jpeg'});
  }

  for (const picker of document.querySelectorAll('[data-donation-photos]')) {
    const ownerForm = picker.closest('form');
    const field = ownerForm.elements.donation_photos;
    const previews = picker.querySelector('[data-donation-previews]');
    const status = picker.querySelector('[data-donation-status]');
    const inputs = [...picker.querySelectorAll('[data-donation-file]')];
    const limit = Number(picker.dataset.limit);
    const tokens = JSON.parse(field.value);
    let uploading = false;

    function render() {
      field.value = JSON.stringify(tokens);
      inputs.forEach(input => { input.disabled = uploading || tokens.length >= limit; });
      previews.replaceChildren();
      tokens.forEach((token, index) => {
        const card = document.createElement('div');
        const photo = document.createElement('img');
        photo.src = picker.dataset.preview + token;
        photo.alt = 'Foto bukti ' + (index + 1);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-sm';
        remove.textContent = 'Lepas foto ' + (index + 1);
        remove.disabled = uploading;
        remove.addEventListener('click', () => {
          tokens.splice(index, 1);
          status.textContent = '';
          render();
          inputs[0].focus();
        });
        card.append(photo, remove);
        previews.append(card);
      });
    }

    ownerForm.addEventListener('submit', event => {
      if (!uploading) return;
      event.preventDefault();
      event.stopImmediatePropagation();
    }, true);
    inputs.forEach(input => input.addEventListener('change', async () => {
      const selections = Array.from(input.files);
      input.value = '';
      const available = limit - tokens.length;
      const errors = [];
      if (selections.length > available) errors.push('Jumlah foto melebihi kapasitas yang tersedia.');
      uploading = true;
      render();
      for (const file of selections.slice(0, available)) {
        status.textContent = 'Menyiapkan foto…';
        try {
          const data = new FormData();
          data.append('csrf', ownerForm.elements.csrf.value);
          data.append('photo', await preparePhoto(file));
          const response = await fetch(picker.dataset.stage, {method: 'POST', body: data});
          const result = await response.json();
          if (!response.ok || !/^[a-f0-9]{32}$/.test(result.token)) {
            throw new Error(result.error || 'Foto belum berhasil diunggah.');
          }
          tokens.push(result.token);
        } catch (error) {
          errors.push(error instanceof SyntaxError ? 'Foto belum berhasil diunggah.' : error.message);
        }
      }
      uploading = false;
      status.textContent = errors.length ? [...new Set(errors)].join(' ') : tokens.length + ' foto siap disimpan.';
      render();
    }));
    render();
  }

  const form = document.querySelector('[data-receive], [data-bulk]');
  if (form) {
    const receiving = form.hasAttribute('data-receive');
    const rows = form.querySelector('[data-work-rows]');
    const template = form.querySelector('[data-row-template]');
    const dates = form.querySelector('[data-date-options]');
    let sequence = rows.children.length;
    const receiptDateFormat = receiving ? new Intl.DateTimeFormat('en', {
      timeZone: form.dataset.receiveTimezone, year: 'numeric', month: '2-digit', day: '2-digit'
    }) : null;
    function refreshRows() {
      Array.from(rows.children).forEach((row, index) => {
        row.querySelector('[data-row-number]').textContent = index + 1;
        row.querySelector('[data-remove-row]').disabled = rows.children.length === 1;
      });
      form.querySelector('[data-add-row]').disabled = rows.children.length >= 100;
    }

    const photoTemplate = form.querySelector('[data-receive-photo-template]');
    const submit = form.querySelector('button[type=submit]');
    let uploads = 0;
    form.addEventListener('submit', event => {
      if (uploads > 0) {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    }, true);

    function wireReceiptPhotos(row) {
      const item = row.querySelector('[data-receive-item]');
      const qty = row.querySelector('[inputmode=decimal]');
      const value = row.querySelector('[data-receive-photo-values]');
      const toggle = row.querySelector('[data-receive-photo-toggle]');
      if (!toggle) return;
      const label = row.querySelector('[data-receive-photo-label]');
      const panel = row.querySelector('[data-receive-photo-panel]');
      const grid = panel.querySelector('[data-receive-photo-grid]');
      const count = panel.querySelector('[data-receive-photo-count]');
      const more = panel.querySelector('[data-receive-photo-more]');
      let shown = 6;
      let selected = item.value;
      let version = 0;
      const photos = new Map();
      const states = new Map();
      try {
        for (const [unit, token] of Object.entries(JSON.parse(value.value) || {})) {
          if (/^[1-9]\d*$/.test(unit) && typeof token === 'string' && /^[a-f0-9]{32}$/.test(token)) {
            photos.set(Number(unit), token);
          }
        }
      } catch {
        value.value = '[]';
      }

      function quantity() {
        const number = qty.value.trim().replace(',', '.');
        return /^\d{1,10}(?:\.\d{1,2})?$/.test(number) ? Number(number) : 0;
      }

      async function upload(unit, file) {
        const imageError = 'Pilih ulang foto JPG, PNG, atau WebP maksimal 2 MB.';
        const itemAtUpload = selected;
        const selectionVersion = version;
        uploads++;
        submit.disabled = true;
        states.set(unit, {busy: true, text: 'Menyiapkan foto…'});
        update();
        try {
          const payload = new FormData();
          let prepared;
          try {
            prepared = await preparePhoto(file);
          } catch {
            throw new Error(imageError);
          }
          payload.set('photo', prepared);
          payload.set('csrf', form.elements.csrf.value);
          payload.set('item_id', itemAtUpload);
          const response = await fetch(form.dataset.photoStage, {method: 'POST', body: payload, headers: {Accept: 'application/json'}});
          const result = await response.json().catch(() => null);
          if (!response.ok || !result?.token) {
            throw new Error(result?.error || 'Foto belum siap. Coba pilih ulang.');
          }
          if (selectionVersion === version && row.isConnected) {
            photos.set(unit, result.token);
            states.delete(unit);
          }
        } catch (error) {
          if (selectionVersion === version) {
            states.set(unit, {busy: false, text: error instanceof TypeError ? 'Sambungan terputus. Coba pilih foto ini lagi.' : (error.message || 'Foto belum siap. Coba pilih ulang.')});
          }
        } finally {
          uploads--;
          submit.disabled = uploads > 0;
          if (selectionVersion === version && row.isConnected) update();
        }
      }

      function unitCard(unit, amount) {
        const card = photoTemplate.content.firstElementChild.cloneNode(true);
        card.querySelector('[data-receive-unit-label]').textContent = 'Satuan ' + unit +
          (amount < 1 ? ' · ' + amount.toLocaleString('id-ID', {maximumFractionDigits: 2}) + ' satuan' : '');
        const token = photos.get(unit);
        const state = states.get(unit);
        const preview = card.querySelector('[data-receive-unit-preview]');
        if (token) {
          preview.src = form.dataset.photoPreviewUrl + '&token=' + encodeURIComponent(token);
          preview.hidden = false;
        }
        const status = card.querySelector('[data-receive-unit-status]');
        status.textContent = state?.text || (token ? 'Foto siap disimpan.' : '');
        status.dataset.photoState = state ? (state.busy ? 'busy' : 'error') : (token ? 'ready' : '');
        for (const input of card.querySelectorAll('[data-receive-unit-file]')) {
          input.disabled = Boolean(state?.busy);
          input.addEventListener('change', () => {
            if (input.files[0]) upload(unit, input.files[0]);
          });
        }
        const remove = card.querySelector('[data-receive-unit-remove]');
        remove.hidden = !token || Boolean(state?.busy);
        remove.addEventListener('click', () => {
          photos.delete(unit);
          states.delete(unit);
          update();
        });
        return card;
      }

      function update() {
        const amount = quantity();
        const slots = Math.ceil(amount);
        const attached = [...photos].filter(([unit]) => unit <= slots && item.value);
        value.value = JSON.stringify(Object.fromEntries(attached));
        toggle.disabled = !item.value || !slots;
        if (toggle.disabled) panel.hidden = true;
        toggle.setAttribute('aria-expanded', String(!panel.hidden));
        label.textContent = panel.hidden
          ? (attached.length ? 'Foto (' + attached.length + ')' : 'Tambah foto (opsional)')
          : 'Tutup foto';
        if (panel.hidden) return;
        count.textContent = attached.length + ' dari ' + slots.toLocaleString('id-ID') + ' foto dipilih. Foto boleh dilewati.';
        const limit = Math.min(slots, shown);
        grid.replaceChildren(...Array.from({length: limit}, (_, index) => unitCard(index + 1, Math.min(1, amount - index))));
        more.hidden = limit >= slots;
      }

      toggle.hidden = false;
      toggle.addEventListener('click', () => { panel.hidden = !panel.hidden; update(); });
      more.addEventListener('click', () => { shown += 6; update(); });
      qty.addEventListener('input', update);
      item.addEventListener('change', () => {
        if (item.value && item.value !== selected) {
          selected = item.value;
          version++;
          photos.clear();
          states.clear();
          shown = 6;
        }
        update();
      });
      update();
    }

    function wireReceiving(row) {
      const expiry = row.querySelector('[data-expiry]');
      const undated = row.querySelector('[data-undated]');
      const sourceToggle = row.querySelector('[data-receive-source-toggle]');
      const sourcePanel = row.querySelector('[data-receive-source-panel]');
      function showSource(open) {
        sourcePanel.hidden = !open;
        sourceToggle.setAttribute('aria-expanded', String(open));
      }
      if (sourceToggle && sourcePanel) {
        showSource(sourcePanel.querySelector('input').value.trim() !== '');
        sourceToggle.hidden = false;
        sourceToggle.addEventListener('click', () => showSource(sourcePanel.hidden));
      }
      function updateExpiry() {
        expiry.disabled = undated.checked;
        expiry.required = !undated.checked;
      }
      wireItemPicker(row.querySelector('[data-item-picker]'), {focusTarget: row.querySelector('[inputmode=decimal]')});
      wireReceiptPhotos(row);
      undated.addEventListener('change', updateExpiry);
      row.querySelector('[data-copy-receive]').addEventListener('click', () => appendRow(row));
      updateExpiry();
    }

    function wireBulk(row) {
      const item = row.querySelector('[data-bulk-item]');
      const date = row.querySelector('[data-bulk-date]');
      const quantity = row.querySelector('[data-bulk-qty]');
      const warning = row.querySelector('[data-bulk-shortage]');
      const version = row.querySelector('[data-bulk-version]');
      const details = row.querySelector('[data-bulk-details]');
      const summary = row.querySelector('[data-bulk-summary]');
      const actions = row.querySelector('[data-bulk-actions]');
      const one = row.querySelector('[data-bulk-one]');
      const all = row.querySelector('[data-bulk-all]');
      const noPhoto = row.querySelector('[data-bulk-no-photo]');
      const gallery = wireTakePhotoGallery(row.querySelector('[data-bulk-photo-toggle]'));

      function updateQuantity() {
        const option = date.selectedOptions[0];
        const max = option.dataset.maximum;
        if (max) quantity.max = max;
        else quantity.removeAttribute('max');
        warning.hidden = !quantity.validity.rangeOverflow;
        warning.textContent = max ? 'Tersedia ' + option.dataset.amount + ' untuk tanggal ini.' : '';
        actions.hidden = !max;
        one.disabled = !max || Number(max) < 1;
        all.disabled = !max;
        const photoCount = Number(option.dataset.photoCount) || 0;
        gallery.setSource(photoCount ? option.dataset.photoUrl : '', 'Lihat foto (' + photoCount + ')');
        noPhoto.hidden = !max || photoCount > 0;
        const name = item.selectedOptions[0]?.dataset.name;
        summary.textContent = name ? name + (quantity.value ? ' · ' + quantity.value : '') : 'Rincian barang';
      }

      function updateDates(previous = '') {
        date.length = 1;
        const options = Array.from(dates.content.querySelectorAll('option')).filter(option => option.dataset.item === item.value);
        for (const option of options) date.appendChild(option.cloneNode(true));
        if (options.some(option => option.value === previous)) date.value = previous;
        else if (options.length === 1) date.value = options[0].value;
        version.value = item.selectedOptions[0]?.dataset.version || '';
        updateQuantity();
      }

      function chooseQuantity(value) {
        quantity.value = value;
        updateQuantity();
        quantity.focus();
      }

      wireItemPicker(row.querySelector('[data-item-picker]'), {focusTarget: date, presetQuantity: false});
      item.addEventListener('change', () => updateDates());
      date.addEventListener('change', updateQuantity);
      quantity.addEventListener('input', updateQuantity);
      one.addEventListener('click', () => chooseQuantity('1'));
      all.addEventListener('click', () => chooseQuantity(quantity.max));
      details.addEventListener('invalid', () => { details.open = true; }, true);
      updateDates(row.querySelector('[data-previous-date]').dataset.previousDate);
    }

    function wire(row) {
      row.querySelector('[data-remove-row]').addEventListener('click', () => {
        if (rows.children.length > 1) {
          row.remove();
          refreshRows();
          form.querySelector('[data-add-row]').focus();
        }
      });
      if (receiving) wireReceiving(row);
      else wireBulk(row);
    }

    function appendRow(copy) {
      if (rows.children.length >= 100) return;
      const fragment = document.createElement('template');
      fragment.innerHTML = template.innerHTML.replaceAll('__row__', String(sequence++));
      const row = fragment.content.firstElementChild;
      if (copy) {
        for (const input of row.querySelectorAll('[name]')) {
          const key = input.name.split('[').at(-1);
          if (['qty]', 'expiry]', 'undated]', 'photos]', 'note]'].includes(key)) continue;
          const source = Array.from(copy.querySelectorAll('[name]')).find(field => field.name.endsWith('[' + key));
          if (source) input.value = source.value;
        }
        row.querySelector('[inputmode=decimal]').value = '1';
        copy.after(row);
      } else {
        const receivedDate = row.querySelector('[data-received-date]');
        if (receiptDateFormat && receivedDate) {
          const parts = Object.fromEntries(receiptDateFormat.formatToParts().map(({type, value}) => [type, value]));
          receivedDate.value = [parts.year, parts.month, parts.day].join('-');
        }
        rows.appendChild(row);
      }
      wire(row);
      refreshRows();
      const focusTarget = copy && row.querySelector('[data-receive-item]').value ? '[inputmode=decimal]' : '[data-item-search]';
      row.querySelector(focusTarget).focus();
    }

    form.querySelector('[data-add-row]').addEventListener('click', () => appendRow());
    Array.from(rows.children).forEach(wire);
    refreshRows();
  }

  const takeSearch = document.querySelector('[data-take-search]');
  if (takeSearch) {
    const field = takeSearch.elements.q;
    const clear = takeSearch.querySelector('[data-take-clear]');
    const empty = document.querySelector('[data-take-empty]');
    const groups = Array.from(document.querySelectorAll('[data-take-shelf]'), shelf => ({
      shelf,
      items: Array.from(shelf.querySelectorAll('[data-take-item]'), card => ({
        card, key: searchText(card.dataset.takeItem)
      }))
    }));
    let saveSearch;

    function filterItems() {
      const query = field.value.trim();
      const terms = query ? searchText(query).split(/\s+/) : [];
      let found = false;
      for (const {shelf, items} of groups) {
        let visible = false;
        for (const {card, key} of items) {
          card.hidden = !terms.every(term => key.includes(term));
          visible ||= !card.hidden;
        }
        shelf.hidden = !visible;
        found ||= visible;
      }
      empty.hidden = found;
      clear.hidden = query === '';
      for (const input of document.querySelectorAll('.take-card input[name=q]')) {
        input.value = query;
      }
      clearTimeout(saveSearch);
      saveSearch = setTimeout(() => {
        const url = new URL(location.href);
        if (query) url.searchParams.set('q', query);
        else url.searchParams.delete('q');
        if (url.href !== location.href) history.replaceState(history.state, '', url);
      }, 160);
    }

    takeSearch.querySelector('button[type=submit]').hidden = true;
    takeSearch.addEventListener('submit', event => { event.preventDefault(); filterItems(); });
    field.addEventListener('input', filterItems);
    clear.addEventListener('click', event => {
      event.preventDefault();
      field.value = '';
      filterItems();
      field.focus();
    });
    filterItems();
  }

  function wireTakePhotoGallery(toggle) {
    const panel = document.getElementById(toggle.getAttribute('aria-controls'));
    const label = toggle.querySelector('[data-take-photo-label]');
    const grid = panel.querySelector('[data-take-photo-grid]');
    const message = panel.querySelector('[data-take-photo-message]');
    const more = panel.querySelector('[data-take-photo-more]');
    let source = panel.dataset.takePhotoGallery;
    let closedLabel = label.textContent;
    let generation = 0;
    let page = 1;
    let pending = false;

    async function loadPhotos() {
      if (pending || !source) return;
      const request = generation;
      pending = true;
      more.hidden = true;
      message.textContent = 'Memuat foto…';
      try {
        const response = await fetch(source + '&photo_page=' + page, {
          headers: {Accept: 'application/json'}
        });
        if (!response.ok) throw new Error('photo request');
        const result = await response.json();
        if (request !== generation) return;
        for (const photo of result.photos) {
          const link = document.createElement('a');
          link.className = 'take-photo-link';
          link.href = photo.url;
          link.target = '_blank';
          link.rel = 'noopener';
          const image = document.createElement('img');
          image.src = photo.url;
          image.alt = 'Buka foto penerimaan: ' + photo.label;
          image.loading = 'lazy';
          const caption = document.createElement('span');
          caption.textContent = photo.label;
          link.append(image, caption);
          grid.append(link);
        }
        page++;
        message.textContent = grid.childElementCount ? '' : 'Belum ada foto.';
        more.textContent = 'Tampilkan lagi';
        more.hidden = !result.has_more;
      } catch {
        if (request !== generation) return;
        message.textContent = 'Foto belum bisa dimuat.';
        more.textContent = 'Coba lagi';
        more.hidden = false;
      } finally {
        if (request === generation) pending = false;
      }
    }

    toggle.addEventListener('click', () => {
      const open = panel.hidden;
      panel.hidden = !open;
      toggle.setAttribute('aria-expanded', String(open));
      label.textContent = open ? 'Tutup foto' : closedLabel;
      if (open && page === 1) loadPhotos();
    });
    more.addEventListener('click', loadPhotos);
    return {
      setSource(url, text) {
        if (source === url) return;
        source = url;
        closedLabel = text;
        generation++;
        page = 1;
        pending = false;
        panel.hidden = true;
        toggle.hidden = !source;
        toggle.setAttribute('aria-expanded', 'false');
        label.textContent = closedLabel;
        grid.replaceChildren();
        message.textContent = '';
        more.hidden = true;
      }
    };
  }

  for (const toggle of document.querySelectorAll('[data-take-photo-toggle]:not([data-bulk-photo-toggle])')) {
    wireTakePhotoGallery(toggle);
  }

  for (const undo of document.querySelectorAll('[data-undo-seconds]')) {
    setTimeout(() => { undo.hidden = true; }, Number(undo.dataset.undoSeconds) * 1000);
  }

  for (const photoForm of document.querySelectorAll('[data-photo-upload]')) {
    const fields = Array.from(photoForm.querySelectorAll('input[type=file]'));
    const save = photoForm.querySelector('button[type=submit]');
    const status = photoForm.querySelector('[data-photo-status]');
    const preview = photoForm.querySelector('[data-photo-preview]');
    let previewUrl = '';
    let revision = 0;
    save.disabled = true;

    function showPreview(file) {
      if (!preview) return;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = file ? URL.createObjectURL(file) : '';
      preview.hidden = !file;
      if (file) preview.src = previewUrl;
      else preview.removeAttribute('src');
    }

    for (const field of fields) {
      field.addEventListener('change', async () => {
        const version = ++revision;
        let file = field.files[0];
        save.disabled = true;
        showPreview(null);
        status.textContent = '';
        if (!file) return;
        for (const other of fields) {
          if (other !== field) other.value = '';
        }
        status.textContent = 'Menyiapkan foto…';
        try {
          const prepared = await preparePhoto(file);
          if (version !== revision) return;
          if (prepared !== file) {
            const transfer = new DataTransfer();
            transfer.items.add(prepared);
            field.files = transfer.files;
          }
          file = prepared;
        } catch {
          if (version === revision) status.textContent = 'Pilih foto JPG, PNG, atau WebP maksimal 2 MB.';
          return;
        }
        showPreview(file);
        status.textContent = 'Foto siap disimpan.';
        save.disabled = false;
      });
    }
  }
})();
