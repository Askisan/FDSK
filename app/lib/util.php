<?php
defined('FDSK') || exit;

function cfg(string $key, $default = null) {
    return $GLOBALS['FDSK_CFG'][$key] ?? $default;
}

function storage_path(string $sub = ''): string {
    $base = rtrim(cfg('storage'), '/');
    $dir = $sub === '' ? $base : $base . '/' . $sub;
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    return $dir;
}

function h($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function b64u(string $bin): string {
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64u_dec(string $s): string {
    $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    if ($r === false) throw new InvalidArgumentException('bad base64url');
    return $r;
}

function base_url(): string {
    return rtrim(cfg('base_url'), '/');
}

function url(string $route = '', array $params = []): string {
    $q = $route !== '' ? ['r' => $route] + $params : $params;
    return 'index.php' . ($q ? '?' . http_build_query($q) : '');
}

function redirect(string $to): void {
    header('Location: ' . $to, true, 303);
    exit;
}

function is_json_request(): bool {
    return str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

function json_in(): array {
    $raw = file_get_contents('php://input', false, null, 0, 65536);
    $d = json_decode($raw ?: '', true);
    return is_array($d) ? $d : [];
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function client_ip(): string {
    // Лише реальна адреса з'єднання: заголовки X-Forwarded-For підробляються.
    $ip = cfg('trust_proxy_header') ? ($_SERVER[cfg('trust_proxy_header')] ?? '') : '';
    if ($ip !== '' && filter_var(trim(explode(',', $ip)[0]), FILTER_VALIDATE_IP)) {
        return trim(explode(',', $ip)[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function user_agent(): string {
    return substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 300);
}

function normalize_phone(string $p): ?string {
    $d = preg_replace('/\D+/', '', $p);
    if (preg_match('/^380\d{9}$/', $d)) return '+' . $d;
    if (preg_match('/^0\d{9}$/', $d)) return '+38' . $d;
    return null;
}

function random_code(int $groups = 3, int $len = 4): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $parts = [];
    for ($g = 0; $g < $groups; $g++) {
        $s = '';
        for ($i = 0; $i < $len; $i++) $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        $parts[] = $s;
    }
    return implode('-', $parts);
}

function fmt_time(?int $ts): string {
    return $ts ? date('d.m.Y H:i', $ts) : '—';
}

function fmt_size(int $b): string {
    $u = ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ'];
    $i = 0;
    $v = $b;
    while ($v >= 1024 && $i < 4) { $v /= 1024; $i++; }
    return ($i ? number_format($v, 1, ',', ' ') : $v) . ' ' . $u[$i];
}

function post(string $k, string $default = ''): string {
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function flash(?string $msg = null, string $type = 'ok'): ?array {
    // Флеш-повідомлення зберігаються у рядку сесії (див. auth.php)
    if ($msg !== null) {
        session_set_flash([$type, $msg]);
        return null;
    }
    return session_take_flash();
}

function gets(string $k, string $default = ''): string {
    $v = $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $default;
}
