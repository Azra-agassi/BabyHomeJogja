(() => {
  const form = document.querySelector('[data-receive], [data-bulk]');
  if (form) {
    const receiving = form.hasAttribute('data-receive');
    const rows = form.querySelector('[data-work-rows]');
    const template = form.querySelector('[data-row-template]');
    const dates = form.querySelector('[data-date-options]');
    let sequence = rows.children.length;
    const searchText = (text) => text.toLocaleLowerCase('id').trim()
      .replace(/\bs\s+game\b|\bs\s+g\s+m\b/g, 'sgm')
      .replace(/(\d)\s*(?=(?:kg|g|ml|l)\b)/g, '$1 ');

    function refreshRows() {
      Array.from(rows.children).forEach((row, index) => {
        row.querySelector('[data-row-number]').textContent = index + 1;
        row.querySelector('[data-remove-row]').disabled = rows.children.length === 1;
      });
      form.querySelector('[data-add-row]').disabled = rows.children.length >= 100;
    }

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

    function wireReceiving(row) {
      const item = row.querySelector('[data-receive-item]');
      const search = row.querySelector('[data-item-search]');
      const searchPanel = row.querySelector('[data-receive-search-panel]');
      const results = row.querySelector('[data-receive-results]');
      const status = row.querySelector('[data-receive-status]');
      const selection = row.querySelector('[data-receive-selection]');
      const picked = row.querySelector('[data-receive-choice]');
      const expiry = row.querySelector('[data-expiry]');
      const undated = row.querySelector('[data-undated]');
      const newFields = row.querySelector('[data-new-item]');
      const newName = newFields.querySelector('input');
      const options = Array.from(item.options)
        .filter(option => option.dataset.name)
        .map(option => ({option, key: searchText(option.text)}));

      function updateItem() {
        const selected = item.selectedOptions[0];
        const chosen = item.value !== '';
        searchPanel.hidden = chosen;
        selection.hidden = !chosen;
        newFields.hidden = item.value !== 'new';
        newName.required = item.value === 'new';
        search.setCustomValidity(chosen ? '' : 'Pilih hasil pencarian atau tekan Barang baru.');
        picked.replaceChildren(...(chosen ? [itemLabel(selected)] : []));
      }

      function choose(value) {
        item.value = value;
        updateItem();
        (value === 'new' ? newName : row.querySelector('[inputmode=decimal]')).focus();
      }

      function renderResults() {
        const query = searchText(search.value);
        const terms = query ? query.split(/\s+/) : [];
        const matching = terms.length ? options.filter(({key}) => terms.every(term => key.includes(term))) : [];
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
        status.textContent = !query ? '' : matching.length
          ? matching.length + ' barang ditemukan.'
          : 'Barang belum ditemukan.';
      }

      function updateExpiry() {
        expiry.disabled = undated.checked;
        expiry.required = !undated.checked;
      }

      item.required = false;
      row.querySelector('[data-receive-fallback]').hidden = true;
      row.querySelector('[data-receive-picker]').hidden = false;
      item.addEventListener('change', updateItem);
      search.addEventListener('input', renderResults);
      search.addEventListener('keydown', (event) => {
        if (event.isComposing || (event.key !== 'Enter' && event.key !== 'ArrowDown')) return;
        event.preventDefault();
        const first = results.querySelector('button');
        if (event.key === 'Enter' && results.children.length === 1) first.click();
        else first?.focus();
      });
      row.querySelector('[data-receive-new]').addEventListener('click', () => choose('new'));
      row.querySelector('[data-receive-change]').addEventListener('click', () => {
        item.value = '';
        search.value = '';
        updateItem();
        renderResults();
        search.focus();
      });
      undated.addEventListener('change', updateExpiry);
      row.querySelector('[data-copy-receive]').addEventListener('click', () => appendRow(row));
      updateItem();
      updateExpiry();
    }

    function wireBulk(row) {
      const item = row.querySelector('[data-bulk-item]');
      const date = row.querySelector('[data-bulk-date]');
      const quantity = row.querySelector('[data-bulk-qty]');
      const warning = row.querySelector('[data-bulk-shortage]');
      const version = row.querySelector('[data-bulk-version]');
      function updateQuantity() {
        const option = date.selectedOptions[0];
        const max = option.dataset.maximum;
        if (max) quantity.max = max;
        else quantity.removeAttribute('max');
        warning.hidden = !quantity.validity.rangeOverflow;
        warning.textContent = max ? 'Tersedia ' + option.dataset.amount + ' untuk tanggal ini.' : '';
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
      item.addEventListener('change', () => updateDates());
      date.addEventListener('change', updateQuantity);
      quantity.addEventListener('input', updateQuantity);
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
          if (['qty]', 'expiry]', 'undated]'].includes(key)) continue;
          const source = Array.from(copy.querySelectorAll('[name]')).find(field => field.name.endsWith('[' + key));
          if (source) input.value = source.value;
        }
        copy.after(row);
      } else {
        rows.appendChild(row);
      }
      wire(row);
      refreshRows();
      const focusTarget = copy && row.querySelector('[data-receive-item]').value ? '[inputmode=decimal]' : receiving ? '[data-item-search]' : '[data-bulk-item]';
      row.querySelector(focusTarget).focus();
    }

    form.querySelector('[data-add-row]').addEventListener('click', () => appendRow());
    Array.from(rows.children).forEach(wire);
    refreshRows();
  }

  for (const undo of document.querySelectorAll('[data-undo-seconds]')) {
    setTimeout(() => { undo.hidden = true; }, Number(undo.dataset.undoSeconds) * 1000);
  }

  for (const photoForm of document.querySelectorAll('[data-photo-upload]')) {
    const photo = photoForm.querySelector('[name=photo]');
    const camera = photoForm.querySelector('[name=camera]');
    const save = photoForm.querySelector('button[type=submit]');
    const status = photoForm.querySelector('[data-photo-status]');
    for (const field of [photo, camera]) {
      field.addEventListener('change', async () => {
        const file = field.files[0];
        if (!file) return;
        const other = field === photo ? camera : photo;
        other.value = '';
        if (file.size <= 2 * 1024 * 1024 || !window.createImageBitmap) return;
        save.disabled = true;
        status.textContent = 'Menyiapkan foto…';
        try {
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
          if (!image) throw new Error('photo encode');
          const transfer = new DataTransfer();
          transfer.items.add(new File([image], 'barang.jpg', {type: 'image/jpeg'}));
          if (field.files[0] !== file) return;
          field.files = transfer.files;
          status.textContent = 'Foto siap disimpan.';
        } catch {
          status.textContent = 'Pilih foto JPG, PNG, atau WebP maksimal 2 MB.';
        } finally {
          save.disabled = false;
        }
      });
    }
  }
})();
