<?php
// Заявка с кратким брифом и файлами. Копия заявки появляется в чате.
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/chat_lib.php';
require_once __DIR__ . '/../includes/telegram.php';
json_mode();

$client = client_id();
if (!$client) json_fail('Войдите, чтобы отправить заявку', 401);
require_post();
session_write_close();

$kind     = $_POST['kind'] ?? '';
$title    = post_str('title', 160);
$brief    = post_str('brief', 3000);
$budget   = post_str('budget', 60);
$deadline = post_str('deadline', 10);
$workId   = (int)($_POST['work_id'] ?? 0);

if (!is_string($kind) || !isset(ORDER_KINDS[$kind])) json_fail('Выберите тип работы');
if ($title === '') json_fail('Напишите, что нужно сделать');
if ($deadline !== '') {
    $d = DateTime::createFromFormat('!Y-m-d', $deadline);
    if (!$d || $d->format('Y-m-d') !== $deadline) json_fail('Проверьте срок');
    if ($d < new DateTime('yesterday')) json_fail('Срок уже прошёл, выберите другую дату');
}
if ($workId) {
    $st = db()->prepare("SELECT id FROM works WHERE id = ? AND status = 'published'");
    $st->execute([$workId]);
    $workId = (int)$st->fetchColumn();
}
throttle("order|$client", 5, 600);

$saved = save_private_files(uploaded_files('files'));
$chat  = client_chat_id($client);

try {
    db()->beginTransaction();
    db()->prepare('INSERT INTO orders (client_id, chat_id, kind, title, brief, budget, deadline) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$client, $chat, $kind, $title, $brief ?: null, $budget ?: null, $deadline ?: null]);
    $order = (int)db()->lastInsertId();

    $st = db()->prepare('INSERT INTO order_files (order_id, file_path, file_name) VALUES (?, ?, ?)');
    foreach ($saved as $f) $st->execute([$order, $f['path'], $f['name']]);

    $lines = ["Заявка №$order: " . ORDER_KINDS[$kind], $title];
    if ($deadline !== '') $lines[] = 'Срок: ' . date('d.m.Y', strtotime($deadline));
    if ($budget !== '')   $lines[] = "Бюджет: $budget";
    if ($brief !== '')    $lines[] = $brief;
    if ($saved)           $lines[] = 'Файлы: ' . implode(', ', array_column($saved, 'name'));
    add_message($chat, 'client', implode("\n", $lines), null, $workId ?: null);
    db()->commit();
} catch (Throwable $ex) {
    if (db()->inTransaction()) db()->rollBack();
    drop_private_files($saved);
    throw $ex;
}

$st = db()->prepare('SELECT name, contact FROM clients WHERE id = ?');
$st->execute([$client]);
$c = $st->fetch();
notify_designer(implode("\n", $lines) . "\n\n" . $c['name'] . ', ' . $c['contact']);

json_out(['ok' => true, 'order' => $order]);