<?php
// Общие функции чата и заявок: для сайта (api/) и для админки.
declare(strict_types=1);

const ORDER_KINDS = [
    'logo' => 'Логотип', 'packaging' => 'Упаковка',
    'print_only' => 'Печать готового макета', 'other' => 'Другое',
];
const ORDER_STATUSES = [
    'new' => 'Новая', 'discussing' => 'Обсуждение', 'in_work' => 'В работе',
    'approval' => 'Согласование', 'printing' => 'Печать', 'ready' => 'Готово к выдаче',
    'done' => 'Завершена', 'cancelled' => 'Отменена',
];
const FILE_TYPES  = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'ai', 'cdr', 'psd', 'eps', 'tif', 'tiff', 'zip', 'rar'];
const IMAGE_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
const MAX_FILES   = 5;

function client_id(): int {
    return (int)($_SESSION['client_id'] ?? 0);
}

/* ---------- Ответы JSON ---------- */

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_fail(string $message, int $code = 400, array $extra = []): void {
    json_out(['ok' => false, 'error' => $message] + $extra, $code);
}

// Любая непойманная ошибка тоже уходит как JSON, подробности только в журнал PHP
function json_mode(): void {
    set_exception_handler(function (Throwable $ex): void {
        error_log((string)$ex);
        if ($ex instanceof PDOException && $ex->getCode() === '42S22') {
            json_fail('База не обновлена: выполните sql/update_chat.sql', 500);
        }
        json_fail('Ошибка сервера. Попробуйте ещё раз.', 500);
    });
}

// Проверка POST-запроса и CSRF. Если сессия сменилась, отдаём новый токен
function require_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail('Метод не разрешён', 405);
    // PHP отбрасывает весь запрос, если он больше post_max_size
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        json_fail('Файлы слишком большие. Общий предел: ' . ini_get('post_max_size'), 413);
    }
    if (!csrf_check($_POST['csrf'] ?? null)) {
        json_fail('Сессия обновилась, повторите отправку', 403, ['csrf' => csrf_token()]);
    }
}

function post_str(string $key, int $max): string {
    $v = $_POST[$key] ?? '';
    $v = is_string($v) ? trim($v) : '';
    if (mb_strlen($v) > $max) json_fail("Слишком длинный текст (максимум $max символов)");
    return $v;
}

/* ---------- Защита от спама ---------- */

// Не больше $max действий за $seconds. Счётчики лежат в private_uploads/.limits
function throttle(string $key, int $max, int $seconds): void {
    $dir = private_dir() . '.limits/';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $f = @fopen($dir . hash('sha256', $key), 'c+');
    if (!$f) return;
    flock($f, LOCK_EX);
    $now  = time();
    $hits = json_decode((string)stream_get_contents($f), true) ?: [];
    $hits = array_values(array_filter($hits, fn($t) => $t > $now - $seconds));
    $blocked = count($hits) >= $max;
    if (!$blocked) $hits[] = $now;
    ftruncate($f, 0);
    rewind($f);
    fwrite($f, json_encode($hits));
    fclose($f);
    if ($blocked) json_fail('Слишком часто. Подождите немного и попробуйте снова.', 429);
}

/* ---------- Файлы заказчиков ---------- */

// Закрытая папка: напрямую из браузера файлы не открываются, только через api/file.php
function private_dir(): string {
    $dir = __DIR__ . '/../private_uploads/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать private_uploads');
    }
    if (!is_file($dir . '.htaccess')) file_put_contents($dir . '.htaccess', "Require all denied\n");
    return $dir;
}

function ini_bytes(string $v): int {
    $n = (int)$v;
    return match (strtolower(substr(trim($v), -1))) {
        'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n,
    };
}

// Реальный предел: меньшее из config.php и php.ini
function max_file_bytes(): int {
    $limits = array_filter([
        (int)cfg('upload_max_mb', 50) << 20,
        ini_bytes((string)ini_get('upload_max_filesize')),
        ini_bytes((string)ini_get('post_max_size')),
    ]);
    return min($limits);
}

function max_file_mb(): int {
    return max(1, max_file_bytes() >> 20);
}

// $_FILES['files'] с несколькими файлами превращаем в обычный список
function uploaded_files(string $field): array {
    $f = $_FILES[$field] ?? null;
    if (!$f) return [];
    $out = [];
    foreach ((array)$f['name'] as $i => $name) {
        $error = ((array)$f['error'])[$i];
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name' => (string)$name, 'error' => $error,
            'tmp'  => ((array)$f['tmp_name'])[$i], 'size' => ((array)$f['size'])[$i],
        ];
    }
    return $out;
}

// Проверяет все файлы и только потом сохраняет. Возвращает [['path' =>, 'name' =>], ...]
function save_private_files(array $files): array {
    if (count($files) > MAX_FILES) json_fail('Можно прикрепить не больше ' . MAX_FILES . ' файлов');
    foreach ($files as $f) {
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > max_file_bytes()) {
            json_fail('Файл «' . $f['name'] . '» больше ' . max_file_mb() . ' МБ');
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp'])) json_fail('Файл не загрузился, попробуйте ещё раз');
        if (!in_array($ext, FILE_TYPES, true)) json_fail('Можно прикрепить: ' . strtoupper(implode(', ', FILE_TYPES)));
        if (isset(IMAGE_TYPES[$ext]) && !@getimagesize($f['tmp'])) json_fail('Файл «' . $f['name'] . '» повреждён или это не изображение');
    }
    $saved = [];
    foreach ($files as $f) {
        $ext  = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $path = bin2hex(random_bytes(20)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp'], private_dir() . $path)) {
            drop_private_files($saved);
            json_fail('Не удалось сохранить файл', 500);
        }
        $saved[] = ['path' => $path, 'name' => mb_substr(basename($f['name']), 0, 200)];
    }
    return $saved;
}

function drop_private_files(array $saved): void {
    foreach ($saved as $s) @unlink(private_dir() . $s['path']);
}

/* ---------- Диалоги ---------- */

function client_chat_id(int $clientId): int {
    $st = db()->prepare('SELECT id FROM chats WHERE client_id = ? ORDER BY id LIMIT 1');
    $st->execute([$clientId]);
    $id = (int)$st->fetchColumn();
    if (!$id) {
        db()->prepare('INSERT INTO chats (client_id) VALUES (?)')->execute([$clientId]);
        $id = (int)db()->lastInsertId();
    }
    return $id;
}

function add_message(int $chatId, string $sender, string $body, ?array $file = null, ?int $workId = null): int {
    db()->prepare('INSERT INTO messages (chat_id, sender, body, file_path, file_name, work_id) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$chatId, $sender, $body, $file['path'] ?? null, $file['name'] ?? null, $workId]);
    $id = (int)db()->lastInsertId();
    db()->prepare('UPDATE chats SET last_message_at = NOW(), status = ? WHERE id = ?')
        ->execute([$sender === 'client' ? 'new' : 'active', $chatId]);
    return $id;
}

// Новые сообщения после $after. $reader ('client' или 'admin') видит чужие и отмечает их прочитанными
function read_messages(int $chatId, int $after, string $reader): array {
    $st = db()->prepare(
        'SELECT m.id, m.sender, m.body, m.file_path, m.file_name, m.created_at, w.title AS work
           FROM messages m LEFT JOIN works w ON w.id = m.work_id
          WHERE m.chat_id = ? AND m.id > ? ORDER BY m.id'
    );
    $st->execute([$chatId, $after]);
    $out = [];
    foreach ($st->fetchAll() as $m) {
        $ext = strtolower(pathinfo((string)$m['file_path'], PATHINFO_EXTENSION));
        $out[] = [
            'id'   => (int)$m['id'],
            'mine' => $m['sender'] === $reader,
            'body' => (string)$m['body'],
            'work' => $m['work'],
            'time' => date('d.m H:i', strtotime((string)$m['created_at'])),
            'file' => $m['file_path'] ? [
                'url'   => url('api/file.php?m=' . (int)$m['id']),
                'name'  => (string)$m['file_name'],
                'image' => isset(IMAGE_TYPES[$ext]),
            ] : null,
        ];
    }
    if ($out) {
        db()->prepare('UPDATE messages SET is_read = 1 WHERE chat_id = ? AND sender = ? AND id <= ? AND is_read = 0')
            ->execute([$chatId, $reader === 'client' ? 'admin' : 'client', end($out)['id']]);
    }
    return $out;
}