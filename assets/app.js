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

  // Tombol kirim ganda dicegah saat submit
  document.querySelectorAll('form[data-once]').forEach((form) => {
    form.addEventListener('submit', () => {
      const btn = form.querySelector('button[type=submit]');
      if (btn) {
        btn.disabled = true;
        setTimeout(() => { btn.disabled = false; }, 4000);
      }
    });
  });
})();
