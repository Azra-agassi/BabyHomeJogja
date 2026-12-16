(() => {
  const panel = document.querySelector('[data-practice-panel]');
  if (!panel) return;

  const config = JSON.parse(panel.querySelector('[data-practice-data]').textContent);
  const {steps} = config;
  const compactView = window.matchMedia('(max-width: 1100px)');
  const ids = Object.keys(steps);
  const shade = document.querySelector('.practice-shade');
  const [top, left, right, bottom] = shade.children;
  const instructions = document.getElementById('practice-instructions');
  const collapse = panel.querySelector('[data-practice-collapse]');
  const progress = panel.querySelector('[data-practice-progress]');
  const title = panel.querySelector('[data-practice-title]');
  const description = panel.querySelector('[data-practice-text]');
  const done = panel.querySelector('[data-practice-done]');
  const sample = panel.querySelector('[data-practice-sample]');
  const previous = panel.querySelector('[data-practice-prev]');
  const next = panel.querySelector('[data-practice-next]');
  const end = panel.querySelector('[data-practice-end]');
  const chapters = panel.querySelector('.practice-chapters');
  const tried = new Set();
  let current = config.step;
  let target = null;
  let pending = false;
  let paintFrame = 0;

  function showDone() {
    done.hidden = !tried.has(current) && !steps[current].events.some(event => config.events[event]);
  }

  function paintBox() {
    shade.hidden = true;
    if (!target || instructions.hidden || document.body.classList.contains('nav-open')) return;
    const box = target.getBoundingClientRect();
    const width = document.documentElement.clientWidth;
    const height = window.innerHeight;
    const x1 = Math.max(0, box.left - 6);
    const y1 = Math.max(0, box.top - 6);
    const x2 = Math.min(width, box.right + 6);
    const y2 = Math.min(height, box.bottom + 6);
    if (x1 >= x2 || y1 >= y2 || (compactView.matches && box.top >= panel.getBoundingClientRect().top)) return;
    shade.hidden = false;
    top.style.cssText = 'left:0;right:0;top:0;height:' + y1 + 'px';
    left.style.cssText = 'left:0;top:' + y1 + 'px;width:' + x1 + 'px;height:' + (y2 - y1) + 'px';
    right.style.cssText = 'left:' + x2 + 'px;right:0;top:' + y1 + 'px;height:' + (y2 - y1) + 'px';
    bottom.style.cssText = 'left:0;right:0;top:' + y2 + 'px;bottom:0';
  }

  function visibleTarget(selector) {
    for (const candidate of selector.split(',')) {
      const match = [...document.querySelectorAll(candidate.trim())].find(element => {
        if (element.closest('[hidden]') || !element.getClientRects().length) return false;
        for (let node = element; node; node = node.parentElement) {
          const parent = node.parentElement;
          if (parent?.matches('details:not([open])') && node !== parent.querySelector(':scope > summary')) {
            return false;
          }
        }
        return getComputedStyle(element).visibility === 'visible';
      });
      if (match) return match;
    }
    return null;
  }

  function openPracticeStock() {
    if (!['take', 'undo'].includes(current) || config.page !== 'out' || config.mode !== 'easy') return;
    const item = document.getElementById('barang-1');
    if (!item) return;
    const search = document.getElementById('find-stock');
    if (item.closest('[hidden]') && search) {
      search.value = 'LAT-SUSU';
      search.dispatchEvent(new Event('input', {bubbles: true}));
    }
    item.open = true;
  }

  function selectTarget(scroll) {
    if (target) target.classList.remove('practice-target');
    target = instructions.hidden ? null : visibleTarget(steps[current].target);
    if (target) {
      target.classList.add('practice-target');
      if (scroll) {
        const box = target.getBoundingClientRect();
        const panelBox = panel.getBoundingClientRect();
        if (box.top < 100 || box.bottom > window.innerHeight - 100 ||
            (compactView.matches && box.bottom + 15 > panelBox.top)) {
          const viewingBottom = compactView.matches ? panelBox.top : window.innerHeight;
          window.scrollBy(0, box.top - Math.max(92, (viewingBottom - box.height) * .36));
        }
      }
    }
    paintBox();
  }

  function moveLink(link, id) {
    link.hidden = !id;
    link.href = config.url + (id || current);
    link.dataset.practiceNav = id || '';
  }

  function render(scroll) {
    const step = steps[current];
    const index = ids.indexOf(current);
    progress.textContent = step.chapter + ' · ' + step.number + '/' + ids.length;
    title.textContent = step.title;
    description.textContent = step.text;
    sample.hidden = current !== 'photo';
    showDone();
    moveLink(previous, ids[index - 1]);
    moveLink(next, ids[index + 1]);
    end.textContent = ids[index + 1] ? 'Keluar latihan' : 'Selesai';
    end.classList.toggle('btn-primary', !ids[index + 1]);
    end.classList.toggle('btn-ghost', Boolean(ids[index + 1]));
    for (const link of chapters.querySelectorAll('a')) {
      if (link.dataset.practiceChapter === step.chapter) link.setAttribute('aria-current', 'step');
      else link.removeAttribute('aria-current');
    }
    openPracticeStock();
    selectTarget(scroll);
  }

  panel.addEventListener('click', async event => {
    const link = event.target.closest('[data-practice-nav]');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const id = link.dataset.practiceNav;
    if (!id || !steps[id]) return;
    // Keep unsaved form fields when moving between instructions on the current page.
    if (steps[id].page !== config.page || steps[id].mode !== config.mode ||
        steps[current].page !== config.page || steps[current].mode !== config.mode) return;
    event.preventDefault();
    if (pending) return;
    pending = true;
    try {
      const form = new URLSearchParams({csrf: config.csrf, step: id});
      const response = await fetch(config.stepAction, {method: 'POST', body: form});
      if (!response.ok) throw new Error('Gagal membuka langkah');
      const result = await response.json();
      config.events = result.events;
      current = id;
      chapters.open = false;
      render(true);
    } catch {
      location.assign(link.href);
    } finally {
      pending = false;
    }
  });

  collapse.addEventListener('click', () => {
    instructions.hidden = !instructions.hidden;
    collapse.setAttribute('aria-expanded', String(!instructions.hidden));
    collapse.textContent = instructions.hidden ? 'Buka petunjuk' : 'Ringkas';
    selectTarget(!instructions.hidden);
  });

  function noteInteraction(event) {
    const selector = steps[current].observe;
    if (selector && event.target.closest(selector)) {
      tried.add(current);
      showDone();
    }
  }

  document.addEventListener('change', event => {
    noteInteraction(event);
    // The enhanced item picker updates its underlying select without a native change.
    if (current === 'pick' && document.querySelector('[data-receive-item]')?.value) {
      tried.add('pick');
      showDone();
    }
  });
  document.addEventListener('click', event => {
    if (event.target.closest('button, summary, a')) noteInteraction(event);
  });
  const syncPanelSpace = () => {
    document.body.style.setProperty('--practice-panel-space', compactView.matches ? panel.offsetHeight + 24 + 'px' : '0px');
  };
  new ResizeObserver(syncPanelSpace).observe(panel);

  const content = document.querySelector('.content');
  if (content) {
    new MutationObserver(() => {
      if (current === 'pick' && document.querySelector('[data-receive-item]')?.value) tried.add('pick');
      if (current === 'photo' && document.querySelector('[data-photo-state="ready"]')) tried.add('photo');
      showDone();
      // The outline changes class only, which is intentionally excluded from this observer.
      selectTarget(false);
    }).observe(content, {subtree: true, childList: true, attributes: true, attributeFilter: ['hidden', 'open', 'value']});
  }
  for (const event of ['scroll', 'resize']) {
    window.addEventListener(event, () => {
      cancelAnimationFrame(paintFrame);
      paintFrame = requestAnimationFrame(paintBox);
    }, {passive: true});
  }
  syncPanelSpace();
  render(true);
})();
