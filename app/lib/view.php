<?php
defined('FDSK') || exit;

function active_announcements(): array {
    $now = time();
    return q('SELECT id, level, text FROM announcements WHERE active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY id DESC', [$now, $now])->fetchAll();
}

function nav_items(array $u): array {
    $items = [['files', '📁 Файли']];
    if ($u['role'] === 'moderator') {
        $items[] = ['mod_apps', '📋 Заявки команди'];
        $items[] = ['mod_users', '👥 Моя команда'];
    }
    if ($u['role'] === 'admin') {
        $items = array_merge($items, [
            ['admin', '⚙️ Панель'],
            ['admin_apps', '📋 Заявки'],
            ['admin_users', '👥 Користувачі'],
            ['admin_folders', '🗂 Папки та права'],
            ['admin_online', '🟢 Онлайн'],
            ['admin_audit', '📜 Журнал'],
            ['admin_bans', '🚫 Бани'],
            ['admin_announce', '📢 Оголошення'],
            ['admin_settings', '🔧 Налаштування'],
        ]);
    }
    return $items;
}

function render_head(string $title, string $bodyClass = ''): void {
    $u = current_user();
    $attrs = '';
    if ($u) {
        $attrs = ' data-csrf="' . h(csrf_token()) . '" data-hb="' . h(url('heartbeat')) . '" data-leave="' . h(url('leave')) . '" data-login="' . h(url('login')) . '"';
    }
    echo '<!doctype html><html lang="uk"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . h($title) . ' — ' . h(cfg('site_name', 'FDSK')) . '</title>'
        . '<link rel="stylesheet" href="assets/app.css?v=' . FDSK_VERSION . '">'
        . '</head><body class="' . h($bodyClass) . '"' . $attrs . '>';
}

function render_page_start(string $title, string $route = ''): void {
    $u = current_user();
    render_head($title, $u ? 'app' : 'guest');
    if ($u) {
        echo '<header class="top"><div class="brand">🔐 ' . h(cfg('site_name', 'FDSK')) . '</div><nav>';
        foreach (nav_items($u) as [$r, $label]) {
            echo '<a href="' . h(url($r)) . '"' . ($r === $route ? ' class="active"' : '') . '>' . h($label) . '</a>';
        }
        echo '</nav><form method="post" action="' . h(url('logout')) . '" class="logout">' . csrf_field()
            . '<span class="who">' . h($u['display_name'] ?: $u['login']) . ' · ' . h(role_label($u['role'])) . '</span>'
            . '<button type="submit" class="btn small">Вийти</button></form></header>';
        echo '<div id="announcements">';
        foreach (active_announcements() as $a) {
            echo '<div class="ann ann-' . h($a['level']) . '" data-id="' . (int)$a['id'] . '">' . nl2br(h($a['text'])) . '</div>';
        }
        echo '</div>';
    }
    echo '<main class="' . ($u ? 'wrap' : 'center') . '">';
    if ($u) {
        foreach (flash() ?? [] as [$type, $msg]) {
            echo '<div class="flash flash-' . h($type) . '">' . h($msg) . '</div>';
        }
    }
}

function render_page_end(array $scripts = []): void {
    echo '</main><footer class="foot">FDSK v' . FDSK_VERSION . '</footer>';
    echo '<script src="assets/app.js?v=' . FDSK_VERSION . '"></script>';
    foreach ($scripts as $s) echo '<script src="assets/' . h($s) . '?v=' . FDSK_VERSION . '"></script>';
    echo '</body></html>';
}

function role_label(string $r): string {
    return ['admin' => 'адміністратор', 'moderator' => 'модератор', 'user' => 'користувач'][$r] ?? $r;
}

function status_label(string $s): string {
    return ['active' => 'активний', 'blocked' => 'заблокований', 'pending_key' => 'очікує ключ'][$s] ?? $s;
}

function error_page(int $code, string $msg): void {
    http_response_code($code);
    render_page_start('Помилка');
    echo '<div class="card"><h2>' . h($msg) . '</h2><p><a href="' . h(url('files')) . '">На головну</a></p></div>';
    render_page_end();
    exit;
}

function select_options(array $opts, $selected): string {
    $out = '';
    foreach ($opts as $v => $label) {
        $out .= '<option value="' . h($v) . '"' . ((string)$v === (string)$selected ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    return $out;
}

function parse_dt(string $s): ?int {
    if (trim($s) === '') return null;
    $t = strtotime($s);
    return $t === false ? null : $t;
}

function dt_value(?int $ts): string {
    return $ts ? date('Y-m-d\TH:i', $ts) : '';
}
