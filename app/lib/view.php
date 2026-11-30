<?php
defined('FDSK') || exit;

function icon(string $name, string $cls = ''): string {
    static $i = [
        'folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'inbox' => '<path d="M9 3h6v4H9z"/><path d="M7 5H5v16h14V5h-2"/><path d="M9 12h6M9 16h4"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14.5A6.5 6.5 0 0 1 21.5 20"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
        'shieldcheck' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
        'key' => '<circle cx="15" cy="9" r="4.5"/><path d="M11.8 12.2 3.5 20.5M6.5 17.5l2 2M4.5 19.5l1.5 1.5"/>',
        'activity' => '<path d="M3 12h4l3 7 4-14 3 7h4"/>',
        'list' => '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
        'ban' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        'megaphone' => '<path d="M3 10v4a1 1 0 0 0 1 1h2l6 4V5L6 9H4a1 1 0 0 0-1 1z"/><path d="M16 9a4 4 0 0 1 0 6M19 6a8 8 0 0 1 0 12"/>',
        'sliders' => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 8l-4 4 4 4M6 12h10"/>',
        'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'upload' => '<path d="M12 16V5M7 10l5-5 5 5M5 20h14"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'file' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'message' => '<path d="M4 5h16v11H9l-5 4z"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'package' => '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'alert' => '<path d="M12 3.5 21.5 20h-19z"/><path d="M12 10v4M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'userplus' => '<circle cx="10" cy="8" r="4"/><path d="M2 21a8 8 0 0 1 16 0M19 8v6M16 11h6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'save' => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v5h7V3M8 21v-7h8v7"/>',
        'power' => '<path d="M12 3v9M6.3 6.3a8 8 0 1 0 11.4 0"/>',
        'unlock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>',
        'smartphone' => '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18h2"/>',
        'tag' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14.5-4.5L4 8M4 4v4h4M4 13a8 8 0 0 0 14.5 4.5L20 16M20 20v-4h-4"/>',
    ];
    return '<svg class="i ' . h($cls) . '" viewBox="0 0 24 24" aria-hidden="true">' . ($i[$name] ?? '') . '</svg>';
}

function active_announcements(): array {
    $now = time();
    return q('SELECT id, level, text FROM announcements WHERE active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY id DESC', [$now, $now])->fetchAll();
}

function nav_groups(array $u): array {
    $groups = [t('Сховище') => [['files', 'folder', t('Файли')]]];
    if ($u['role'] === 'moderator') {
        $n = (int)qv("SELECT COUNT(*) FROM applications WHERE moderator_id = ? AND status = 'new'", [$u['id']]);
        $groups[t('Моя команда')] = [
            ['team/apps', 'inbox', t('Заявки'), $n],
            ['team/users', 'users', t('Користувачі')],
        ];
    }
    if ($u['role'] === 'admin') {
        $n = (int)qv("SELECT COUNT(*) FROM applications WHERE status IN ('new','key_received')");
        $groups[t('Адміністрування')] = [
            ['admin', 'grid', t('Огляд')],
            ['admin/apps', 'inbox', t('Заявки'), $n],
            ['admin/users', 'users', t('Користувачі')],
            ['admin/groups', 'tag', t('Ролі')],
            ['admin/folders', 'folder', t('Папки та права')],
            ['admin/online', 'activity', t('Онлайн')],
            ['admin/audit', 'list', t('Журнал')],
            ['admin/bans', 'ban', t('Бани')],
            ['admin/announcements', 'megaphone', t('Оголошення')],
            ['admin/settings', 'sliders', t('Налаштування')],
        ];
    }
    return $groups;
}

function lang_switch(): string {
    $back = $_SERVER['REQUEST_URI'] ?? '/';
    $out = '<div class="lang">' . icon('globe');
    foreach (['uk' => 'УКР', 'en' => 'ENG'] as $code => $label) {
        $out .= '<a href="' . h(url('lang', ['to' => $code, 'back' => $back])) . '"' . (lang() === $code ? ' class="on"' : '') . ' hreflang="' . $code . '">' . $label . '</a>';
    }
    return $out . '</div>';
}

function render_head(string $title, string $bodyClass, string $attrs = ''): void {
    echo '<!doctype html><html lang="' . lang() . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><meta name="color-scheme" content="dark">'
        . '<title>' . h($title) . ' · ' . h(cfg('site_name', 'FDSK')) . '</title>'
        . '<link rel="icon" href="' . h(asset('favicon.svg')) . '" type="image/svg+xml">'
        . '<link rel="stylesheet" href="' . h(asset('app.css')) . '">'
        . '<link rel="stylesheet" href="' . h(url('roles.css', ['v' => groups_css_version()])) . '">'
        . '</head><body class="' . h($bodyClass) . '"' . $attrs
        . ' data-i18n="' . h(json_encode(js_strings(), JSON_UNESCAPED_UNICODE)) . '">';
}

/** Атрибути для heartbeat-скрипта: для активної сесії або сесії, що чекає повторного входу. */
function presence_attrs(?array $s): string {
    if (!$s) return '';
    return ' data-csrf="' . h($s['csrf']) . '" data-hb="' . h(url('heartbeat')) . '" data-leave="' . h(url('leave')) . '"'
        . ' data-login="' . h(url('login', ['reauth' => 1])) . '" data-idle="' . (60 * max(1, setting_int('session_idle_min'))) . '"';
}

function render_page_start(string $title, string $route = ''): void {
    $u = current_user();
    if (!$u) {
        render_head($title, 'guest', presence_attrs(idle_session()));
        echo '<div class="guest-top"><a class="brand" href="' . h(url('login')) . '">' . icon('shieldcheck', 'logo') . '<span>' . h(cfg('site_name', 'FDSK')) . '</span></a>' . lang_switch() . '</div>';
        echo '<main class="guest-main">';
        return;
    }
    render_head($title, 'app', presence_attrs(current_session()));
    echo '<input type="checkbox" id="nav-toggle" class="nav-toggle" hidden>';
    echo '<header class="mobile-bar"><label for="nav-toggle" class="icon-btn" aria-label="' . h(t('Меню')) . '">' . icon('menu') . '</label><span class="brand">' . icon('shieldcheck', 'logo') . h(cfg('site_name', 'FDSK')) . '</span></header>';
    echo '<aside class="sidebar"><a class="brand" href="' . h(url('files')) . '">' . icon('shieldcheck', 'logo') . '<span>' . h(cfg('site_name', 'FDSK')) . '</span></a><nav>';
    foreach (nav_groups($u) as $group => $items) {
        echo '<div class="nav-group">' . h($group) . '</div>';
        foreach ($items as $it) {
            [$r, $ic, $label] = $it;
            $badge = !empty($it[3]) ? '<span class="count">' . (int)$it[3] . '</span>' : '';
            $active = $r === $route || ($route !== '' && $r !== 'admin' && str_starts_with($route, $r . '/'));
            echo '<a href="' . h(url($r)) . '"' . ($active ? ' class="active" aria-current="page"' : '') . '>' . icon($ic) . '<span>' . h($label) . '</span>' . $badge . '</a>';
        }
    }
    echo '</nav><div class="side-foot">' . lang_switch()
        . '<div class="me">' . icon('user') . '<div><b>' . h($u['display_name'] ?: $u['login']) . '</b><small>' . h(role_label($u['role'])) . '</small></div></div>'
        . role_chips(user_groups_map([(int)$u['id']])[(int)$u['id']] ?? [])
        . '<form method="post" action="' . h(url('logout')) . '">' . csrf_field() . '<button type="submit" class="btn ghost wide">' . icon('logout') . t('Вийти') . '</button></form>'
        . '</div></aside><label for="nav-toggle" class="scrim"></label>';
    echo '<div class="content"><div id="announcements">';
    foreach (active_announcements() as $a) {
        echo '<div class="ann ann-' . h($a['level']) . '" data-id="' . (int)$a['id'] . '">' . icon($a['level'] === 'info' ? 'info' : 'alert') . '<span>' . nl2br(h($a['text'])) . '</span></div>';
    }
    echo '</div><div id="idle-warn" class="ann ann-warning" hidden></div><main class="main">';
    foreach (flash() ?? [] as [$type, $msg]) {
        echo '<div class="flash flash-' . h($type) . '">' . icon($type === 'ok' ? 'check' : 'alert') . '<span>' . h($msg) . '</span></div>';
    }
}

function render_page_end(array $scripts = []): void {
    $u = current_user();
    echo '</main>';
    echo '<footer class="foot">FDSK v' . FDSK_VERSION . ' · ' . h(t('захищене сховище')) . '</footer>';
    if ($u) echo '</div>';
    echo '<script src="' . h(asset('app.js')) . '"></script>';
    foreach ($scripts as $s) echo '<script src="' . h(asset($s)) . '"></script>';
    echo '</body></html>';
}

function page_header(string $title, string $icon = '', string $sub = '', string $actions = ''): void {
    echo '<div class="page-head"><div><h1>' . ($icon ? icon($icon) : '') . h($title) . '</h1>' . ($sub !== '' ? '<p class="sub">' . $sub . '</p>' : '') . '</div>'
        . ($actions !== '' ? '<div class="head-actions">' . $actions . '</div>' : '') . '</div>';
}

function back_link(string $route, array $params = [], string $label = ''): string {
    return '<a class="back" href="' . h(url($route, $params)) . '">' . icon('back') . h($label ?: t('Назад')) . '</a>';
}

function role_label(string $r): string {
    return ['admin' => t('адміністратор'), 'moderator' => t('модератор'), 'user' => t('користувач')][$r] ?? $r;
}

function status_label(string $s): string {
    return ['active' => t('активний'), 'blocked' => t('заблокований'), 'pending_key' => t('очікує ключ')][$s] ?? $s;
}

function badge(string $text, string $kind = ''): string {
    return '<span class="badge ' . h($kind) . '">' . h($text) . '</span>';
}

function error_page(int $code, string $msg): void {
    http_response_code($code);
    render_page_start(t('Помилка'));
    echo '<div class="card narrow center-text"><div class="big-icon">' . icon($code === 403 ? 'lock' : 'alert') . '</div><h1>' . h($msg) . '</h1>'
        . '<p><a class="btn" href="' . h(url(current_user() ? 'files' : 'login')) . '">' . h(t('На головну')) . '</a></p></div>';
    render_page_end();
    exit;
}

function empty_state(string $icon, string $text): string {
    return '<div class="empty">' . icon($icon) . '<p>' . h($text) . '</p></div>';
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
