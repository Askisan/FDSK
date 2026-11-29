<?php
require_once __DIR__ . '/inc/protect.php';
isBanned();
if (!fdsk_is_admin()) {
    http_response_code(403);
    exit("⛔ Доступ заборонено.");
}

if (!empty($_GET['f'])) {
    $file = basename($_GET['f']);
    $path = fdsk_dir('data') . '/' . $file;
    if ($file !== '' && $file[0] !== '.' && is_file($path)) {
        unlink($path);
        if (is_file($path . '.txt')) unlink($path . '.txt');
    }
}
header("Location: index.php");
exit;
