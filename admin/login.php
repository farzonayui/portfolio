<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

function lh($value): string {
    return e((string)$value);
}

// Выход из аккаунта
if (($_GET['action'] ?? '') === 'logout') {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Метод не разрешён.');
    }

    if (!csrf_check($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Неверный CSRF-токен.');
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    header('Location: login.php');
    exit;
}

// Уже авторизован
if (is_admin()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_check($_POST['csrf'] ?? null)) {

        $error = 'Сессия истекла. Обновите страницу.';

    } else {

        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($login === '' || $password === '') {

            $error = 'Заполните все поля.';

        } else {

            $stmt = db()->prepare("
                SELECT id, login, password_hash
                FROM admins
                WHERE login = ?
                LIMIT 1
            ");

            $stmt->execute([$login]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password_hash'])) {

                session_regenerate_id(true);

                $_SESSION['admin_id'] = (int)$admin['id'];
                $_SESSION['admin_login'] = $admin['login'];

                // Обновляем CSRF-токен после входа
                unset($_SESSION['csrf']);

                header('Location: index.php');
                exit;

            } else {

                $error = 'Неверный логин или пароль.';

            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Вход — SifatPrint</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: Arial, sans-serif;
    background: #142b43;
}

.login {
    width: 100%;
    max-width: 420px;
    margin: 20px;
    padding: 40px;
    background: white;
    border-radius: 17px;
}

.logo {
    color: #142b43;
    font-size: 28px;
    font-weight: bold;
}

.subtitle {
    color: #788398;
    margin-bottom: 30px;
}

label {
    display: block;
    margin-bottom: 8px;
    font-weight: bold;
    font-size: 14px;
}

input {
    width: 100%;
    padding: 14px;
    margin-bottom: 20px;
    border: 1px solid #dce1e8;
    border-radius: 8px;
    font-size: 15px;
}

button {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 8px;
    background: #142b43;
    color: white;
    font-size: 15px;
    cursor: pointer;
}

button:hover {
    background: #294764;
}

.error {
    padding: 13px;
    margin-bottom: 20px;
    background: #fff0f0;
    color: #b43d49;
    border-radius: 8px;
    font-size: 14px;
}
</style>
</head>

<body>

<div class="login">

    <div class="logo">SifatPrint</div>

    <p class="subtitle">Вход в панель администратора</p>

    <?php if ($error): ?>
        <div class="error"><?= lh($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php">

        <input type="hidden" name="csrf" value="<?= lh(csrf_token()) ?>">

        <label for="login">Логин</label>
        <input
            type="text"
            id="login"
            name="login"
            autocomplete="username"
            required
            autofocus
        >

        <label for="password">Пароль</label>
        <input
            type="password"
            id="password"
            name="password"
            autocomplete="current-password"
            required
        >

        <button type="submit">Войти</button>

    </form>

</div>

</body>
</html>
