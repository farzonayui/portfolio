<?php
// Уведомления дизайнеру в Telegram. Если бот не настроен, сайт работает как раньше.
declare(strict_types=1);

function telegram_cfg(): array {
    $file = __DIR__ . '/../config/telegram.php';
    $c = is_file($file) ? require $file : [];
    return ['token' => trim((string)($c['token'] ?? '')), 'chat_id' => trim((string)($c['chat_id'] ?? ''))];
}

// Запрос к Telegram. Возвращает ['ok' => bool, 'result' => ..., 'error' => текст ошибки]
function telegram_call(string $method, array $params = []): array {
    $token = telegram_cfg()['token'];
    if ($token === '') return ['ok' => false, 'error' => 'Не указан ключ бота'];
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'В php.ini выключено расширение curl'];

    $ch = curl_init("https://api.telegram.org/bot$token/$method");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $raw   = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false) return ['ok' => false, 'error' => 'Нет связи с Telegram: ' . $error];
    $r = json_decode((string)$raw, true);
    if (empty($r['ok'])) return ['ok' => false, 'error' => (string)($r['description'] ?? 'Непонятный ответ Telegram')];
    return ['ok' => true, 'result' => $r['result'] ?? null];
}

// Уведомление уходит после ответа заказчику, поэтому чат не ждёт Telegram.
// Ошибка отправки пишется в журнал PHP и не мешает сообщению или заявке.
function notify_designer(string $text): void {
    $c = telegram_cfg();
    if ($c['token'] === '' || $c['chat_id'] === '') return;
    if (mb_strlen($text) > 3500) $text = mb_substr($text, 0, 3500) . '…';

    ob_start();
    register_shutdown_function(function () use ($c, $text): void {
        ignore_user_abort(true);
        while (ob_get_level() > 1) ob_end_flush();
        if (!headers_sent()) {
            header('Content-Length: ' . ob_get_length());
            header('Connection: close');
        }
        while (ob_get_level()) ob_end_flush();
        flush();

        $r = telegram_call('sendMessage', [
            'chat_id' => $c['chat_id'], 'text' => $text, 'disable_web_page_preview' => 'true',
        ]);
        if (!$r['ok']) error_log('Telegram: ' . $r['error']);
    });
}