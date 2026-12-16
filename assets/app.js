(() => {
  const menu = document.querySelector('[data-menu-toggle]');
  const sidebar = document.getElementById('sidebar');
  if (menu && sidebar) {
    const setMenu = (open) => {
      document.body.classList.toggle('nav-open', open);
      menu.setAttribute('aria-expanded', String(open));
      menu.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    };
    menu.addEventListener('click', () => setMenu(!document.body.classList.contains('nav-open')));
    document.addEventListener('click', (event) => {
      if (document.body.classList.contains('nav-open') && !sidebar.contains(event.target) && !menu.contains(event.target)) {
        setMenu(false);
      }
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && document.body.classList.contains('nav-open')) {
        setMenu(false);
        menu.focus();
      }
    });
  }

  for (const toggle of document.querySelectorAll('[data-password-toggle]')) {
    const password = document.getElementById(toggle.getAttribute('aria-controls'));
    if (!password) continue;
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
      const show = password.type === 'password';
      password.type = show ? 'text' : 'password';
      toggle.textContent = show ? 'Sembunyikan' : 'Lihat';
      toggle.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Lihat kata sandi');
    });
  }

  document.querySelectorAll('form[data-once], form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
        return;
      }
      if (!form.hasAttribute('data-once') || event.defaultPrevented) return;
      const btn = form.querySelector('button[type=submit]');
      if (btn) {
        btn.disabled = true;
        setTimeout(() => { btn.disabled = false; }, 4000);
      }
    });
  });

  const soon = document.querySelector('[data-stat=hampir]');
  const expired = document.querySelector('[data-stat=lewat]');
  if (soon && expired) {
    const rows = [...document.querySelectorAll('tr[data-bucket]')];
    const chips = document.querySelectorAll('[data-filter]');
    const show = (filter) => {
      rows.forEach(row => { row.hidden = filter !== 'all' && row.dataset.bucket !== filter; });
      chips.forEach(chip => chip.classList.toggle('active', chip.dataset.filter === filter));
    };
    soon.textContent = rows.filter(row => row.dataset.bucket === 'hampir').length;
    expired.textContent = rows.filter(row => row.dataset.bucket === 'lewat').length;
    chips.forEach(chip => chip.addEventListener('click', () => show(chip.dataset.filter)));
    show('hampir');
  }
  const accessForm = document.querySelector('[data-access-form]');
  if (accessForm) {
    const presets = JSON.parse(accessForm.dataset.templates);
    const dependencies = JSON.parse(accessForm.dataset.dependencies);
    const template = accessForm.querySelector('[data-access-template]');
    const feedback = accessForm.querySelector('[data-access-feedback]');
    const role = accessForm.elements.namedItem('role');
    const boxes = new Map([...accessForm.querySelectorAll('[name="permissions[]"]')].map(box => [box.value, box]));
    const options = accessForm.querySelectorAll('[data-access-options]');

    function showRole() {
      options.forEach(element => { element.hidden = role.value === 'admin'; });
    }

    function syncTemplate() {
      const selected = [...boxes].filter(([, box]) => box.checked).map(([key]) => key);
      template.value = Object.keys(presets).find(name =>
        presets[name].length === selected.length && selected.every(key => presets[name].includes(key))
      ) || '';
    }

    template.addEventListener('change', () => {
      if (!template.value) return;
      boxes.forEach((box, key) => { box.checked = presets[template.value].includes(key); });
      feedback.textContent = '';
    });
    accessForm.addEventListener('change', event => {
      if (event.target === role) showRole();
      if (event.target.name !== 'permissions[]') return;
      const turnedOff = [];
      if (event.target.checked) {
        for (const key of dependencies[event.target.value] || []) boxes.get(key).checked = true;
      } else {
        for (const [key, required] of Object.entries(dependencies)) {
          const box = boxes.get(key);
          if (box.checked && required.some(dep => !boxes.get(dep).checked)) {
            box.checked = false;
            turnedOff.push(box.closest('label').textContent.trim());
          }
        }
      }
      feedback.textContent = turnedOff.length ? 'Izin yang ikut dinonaktifkan adalah ' + turnedOff.join(', ') + '.' : '';
      syncTemplate();
    });
    accessForm.addEventListener('reset', () => setTimeout(() => {
      feedback.textContent = '';
      showRole();
      syncTemplate();
    }));
    showRole();
    syncTemplate();
  }
})();
