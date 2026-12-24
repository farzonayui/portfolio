<?php
// Регистрация, вход и выход заказчика.
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/chat_lib.php';
json_mode();
require_post();

$action = $_POST['action'] ?? '';
$ip     = $_SERVER['REMOTE_ADDR'] ?? '';

function sign_in(int $id, string $name): void {
    session_regenerate_id(true);
    $_SESSION['client_id']   = $id;
    $_SESSION['client_name'] = $name;
    json_out(['ok' => true, 'client' => $name]);
}

if ($action === 'register') {
    $name     = post_str('name', 100);
    $contact  = post_str('contact', 160);
    $email    = mb_strtolower(post_str('email', 190));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($name === '' || $contact === '') json_fail('Укажите имя и телефон или Telegram');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_fail('Проверьте адрес почты');
    if (strlen($password) < 8) json_fail('Пароль должен быть не короче 8 символов');
    if (strlen($password) > 72) json_fail('Пароль слишком длинный');
    throttle("register|$ip", 10, 3600);

    try {
        db()->prepare('INSERT INTO clients (name, contact, email, password_hash, token) VALUES (?, ?, ?, ?, ?)')
            ->execute([$name, $contact, $email, password_hash($password, PASSWORD_DEFAULT), bin2hex(random_bytes(32))]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') json_fail('Эта почта уже зарегистрирована. Войдите в аккаунт.', 409);
        throw $ex;
    }
    sign_in((int)db()->lastInsertId(), $name);
}

if ($action === 'login') {
    $email    = mb_strtolower(post_str('email', 190));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    throttle("login|$ip", 10, 600);

    $st = db()->prepare('SELECT id, name, password_hash FROM clients WHERE email = ?');
    $st->execute([$email]);
    $c = $st->fetch();
    if (!$c || !password_verify($password, (string)$c['password_hash'])) json_fail('Неверная почта или пароль', 401);
    sign_in((int)$c['id'], (string)$c['name']);
}

if ($action === 'logout') {
    unset($_SESSION['client_id'], $_SESSION['client_name']);
    session_regenerate_id(true);
    json_out(['ok' => true]);
}

json_fail('Неизвестное действие');