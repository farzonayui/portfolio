<?php
// Настройка уведомлений: показывает номер чата и отправляет пробное сообщение.
declare(strict_types=1);
require_once __DIR__ . '/panel.php';
require_once __DIR__ . '/../includes/telegram.php';

$c = telegram_cfg();
$sent = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_check($_POST['csrf'] ?? null)) {
    $sent = telegram_call('sendMessage', ['chat_id' => $c['chat_id'], 'text' => 'Уведомления SifatPrint работают.']);
}

// Кто писал боту: отсюда берём номер чата
$people = [];
$error  = '';
if ($c['token'] !== '' && $c['chat_id'] === '') {
    $r = telegram_call('getUpdates');
    if (!$r['ok']) $error = $r['error'];
    foreach (($r['result'] ?? []) as $u) {
        $chat = $u['message']['chat'] ?? null;
        if ($chat) $people[(string)$chat['id']] = trim(($chat['first_name'] ?? $chat['title'] ?? '') . ' ' . ($chat['last_name'] ?? ''));
    }
}

panel_head('Уведомления в Telegram', '');
?>
<div class="panel order">
  <?php if ($c['token'] === ''): ?>
    <p>Вставьте ключ бота в поле <b>token</b> файла <b>config/telegram.php</b> и обновите страницу.</p>

  <?php elseif ($c['chat_id'] === ''): ?>
    <?php if ($error): ?>
      <p class="error"><?= e($error) ?></p>
    <?php elseif ($people): ?>
      <p>Впишите свой номер в поле <b>chat_id</b> файла <b>config/telegram.php</b> и обновите страницу.</p>
      <?php foreach ($people as $id => $name): ?><p><b><?= e((string)$id) ?></b> <?= e($name) ?></p><?php endforeach; ?>
    <?php else: ?>
      <p>Ключ принят. Откройте своего бота в Telegram, нажмите «Start» и обновите эту страницу.</p>
    <?php endif; ?>

  <?php else: ?>
    <?php if ($sent): ?>
      <p<?= $sent['ok'] ? '' : ' class="error"' ?>><?= $sent['ok'] ? 'Отправлено. Проверьте Telegram.' : e($sent['error']) ?></p>
    <?php else: ?>
      <p>Бот настроен.</p>
    <?php endif; ?>
    <form method="POST">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <button class="btn" type="submit">Отправить пробное сообщение</button>
    </form>
  <?php endif; ?>
</div>
<?php panel_foot();