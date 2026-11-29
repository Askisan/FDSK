<?php
// Спільні функції безпеки FDSK.

/**
 * Повертає шлях до службового каталогу всередині проєкту і гарантує,
 * що він існує та закритий від прямого доступу через веб-сервер.
 */
function fdsk_dir(string $name): string {
    $dir = dirname(__DIR__) . '/' . $name;
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    $ht = $dir . '/.htaccess';
    if (!file_exists($ht)) {
        file_put_contents($ht, "Require all denied\nOptions -Indexes\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n");
    }
    if (!file_exists($dir . '/index.html')) {
        file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

/** Хеш пароля адміністратора з inc/config.php (порожній рядок, якщо не налаштовано). */
function fdsk_admin_hash(): string {
    $cfg = __DIR__ . '/config.php';
    if (is_file($cfg)) {
        require_once $cfg;
    }
    return defined('ADMIN_PASSWORD_HASH') ? (string)ADMIN_PASSWORD_HASH : '';
}

/**
 * Перевіряє пароль проти збереженого значення.
 * Підтримує старі паролі у відкритому вигляді (для міграції).
 */
function fdsk_check_password(string $password, string $stored): bool {
    if ($stored === '') return false;
    $info = password_get_info($stored);
    if (!empty($info['algo'])) {
        return password_verify($password, $stored);
    }
    return hash_equals($stored, $password);
}

function fdsk_is_hashed(string $stored): bool {
    return !empty(password_get_info($stored)['algo']);
}

/**
 * Лічильник невдалих спроб входу на боці сервера (за REMOTE_ADDR),
 * щоб його не можна було скинути видаленням cookie.
 * $delta = 0 — лише прочитати, 1 — збільшити, null — скинути.
 */
function fdsk_attempts(string $ip, ?int $delta = 0, int $window = 3600): int {
    $file = fdsk_dir('bans') . '/attempts.json';
    $fp = fopen($file, 'c+');
    if (!$fp) return 0;
    flock($fp, LOCK_EX);
    $data = json_decode(stream_get_contents($fp) ?: '[]', true) ?: [];
    $now = time();
    foreach ($data as $k => $row) {
        if ($now - ($row['t'] ?? 0) > $window) unset($data[$k]);
    }
    if ($delta === null) {
        unset($data[$ip]);
        $count = 0;
    } else {
        $count = ($data[$ip]['c'] ?? 0) + $delta;
        if ($delta > 0) $data[$ip] = ['c' => $count, 't' => $now];
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $count;
}

function fdsk_is_admin(): bool {
    return ($_SESSION['role'] ?? '') === 'admin';
}
