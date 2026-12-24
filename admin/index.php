<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_admin()) {
    header('Location: login.php');
    exit;
}

function ah($value): string {
    return e((string)$value);
}

$pdo = db();

$stats = [
    'works' => (int)$pdo->query("SELECT COUNT(*) FROM works")->fetchColumn(),
    'published' => (int)$pdo->query("SELECT COUNT(*) FROM works WHERE status = 'published'")->fetchColumn(),
    'drafts' => (int)$pdo->query("SELECT COUNT(*) FROM works WHERE status = 'draft'")->fetchColumn(),
    'categories' => (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn(),
    'orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'new'")->fetchColumn(),
    'messages' => (int)$pdo->query("SELECT COUNT(*) FROM messages WHERE sender = 'client' AND is_read = 0")->fetchColumn(),
];

$recentWorks = $pdo->query("
    SELECT w.id, w.title, w.status, w.created_at, c.title AS category
    FROM works w
    LEFT JOIN categories c ON c.id = w.category_id
    ORDER BY w.id DESC
    LIMIT 5
")->fetchAll();

?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Панель управления — SifatPrint</title>

<style>
* { box-sizing: border-box; }

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f4f5f8;
    color: #202638;
}

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 245px;
    height: 100vh;
    padding: 30px 20px;
    background: #142b43;
    color: white;
}

.brand {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 45px;
}

.sidebar a {
    display: block;
    padding: 14px;
    margin-bottom: 8px;
    color: #dce5ee;
    text-decoration: none;
    border-radius: 9px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #294764;
    color: white;
}

.main {
    margin-left: 245px;
    padding: 35px;
}

.top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 30px;
}

.top h1 {
    margin: 0;
    font-size: 27px;
}

.logout button {
    border: none;
    background: transparent;
    color: #b43d49;
    font-weight: bold;
    cursor: pointer;
    font-size: 14px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.card, .panel {
    background: white;
    padding: 24px;
    border-radius: 14px;
    box-shadow: 0 3px 15px #142b430a;
}

.card span {
    color: #788398;
    font-size: 14px;
}

.card strong {
    display: block;
    margin-top: 12px;
    font-size: 32px;
}

.panel h2 {
    margin-top: 0;
    font-size: 19px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    text-align: left;
    padding: 14px 10px;
    border-bottom: 1px solid #edf0f4;
}

th {
    color: #788398;
    font-size: 13px;
}

.status {
    font-size: 13px;
    font-weight: bold;
}

.published { color: #21865b; }
.draft { color: #b17a28; }

.btn {
    display: inline-block;
    padding: 11px 17px;
    background: #142b43;
    color: white;
    border-radius: 8px;
    text-decoration: none;
}

@media(max-width: 950px) {
    .sidebar { width: 190px; }
    .main { margin-left: 190px; padding: 22px; }
    .cards { grid-template-columns: repeat(2, 1fr); }
}

@media(max-width: 600px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
    }

    .brand { margin-bottom: 15px; }
    .main { margin: 0; padding: 18px; }
    .cards { grid-template-columns: 1fr 1fr; }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="brand">SifatPrint</div>

    <a href="index.php" class="active">Главная</a>
    <a href="works.php">Мои работы</a>
    <a href="chats.php">Диалоги</a>
    <a href="orders.php">Заявки</a>
    <a href="../index.php" target="_blank">Открыть сайт ↗</a>
</aside>

<main class="main">

    <div class="top">
        <h1>Панель управления</h1>

        <form class="logout" action="login.php?action=logout" method="POST">
            <input type="hidden" name="csrf" value="<?= ah(csrf_token()) ?>">
            <button type="submit">Выйти из аккаунта</button>
        </form>
    </div>

    <div class="cards">

        <div class="card">
            <span>Всего работ</span>
            <strong><?= $stats['works'] ?></strong>
        </div>

        <div class="card">
            <span>Опубликовано</span>
            <strong><?= $stats['published'] ?></strong>
        </div>

        <div class="card">
            <span>Черновики</span>
            <strong><?= $stats['drafts'] ?></strong>
        </div>

        <div class="card">
            <span>Категории</span>
            <strong><?= $stats['categories'] ?></strong>
        </div>

        <div class="card">
            <span>Новые заказы</span>
            <strong><?= $stats['orders'] ?></strong>
        </div>

        <div class="card">
            <span>Непрочитанные сообщения</span>
            <strong><?= $stats['messages'] ?></strong>
        </div>

    </div>

    <div class="panel">

        <div style="display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:20px">
            <h2>Последние работы</h2>
            <a href="works.php" class="btn">Управление работами</a>
        </div>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>Название</th>
                        <th>Категория</th>
                        <th>Статус</th>
                        <th>Дата создания</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($recentWorks as $work): ?>
                    <tr>
                        <td><?= ah($work['title']) ?></td>
                        <td><?= ah($work['category'] ?? '—') ?></td>
                        <td>
                            <span class="status <?= ah($work['status']) ?>">
                                <?= $work['status'] === 'published' ? 'Опубликовано' : 'Черновик' ?>
                            </span>
                        </td>
                        <td><?= ah($work['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$recentWorks): ?>
                    <tr>
                        <td colspan="4">Работ пока нет.</td>
                    </tr>
                <?php endif; ?>

                </tbody>
            </table>

        </div>
    </div>

</main>
</body>
</html>
