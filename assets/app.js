(() => {
  // Tutup sidebar di mobile setelah pindah halaman / klik area luar
  document.addEventListener('click', (e) => {
    if (!document.body.classList.contains('nav-open')) return;
    const sidebar = document.getElementById('sidebar');
    if (sidebar && !sidebar.contains(e.target) && !e.target.closest('.icon-btn')) {
      document.body.classList.remove('nav-open');
    }
  });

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

  const search = document.querySelector('[data-find-item]');
  if (search) {
    const select = search.nextElementSibling;
    const options = Array.from(select.options);
    search.hidden = false;
    search.addEventListener('input', () => {
      const query = search.value.trim().toLocaleLowerCase('id');
      const selected = select.value;
      const matches = options.filter(option => !option.value || option.text.toLocaleLowerCase('id').includes(query));
      select.replaceChildren(...matches);
      select.value = matches.some(option => option.value === selected) ? selected : '';
    });
  }
})();
