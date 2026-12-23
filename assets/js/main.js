(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const works = Array.isArray(window.SP_WORKS) ? window.SP_WORKS : [];

  /* ---------- Мобильное меню ---------- */
  const header = $('#siteHeader');
  const nav = $('#nav');
  const toggle = $('.nav-toggle');
  toggle?.addEventListener('click', () => {
    const open = nav.classList.toggle('is-open');
    toggle.setAttribute('aria-expanded', String(open));
  });
  nav?.addEventListener('click', (e) => {
    if (e.target.closest('a')) {
      nav.classList.remove('is-open');
      toggle?.setAttribute('aria-expanded', 'false');
    }
  });

  /* ---------- Колесо работ ---------- */
  const wheel = $('#wheel');
  let settleTimer;
  const openWheel = () => {
    wheel.classList.add('is-open');
    clearTimeout(settleTimer);
    settleTimer = setTimeout(() => wheel.classList.add('is-settled'), reduceMotion ? 0 : 1900);
  };
  const closeWheel = () => wheel.classList.remove('is-open', 'is-settled');
  if (wheel) {
    if (reduceMotion) wheel.classList.add('is-open', 'is-settled');
    else requestAnimationFrame(() => requestAnimationFrame(openWheel));
    $('#folder')?.addEventListener('click', () => {
      wheel.classList.contains('is-open') ? closeWheel() : openWheel();
    });
  }

  /* ---------- Тема шапки, активный пункт, вращение колеса ---------- */
  const screens = $$('[data-screen]');
  const links = $$('[data-nav]');
  let ticking = false;

  function update() {
    ticking = false;
    const y = window.scrollY + 48;
    let cur = screens[0];
    screens.forEach((s) => { if (s.offsetTop <= y) cur = s; });
    // Низкий подвал не достигает верха экрана: в конце страницы считаем текущим последний экран
    if (window.scrollY + innerHeight >= document.documentElement.scrollHeight - 4) {
      cur = screens[screens.length - 1];
    }
    header.dataset.theme = cur.dataset.theme;
    links.forEach((a) => {
      if (a.dataset.nav === cur.dataset.screen) a.setAttribute('aria-current', 'true');
      else a.removeAttribute('aria-current');
    });
    if (wheel && !reduceMotion) {
      const p = Math.min(window.scrollY / innerHeight, 1);
      wheel.style.setProperty('--spin', (p * 16).toFixed(2) + 'deg');
    }
  }
  addEventListener('scroll', () => {
    if (!ticking) { ticking = true; requestAnimationFrame(update); }
  }, { passive: true });
  addEventListener('resize', update);
  update();

  /* ---------- Лайки, сохранение, ссылка ---------- */
  const toast = $('#toast');
  let toastTimer;
  const say = (msg) => {
    toast.textContent = msg;
    toast.classList.add('is-on');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('is-on'), 2000);
  };
  $$('.ic[aria-pressed]').forEach((b) => b.addEventListener('click', () => {
    b.setAttribute('aria-pressed', String(b.getAttribute('aria-pressed') !== 'true'));
  }));
  $$('[data-share]').forEach((b) => b.addEventListener('click', async () => {
    const link = location.href.split('#')[0] + '#work-' + (Number(b.dataset.share) + 1);
    try { await navigator.clipboard.writeText(link); say('Ссылка скопирована'); }
    catch { say(link); }
  }));

  /* ---------- Окно работы ---------- */
  const sheet = $('#sheet');
  if (!sheet || !works.length) return;

  const panel = $('.sheet__panel', sheet);
  const el = {
    count: $('#sheet-count'), cat: $('#sheet-cat'), title: $('#sheet-title'),
    client: $('#sheet-client'), desc: $('#sheet-desc'), hero: $('#sheet-hero'),
    more: $('#sheet-more'), strip: $('#sheet-strip'), ask: $('#sheet-ask'), body: $('#sheet-body'),
  };
  let cur = -1, lastFocus = null, hideTimer, viewer = null;

  // Лента миниатюр
  works.forEach((w, i) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'thumb';
    b.setAttribute('aria-label', w.title);
    if (w.images[0]) {
      const im = new Image();
      im.src = w.images[0]; im.alt = ''; im.loading = 'lazy';
      b.append(im);
    } else {
      b.textContent = String(i + 1).padStart(2, '0');
    }
    b.addEventListener('click', () => show(i));
    el.strip.append(b);
  });

  function stopViewer() {
    if (viewer) { viewer.destroy(); viewer = null; }
  }

  // Главная область окна: 3D-модель или широкое изображение
  function renderHero(w) {
    stopViewer();
    el.hero.replaceChildren();
    el.hero.classList.toggle('is-3d', !!(w.model && window.SPViewer));
    if (w.model && window.SPViewer) {
      viewer = window.SPViewer.mount(el.hero, w.model);
      return;
    }
    if (w.images[0]) {
      const im = new Image();
      im.src = w.images[0]; im.alt = w.title;
      el.hero.append(im);
    } else {
      const ph = document.createElement('div');
      ph.className = 'ph ph--big';
      ph.textContent = 'Фото работы';
      el.hero.append(ph);
    }
  }

  function show(i) {
    cur = (i + works.length) % works.length;
    const w = works[cur];
    el.count.textContent = `${cur + 1} / ${works.length}`;
    el.cat.textContent = w.category;
    el.title.textContent = w.title;
    el.client.textContent = w.client || ''; el.client.hidden = !w.client;
    el.desc.textContent = w.desc || '';     el.desc.hidden = !w.desc;

    renderHero(w);

    // Остальные изображения под описанием
    const rest = (w.model || !w.images[0]) ? w.images : w.images.slice(1);
    el.more.replaceChildren();
    rest.forEach((src) => {
      const im = new Image();
      im.src = src; im.alt = w.title; im.loading = 'lazy';
      el.more.append(im);
    });
    el.more.hidden = !rest.length;
    el.body.scrollTop = 0;

    const thumbs = $$('.thumb', el.strip);
    thumbs.forEach((t, k) => {
      if (k === cur) t.setAttribute('aria-current', 'true');
      else t.removeAttribute('aria-current');
    });
    thumbs[cur]?.scrollIntoView({ inline: 'center', block: 'nearest', behavior: reduceMotion ? 'auto' : 'smooth' });
    history.replaceState(null, '', '#work-' + (cur + 1));
  }

  function open(i) {
    lastFocus = document.activeElement;
    clearTimeout(hideTimer);
    sheet.hidden = false;
    show(i);
    void sheet.offsetHeight;
    sheet.classList.add('is-open');
    document.documentElement.classList.add('is-locked');
    $('#sheet-close').focus({ preventScroll: true });
  }

  function close() {
    sheet.classList.remove('is-open');
    document.documentElement.classList.remove('is-locked');
    history.replaceState(null, '', location.pathname + location.search + '#works');
    hideTimer = setTimeout(() => { sheet.hidden = true; stopViewer(); }, reduceMotion ? 0 : 400);
    lastFocus?.focus?.({ preventScroll: true });
    cur = -1;
  }

  $$('[data-open]').forEach((b) => b.addEventListener('click', () => open(Number(b.dataset.open))));
  $$('[data-close]', sheet).forEach((b) => b.addEventListener('click', close));
  $('#sheet-prev').addEventListener('click', () => show(cur - 1));
  $('#sheet-next').addEventListener('click', () => show(cur + 1));
  el.ask.addEventListener('click', () => {
    try { sessionStorage.setItem('sp_work', String(works[cur]?.id || '')); } catch (e) { /* не критично */ }
    close(); // дальше ссылка сама прокрутит к контактам
  });

  document.addEventListener('keydown', (e) => {
    if (cur < 0) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowRight') show(cur + 1);
    else if (e.key === 'ArrowLeft') show(cur - 1);
    else if (e.key === 'Tab') {
      const f = $$('button, a[href]', panel).filter((x) => !x.hidden && x.offsetParent !== null);
      if (!f.length) return;
      const first = f[0], last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });

  // Прямая ссылка на работу: сайт/#work-3
  const m = location.hash.match(/^#work-(\d+)$/);
  if (m && works[Number(m[1]) - 1]) open(Number(m[1]) - 1);
})();