<?php
require_once __DIR__ . '/inc/protect.php';
isBanned();

if (!isset($_SESSION['role'])) {
    http_response_code(403);
    exit("⛔ Доступ лише після входу.");
}

if (!empty($_GET['f'])) {
    $file = basename($_GET['f']);
    $path = fdsk_dir('data') . "/$file";
    if ($file !== '' && $file[0] !== '.' && is_file($path)) {
        $safeName = str_replace(['"', "\r", "\n"], '', $file);
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($file));
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
}
http_response_code(404);
echo "Файл не знайдено.";
