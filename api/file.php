<?php
// Выдача файлов из закрытой папки: только дизайнеру и владельцу файла.
// ?m=ID файл из сообщения, ?o=ID файл из заявки
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/chat_lib.php';

$client = client_id();
$admin  = is_admin();
session_write_close();

if (isset($_GET['m'])) {
    $st = db()->prepare('SELECT m.file_path, m.file_name, c.client_id FROM messages m JOIN chats c ON c.id = m.chat_id WHERE m.id = ?');
    $st->execute([(int)$_GET['m']]);
} else {
    $st = db()->prepare('SELECT f.file_path, f.file_name, o.client_id FROM order_files f JOIN orders o ON o.id = f.order_id WHERE f.id = ?');
    $st->execute([(int)($_GET['o'] ?? 0)]);
}
$f    = $st->fetch();
$path = $f && $f['file_path'] ? private_dir() . basename((string)$f['file_path']) : '';

if (!$f || (!$admin && (int)$f['client_id'] !== $client) || !is_file($path)) {
    http_response_code(404);
    exit('Файл не найден');
}

$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = IMAGE_TYPES[$ext] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: ' . (isset(IMAGE_TYPES[$ext]) ? 'inline' : 'attachment')
    . "; filename*=UTF-8''" . rawurlencode((string)$f['file_name']));
while (ob_get_level()) ob_end_clean();
readfile($path);