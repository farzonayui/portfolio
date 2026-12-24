<?php
// Общая часть страниц «Диалоги» и «Заявки»: доступ, меню, стили.
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/chat_lib.php';

if (!is_admin()) {
    header('Location: login.php');
    exit;
}

function panel_head(string $title, string $active): void { ?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — SifatPrint</title>
<style>
* { box-sizing: border-box; }
[hidden] { display: none !important; }
body { margin: 0; font-family: Arial, sans-serif; background: #f4f5f8; color: #202638; }
button, input, select, textarea { font: inherit; color: inherit; }
.sidebar { position: fixed; top: 0; left: 0; width: 245px; height: 100vh; padding: 30px 20px; background: #142b43; color: white; }
.brand { font-size: 25px; font-weight: bold; margin-bottom: 45px; }
.sidebar a { display: block; padding: 14px; margin-bottom: 8px; color: #dce5ee; text-decoration: none; border-radius: 9px; }
.sidebar a:hover, .sidebar a.active { background: #294764; color: white; }
.main { margin-left: 245px; padding: 35px; }
.top { display: flex; align-items: center; justify-content: space-between; gap: 15px; margin-bottom: 25px; }
.top h1 { margin: 0; font-size: 27px; }
.logout button { border: 0; background: transparent; color: #b43d49; font-weight: bold; cursor: pointer; font-size: 14px; }
.panel { background: white; border-radius: 14px; box-shadow: 0 3px 15px #142b430a; }
.muted { color: #68748a; font-size: 14px; }
.btn { padding: 11px 17px; border: 0; border-radius: 8px; background: #142b43; color: white; font-size: 14px; cursor: pointer; text-decoration: none; }
.btn:hover { background: #294764; }
.error { padding: 12px 14px; background: #fff0f0; color: #b43d49; border-radius: 8px; }
.empty { padding: 40px 25px; text-align: center; color: #68748a; }

/* Диалоги */
.talks { display: grid; grid-template-columns: 300px 1fr; height: calc(100vh - 130px); min-height: 420px; overflow: hidden; }
.talks__list { overflow-y: auto; border-right: 1px solid #edf0f4; }
.talk { display: block; padding: 15px 18px; border-bottom: 1px solid #edf0f4; color: inherit; text-decoration: none; }
.talk:hover { background: #f7f8fa; }
.talk.active { background: #e9edf2; }
.talk__name { display: flex; justify-content: space-between; gap: 10px; font-weight: bold; }
.talk__last { display: block; margin-top: 5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.count { min-width: 22px; padding: 2px 7px; border-radius: 99px; background: #e5007d; color: white; font-size: 12px; text-align: center; }
.room { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
.room__head { padding: 15px 20px; border-bottom: 1px solid #edf0f4; }
.room__list { flex: 1; min-height: 0; overflow-y: auto; padding: 20px; display: flex; flex-direction: column; gap: 9px; background: #f7f8fa; }
.msg { align-self: flex-start; max-width: 70%; padding: 10px 14px; border-radius: 14px; background: white; }
.msg.mine { align-self: flex-end; background: #142b43; color: white; }
.msg p { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.4; }
.msg a { color: inherit; font-weight: bold; overflow-wrap: anywhere; }
.msg img { display: block; max-width: 100%; max-height: 260px; border-radius: 8px; margin-bottom: 6px; }
.msg time { display: block; margin-top: 4px; font-size: 11px; opacity: .7; text-align: right; }
.room__error { margin: 10px 15px 0; }
.room__send { display: flex; align-items: flex-end; gap: 10px; padding: 15px; border-top: 1px solid #edf0f4; }
.room__send textarea { flex: 1; min-width: 0; padding: 11px; border: 1px solid #dce1e8; border-radius: 8px; resize: none; }
.room__send input { width: 190px; font-size: 13px; }

/* Заявки */
.filters { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
.filters a { padding: 8px 14px; border-radius: 99px; background: white; color: inherit; text-decoration: none; font-size: 14px; }
.filters a.active { background: #142b43; color: white; }
.order { padding: 22px 25px; margin-bottom: 15px; }
.order__top { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; }
.order h2 { margin: 0 0 6px; font-size: 19px; overflow-wrap: anywhere; }
.order dl { display: flex; flex-wrap: wrap; gap: 10px 35px; margin: 16px 0; }
.order dt { color: #68748a; font-size: 13px; margin-bottom: 3px; }
.order dd { margin: 0; overflow-wrap: anywhere; }
.order__brief { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.45; }
.order__files { display: flex; flex-wrap: wrap; gap: 8px; margin: 15px 0 0; padding: 0; list-style: none; }
.order__files a { display: block; padding: 8px 12px; background: #e9edf2; border-radius: 8px; color: inherit; font-size: 14px; overflow-wrap: anywhere; }
.order__side { flex: none; display: grid; gap: 10px; justify-items: end; }
.order select { padding: 10px; border: 1px solid #dce1e8; border-radius: 8px; background: white; }
.order__side a { color: #142b43; font-size: 14px; }

@media (max-width: 950px) {
  .sidebar { width: 190px; }
  .main { margin-left: 190px; padding: 22px; }
  .talks { grid-template-columns: 210px 1fr; }
  .room__send { flex-wrap: wrap; }
  .room__send textarea { flex-basis: 100%; }
}
@media (max-width: 600px) {
  .sidebar { position: static; width: 100%; height: auto; }
  .brand { margin-bottom: 15px; }
  .main { margin: 0; padding: 15px; }
  .talks { grid-template-columns: 1fr; height: auto; }
  .talks__list { max-height: 220px; border-right: 0; }
  .room__list { height: 50vh; flex: none; }
  .msg { max-width: 88%; }
  .order__top { flex-direction: column; }
  .order__side { justify-items: start; }
}
</style>
</head>
<body>
<aside class="sidebar">
    <div class="brand">SifatPrint</div>
    <?php foreach (['index.php' => 'Главная', 'works.php' => 'Мои работы', 'chats.php' => 'Диалоги', 'orders.php' => 'Заявки'] as $file => $label): ?>
      <a href="<?= $file ?>"<?= $file === $active ? ' class="active"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
    <a href="../index.php" target="_blank">Открыть сайт ↗</a>
</aside>
<main class="main">
    <div class="top">
        <h1><?= e($title) ?></h1>
        <form class="logout" action="login.php?action=logout" method="POST">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit">Выйти из аккаунта</button>
        </form>
    </div>
<?php }

function panel_foot(): void { ?>
</main>
</body>
</html>
<?php }