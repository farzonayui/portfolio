<?php
// Чат заказчика: GET отдаёт новые сообщения, POST отправляет.
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/chat_lib.php';
require_once __DIR__ . '/../includes/telegram.php';
json_mode();

$client = client_id();
if (!$client) json_fail('Войдите, чтобы писать в чат', 401);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close(); // опрос не должен задерживать другие запросы

    // Окно закрыто: нужен только счётчик непрочитанных
    if (isset($_GET['count'])) {
        $st = db()->prepare(
            "SELECT COUNT(*) FROM messages m JOIN chats c ON c.id = m.chat_id
              WHERE c.client_id = ? AND m.sender = 'admin' AND m.is_read = 0"
        );
        $st->execute([$client]);
        json_out(['ok' => true, 'unread' => (int)$st->fetchColumn()]);
    }
    json_out(['ok' => true, 'messages' => read_messages(client_chat_id($client), (int)($_GET['after'] ?? 0), 'client')]);
}

require_post();
session_write_close();

$body  = post_str('body', 3000);
$files = uploaded_files('files');
if ($body === '' && !$files) json_fail('Напишите сообщение или прикрепите файл');
throttle("message|$client", 20, 60);

$saved = save_private_files($files);
$chat  = client_chat_id($client);
if (!$saved) add_message($chat, 'client', $body);
foreach ($saved as $i => $file) add_message($chat, 'client', $i === 0 ? $body : '', $file);

$text = 'Сообщение от ' . ($_SESSION['client_name'] ?? 'заказчика');
if ($body !== '') $text .= "\n\n" . $body;
if ($saved)       $text .= "\n\nФайлы: " . implode(', ', array_column($saved, 'name'));
notify_designer($text);

json_out(['ok' => true]);