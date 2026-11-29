<?php
require_once __DIR__ . '/inc/protect.php';
isBanned();
if (!fdsk_is_admin()) {
    http_response_code(403);
    exit("⛔ Доступ заборонено.");
}

// Розширення, які веб-сервер може виконати або які змінюють його конфігурацію.
// Перевіряємо КОЖНУ частину імені (shell.php.jpg теж відхиляється).
const FDSK_FORBIDDEN_EXT = [
    'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'pgif',
    'inc', 'htaccess', 'htpasswd', 'ini', 'user', 'shtml', 'shtm', 'cgi', 'pl', 'py', 'rb',
    'sh', 'asp', 'aspx', 'jsp', 'jspx', 'svg', 'html', 'htm', 'xhtml',
];

function fdsk_safe_upload_name(string $name): ?string {
    $name = basename(str_replace("\0", '', $name));
    if ($name === '' || $name[0] === '.' || strlen($name) > 200) return null;
    $parts = explode('.', strtolower($name));
    array_shift($parts);
    foreach ($parts as $ext) {
        if (in_array(trim($ext), FDSK_FORBIDDEN_EXT, true)) return null;
    }
    // .txt зарезервовано для описів файлів
    if (str_ends_with(strtolower($name), '.txt')) return null;
    return $name;
}

if (!empty($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK
    && is_uploaded_file($_FILES['file']['tmp_name'])) {
    $file = $_FILES['file'];
    $filename = fdsk_safe_upload_name($file['name']);
    if ($filename === null) {
        http_response_code(400);
        exit("❌ Недозволене ім’я або тип файлу.");
    }
    $dataDir = fdsk_dir('data');
    $dest = $dataDir . '/' . $filename;

    if (move_uploaded_file($file['tmp_name'], $dest)) {
        if (!empty($_POST['description'])) {
            $desc = trim($_POST['description']);
            file_put_contents($dest . '.txt', $desc);
        }
    }
}

header("Location: index.php");
exit;
