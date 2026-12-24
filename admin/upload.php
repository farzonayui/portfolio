<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

// Запрещаем прямое открытие
if (!defined('ADMIN_UPLOAD_HELPER')) {
    http_response_code(404);
    exit('Страница не найдена.');
}

if (!is_admin()) {
    http_response_code(403);
    exit('Доступ запрещён.');
}

/**
 * Загружает изображение в uploads/works/.
 * Возвращает имя сохранённого файла.
 */
function adminUploadImage(array $file): string {

    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Не удалось загрузить изображение.');
    }

    $maxSize = (int)cfg('upload_max_mb', 50) * 1024 * 1024;

    if ($file['size'] <= 0 || $file['size'] > $maxSize) {
        throw new RuntimeException('Размер изображения превышает допустимый лимит.');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Некорректный загружаемый файл.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Разрешены только JPG, PNG и WEBP.');
    }

    $imageInfo = @getimagesize($file['tmp_name']);

    if ($imageInfo === false) {
        throw new RuntimeException('Файл не является изображением.');
    }

    $directory = __DIR__ . '/../uploads/works/';

    if (!is_dir($directory)) {
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Не удалось создать папку изображений.');
        }
    }

    // Запрещаем выполнение скриптов в папке изображений
    $htaccess = $directory . '.htaccess';

    if (!file_exists($htaccess)) {
        $rules = "Options -Indexes\n"
            . "<FilesMatch \"\\.(php|phtml|phar|php[0-9]*)$\">\n"
            . "    Require all denied\n"
            . "</FilesMatch>\n";

        if (file_put_contents($htaccess, $rules, LOCK_EX) === false) {
            throw new RuntimeException('Не удалось настроить защиту папки изображений.');
        }
    }

    // Создаём уникальное имя
    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];

    $destination = $directory . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Не удалось сохранить изображение.');
    }

    return $filename;
}

/**
 * Удаляет загруженное изображение.
 */
function adminDeleteImage(?string $filename): void {

    if (!$filename || basename($filename) !== $filename) {
        return;
    }

    $path = __DIR__ . '/../uploads/works/' . $filename;

    if (is_file($path)) {
        unlink($path);
    }
}
