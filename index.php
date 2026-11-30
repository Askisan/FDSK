<?php
// FDSK — захищене файлове сховище. Єдина точка входу.
define('FDSK', true);

// Перевірка mod_rewrite для майстра встановлення (до завантаження конфігурації)
if (str_ends_with((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/fdsk-rewrite-check')) {
    header('Content-Type: text/plain');
    exit('FDSK-REWRITE-OK');
}

require __DIR__ . '/app/bootstrap.php';

$routes = [
    // публічні
    'login' => ['public', 'page_login'],
    'login/begin' => ['public', 'api_login_begin'],
    'login/finish' => ['public', 'api_login_finish'],
    'apply' => ['public', 'page_apply'],
    'status' => ['public', 'page_status'],
    'logout' => ['public', 'action_logout'],
    'heartbeat' => ['public', 'api_heartbeat'],
    'leave' => ['public', 'api_leave'],
    'lang' => ['public', 'action_lang'],
    'roles.css' => ['admin_groups', 'action_roles_css'],
    // користувачі
    'files' => ['files', 'page_files'],
    'download' => ['files', 'action_download'],
    // модератор
    'team/apps' => ['mod', 'page_mod_apps'],
    'team/users' => ['mod', 'page_mod_users'],
    'team/user-action' => ['mod', 'action_mod_user'],
    // модератор і адміністратор
    'application' => ['mod', 'page_app'],
    'application/action' => ['mod', 'action_app'],
    'application/photo' => ['mod', 'action_app_photo'],
    // адміністратор
    'admin' => ['admin', 'page_admin'],
    'admin/apps' => ['admin', 'page_admin_apps'],
    'admin/users' => ['admin_users', 'page_admin_users'],
    'admin/user' => ['admin_users', 'page_admin_user'],
    'admin/user/new' => ['admin_users', 'page_admin_user_new'],
    'admin/user/action' => ['admin_users', 'action_admin_user'],
    'admin/key/begin' => ['admin_users', 'api_key_begin'],
    'admin/key/finish' => ['admin_users', 'api_key_finish'],
    'admin/groups' => ['admin_groups', 'page_admin_groups'],
    'admin/group' => ['admin_groups', 'page_admin_group'],
    'admin/group/action' => ['admin_groups', 'action_admin_group'],
    'admin/folders' => ['admin_files', 'page_admin_folders'],
    'admin/folder' => ['admin_files', 'page_admin_folder'],
    'admin/folder/action' => ['admin_files', 'action_admin_folder'],
    'admin/online' => ['admin', 'page_admin_online'],
    'admin/audit' => ['admin', 'page_admin_audit'],
    'admin/bans' => ['admin', 'page_admin_bans'],
    'admin/announcements' => ['admin', 'page_admin_announce'],
    'admin/settings' => ['admin', 'page_admin_settings'],
    'admin/security' => ['admin', 'page_admin_security'],
];

$route = current_route();

// Секретна адреса входу адміністратора (згенерована під час встановлення)
if ($route !== '' && hash_equals('adm-' . cfg('admin_slug'), $route)) {
    require __DIR__ . '/app/pages/admin_login.php';
    page_admin_login();
    exit;
}

if ($route === '') {
    redirect(url(current_user() ? 'files' : 'login'));
}

if (!isset($routes[$route])) {
    error_page(404, t('Сторінку не знайдено.'));
}

[$file, $fn] = $routes[$route];
require __DIR__ . '/app/pages/' . $file . '.php';
$fn();
