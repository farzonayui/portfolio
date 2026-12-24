<?php
// Диалоги с заказчиками.
declare(strict_types=1);
require_once __DIR__ . '/panel.php';

$chatId = (int)($_GET['chat'] ?? 0);

$chat = null;
if ($chatId) {
    $st = db()->prepare('SELECT ch.id, c.name, c.contact, c.email FROM chats ch JOIN clients c ON c.id = ch.client_id WHERE ch.id = ?');
    $st->execute([$chatId]);
    $chat = $st->fetch() ?: null;
}

/* ---------- Запросы от скрипта этой страницы ---------- */
if (isset($_GET['ajax'])) {
    json_mode();
    if (!$chat) json_fail('Диалог не найден', 404);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_post();
        session_write_close();
        $body  = post_str('body', 3000);
        $files = uploaded_files('files');
        if ($body === '' && !$files) json_fail('Напишите сообщение или прикрепите файл');
        $saved = save_private_files($files);
        if (!$saved) add_message($chatId, 'admin', $body);
        foreach ($saved as $i => $file) add_message($chatId, 'admin', $i === 0 ? $body : '', $file);
        json_out(['ok' => true]);
    }
    session_write_close();
    json_out(['ok' => true, 'messages' => read_messages($chatId, (int)($_GET['after'] ?? 0), 'admin')]);
}

/* ---------- Список диалогов: только те, где есть сообщения ---------- */
$chats = db()->query(
    "SELECT ch.id, c.name, ch.last_message_at,
            (SELECT COUNT(*) FROM messages m WHERE m.chat_id = ch.id AND m.sender = 'client' AND m.is_read = 0) AS unread,
            (SELECT COALESCE(NULLIF(m.body, ''), m.file_name) FROM messages m WHERE m.chat_id = ch.id ORDER BY m.id DESC LIMIT 1) AS last_text
       FROM chats ch JOIN clients c ON c.id = ch.client_id
      WHERE ch.last_message_at IS NOT NULL
      ORDER BY ch.last_message_at DESC, ch.id DESC"
)->fetchAll();

panel_head('Диалоги', 'chats.php');
?>
<div class="panel talks">
  <nav class="talks__list" aria-label="Диалоги">
    <?php foreach ($chats as $c): $open = (int)$c['id'] === $chatId; ?>
      <a class="talk<?= $open ? ' active' : '' ?>" href="chats.php?chat=<?= (int)$c['id'] ?>">
        <span class="talk__name"><?= e($c['name']) ?>
          <?php if ($c['unread'] && !$open): ?><span class="count"><?= (int)$c['unread'] ?></span><?php endif; ?>
        </span>
        <span class="talk__last muted"><?= e(mb_substr((string)$c['last_text'], 0, 80)) ?></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$chats): ?><p class="empty">Сообщений пока нет.</p><?php endif; ?>
  </nav>

  <section class="room">
    <?php if ($chat): ?>
      <div class="room__head">
        <strong><?= e($chat['name']) ?></strong>
        <div class="muted"><?= e($chat['contact']) ?><?= $chat['email'] ? ' · ' . e($chat['email']) : '' ?></div>
      </div>
      <div class="room__list" id="list" aria-live="polite"></div>
      <p class="error room__error" id="error" role="alert" hidden></p>
      <form class="room__send" id="send">
        <textarea name="body" rows="2" maxlength="3000" placeholder="Ответ заказчику" aria-label="Ответ заказчику"></textarea>
        <input type="file" name="files[]" multiple accept=".<?= e(implode(',.', FILE_TYPES)) ?>" aria-label="Прикрепить файлы">
        <button class="btn" type="submit">Отправить</button>
      </form>
    <?php else: ?>
      <p class="empty">Выберите диалог слева.</p>
    <?php endif; ?>
  </section>
</div>

<?php if ($chat): ?>
<script>
(() => {
  const url = 'chats.php?ajax=1&chat=<?= $chatId ?>';
  let csrf = <?= json_encode(csrf_token()) ?>;
  const list = document.getElementById('list'), form = document.getElementById('send'), error = document.getElementById('error');
  const el = (tag, text, cls) => { const n = document.createElement(tag); if (text) n.textContent = text; if (cls) n.className = cls; return n; };
  const showError = (msg) => { error.textContent = msg; error.hidden = !msg; };
  let last = 0, timer, queue = Promise.resolve();

  function add(m) {
    const d = el('div', '', 'msg' + (m.mine ? ' mine' : ''));
    if (m.work) d.append(el('p', 'Работа: ' + m.work));
    if (m.file) {
      const a = el('a', m.file.image ? '' : m.file.name);
      a.href = m.file.url; a.target = '_blank'; a.rel = 'noopener';
      if (m.file.image) {
        const im = new Image();
        im.src = m.file.url; im.alt = m.file.name;
        im.onload = () => { list.scrollTop = list.scrollHeight; };
        a.append(im);
      }
      d.append(a);
    }
    if (m.body) d.append(el('p', m.body));
    d.append(el('time', m.time));
    list.append(d);
    last = m.id;
  }
  async function load() {
    const r = await (await fetch(url + '&after=' + last, { cache: 'no-store' })).json();
    if (!r.ok) throw new Error(r.error);
    const atEnd = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
    r.messages.forEach(add);
    if (r.messages.length && (atEnd || r.messages.some((m) => m.mine))) list.scrollTop = list.scrollHeight;
  }
  function refresh() {
    clearTimeout(timer);
    queue = queue.then(load).catch(() => {}).then(() => { clearTimeout(timer); timer = setTimeout(refresh, 4000); });
  }
  async function post(retry = true) {
    const data = new FormData(form);
    data.set('csrf', csrf);
    const r = await (await fetch(url, { method: 'POST', body: data })).json();
    if (r.csrf && retry) { csrf = r.csrf; return post(false); }
    return r;
  }
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const b = form.querySelector('button');
    if (b.disabled) return;
    b.disabled = true; showError('');
    try {
      const r = await post();
      if (r.ok) { form.reset(); refresh(); } else showError(r.error);
    } catch { showError('Сообщение не отправлено. Проверьте связь и вход в панель.'); }
    b.disabled = false;
  });
  form.elements.body.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
  });
  refresh();
})();
</script>
<?php endif; ?>
<?php panel_foot();