<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_admin()) {
    header('Location: login.php');
    exit;
}

define('ADMIN_UPLOAD_HELPER', true);
require_once __DIR__ . '/upload.php';

$pdo = db();

function wh($value): string {
    return e((string)$value);
}

function workImageUrl(?string $filename): string {
    if (!$filename || basename($filename) !== $filename) {
        return '';
    }

    return url('uploads/works/' . rawurlencode($filename));
}

$error = '';
$success = '';
$newFiles = [];

/*
|--------------------------------------------------------------------------
| Удаление работы
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'delete'
) {

    if (!csrf_check($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Неверный CSRF-токен.');
    }

    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT cover FROM works WHERE id = ?
        ");
        $stmt->execute([$id]);
        $work = $stmt->fetch();

        if ($work) {

            $stmt = $pdo->prepare("
                SELECT file FROM work_images WHERE work_id = ?
            ");
            $stmt->execute([$id]);
            $images = $stmt->fetchAll();

            $pdo->beginTransaction();

            try {

                $stmt = $pdo->prepare("
                    DELETE FROM works WHERE id = ?
                ");
                $stmt->execute([$id]);

                $pdo->commit();

                adminDeleteImage($work['cover']);

                foreach ($images as $image) {
                    adminDeleteImage($image['file']);
                }

            } catch (Throwable $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $ex;
            }
        }
    }

    header('Location: works.php?deleted=1');
    exit;
}

/*
|--------------------------------------------------------------------------
| Добавление и редактирование работы
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'save'
) {

    if (!csrf_check($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Неверный CSRF-токен.');
    }

    $id = (int)($_POST['id'] ?? 0);

    $oldCover = null;
    $newCover = null;
    $filesToDelete = [];

    try {

        $title = trim($_POST['title'] ?? '');
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $slug = trim($_POST['slug'] ?? '');
        $client = trim($_POST['client_name'] ?? '');
        $summary = trim($_POST['summary'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $status = $_POST['status'] ?? 'draft';
        $featured = isset($_POST['is_featured']) ? 1 : 0;
        $sortOrder = (int)($_POST['sort_order'] ?? 0);

        $publishInput = trim($_POST['publish_at'] ?? '');

        if ($title === '') {
            throw new RuntimeException('Введите название работы.');
        }

        if (mb_strlen($title) > 160) {
            throw new RuntimeException('Название не должно превышать 160 символов.');
        }

        if (!in_array($status, ['draft', 'published'], true)) {
            throw new RuntimeException('Выбран неправильный статус.');
        }

        if ($sortOrder < 0) {
            throw new RuntimeException('Порядок отображения не может быть отрицательным.');
        }

        // Проверяем категорию
        $stmt = $pdo->prepare("
            SELECT id FROM categories WHERE id = ?
        ");
        $stmt->execute([$categoryId]);

        if (!$stmt->fetch()) {
            throw new RuntimeException('Выберите существующую категорию.');
        }

        // Проверяем существование работы при редактировании
        if ($id > 0) {

            $stmt = $pdo->prepare("
                SELECT cover FROM works WHERE id = ?
            ");
            $stmt->execute([$id]);

            $existing = $stmt->fetch();

            if (!$existing) {
                throw new RuntimeException('Работа не найдена.');
            }

            $oldCover = $existing['cover'];
        }

        // Формируем slug автоматически, если поле пустое
        if ($slug === '') {

            $slug = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: '';

            $slug = strtolower($slug);
            $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
            $slug = trim($slug, '-');

            if ($slug === '') {
                $slug = 'work-' . bin2hex(random_bytes(4));
            }
        }

        // Проверяем допустимые символы slug
        $slug = strtolower($slug);

        if (!preg_match('/^[a-z0-9-]+$/', $slug)) {
            throw new RuntimeException('Slug должен содержать только латинские буквы, цифры и дефис.');
        }

        if (strlen($slug) > 120) {
            throw new RuntimeException('Slug не должен превышать 120 символов.');
        }

        // Проверяем уникальность slug
        $baseSlug = $slug;
        $counter = 2;

        while (true) {

            $sql = "SELECT id FROM works WHERE slug = ?";
            $params = [$slug];

            if ($id > 0) {
                $sql .= " AND id != ?";
                $params[] = $id;
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            if (!$stmt->fetch()) {
                break;
            }

            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        // Проверяем дату публикации
        $publishAt = null;

        if ($publishInput !== '') {

            $date = DateTime::createFromFormat(
                'Y-m-d\TH:i',
                $publishInput
            );

            $dateErrors = DateTime::getLastErrors();

            if (
                !$date ||
                ($dateErrors !== false &&
                    ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
                $date->format('Y-m-d\TH:i') !== $publishInput
            ) {
                throw new RuntimeException('Проверьте дату публикации.');
            }

            $publishAt = $date->format('Y-m-d H:i:s');
        }

        // Обложка
        $cover = $oldCover;

        if (
            isset($_FILES['cover']) &&
            $_FILES['cover']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            $cover = adminUploadImage($_FILES['cover']);
            $newFiles[] = $cover;
            $newCover = $cover;
        }

        // Тип изображений галереи
        $galleryKind = $_POST['gallery_kind'] ?? 'image';

        if (!in_array($galleryKind, ['image', 'mockup', 'process'], true)) {
            throw new RuntimeException('Неверный тип изображений галереи.');
        }

        $pdo->beginTransaction();

        // Обновление
        if ($id > 0) {

            $stmt = $pdo->prepare("
                UPDATE works SET
                    category_id = ?,
                    slug = ?,
                    title = ?,
                    client_name = ?,
                    summary = ?,
                    description = ?,
                    cover = ?,
                    is_featured = ?,
                    status = ?,
                    sort_order = ?,
                    publish_at = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $categoryId,
                $slug,
                $title,
                $client !== '' ? $client : null,
                $summary !== '' ? $summary : null,
                $description !== '' ? $description : null,
                $cover,
                $featured,
                $status,
                $sortOrder,
                $publishAt,
                $id
            ]);

        } else {

            // Добавление
            $stmt = $pdo->prepare("
                INSERT INTO works (
                    category_id,
                    slug,
                    title,
                    client_name,
                    summary,
                    description,
                    cover,
                    is_featured,
                    status,
                    sort_order,
                    publish_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $categoryId,
                $slug,
                $title,
                $client !== '' ? $client : null,
                $summary !== '' ? $summary : null,
                $description !== '' ? $description : null,
                $cover,
                $featured,
                $status,
                $sortOrder,
                $publishAt
            ]);

            $id = (int)$pdo->lastInsertId();
        }

        // Удаление выбранных фотографий галереи
        $removeImages = $_POST['remove_images'] ?? [];

        if (!is_array($removeImages)) {
            $removeImages = [];
        }

        foreach ($removeImages as $imageId) {

            $imageId = (int)$imageId;

            if ($imageId <= 0) {
                continue;
            }

            $stmt = $pdo->prepare("
                SELECT file
                FROM work_images
                WHERE id = ? AND work_id = ?
            ");
            $stmt->execute([$imageId, $id]);

            $image = $stmt->fetch();

            if ($image) {

                $stmt = $pdo->prepare("
                    DELETE FROM work_images
                    WHERE id = ? AND work_id = ?
                ");
                $stmt->execute([$imageId, $id]);

                $filesToDelete[] = $image['file'];
            }
        }

        // Добавление изображений галереи
        if (isset($_FILES['gallery']['name']) && is_array($_FILES['gallery']['name'])) {

            foreach ($_FILES['gallery']['name'] as $key => $name) {

                if ($_FILES['gallery']['error'][$key] === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                $file = [
                    'name' => $_FILES['gallery']['name'][$key],
                    'type' => $_FILES['gallery']['type'][$key],
                    'tmp_name' => $_FILES['gallery']['tmp_name'][$key],
                    'error' => $_FILES['gallery']['error'][$key],
                    'size' => $_FILES['gallery']['size'][$key]
                ];

                $filename = adminUploadImage($file);
                $newFiles[] = $filename;

                $stmt = $pdo->prepare("
                    INSERT INTO work_images (
                        work_id,
                        file,
                        kind,
                        sort_order
                    ) VALUES (?, ?, ?, ?)
                ");

                $stmt->execute([
                    $id,
                    $filename,
                    $galleryKind,
                    $key
                ]);
            }
        }

        $pdo->commit();

        // После успешного сохранения удаляем старые файлы
        if ($oldCover && $newCover && $oldCover !== $newCover) {
            $filesToDelete[] = $oldCover;
        }

        foreach ($filesToDelete as $filename) {
            adminDeleteImage($filename);
        }

        header('Location: works.php?saved=1');
        exit;

    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Удаляем новые изображения, если сохранение не удалось
        foreach ($newFiles as $filename) {
            adminDeleteImage($filename);
        }

        $error = $ex instanceof RuntimeException
            ? $ex->getMessage()
            : 'Не удалось сохранить работу. Проверьте данные и настройки базы.';
    }
}

/*
|--------------------------------------------------------------------------
| Сообщения
|--------------------------------------------------------------------------
*/

if (isset($_GET['saved'])) {
    $success = 'Работа успешно сохранена.';
}

if (isset($_GET['deleted'])) {
    $success = 'Работа успешно удалена.';
}

/*
|--------------------------------------------------------------------------
| Получение категорий
|--------------------------------------------------------------------------
*/

$categories = $pdo->query("
    SELECT id, title
    FROM categories
    ORDER BY sort_order, title
")->fetchAll();

/*
|--------------------------------------------------------------------------
| Получение работы для редактирования
|--------------------------------------------------------------------------
*/

$editId = (int)($_GET['edit'] ?? 0);
$editWork = null;
$workImages = [];

if ($editId > 0) {

    $stmt = $pdo->prepare("
        SELECT * FROM works WHERE id = ?
    ");
    $stmt->execute([$editId]);

    $editWork = $stmt->fetch();

    if ($editWork) {

        $stmt = $pdo->prepare("
            SELECT * FROM work_images
            WHERE work_id = ?
            ORDER BY sort_order, id
        ");

        $stmt->execute([$editId]);
        $workImages = $stmt->fetchAll();

    } else {

        $error = 'Работа для редактирования не найдена.';

    }
}

/*
|--------------------------------------------------------------------------
| Получение всех работ
|--------------------------------------------------------------------------
*/

$works = $pdo->query("
    SELECT
        w.*,
        c.title AS category
    FROM works w
    LEFT JOIN categories c ON c.id = w.category_id
    ORDER BY w.sort_order ASC, w.id DESC
")->fetchAll();

?>

<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Управление работами — SifatPrint</title>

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
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.top h1 {
    margin: 0;
    font-size: 27px;
}

.logout button {
    border: 0;
    background: transparent;
    color: #b43d49;
    font-weight: bold;
    cursor: pointer;
}

.panel {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 3px 15px #142b430a;
}

.panel h2 {
    margin-top: 0;
    font-size: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.field {
    min-width: 0;
    margin-bottom: 16px;
}

.field label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: bold;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #dce1e8;
    border-radius: 8px;
    font: inherit;
    background: white;
}

textarea {
    min-height: 125px;
    resize: vertical;
}

.full {
    grid-column: 1 / -1;
}

.check {
    display: flex !important;
    align-items: center;
    gap: 9px;
    cursor: pointer;
}

.check input {
    width: auto;
    margin: 0;
}

.btn {
    display: inline-block;
    padding: 11px 17px;
    border: 0;
    border-radius: 8px;
    background: #142b43;
    color: white;
    font-size: 14px;
    text-decoration: none;
    cursor: pointer;
}

.btn:hover {
    background: #294764;
}

.btn-red {
    background: #b43d49;
}

.btn-red:hover {
    background: #922b36;
}

.btn-light {
    background: #e9edf2;
    color: #202638;
}

.notice, .error {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.notice {
    background: #e5f5ed;
    color: #21865b;
}

.error {
    background: #fff0f0;
    color: #b43d49;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    padding: 14px 10px;
    text-align: left;
    border-bottom: 1px solid #edf0f4;
    vertical-align: middle;
}

th {
    color: #788398;
    font-size: 13px;
}

.thumb {
    width: 90px;
    height: 70px;
    object-fit: cover;
    border-radius: 8px;
    background: #edf0f4;
}

.actions {
    display: flex;
    gap: 7px;
    align-items: center;
}

.actions form {
    margin: 0;
}

.gallery {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
}

.gallery-item {
    width: 125px;
    padding: 8px;
    border: 1px solid #edf0f4;
    border-radius: 9px;
    font-size: 12px;
}

.gallery-item img {
    width: 100%;
    height: 95px;
    object-fit: cover;
    border-radius: 6px;
    margin-bottom: 8px;
}

.gallery-item .check {
    font-weight: normal;
}

.file-help {
    display: block;
    margin-top: 7px;
    color: #788398;
    font-size: 12px;
}

.status {
    font-weight: bold;
    font-size: 13px;
}

.published { color: #21865b; }
.draft { color: #b17a28; }

@media(max-width: 950px) {
    .sidebar { width: 190px; }
    .main { margin-left: 190px; padding: 22px; }
}

@media(max-width: 600px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
    }

    .brand { margin-bottom: 15px; }
    .main { margin: 0; padding: 15px; }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .top {
        align-items: flex-start;
        flex-direction: column;
    }

    .panel { padding: 17px; }
}
</style>
</head>

<body>

<aside class="sidebar">

    <div class="brand">SifatPrint</div>

    <a href="index.php">Главная</a>
    <a href="works.php" class="active">Мои работы</a>
    <a href="../index.php" target="_blank">Открыть сайт ↗</a>

</aside>

<main class="main">

    <div class="top">

        <h1>Управление работами</h1>

        <form class="logout" action="login.php?action=logout" method="POST">
            <input type="hidden" name="csrf" value="<?= wh(csrf_token()) ?>">
            <button type="submit">Выйти из аккаунта</button>
        </form>

    </div>

    <?php if ($success): ?>
        <div class="notice"><?= wh($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?= wh($error) ?></div>
    <?php endif; ?>

    <!-- Форма добавления и редактирования -->

    <section class="panel">

        <h2>
            <?= $editWork ? 'Редактирование работы' : 'Добавить новую работу' ?>
        </h2>

        <form method="POST" enctype="multipart/form-data">

            <input type="hidden" name="csrf" value="<?= wh(csrf_token()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int)($editWork['id'] ?? 0) ?>">

            <div class="form-grid">

                <div class="field">
                    <label for="title">Название работы *</label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        maxlength="160"
                        value="<?= wh($editWork['title'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="category_id">Категория *</label>

                    <select name="category_id" id="category_id" required>
                        <option value="">Выберите категорию</option>

                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= (int)$category['id'] ?>"
                                <?= (int)($editWork['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>
                            >
                                <?= wh($category['title']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="field">
                    <label for="slug">Slug (адрес работы)</label>
                    <input
                        type="text"
                        id="slug"
                        name="slug"
                        maxlength="120"
                        value="<?= wh($editWork['slug'] ?? '') ?>"
                        placeholder="logo-design"
                    >
                    <small class="file-help">Если оставить пустым, создастся автоматически.</small>
                </div>

                <div class="field">
                    <label for="client_name">Клиент</label>
                    <input
                        type="text"
                        id="client_name"
                        name="client_name"
                        maxlength="120"
                        value="<?= wh($editWork['client_name'] ?? '') ?>"
                    >
                </div>

                <div class="field full">
                    <label for="summary">Краткое описание</label>
                    <input
                        type="text"
                        id="summary"
                        name="summary"
                        maxlength="300"
                        value="<?= wh($editWork['summary'] ?? '') ?>"
                    >
                </div>

                <div class="field full">
                    <label for="description">Полное описание</label>
                    <textarea
                        id="description"
                        name="description"
                    ><?= wh($editWork['description'] ?? '') ?></textarea>
                </div>

                <div class="field">
                    <label for="cover">Обложка работы</label>

                    <input
                        type="file"
                        id="cover"
                        name="cover"
                        accept="image/jpeg,image/png,image/webp"
                    >

                    <small class="file-help">
                        JPG, PNG или WEBP. До <?= (int)cfg('upload_max_mb', 50) ?> МБ.
                    </small>

                    <?php if (!empty($editWork['cover'])): ?>
                        <p>Текущая обложка:</p>

                        <img
                            class="thumb"
                            src="<?= wh(workImageUrl($editWork['cover'])) ?>"
                            alt="Обложка работы"
                        >
                    <?php endif; ?>

                </div>

                <div class="field">
                    <label for="gallery">Изображения галереи</label>

                    <input
                        type="file"
                        id="gallery"
                        name="gallery[]"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                    >

                    <small class="file-help">
                        Можно выбрать несколько изображений.
                    </small>
                </div>

                <div class="field">
                    <label for="gallery_kind">Тип новых изображений</label>

                    <select name="gallery_kind" id="gallery_kind">
                        <option value="image">Изображение</option>
                        <option value="mockup">Мокап</option>
                        <option value="process">Процесс работы</option>
                    </select>
                </div>

                <div class="field">
                    <label for="status">Статус работы</label>

                    <select name="status" id="status">
                        <option
                            value="draft"
                            <?= ($editWork['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>
                        >
                            Черновик
                        </option>

                        <option
                            value="published"
                            <?= ($editWork['status'] ?? '') === 'published' ? 'selected' : '' ?>
                        >
                            Опубликовано
                        </option>
                    </select>
                </div>

                <div class="field">
                    <label for="publish_at">Дата публикации</label>

                    <input
                        type="datetime-local"
                        id="publish_at"
                        name="publish_at"
                        value="<?= !empty($editWork['publish_at']) ? wh(date('Y-m-d\TH:i', strtotime($editWork['publish_at']))) : '' ?>"
                    >
                </div>

                <div class="field">
                    <label for="sort_order">Порядок отображения</label>

                    <input
                        type="number"
                        id="sort_order"
                        name="sort_order"
                        min="0"
                        value="<?= wh($editWork['sort_order'] ?? 0) ?>"
                    >
                </div>

                <div class="field">
                    <label class="check">
                        <input
                            type="checkbox"
                            name="is_featured"
                            value="1"
                            <?= !empty($editWork['is_featured']) ? 'checked' : '' ?>
                        >
                        Избранная работа
                    </label>
                </div>

                <?php if ($workImages): ?>

                    <div class="field full">

                        <label>Галерея — отметьте изображения для удаления</label>

                        <div class="gallery">

                            <?php foreach ($workImages as $image): ?>

                                <div class="gallery-item">

                                    <img
                                        src="<?= wh(workImageUrl($image['file'])) ?>"
                                        alt="Изображение галереи"
                                    >

                                    <label class="check">
                                        <input
                                            type="checkbox"
                                            name="remove_images[]"
                                            value="<?= (int)$image['id'] ?>"
                                        >
                                        Удалить
                                    </label>

                                    <small><?= wh($image['kind']) ?></small>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

            <button type="submit" class="btn">
                <?= $editWork ? 'Сохранить изменения' : 'Добавить работу' ?>
            </button>

            <?php if ($editWork): ?>
                <a href="works.php" class="btn btn-light">Отмена</a>
            <?php endif; ?>

        </form>

    </section>

    <!-- Список работ -->

    <section class="panel">

        <h2>Все работы (<?= count($works) ?>)</h2>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Обложка</th>
                        <th>Название</th>
                        <th>Категория</th>
                        <th>Статус</th>
                        <th>Порядок</th>
                        <th>Действия</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($works as $work): ?>

                    <tr>

                        <td>
                            <?php if (!empty($work['cover'])): ?>
                                <img
                                    class="thumb"
                                    src="<?= wh(workImageUrl($work['cover'])) ?>"
                                    alt=""
                                >
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>

                        <td>
                            <strong><?= wh($work['title']) ?></strong>

                            <?php if ($work['is_featured']): ?>
                                <br>
                                <small>★ Избранное</small>
                            <?php endif; ?>
                        </td>

                        <td><?= wh($work['category'] ?? '—') ?></td>

                        <td>
                            <span class="status <?= wh($work['status']) ?>">
                                <?= $work['status'] === 'published' ? 'Опубликовано' : 'Черновик' ?>
                            </span>
                        </td>

                        <td><?= (int)$work['sort_order'] ?></td>

                        <td>

                            <div class="actions">

                                <a
                                    href="works.php?edit=<?= (int)$work['id'] ?>"
                                    class="btn"
                                >
                                    Изменить
                                </a>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Вы действительно хотите удалить эту работу?')"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf"
                                        value="<?= wh(csrf_token()) ?>"
                                    >

                                    <input type="hidden" name="action" value="delete">

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int)$work['id'] ?>"
                                    >

                                    <button type="submit" class="btn btn-red">
                                        Удалить
                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$works): ?>
                    <tr>
                        <td colspan="6">Работ пока нет. Добавьте первую работу.</td>
                    </tr>
                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>
