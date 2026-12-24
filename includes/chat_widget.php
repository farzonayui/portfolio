<?php
// Кнопка «Чат» и окно с перепиской и заявкой. Подключается в footer.php.
require_once __DIR__ . '/chat_lib.php';
$clientName = client_id() ? (string)($_SESSION['client_name'] ?? '') : null;
$accept     = '.' . implode(',.', FILE_TYPES);
?>
<button class="chat-btn" type="button" id="chat-btn" aria-expanded="false" aria-controls="chat">
  <?= ico('<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>') ?>
  <span>Чат</span>
  <b class="chat-btn__badge" id="chat-badge" hidden></b>
</button>

<section class="chat" id="chat" role="dialog" aria-label="Чат с дизайнером" hidden>
  <header class="chat__head">
    <div class="chat__tabs" id="chat-tabs">
      <button type="button" data-tab="talk" aria-pressed="true">Чат</button>
      <button type="button" data-tab="order" aria-pressed="false">Заявка</button>
    </div>
    <button class="chat__out" type="button" id="chat-logout" hidden>Выйти</button>
    <button class="chat__close" type="button" id="chat-close" aria-label="Закрыть чат"><?= ico('<path d="M6 6l12 12M18 6L6 18"/>') ?></button>
  </header>

  <!-- Вход и регистрация -->
  <form class="chat__form" id="chat-auth" hidden>
    <h2 id="auth-title">Регистрация</h2>
    <p class="chat__note">Чтобы переписка и заявки сохранились за вами.</p>
    <label data-reg>Имя<input name="name" maxlength="100" autocomplete="name" required></label>
    <label data-reg>Телефон или Telegram<input name="contact" maxlength="160" autocomplete="tel" required></label>
    <label>Почта<input name="email" type="email" maxlength="190" autocomplete="email" required></label>
    <label>Пароль<input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
    <p class="chat__error" role="alert" hidden></p>
    <button class="chat__submit" type="submit" id="auth-submit">Зарегистрироваться</button>
    <button class="chat__link" type="button" id="auth-switch">Уже есть аккаунт? Войти</button>
  </form>

  <!-- Переписка -->
  <div class="chat__talk" id="chat-talk" hidden>
    <div class="chat__list" id="chat-list" aria-live="polite">
      <p class="chat__empty" id="chat-empty">Напишите дизайнеру или отправьте заявку.</p>
    </div>
    <p class="chat__error" role="alert" hidden></p>
    <div class="chat__files" id="chat-files" hidden></div>
    <form class="chat__send" id="chat-send">
      <label class="chat__clip" title="Прикрепить файл">
        <?= ico('<path d="M20 11l-8.5 8.5a5 5 0 0 1-7-7L13 4a3.4 3.4 0 0 1 5 5l-8.5 8.5a1.7 1.7 0 0 1-2.5-2.5L14.5 7.5"/>') ?>
        <input type="file" name="files[]" multiple accept="<?= e($accept) ?>" aria-label="Прикрепить файл">
      </label>
      <textarea name="body" rows="1" maxlength="3000" placeholder="Сообщение" aria-label="Сообщение"></textarea>
      <button type="submit" aria-label="Отправить"><?= ico('<path d="M5 12h14M13 6l6 6-6 6"/>') ?></button>
    </form>
  </div>

  <!-- Заявка -->
  <form class="chat__form" id="chat-order" hidden>
    <h2>Заявка</h2>
    <p class="chat__work" id="order-work" hidden><span></span><button type="button" aria-label="Убрать работу">×</button></p>
    <input type="hidden" name="work_id" value="">
    <fieldset class="chat__kinds">
      <legend>Тип работы</legend>
      <?php foreach (ORDER_KINDS as $value => $label): ?>
        <label><input type="radio" name="kind" value="<?= e($value) ?>" required><span><?= e($label) ?></span></label>
      <?php endforeach; ?>
    </fieldset>
    <label>Что нужно сделать<input name="title" maxlength="160" placeholder="Этикетка для йогурта" required></label>
    <div class="chat__row">
      <label>Срок<input name="deadline" type="date" min="<?= date('Y-m-d') ?>"></label>
      <label>Бюджет<input name="budget" maxlength="60" placeholder="Сумма или «обсудим»"></label>
    </div>
    <label>Подробности<textarea name="brief" rows="3" maxlength="3000" placeholder="Размеры, тираж, цвета, ссылки на примеры"></textarea></label>
    <label class="chat__drop">
      <input type="file" name="files[]" multiple accept="<?= e($accept) ?>">
      <span id="order-files">Прикрепить файлы: до <?= MAX_FILES ?> штук, каждый до <?= max_file_mb() ?> МБ</span>
    </label>
    <p class="chat__error" role="alert" hidden></p>
    <button class="chat__submit" type="submit">Отправить заявку</button>
  </form>
</section>

<script>
window.SP_CHAT = <?= json_encode([
    'api' => url('api/'), 'csrf' => csrf_token(), 'client' => $clientName, 'maxFiles' => MAX_FILES,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="<?= url('assets/js/chat.js') ?>" defer></script>