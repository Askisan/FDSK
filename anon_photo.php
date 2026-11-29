<?php
// Видача фото з анкет лише адміністратору (каталог anon_photos закритий від прямого доступу).
require_once __DIR__ . '/inc/protect.php';
isBanned();

if (!fdsk_is_admin()) {
    http_response_code(403);
    exit("⛔ Доступ заборонено.");
}

$name = basename($_GET['f'] ?? '');
$path = fdsk_dir('anon_photos') . '/' . $name;
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

if ($name === '' || $name[0] === '.' || !isset($types[$ext]) || !is_file($path)) {
    http_response_code(404);
    exit("Файл не знайдено.");
}

header('Content-Type: ' . $types[$ext]);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: ' . (isset($_GET['download']) ? 'attachment' : 'inline') . '; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
