(() => {
  'use strict';
  const S = window.SP_CHAT;
  const $ = (s, r = document) => r.querySelector(s);
  const box = $('#chat');
  if (!S || !box) return;

  const btn = $('#chat-btn'), badge = $('#chat-badge'), logout = $('#chat-logout');
  const auth = $('#chat-auth'), talk = $('#chat-talk'), order = $('#chat-order');
  const list = $('#chat-list'), empty = $('#chat-empty'), send = $('#chat-send'), filesBox = $('#chat-files');
  const tabs = [...box.querySelectorAll('[data-tab]')];
  let tab = 'talk', lastId = 0, timer = 0, loading = null, register = true;

  /* ---------- Запросы ---------- */
  async function api(file, form) {
    let res, data;
    try {
      if (form) form.set('csrf', S.csrf);
      res = await fetch(S.api + file, form ? { method: 'POST', body: form } : { cache: 'no-store' });
      data = await res.json();
    } catch {
      throw new Error('Нет связи с сервером. Попробуйте ещё раз.');
    }
    if (data.ok) return data;
    if (data.csrf) { // сессия сменилась: повторяем один раз с новым токеном
      const retry = S.csrf !== data.csrf;
      S.csrf = data.csrf;
      if (retry && form) return api(file, form);
    }
    if (res.status === 401 && S.client !== null) setClient(null);
    throw new Error(data.error || 'Что-то пошло не так');
  }

  function showError(root, msg) {
    const p = $('.chat__error', root);
    p.textContent = msg || '';
    p.hidden = !msg;
    if (msg) p.scrollIntoView({ block: 'nearest' });
  }

  // Отправка формы: блокируем кнопку, показываем ошибку рядом с ней
  async function submit(form, root, file, data) {
    const b = $('[type="submit"]', form);
    if (b.disabled) return null;
    b.disabled = true;
    showError(root, '');
    try { return await api(file, data); }
    catch (e) { showError(root, e.message); return null; }
    finally { b.disabled = false; }
  }

  /* ---------- Окно и вкладки ---------- */
  const isOpen = () => !box.hidden;

  function render() {
    const signed = S.client !== null;
    auth.hidden = signed;
    talk.hidden = !signed || tab !== 'talk';
    order.hidden = !signed || tab !== 'order';
    logout.hidden = !signed;
    tabs.forEach((t) => t.setAttribute('aria-pressed', String(t.dataset.tab === tab)));
  }

  function setClient(name) {
    S.client = name;
    lastId = 0;
    list.querySelectorAll('.msg').forEach((m) => m.remove());
    empty.hidden = false;
    setBadge(0);
    render();
    schedule();
  }

  function open(to) {
    if (to) tab = to;
    box.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
    render();
    refresh().then(() => { list.scrollTop = list.scrollHeight; });
    const target = S.client === null ? auth.querySelector('label:not([hidden]) input') : tab === 'talk' ? send.elements.body : order.elements.title;
    if (matchMedia('(hover: hover)').matches) target?.focus({ preventScroll: true });
  }

  function close() {
    box.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
    btn.focus({ preventScroll: true });
    schedule();
  }

  btn.addEventListener('click', () => (isOpen() ? close() : open()));
  $('#chat-close').addEventListener('click', close);
  tabs.forEach((t) => t.addEventListener('click', () => open(t.dataset.tab)));
  box.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); close(); } });

  /* ---------- Вход и регистрация ---------- */
  function setAuthMode(isRegister) {
    register = isRegister;
    auth.querySelectorAll('[data-reg]').forEach((l) => {
      l.hidden = !register;
      $('input', l).disabled = !register;
    });
    $('#auth-title').textContent = register ? 'Регистрация' : 'Вход';
    $('#auth-submit').textContent = register ? 'Зарегистрироваться' : 'Войти';
    $('#auth-switch').textContent = register ? 'Уже есть аккаунт? Войти' : 'Нет аккаунта? Зарегистрироваться';
    auth.elements.password.autocomplete = register ? 'new-password' : 'current-password';
    showError(auth, '');
  }
  $('#auth-switch').addEventListener('click', () => setAuthMode(!register));

  auth.addEventListener('submit', async (e) => {
    e.preventDefault();
    const data = new FormData(auth);
    data.set('action', register ? 'register' : 'login');
    const r = await submit(auth, auth, 'auth.php', data);
    if (!r) return;
    auth.reset();
    try { localStorage.setItem('sp_known', '1'); } catch { /* не критично */ }
    setClient(r.client);
    open();
  });

  logout.addEventListener('click', async () => {
    const data = new FormData();
    data.set('action', 'logout');
    try { await api('auth.php', data); } catch { return; }
    setAuthMode(false);
    setClient(null);
  });

  /* ---------- Переписка ---------- */
  function bubble(m) {
    const d = document.createElement('div');
    d.className = 'msg' + (m.mine ? ' msg--mine' : '');
    if (m.work) {
      const w = document.createElement('p');
      w.className = 'msg__work';
      w.textContent = 'Работа: ' + m.work;
      d.append(w);
    }
    if (m.file) {
      const a = document.createElement('a');
      a.href = m.file.url; a.target = '_blank'; a.rel = 'noopener';
      a.className = m.file.image ? 'msg__img' : 'msg__file';
      if (m.file.image) {
        const im = new Image();
        im.src = m.file.url; im.alt = m.file.name;
        im.addEventListener('load', () => { list.scrollTop = list.scrollHeight; }, { once: true });
        a.append(im);
      } else a.textContent = m.file.name;
      d.append(a);
    }
    if (m.body) {
      const p = document.createElement('p');
      p.textContent = m.body;
      d.append(p);
    }
    const t = document.createElement('time');
    t.textContent = m.time;
    d.append(t);
    return d;
  }

  function setBadge(n) {
    badge.textContent = n > 9 ? '9+' : String(n);
    badge.hidden = !n;
  }

  async function load() {
    if (S.client === null) return;
    if (!isOpen()) {
      setBadge((await api('chat.php?count=1')).unread);
      return;
    }
    const { messages } = await api('chat.php?after=' + lastId);
    setBadge(0);
    if (!messages.length || S.client === null) return;
    const atEnd = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
    messages.forEach((m) => { if (m.id > lastId) { list.append(bubble(m)); lastId = m.id; } });
    empty.hidden = true;
    if (atEnd || messages.some((m) => m.mine)) list.scrollTop = list.scrollHeight;
  }

  // Запросы не накладываются друг на друга, иначе сообщения задвоятся
  function refresh() {
    clearTimeout(timer);
    loading = (loading || Promise.resolve()).then(load).catch(() => {}).then(schedule);
    return loading;
  }
  function schedule() {
    clearTimeout(timer);
    if (S.client !== null && !document.hidden) timer = setTimeout(refresh, isOpen() ? 4000 : 20000);
  }
  document.addEventListener('visibilitychange', () => (document.hidden ? clearTimeout(timer) : refresh()));

  const names = (input) => [...input.files].map((f) => f.name).join(', ');
  const tooMany = (input) => input.files.length > S.maxFiles;

  const area = send.elements.body, clip = send.elements['files[]'];
  const grow = () => { area.style.height = 'auto'; area.style.height = Math.min(area.scrollHeight, 120) + 'px'; };
  area.addEventListener('input', grow);
  area.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send.requestSubmit(); }
  });
  clip.addEventListener('change', () => {
    filesBox.textContent = names(clip);
    filesBox.hidden = !clip.files.length;
    showError(talk, tooMany(clip) ? `Можно прикрепить не больше ${S.maxFiles} файлов` : '');
  });
  send.addEventListener('submit', async (e) => {
    e.preventDefault();
    if ((!area.value.trim() && !clip.files.length) || tooMany(clip)) return;
    if (!await submit(send, talk, 'chat.php', new FormData(send))) return;
    send.reset(); grow();
    filesBox.hidden = true;
    refresh();
  });

  /* ---------- Заявка ---------- */
  const workLine = $('#order-work');
  function setWork(id) {
    const w = (window.SP_WORKS || []).find((x) => x.id && String(x.id) === String(id));
    order.elements.work_id.value = w ? w.id : '';
    $('span', workLine).textContent = w ? 'Как в работе: ' + w.title : '';
    workLine.hidden = !w;
  }
  $('button', workLine).addEventListener('click', () => setWork(''));

  const orderClip = order.elements['files[]'], orderNote = $('#order-files'), noteText = orderNote.textContent;
  orderClip.addEventListener('change', () => {
    orderNote.textContent = names(orderClip) || noteText;
    showError(order, tooMany(orderClip) ? `Можно прикрепить не больше ${S.maxFiles} файлов` : '');
  });
  order.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (tooMany(orderClip)) return;
    if (!await submit(order, order, 'order.php', new FormData(order))) return;
    order.reset(); setWork('');
    orderNote.textContent = noteText;
    open('talk'); // копия заявки уже в переписке
  });

  /* ---------- Кнопки сайта: data-chat="talk" или data-chat="order" ---------- */
  document.addEventListener('click', (e) => {
    const link = e.target.closest('[data-chat], #sheet-ask');
    if (!link) return;
    e.preventDefault();
    if (link.id === 'sheet-ask') { // «Хочу такую»: main.js уже запомнил работу и закрыл окно
      let id = '';
      try { id = sessionStorage.getItem('sp_work') || ''; } catch { /* не критично */ }
      setWork(id);
    }
    open(link.dataset.chat || 'order');
  });

  let known = false;
  try { known = !!localStorage.getItem('sp_known'); } catch { /* не критично */ }
  setAuthMode(!known);
  render();
  refresh();
})();